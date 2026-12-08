<?php

namespace App\GenUI\Publishing;

use App\GenUI\Capabilities;
use App\GenUI\Documents\DocumentService;
use App\GenUI\Support\Audit;
use App\Models\GenUI\Document;
use App\Models\GenUI\Snapshot;
use App\Models\GenUI\Export;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Export lifecycle (§17/§62): queued → running → done | failed.
 * Every export reads one frozen snapshot so all pages agree. Runs on the
 * configured job driver: after_response (default; no queue worker exists
 * on this infrastructure), queue, or sync (tests, CLI).
 */
class ExportService
{
    public const FORMATS = ['pdf', 'pptx', 'data_csv', 'speaker_notes_pdf', 'package_zip', ...DeckTextExporter::FORMATS];

    /** Formats rendered in headless Chromium (minutes of CPU each). */
    public const RENDERED = ['pdf', 'pptx', 'speaker_notes_pdf', 'package_zip'];

    public function __construct(
        private DocumentService $docs,
        private Capabilities $capabilities,
        private PdfRenderer $pdf,
        private PptxRenderer $pptx,
        private CsvExporter $csv,
        private DeckTextExporter $text,
        private PackageBuilder $package,
        private Audit $audit,
    ) {}

    public function start(Document $doc, User $user, string $format, array $options = [], ?int $version = null, ?Snapshot $snapshot = null): Export
    {
        if (! in_array($format, self::FORMATS, true)) {
            throw new ExportException('unsupported_format', "\"{$format}\" export is not available yet.");
        }
        if (! in_array($doc->kind, $this->capabilities->formats()[$format]['kind'] ?? [], true)) {
            throw new ExportException('wrong_kind', "\"{$format}\" is not available for a {$doc->kind}.");
        }
        if (! $this->capabilities->available($format)) {
            throw new ExportException('unavailable', $this->capabilities->formats()[$format]['reason'] ?? 'This format is not available on this server.');
        }
        if (in_array($format, DeckTextExporter::NEEDS_NARRATION, true)) {
            $def = $this->docs->definition($doc, $version);
            $language = $options['language'] ?? $def['meta']['language'] ?? 'en';
            if (! DeckTextExporter::hasNarration($def, $language)) {
                throw new ExportException('no_narration', "This deck has no narration script in \"{$language}\" yet. Add one per slide (genui_update set_narration) and export again.");
            }
        }
        $active = Export::whereIn('status', ['queued', 'running'])->where('created_at', '>', now()->subMinutes(15));
        if ((clone $active)->where('user_id', $user->id)->count() >= (int) config('genui.limits.concurrent_jobs_per_user', 3)) {
            throw new ExportException('too_many_jobs', 'You already have several exports running. Wait for one to finish.');
        }
        // Server-wide cap on browser-rendered exports, so a burst cannot take every PHP worker.
        if (in_array($format, self::RENDERED, true)
            && (clone $active)->whereIn('format', self::RENDERED)->count() >= (int) config('genui.limits.concurrent_render_jobs', 2)) {
            throw new ExportException('server_busy', 'The server is already preparing other PDF or PowerPoint files. Try again in a minute.');
        }

        $version ??= $doc->current_version;
        $export = Export::create([
            'document_id' => $doc->id, 'user_id' => $user->id, 'version' => $version, 'format' => $format, 'language' => $options['language'] ?? null,
            'snapshot_id' => $snapshot?->id,
            'options' => $options, 'status' => 'queued', 'stage' => 'Waiting to start',
            'expires_at' => now()->addDays((int) config('genui.storage.export_retention_days', 30)),
        ]);
        $this->audit->log('export.start', $user->id, ['format' => $format, 'version' => $version], documentId: $doc->id);

        $run = fn () => $this->run($export->id);
        match (config('genui.jobs.driver', 'after_response')) {
            'sync' => $run(),
            'queue' => dispatch(new RunExportJob($export->id)),
            default => dispatch($run)->afterResponse(),
        };

        return $export->fresh();
    }

    public function run(string $exportId): void
    {
        $export = Export::with('document', 'user')->find($exportId);
        if ($export === null || $export->status !== 'queued') {
            return;
        }
        @set_time_limit((int) config('genui.jobs.timeout_seconds', 300));
        $export->update(['status' => 'running', 'started_at' => now(), 'progress' => 10, 'stage' => 'Freezing the data']);

        try {
            $doc = $export->document;
            $user = $export->user;
            $dir = $this->dir($export);
            $base = $this->baseName($doc->title, $export->version, $doc->kind);

            if (in_array($export->format, DeckTextExporter::FORMATS, true)) {
                // Notes, scripts and subtitles carry no figures, so no data snapshot is needed.
                $def = $this->docs->definition($doc, $export->version);
                $language = $export->options['language'] ?? $def['meta']['language'] ?? 'en';
                $export->update(['progress' => 50, 'stage' => 'Writing']);
                $file = $this->text->export($export->format, $def, $dir, $base, $language);
                $this->finish($export, $file, $file['metrics']);

                return;
            }

            // A kept "as shown" copy is reused as is; otherwise today's figures are frozen now.
            $snapshot = $export->snapshot_id ? Snapshot::find($export->snapshot_id) : null;
            $snapshot ??= $this->docs->snapshot($doc, $user, $export->version, 'export');
            $export->update(['snapshot_id' => $snapshot->id, 'progress' => 35, 'stage' => 'Rendering']);

            $payload = $this->docs->renderPayload($doc, $user, $export->version, [], []);
            $payload['data'] = $snapshot->data;
            $payload['data_as_of'] = $snapshot->data_as_of?->toAtomString();
            $payload['branding'] = $snapshot->branding;

            $metrics = [];
            if ($export->format === 'package_zip') {
                $file = $this->package->build($doc, $payload, $dir, $base, $export->options ?? []);
                $metrics = $file['metrics'];
            } elseif ($export->format === 'pptx') {
                $path = "{$dir}/{$base}.pptx";
                $metrics = $this->pptx->render($payload, $path);
                $file = ['path' => $path, 'filename' => "{$base}.pptx", 'mime' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation'];
            } elseif (in_array($export->format, ['pdf', 'speaker_notes_pdf'], true)) {
                $notes = $export->format === 'speaker_notes_pdf';
                $name = $notes ? "{$base}-speaker-notes.pdf" : "{$base}.pdf";
                $path = "{$dir}/{$name}";
                $metrics = $this->pdf->render($payload, $path, ['layout' => $notes ? 'notes' : 'slides'] + ($export->options ?? []));
                $file = ['path' => $path, 'filename' => $name, 'mime' => 'application/pdf'];
            } else {
                $file = $this->csv->export($snapshot->data, $dir, $base);
            }

            $this->finish($export, $file, $metrics);
        } catch (Throwable $e) {
            report($e);
            $export->update(['status' => 'failed', 'stage' => 'Failed', 'error' => mb_substr($e->getMessage(), 0, 500), 'finished_at' => now()]);
            $this->audit->log('export.failed', $export->user_id, ['format' => $export->format, 'error' => mb_substr($e->getMessage(), 0, 200)], outcome: 'error', documentId: $export->document_id);
        }
    }

    private function finish(Export $export, array $file, array $metrics): void
    {
        $export->update([
            'status' => 'done', 'progress' => 100, 'stage' => 'Ready',
            'path' => $this->relative($file['path']), 'filename' => $file['filename'], 'mime' => $file['mime'],
            'bytes' => filesize($file['path']), 'checksum' => hash_file('sha256', $file['path']),
            'metrics' => $metrics, 'finished_at' => now(),
        ]);
        $this->audit->log('export.done', $export->user_id, ['format' => $export->format, 'bytes' => $export->bytes], documentId: $export->document_id);
    }

    private function baseName(?string $title, int $version, string $kind): string
    {
        $base = Str::slug($title ?: ($kind === 'deck' ? 'presentation' : 'report'), '-') ?: $kind;

        return mb_substr($base, 0, 80).'-v'.$version;
    }

    public function absolutePath(Export $export): ?string
    {
        if (! $export->path) {
            return null;
        }
        $p = Storage::disk(config('genui.storage.disk', 'local'))->path($export->path);

        return is_file($p) ? $p : null;
    }

    private function dir(Export $export): string
    {
        $rel = trim((string) config('genui.storage.root', 'genui'), '/')."/exports/{$export->document_id}/{$export->id}";
        $disk = Storage::disk(config('genui.storage.disk', 'local'));
        $disk->makeDirectory($rel);

        return $disk->path($rel);
    }

    private function relative(string $absolute): string
    {
        $root = rtrim(Storage::disk(config('genui.storage.disk', 'local'))->path(''), '/').'/';
        if (! str_starts_with($absolute, $root)) {
            throw new RuntimeException('Export written outside storage.');
        }

        return substr($absolute, strlen($root));
    }

    /** Remove expired export files. */
    public function prune(): int
    {
        $n = 0;
        Export::where('expires_at', '<', now())->where('status', '!=', 'expired')->each(function (Export $e) use (&$n) {
            if ($p = $this->absolutePath($e)) {
                @unlink($p);
            }
            $e->update(['status' => 'expired']);
            $n++;
        });

        return $n;
    }
}
