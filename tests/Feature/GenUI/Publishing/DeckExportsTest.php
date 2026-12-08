<?php

namespace Tests\Feature\GenUI\Publishing;

use App\GenUI\Documents\DocumentService;
use App\GenUI\Publishing\DeckTextExporter;
use App\GenUI\Publishing\NarrationTiming;
use App\Models\GenUI\AccessToken;
use App\Models\GenUI\Export;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\GenUI\Core\DeckValidatorTest;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;
use ZipArchive;

class DeckExportsTest extends TestCase
{
    use RefreshDatabase, UsesGenUIFixtures;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['genui.jobs.driver' => 'sync', 'genui.node.chromium' => null]);
        $this->useFixtureDatasets();
        $this->user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->user);
    }

    private function deckDefinition(bool $narrated = true): array
    {
        $deck = DeckValidatorTest::deck();
        $deck['settings'] = ['speaking_rate_wpm' => 120];
        $deck['slides'][0]['notes'] = "Welcome the board.\n\n# Not a heading";
        if ($narrated) {
            $deck['slides'][0]['narration'] = ['en' => ['script' => 'Good morning. This review covers five years of performance across the whole portfolio, building by building.']];
            $deck['slides'][1]['narration'] = [
                'en' => ['script' => 'Income grew every month. The January dip came from one vacancy.'],
                'ar' => ['script' => 'ارتفع الدخل في كل شهر.'],
            ];
        }
        $deck['slides'][] = ['id' => 'spare', 'title' => 'Backup data', 'hidden' => true, 'notes' => 'Only if asked.', 'elements' => [
            ['id' => 't', 'type' => 'text_block', 'frame' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.5, 'h' => 0.2], 'props' => ['text' => 'Backup']],
        ]];

        return $deck;
    }

    private function deck(bool $narrated = true)
    {
        [$doc] = app(DocumentService::class)->create($this->user, $this->deckDefinition($narrated), 'mcp');

        return $doc;
    }

    private function export($doc, string $format, array $extra = []): array
    {
        $res = $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => $format] + $extra)->assertStatus(202);
        $this->assertSame('done', $res->json('export.status'), (string) $res->json('export.error'));
        $download = $this->get("/genui/exports/{$res->json('export.export_id')}/download")->assertOk();

        return [Export::findOrFail($res->json('export.export_id')), $download->getFile()->getPathname()];
    }

    // ── timing ──────────────────────────────────────────────────────────

    public function test_timeline_is_estimated_contiguous_and_skips_hidden_slides(): void
    {
        $t = app(NarrationTiming::class)->build($this->deckDefinition(), 'en');

        $this->assertSame('estimated', $t['timing']);
        $this->assertSame(['opening', 'trend'], array_column($t['slides'], 'slide_id'), 'hidden slides are not spoken');
        $first = $t['slides'][0];
        $this->assertSame(16, $first['words']);
        $this->assertEquals(8.0, $first['duration_seconds']); // 16 words at 120 wpm
        $this->assertEqualsWithDelta($first['end'] + 0.6, $t['slides'][1]['start'], 0.001, 'next slide starts after the pause');
        $this->assertSame('after_narration', $first['advance']);

        foreach ($first['cues'] as $cue) {
            $lines = explode("\n", $cue['text']);
            $this->assertLessThanOrEqual(2, count($lines));
            foreach ($lines as $line) {
                $this->assertLessThanOrEqual(NarrationTiming::LINE_CHARS, mb_strlen($line), $line);
            }
            $this->assertGreaterThan($cue['start'], $cue['end']);
        }
        $this->assertEqualsWithDelta($first['end'], end($first['cues'])['end'], 0.01, 'cues fill the spoken time');
    }

    public function test_slides_without_narration_hold_for_their_duration(): void
    {
        $def = $this->deckDefinition(false);
        $def['slides'][1]['duration_seconds'] = 20;
        $t = app(NarrationTiming::class)->build($def, 'en');

        $this->assertEquals(5.0, $t['slides'][0]['duration_seconds']);
        $this->assertEquals(20.0, $t['slides'][1]['duration_seconds']);
        $this->assertSame('after_duration', $t['slides'][1]['advance']);
        $this->assertSame([], $t['slides'][1]['cues']);
    }

    // ── speaker notes ───────────────────────────────────────────────────

    public function test_speaker_notes_name_every_slide_by_number_and_title(): void
    {
        $doc = $this->deck();
        [, $txt] = $this->export($doc, 'speaker_notes_txt');
        $text = file_get_contents($txt);
        $this->assertStringContainsString('Slide 1: Five Years', $text);
        $this->assertStringContainsString('Slide 2: Performance over time', $text);
        $this->assertStringContainsString('Slide 3: Backup data (hidden)', $text);
        $this->assertStringContainsString('Explain the January dip.', $text);

        [$export, $md] = $this->export($doc, 'speaker_notes_md');
        $markdown = file_get_contents($md);
        $this->assertStringContainsString('## Slide 2: Performance over time', $markdown);
        $this->assertStringContainsString('\# Not a heading', $markdown, 'notes cannot inject headings');
        $this->assertStringEndsWith('speaker-notes.md', $export->filename);
        $this->assertSame('estimated', $export->metrics['timing']);
        $this->assertNull($export->snapshot_id, 'notes carry no figures, so no data snapshot');
    }

    public function test_speaker_notes_docx_is_a_valid_word_document(): void
    {
        [$export, $path] = $this->export($this->deck(), 'speaker_notes_docx');

        $this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $export->mime);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        foreach (['[Content_Types].xml', '_rels/.rels', 'word/document.xml', 'word/styles.xml', 'word/_rels/document.xml.rels'] as $part) {
            $xml = $zip->getFromName($part);
            $this->assertNotFalse($xml, $part);
            $this->assertNotFalse(simplexml_load_string($xml), "{$part} is well-formed XML");
        }
        $doc = $zip->getFromName('word/document.xml');
        $this->assertStringContainsString('Slide 2: Performance over time', $doc);
        $this->assertStringContainsString('<w:pStyle w:val="Heading1"/>', $doc);
    }

    public function test_arabic_text_runs_right_to_left_in_docx(): void
    {
        $def = $this->deckDefinition();
        $def['slides'][1]['notes'] = 'اشرح انخفاض يناير.';
        $exporter = app(DeckTextExporter::class);
        $dir = sys_get_temp_dir().'/genui-test-'.uniqid();
        mkdir($dir);
        $file = $exporter->export('speaker_notes_docx', $def, $dir, 'deck', 'en');
        $zip = new ZipArchive;
        $zip->open($file['path']);
        $xml = $zip->getFromName('word/document.xml');

        $this->assertMatchesRegularExpression('#<w:pPr><w:bidi/></w:pPr><w:r><w:rPr><w:rtl/></w:rPr><w:t xml:space="preserve">اشرح#u', $xml);
        @unlink($file['path']);
        @rmdir($dir);
    }

    // ── narration, subtitles, transcript ────────────────────────────────

    public function test_srt_and_vtt_subtitles_are_well_formed_and_flag_estimated_timing(): void
    {
        $doc = $this->deck();
        [, $srt] = $this->export($doc, 'subtitles_srt');
        $blocks = preg_split("/\r\n\r\n/", trim(file_get_contents($srt)));
        $this->assertGreaterThanOrEqual(3, count($blocks));
        $this->assertMatchesRegularExpression('/^1\r\n00:00:00,000 --> 00:00:\d\d,\d{3}\r\n\S/', $blocks[0]);

        [$export, $vtt] = $this->export($doc, 'subtitles_vtt');
        $text = file_get_contents($vtt);
        $this->assertStringStartsWith("WEBVTT\n", $text);
        $this->assertStringContainsString('Timing is estimated', $text);
        $this->assertMatchesRegularExpression('/^opening-1\n00:00:00\.000 --> 00:00:\d\d\.\d{3}$/m', $text);
        $this->assertStringEndsWith('subtitles-en.vtt', $export->filename);
    }

    public function test_arabic_subtitles_and_transcript_use_the_arabic_script(): void
    {
        $doc = $this->deck();
        [, $vtt] = $this->export($doc, 'subtitles_vtt', ['language' => 'ar']);
        $this->assertStringContainsString('ارتفع الدخل في كل شهر.', file_get_contents($vtt));
        $this->assertStringContainsString('align:right', file_get_contents($vtt));

        [, $txt] = $this->export($doc, 'transcript');
        $this->assertStringContainsString("[0:00] Slide 1: Five Years\nGood morning.", file_get_contents($txt));
    }

    public function test_narration_formats_need_a_script_in_that_language(): void
    {
        $doc = $this->deck(false);

        $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'subtitles_srt'])
            ->assertStatus(422)->assertJsonPath('code', 'no_narration');
        $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'narration_script', 'language' => 'fr'])
            ->assertStatus(422)->assertJsonValidationErrors(['language']);
        $this->assertSame(0, Export::count(), 'nothing is queued');
    }

    public function test_deck_only_formats_are_refused_for_reports_and_listed_for_decks(): void
    {
        [$report] = app(DocumentService::class)->create($this->user, $this->sampleReport(), 'mcp');
        $this->postJson("/genui/documents/{$report->id}/exports", ['format' => 'speaker_notes_txt'])
            ->assertStatus(422)->assertJsonPath('code', 'wrong_kind');

        $formats = $this->getJson("/genui/documents/{$this->deck()->id}/render")->assertOk()->json('export_formats');
        $this->assertContains('speaker_notes_docx', $formats);
        $this->assertContains('subtitles_vtt', $formats);
        $this->assertNotContains('pdf', $formats, 'no PDF engine in tests, so it is not offered');
        $reportFormats = $this->getJson("/genui/documents/{$report->id}/render")->json('export_formats');
        $this->assertNotContains('speaker_notes_txt', $reportFormats);
    }

    public function test_mcp_export_passes_the_language_through(): void
    {
        [, $token] = AccessToken::issue($this->user, 'Claude Desktop');
        $doc = $this->deck();
        $result = $this->withHeaders(['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}"])
            ->postJson('/mcp/genui', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'genui_export',
                'arguments' => ['action' => 'start', 'document_id' => $doc->id, 'format' => 'narration_script', 'language' => 'ar']]])
            ->assertOk()->json('result');
        $out = $result['structuredContent'] ?? json_decode($result['content'][0]['text'], true);

        $this->assertTrue($out['ok'], json_encode($out));
        $this->assertSame('done', $out['export']['status']);
        $this->assertStringEndsWith('narration-ar.md', $out['export']['filename']);
    }

    public function test_package_contains_only_what_was_produced_and_no_raw_data(): void
    {
        [$export, $path] = $this->export($this->deck(), 'package_zip');
        $zip = new ZipArchive;
        $zip->open($path);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $root = 'Five-Year_Business_Performance/';

        foreach (['README.txt', 'speaker-notes/Speaker_Notes.docx', 'speaker-notes/Speaker_Notes.md', 'scripts/Narration_English.md', 'scripts/Narration_Arabic.md',
            'subtitles/English.srt', 'subtitles/English.vtt', 'subtitles/Arabic.vtt', 'metadata/presentation-definition.json',
            'metadata/synchronization-manifest-en.json', 'metadata/source-references.json', 'metadata/report-information.json'] as $f) {
            $this->assertContains($root.$f, $names);
        }
        $this->assertEmpty(preg_grep('#/(presentation|data)/#', $names), 'no PDF engine and no raw data by default');
        foreach ($names as $n) {
            $this->assertGreaterThan(0, $zip->statName($n)['size'], "{$n} is not an empty placeholder");
        }

        $info = json_decode($zip->getFromName($root.'metadata/report-information.json'), true);
        $this->assertArrayHasKey('pdf', $info['not_included']);
        $this->assertSame('estimated', $info['narration_timing']);
        $this->assertFalse($info['raw_data_included']);
        $sources = $zip->getFromName($root.'metadata/source-references.json');
        $this->assertStringContainsString('test.monthly', $sources);
        $this->assertStringNotContainsString('1000.100', $sources, 'references only, never rows');
        $readme = $zip->getFromName($root.'README.txt');
        $this->assertStringContainsString('Narration languages: English, Arabic', $readme);
        $this->assertStringContainsString('No audio is included', $readme);
        $this->assertContains($root.'speaker-notes/Speaker_Notes.docx', $export->metrics['files'] ? array_map(fn ($f) => $root.$f, $export->metrics['files']) : []);
    }

    public function test_package_includes_data_only_when_asked(): void
    {
        [$report] = app(DocumentService::class)->create($this->user, $this->sampleReport(), 'mcp');
        [, $path] = $this->export($report, 'package_zip', ['include_data' => true]);
        $zip = new ZipArchive;
        $zip->open($path);
        $names = array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));

        $this->assertNotEmpty(preg_grep('#/data/data-data\.zip$#', $names), implode(', ', $names));
        $this->assertNotEmpty(preg_grep('#/metadata/report-definition\.json$#', $names));
        $this->assertEmpty(preg_grep('#speaker-notes|subtitles#', $names), 'reports have no deck materials');
    }

    public function test_sync_manifest_maps_slides_to_timing(): void
    {
        $m = app(DeckTextExporter::class)->syncManifest($this->deckDefinition(), 'en', 'doc-1');

        $this->assertSame('doc-1', $m['presentation_id']);
        $this->assertSame('estimated', $m['timing']);
        $this->assertSame(['opening', 'trend'], array_column($m['slides'], 'slide_id'));
        $this->assertNull($m['slides'][0]['audio_ref'], 'no audio generated yet');
    }
}
