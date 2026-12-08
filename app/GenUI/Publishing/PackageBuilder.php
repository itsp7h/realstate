<?php

namespace App\GenUI\Publishing;

use App\GenUI\Capabilities;
use App\GenUI\Data\DatasetRegistry;
use App\Models\GenUI\Document;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * The complete package (§63): everything this server can really produce for
 * a document, in one ZIP with a README. Only formats that are available and
 * generated successfully go in; there are no placeholder files, and the raw
 * data is left out unless explicitly requested.
 */
class PackageBuilder
{
    public function __construct(
        private Capabilities $capabilities,
        private PdfRenderer $pdf,
        private PptxRenderer $pptx,
        private DeckTextExporter $text,
        private CsvExporter $csv,
        private DatasetRegistry $datasets,
    ) {}

    /**
     * @param  array  $payload  render payload with the frozen snapshot data
     * @return array{path:string, filename:string, mime:string, metrics:array}
     */
    public function build(Document $doc, array $payload, string $dir, string $base, array $options = []): array
    {
        $def = $payload['definition'];
        $isDeck = $doc->kind === 'deck';
        $root = Str::limit(preg_replace('/[^A-Za-z0-9_\-]+/', '_', $doc->title ?: ($isDeck ? 'Presentation' : 'Report')), 60, '');
        $work = "{$dir}/package-work";
        @mkdir($work, 0775, true);

        $files = [];      // archive path => absolute file
        $skipped = [];    // format => reason
        $add = function (string $archivePath, callable $make, string $label) use (&$files, &$skipped) {
            try {
                $abs = $make();
                if (is_string($abs) && is_file($abs) && filesize($abs) > 0) {
                    $files[$archivePath] = $abs;
                } else {
                    $skipped[$label] = 'produced no file';
                }
            } catch (Throwable $e) {
                $skipped[$label] = mb_substr($e->getMessage(), 0, 160);
            }
        };

        // PDFs need the engine; when it is missing they are simply not in the package.
        if ($this->capabilities->available('pdf')) {
            $pdfName = $isDeck ? "presentation/{$root}.pdf" : "reports/{$root}_A4.pdf";
            $add($pdfName, function () use ($payload, $work, $options) {
                $this->pdf->render($payload, "{$work}/main.pdf", ['layout' => 'slides'] + $options);

                return "{$work}/main.pdf";
            }, 'pdf');
            if ($isDeck) {
                $add('speaker-notes/Speaker_Notes.pdf', function () use ($payload, $work) {
                    $this->pdf->render($payload, "{$work}/notes.pdf", ['layout' => 'notes']);

                    return "{$work}/notes.pdf";
                }, 'speaker_notes_pdf');
            }
        } else {
            $skipped['pdf'] = $this->capabilities->formats()['pdf']['reason'] ?? 'not available';
        }

        if ($isDeck) {
            if ($this->capabilities->available('pptx')) {
                $add("presentation/{$root}.pptx", function () use ($payload, $work) {
                    $this->pptx->render($payload, "{$work}/main.pptx");

                    return "{$work}/main.pptx";
                }, 'pptx');
            } else {
                $skipped['pptx'] = $this->capabilities->formats()['pptx']['reason'] ?? 'not available';
            }
        }

        $languages = [];
        if ($isDeck) {
            $lang = $def['meta']['language'] ?? 'en';
            $add('speaker-notes/Speaker_Notes.docx', fn () => $this->text->export('speaker_notes_docx', $def, $work, 'notes', $lang)['path'], 'speaker_notes_docx');
            $add('speaker-notes/Speaker_Notes.md', fn () => $this->text->export('speaker_notes_md', $def, $work, 'notes', $lang)['path'], 'speaker_notes_md');

            $languages = $this->narrationLanguages($def);
            foreach ($languages as $l) {
                $name = self::languageName($l);
                $add("scripts/Narration_{$name}.md", fn () => $this->text->export('narration_script', $def, $work, "script-{$l}", $l)['path'], "narration_script_{$l}");
                $add("subtitles/{$name}.srt", fn () => $this->text->export('subtitles_srt', $def, $work, "sub-{$l}", $l)['path'], "subtitles_srt_{$l}");
                $add("subtitles/{$name}.vtt", fn () => $this->text->export('subtitles_vtt', $def, $work, "sub-{$l}", $l)['path'], "subtitles_vtt_{$l}");
                $add("scripts/Transcript_{$name}.txt", fn () => $this->text->export('transcript', $def, $work, "tr-{$l}", $l)['path'], "transcript_{$l}");
                $files["metadata/synchronization-manifest-{$l}.json"] = $this->json($work, "sync-{$l}.json", $this->text->syncManifest($def, $l, $doc->id));
            }
        }

        // Raw figures only when asked for (§63: not by default).
        if (! empty($options['include_data'])) {
            try {
                $csv = $this->csv->export((array) $payload['data'], $work, 'data')['path'];
                $files['data/'.basename($csv)] = $csv;
            } catch (Throwable $e) {
                $skipped['data_csv'] = mb_substr($e->getMessage(), 0, 160);
            }
        }

        $files['metadata/'.($isDeck ? 'presentation' : 'report').'-definition.json'] = $this->json($work, 'definition.json', $def);
        $files['metadata/source-references.json'] = $this->json($work, 'sources.json', $this->sources($def));
        $info = [
            'title' => $doc->title, 'kind' => $doc->kind, 'version' => $payload['version'] ?? $doc->current_version,
            'document_id' => $doc->id, 'generated_at' => now()->toAtomString(),
            'data_as_of' => $payload['data_as_of'] ?? $payload['resolved_at'] ?? null,
            'presentation_language' => $def['meta']['language'] ?? 'en', 'narration_languages' => $languages,
            'narration_timing' => $languages ? 'estimated' : null, 'raw_data_included' => ! empty($options['include_data']),
            'not_included' => $skipped,
        ];
        $files['metadata/report-information.json'] = $this->json($work, 'info.json', $info);
        $files['README.txt'] = $this->readme($work, $doc, $info, array_keys($files));

        ksort($files);
        $zipPath = "{$dir}/{$base}-package.zip";
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $path => $abs) {
            $zip->addFile($abs, "{$root}/{$path}");
        }
        $zip->close();
        $this->cleanup($work);

        return ['path' => $zipPath, 'filename' => "{$base}-package.zip", 'mime' => 'application/zip',
            'metrics' => ['files' => array_keys($files), 'not_included' => $skipped]];
    }

    /** @return list<string> languages that have a narration script on a visible slide */
    private function narrationLanguages(array $def): array
    {
        $langs = [];
        foreach ($def['slides'] ?? [] as $s) {
            if (empty($s['hidden'])) {
                foreach (array_keys($s['narration'] ?? []) as $l) {
                    if (NarrationTiming::script($s, $l) !== null) {
                        $langs[$l] = true;
                    }
                }
            }
        }

        return array_keys($langs);
    }

    /** Dataset references only — names and descriptions, never rows. */
    private function sources(array $def): array
    {
        $out = [];
        foreach ($def['data'] ?? [] as $id => $b) {
            $ds = $this->datasets->get((string) ($b['dataset'] ?? ''));
            $out[] = ['binding' => $id, 'dataset' => $b['dataset'] ?? null, 'title' => $ds?->title(), 'description' => $ds?->description(), 'params' => $b['params'] ?? (object) []];
        }

        return $out;
    }

    private function readme(string $work, Document $doc, array $info, array $paths): string
    {
        $isDeck = $doc->kind === 'deck';
        $lines = [
            $doc->title ?: ($isDeck ? 'Presentation' : 'Report'),
            str_repeat('=', 60),
            '',
            'Version '.$info['version'].', packaged '.now()->format('d M Y H:i').'.',
            'Figures as of: '.($info['data_as_of'] ? date('d M Y H:i', strtotime($info['data_as_of'])) : 'not recorded').'.',
            'Presentation language: '.self::languageName($info['presentation_language']).'.',
        ];
        if ($info['narration_languages']) {
            $lines[] = 'Narration languages: '.implode(', ', array_map([self::class, 'languageName'], $info['narration_languages'])).'.';
        }
        $lines[] = '';
        $lines[] = 'Contents';
        $lines[] = '--------';
        foreach ($paths as $p) {
            $lines[] = '  '.$p;
        }
        $lines[] = '  README.txt';
        $lines[] = '';
        $lines[] = 'How to use';
        $lines[] = '----------';
        $hasPptx = preg_grep('/\.pptx$/', $paths) !== [];
        if ($isDeck) {
            if ($hasPptx) {
                $lines[] = '- The PowerPoint file is editable: text, boxes, lines, tables and most charts are';
                $lines[] = '  PowerPoint objects (chart figures can be edited in PowerPoint\'s data sheet). Gauges,';
                $lines[] = '  icons, maps and decorative lines are pictures. It uses the '.(($info['presentation_language'] ?? 'en') === 'ar' ? 'IBM Plex Sans Arabic' : 'Poppins');
                $lines[] = '  typeface; install it, or PowerPoint substitutes a similar font. Slide transitions are not included.';
            }
            $lines[] = '- The slides PDF opens in any PDF reader; use its full-screen mode to present.';
            $lines[] = '- Speaker notes: the Word document opens in Word, LibreOffice or Google Docs.';
            if ($info['narration_languages']) {
                $lines[] = '- Narration scripts are for a presenter to read or to record. No audio is included:';
                $lines[] = '  this server has no voice engine. Subtitle timing is estimated from script length';
                $lines[] = '  and speaking pace, so re-time the subtitles if you record narration yourself.';
                $lines[] = '- Subtitles (.srt, .vtt) load in most video players and editors next to a recording.';
            }
        } else {
            $lines[] = '- The report PDF is A4 and prints as it appears.';
        }
        $lines[] = '- metadata/ holds the definition the assistant wrote and the datasets it read';
        $lines[] = '  (names only, no records).';
        if ($info['not_included']) {
            $lines[] = '';
            $lines[] = 'Not included';
            $lines[] = '------------';
            foreach ($info['not_included'] as $what => $why) {
                $lines[] = "- {$what}: {$why}";
            }
        }
        $lines[] = '';
        $lines[] = $isDeck && $hasPptx
            ? 'Known limitations: there is no narration audio or video in this package.'
            : 'Known limitations: there is no '.($isDeck ? 'PowerPoint file, ' : '').'narration audio or video in this package.';

        file_put_contents("{$work}/README.txt", implode("\r\n", $lines)."\r\n");

        return "{$work}/README.txt";
    }

    private function json(string $work, string $name, mixed $data): string
    {
        file_put_contents("{$work}/{$name}", json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return "{$work}/{$name}";
    }

    public static function languageName(string $code): string
    {
        return ['en' => 'English', 'ar' => 'Arabic'][$code] ?? strtoupper($code);
    }

    private function cleanup(string $work): void
    {
        foreach (glob("{$work}/*") ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($work);
    }
}
