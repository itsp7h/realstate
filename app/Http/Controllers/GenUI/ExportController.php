<?php

namespace App\Http\Controllers\GenUI;

use App\GenUI\Documents\DocumentService;
use App\GenUI\Publishing\ExportException;
use App\GenUI\Publishing\ExportService;
use App\GenUI\Support\Audit;
use App\Http\Controllers\Controller;
use App\Http\Requests\GenUI\StartExportRequest;
use App\Models\GenUI\Document;
use App\Models\GenUI\Snapshot;
use App\Models\GenUI\Export;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Exports are owner-only; anyone else gets 404 (no existence leak). */
class ExportController extends Controller
{
    public function __construct(private ExportService $exports, private DocumentService $docs, private Audit $audit) {}

    public function store(StartExportRequest $request, Document $document): JsonResponse
    {
        abort_unless($this->docs->canView($request->user(), $document), 404);
        $data = $request->validated();
        if (isset($data['version']) && $data['version'] > $document->current_version) {
            return response()->json(['message' => 'That version does not exist.', 'errors' => ['version' => ['That version does not exist.']]], 422);
        }
        // Downloading a version opened "as shown" exports those same figures, not today's.
        $snapshot = null;
        if (! empty($data['snapshot'])) {
            $snapshot = Snapshot::where('document_id', $document->id)->findOrFail($data['snapshot']);
            abort_unless($this->docs->snapshotAccessible($snapshot, $request->user()), 404);
            $data['version'] = $snapshot->version;
        }
        try {
            $export = $this->exports->start($document, $request->user(), $data['format'],
                array_intersect_key($data, array_flip(['orientation', 'color_mode', 'cover', 'language', 'include_data'])), $data['version'] ?? null, $snapshot);
        } catch (ExportException $e) {
            // Busy is temporary (try again); everything else is about the request itself.
            $status = in_array($e->codeName, ['too_many_jobs', 'server_busy'], true) ? 429 : 422;

            return response()->json(['message' => $e->getMessage(), 'code' => $e->codeName, 'errors' => ['format' => [$e->getMessage()]]], $status, $status === 429 ? ['Retry-After' => '60'] : []);
        }

        return response()->json(['export' => $export->summary()], 202);
    }

    public function index(Request $request, Document $document): JsonResponse
    {
        abort_unless($this->docs->canView($request->user(), $document), 404);

        return response()->json(['exports' => $document->exports()->where('user_id', $request->user()->id)->latest()->limit(20)->get()->map->summary()]);
    }

    public function show(Request $request, Export $export): JsonResponse
    {
        abort_unless($export->user_id === $request->user()->id, 404);

        return response()->json(['export' => $export->summary()])->header('Cache-Control', 'no-store');
    }

    public function download(Request $request, Export $export): BinaryFileResponse
    {
        abort_unless($export->user_id === $request->user()->id && ($export->isDone() || $export->status === 'expired'), 404);
        // Past its retention date the file is gone even if the daily clean-up has not run yet.
        abort_if($export->status === 'expired' || $export->expires_at?->isPast(), 410, 'This download has expired. Export it again.');
        $path = $this->exports->absolutePath($export);
        abort_if($path === null, 410, 'This export has expired.');
        $this->audit->log('export.download', $request->user()->id, ['format' => $export->format], documentId: $export->document_id);

        $inline = $request->boolean('inline') && $export->mime === 'application/pdf';
        $response = response()->file($path, ['Content-Type' => $export->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
        $response->setContentDisposition($inline ? 'inline' : 'attachment', $export->filename);

        return $response;
    }
}
