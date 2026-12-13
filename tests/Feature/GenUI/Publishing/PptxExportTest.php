<?php

namespace Tests\Feature\GenUI\Publishing;

use App\GenUI\Documents\DocumentService;
use App\GenUI\Publishing\PdfRenderer;
use App\GenUI\Publishing\PptxRenderer;
use App\Models\GenUI\Export;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Feature\GenUI\Core\DeckValidatorTest;
use Tests\Support\GenUI\UsesGenUIFixtures;
use Tests\TestCase;
use ZipArchive;

/**
 * Editable PowerPoint export (§51). The real conversion runs in headless
 * Chromium + PptxGenJS (tests/js/genui/pptx-map.test.mjs covers the mapping);
 * here the renderer is faked to test availability, wiring and packaging.
 */
class PptxExportTest extends TestCase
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

    private function deck()
    {
        $def = DeckValidatorTest::deck();
        $def['slides'][0]['notes'] = 'Open with the five-year view.';
        [$doc] = app(DocumentService::class)->create($this->user, $def, 'mcp');

        return $doc;
    }

    /** Pretend this server has Node, Chromium, Playwright and PptxGenJS. */
    private function withEngine(): void
    {
        Cache::put('genui.capabilities', [
            'node' => 'v22.0.0', 'chromium' => '/opt/chromium/chrome', 'playwright' => true, 'pptxgenjs' => true,
            'ffmpeg' => null, 'ffprobe' => null, 'tts' => [],
        ], 300);
    }

    private function fakePptx(?array &$seen = null): void
    {
        $this->mock(PptxRenderer::class, function ($m) use (&$seen) {
            $m->shouldReceive('render')->andReturnUsing(function (array $payload, string $out) use (&$seen) {
                $seen = $payload;
                file_put_contents($out, "PK\x03\x04 fake presentation");

                return ['ok' => true, 'bytes' => 24, 'ms' => 5, 'slides' => 2, 'objects' => ['text' => 9, 'charts' => 1, 'pictures' => 0]];
            });
        });
    }

    public function test_pptx_is_not_offered_without_the_presentation_engine(): void
    {
        $doc = $this->deck();

        $this->assertNotContains('pptx', $this->getJson("/genui/documents/{$doc->id}/render")->assertOk()->json('export_formats'));
        $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'pptx'])
            ->assertStatus(422)->assertJsonPath('code', 'unavailable');
        $this->assertSame(0, Export::count());
    }

    public function test_pptx_needs_chromium_as_well_as_pptxgenjs(): void
    {
        Cache::put('genui.capabilities', ['node' => 'v22.0.0', 'chromium' => null, 'playwright' => true, 'pptxgenjs' => true, 'ffmpeg' => null, 'ffprobe' => null, 'tts' => []], 300);
        $doc = $this->deck();

        $res = $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'pptx'])->assertStatus(422);
        $this->assertStringContainsString('Chromium', $res->json('message'));
    }

    public function test_pptx_is_for_presentations_only(): void
    {
        $this->withEngine();
        [$report] = app(DocumentService::class)->create($this->user, $this->sampleReport(), 'mcp');

        $this->postJson("/genui/documents/{$report->id}/exports", ['format' => 'pptx'])
            ->assertStatus(422)->assertJsonPath('code', 'wrong_kind');
        $this->assertNotContains('pptx', $this->getJson("/genui/documents/{$report->id}/render")->json('export_formats'));
    }

    public function test_pptx_export_renders_the_frozen_snapshot_and_downloads_as_powerpoint(): void
    {
        $this->withEngine();
        $this->fakePptx($seen);
        $doc = $this->deck();

        $this->assertContains('pptx', $this->getJson("/genui/documents/{$doc->id}/render")->json('export_formats'));
        $res = $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'pptx'])->assertStatus(202);
        $export = Export::findOrFail($res->json('export.export_id'));

        $this->assertSame('done', $export->status, (string) $export->error);
        $this->assertStringEndsWith('.pptx', $export->filename);
        $this->assertSame('application/vnd.openxmlformats-officedocument.presentationml.presentation', $export->mime);
        $this->assertNotNull($export->snapshot_id, 'figures come from one frozen snapshot');
        $this->assertSame('deck', $seen['definition']['kind']);
        $this->assertArrayHasKey('monthly', $seen['data'], 'the snapshot data is what gets rendered');
        $this->assertSame(1, $export->metrics['charts'] ?? $export->metrics['objects']['charts']);

        $this->get("/genui/exports/{$export->id}/download")->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.presentationml.presentation');
    }

    public function test_a_failed_conversion_is_reported_not_swallowed(): void
    {
        $this->withEngine();
        $this->mock(PptxRenderer::class, fn ($m) => $m->shouldReceive('render')->andThrow(new RuntimeException('PowerPoint export failed: render error: boom')));
        $doc = $this->deck();

        $res = $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'pptx'])->assertStatus(202);
        $export = Export::findOrFail($res->json('export.export_id'));
        $this->assertSame('failed', $export->status);
        $this->assertStringContainsString('boom', $export->error);
    }

    public function test_package_includes_the_editable_presentation_when_the_engine_is_there(): void
    {
        $this->withEngine();
        $this->fakePptx();
        $this->mock(PdfRenderer::class, fn ($m) => $m->shouldReceive('render')->andReturnUsing(function ($payload, $out) {
            file_put_contents($out, '%PDF-1.7 fake');

            return ['bytes' => 13];
        }));
        $doc = $this->deck();

        $res = $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'package_zip'])->assertStatus(202);
        $export = Export::findOrFail($res->json('export.export_id'));
        $this->assertSame('done', $export->status, (string) $export->error);
        $zip = new ZipArchive;
        $zip->open(Storage::disk('local')->path($export->path));
        $names = array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));

        $this->assertNotEmpty(preg_grep('#/presentation/[^/]+\.pptx$#', $names), implode(', ', $names));
        $this->assertNotEmpty(preg_grep('#/presentation/[^/]+\.pdf$#', $names));
        $readme = $zip->getFromName(current(preg_grep('#/README\.txt$#', $names)));
        $this->assertStringContainsString('The PowerPoint file is editable', $readme);
        $this->assertStringContainsString('Known limitations: there is no narration audio or video', $readme);
        $this->assertStringNotContainsString('no PowerPoint file', $readme);
    }

    public function test_package_says_why_the_presentation_is_missing(): void
    {
        $doc = $this->deck();

        $res = $this->postJson("/genui/documents/{$doc->id}/exports", ['format' => 'package_zip'])->assertStatus(202);
        $export = Export::findOrFail($res->json('export.export_id'));
        $info = $export->metrics['not_included'];

        $this->assertArrayHasKey('pptx', $info);
        $this->assertStringContainsString('Chromium', $info['pptx']);
    }
}
