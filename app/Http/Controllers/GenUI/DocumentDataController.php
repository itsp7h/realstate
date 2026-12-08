<?php

namespace App\Http\Controllers\GenUI;

use App\GenUI\Capabilities;
use App\GenUI\Data\BindingResolver;
use App\GenUI\Data\Column;
use App\GenUI\Data\DataFrame;
use App\GenUI\Data\Decimal;
use App\GenUI\Documents\DocumentService;
use App\GenUI\Publishing\ExportService;
use App\Http\Controllers\Controller;
use App\Http\Requests\GenUI\BindingRowsRequest;
use App\Http\Requests\GenUI\RenderDocumentRequest;
use App\Http\Requests\GenUI\ResolveBindingsRequest;
use App\Models\GenUI\Document;
use App\Models\GenUI\Snapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Data for the renderer. Every request re-resolves through the binding
 * resolver for the signed-in user — interactive filters, drill-downs and
 * table sorting/search/paging all happen here, server-side.
 */
class DocumentDataController extends Controller
{
    public function __construct(private DocumentService $docs, private BindingResolver $resolver) {}

    public function render(RenderDocumentRequest $request, Document $document): JsonResponse
    {
        $this->authorizeView($request, $document);
        $q = $request->validated();
        $version = isset($q['version']) ? (int) $q['version'] : null;
        abort_if($version !== null && $version > $document->current_version, 404);

        if (! empty($q['snapshot'])) {
            // Reopen exactly as it was: the definition of that version with the figures saved then.
            $snap = Snapshot::where('document_id', $document->id)->findOrFail($q['snapshot']);
            abort_unless($this->docs->snapshotAccessible($snap, $request->user()), 403);
            $payload = $this->docs->renderPayload($document, $request->user(), $snap->version, [], []);
            $payload['data'] = (object) $snap->data;
            $payload['live'] = false;
            $payload['snapshot'] = $snap->id;
            $payload['resolved_at'] = $snap->data_as_of->toAtomString();
            $payload['data_as_of'] = $snap->data_as_of->toAtomString();
            $payload['as_shown'] = true;
        } else {
            $payload = $this->docs->renderPayload($document, $request->user(), $version);
            $this->docs->rememberShown($document, $request->user(), $payload);
        }
        // Only formats this server can really produce, for this kind of document (§62).
        $payload['export_formats'] = array_values(array_keys(array_filter(app(Capabilities::class)->formats(),
            fn ($f, $k) => $f['available'] && in_array($document->kind, $f['kind'], true) && in_array($k, ExportService::FORMATS, true),
            ARRAY_FILTER_USE_BOTH)));

        return response()->json($payload)->header('Cache-Control', 'no-store');
    }

    public function resolve(ResolveBindingsRequest $request, Document $document): JsonResponse
    {
        $this->authorizeView($request, $document);
        $data = $request->validated();
        $payload = $this->docs->renderPayload($document, $request->user(), $data['version'] ?? null, $data['overrides'] ?? [], $data['bindings'] ?? null);

        return response()->json(['data' => $payload['data'], 'resolved_at' => $payload['resolved_at'], 'epochs' => $payload['epochs']]);
    }

    /** Server-side table operations for one binding. */
    public function rows(BindingRowsRequest $request, Document $document, string $binding): JsonResponse
    {
        $this->authorizeView($request, $document);
        $q = $request->validated();

        if (! empty($q['snapshot'])) {
            $snap = Snapshot::where('document_id', $document->id)->findOrFail($q['snapshot']);
            abort_unless($this->docs->snapshotAccessible($snap, $request->user()), 403);
            abort_unless(isset($snap->data[$binding]), 404);
            $frame = DataFrame::fromArray($snap->data[$binding]);
        } else {
            $def = $this->docs->definition($document, $q['version'] ?? null);
            abort_unless(isset($def['data'][$binding]), 404);
            $frame = $this->resolver->resolveOne($binding, $def['data'][$binding], $request->user(), $q['params'] ?? [],
                (int) config('genui.limits.max_dataset_rows', 5000));
        }
        if (isset($frame->meta['error'])) {
            return response()->json(['error' => $frame->meta['error'], 'code' => $frame->meta['error_code'] ?? null], 422);
        }

        return response()->json(self::tableSlice($frame, $q));
    }

    public static function tableSlice(DataFrame $frame, array $q): array
    {
        $rows = $frame->rows;
        $search = trim((string) ($q['search'] ?? ''));
        if ($search !== '') {
            $strings = array_map(fn (Column $c) => $c->key, array_filter($frame->columns, fn (Column $c) => in_array($c->type, ['string', 'date'], true)));
            $rows = array_values(array_filter($rows, function ($r) use ($strings, $search) {
                foreach ($strings as $k) {
                    if (isset($r[$k]) && mb_stripos((string) $r[$k], $search) !== false) {
                        return true;
                    }
                }

                return false;
            }));
        }

        $sort = $q['sort'] ?? null;
        $col = $sort ? $frame->column($sort) : null;
        if ($col !== null) {
            $dir = ($q['dir'] ?? 'asc') === 'desc' ? -1 : 1;
            usort($rows, function ($a, $b) use ($col, $dir) {
                $x = $a[$col->key] ?? null;
                $y = $b[$col->key] ?? null;
                if ($x === null || $y === null) {
                    return $x === $y ? 0 : ($x === null ? 1 : -1);
                }

                return $dir * ($col->isNumeric() ? Decimal::cmp($x, $y) : strnatcasecmp((string) $x, (string) $y));
            });
        }

        $totals = [];
        foreach ($q['totals'] ?? [] as $k) {
            $c = $frame->column($k);
            if ($c !== null && $c->isNumeric()) {
                $totals[$k] = $c->type === 'integer'
                    ? (int) Decimal::sum(array_column($rows, $k))
                    : Decimal::of(Decimal::sum(array_column($rows, $k)), $c->scale());
            }
        }

        $per = (int) ($q['per_page'] ?? 25);
        $total = count($rows);
        $pages = max(1, (int) ceil($total / $per));
        $page = min($pages, max(1, (int) ($q['page'] ?? 1)));

        return [
            'columns' => array_map(fn (Column $c) => $c->toArray(), $frame->columns),
            'rows' => array_slice($rows, ($page - 1) * $per, $per),
            'totals' => (object) $totals,
            'page' => $page,
            'per_page' => $per,
            'pages' => $pages,
            'total' => $total,
            'meta' => $frame->meta,
        ];
    }

    private function authorizeView(Request $request, Document $document): void
    {
        // 404 rather than 403: do not confirm that someone else's document exists.
        abort_unless($this->docs->canView($request->user(), $document), 404);
    }
}
