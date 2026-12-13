<?php

namespace App\Http\Controllers\GenUI;

use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Components\ComponentSpec;
use App\GenUI\Documents\DefinitionException;
use App\GenUI\Documents\DocumentService;
use App\GenUI\Playground\Samples;
use App\GenUI\Playground\SyntheticData;
use App\GenUI\Publishing\PdfRenderer;
use App\GenUI\Support\Branding;
use App\GenUI\Support\Frontend;
use App\Http\Controllers\Controller;
use App\Http\Requests\GenUI\PlaygroundIndexRequest;
use App\Http\Requests\GenUI\PlaygroundPreviewRequest;
use App\Http\Requests\GenUI\PlaygroundSaveRequest;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Development playground (§30, §70): admins load a sample or paste a
 * definition, validate it with the real validator, and preview it rendered
 * with synthetic figures, never company records. Saving puts it in the
 * library, where it reads real data like anything an assistant made.
 * Off in production unless GENUI_PLAYGROUND=true.
 */
class PlaygroundController extends Controller implements HasMiddleware
{
    private const PER_PAGE = 12;

    public const ENTRY = 'resources/js/genui/playground.js';

    public function __construct(
        private ComponentRegistry $registry,
        private Samples $samples,
        private DocumentService $docs,
        private SyntheticData $synthetic,
        private Branding $branding,
    ) {}

    /** Switched off (production default): the pages do not exist. */
    public static function middleware(): array
    {
        return [new Middleware(function ($request, Closure $next) {
            abort_unless((bool) config('genui.playground'), 404);

            return $next($request);
        })];
    }

    public function index(PlaygroundIndexRequest $request): View
    {
        $filters = $request->validated();
        $usage = $this->samples->usage();

        $specs = array_values(array_filter($this->registry->all($filters['context'] ?? null, $filters['category'] ?? null),
            fn (ComponentSpec $s) => $this->matches($s, $filters['search'] ?? null)));
        usort($specs, fn (ComponentSpec $a, ComponentSpec $b) => [$a->category, $a->label] <=> [$b->category, $b->label]);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $catalog = new LengthAwarePaginator(array_slice($specs, ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($specs), self::PER_PAGE, $page, [
            'path' => route('genui.playground.index'), 'query' => array_diff_key($filters, ['page' => 1, 'component' => 1, 'sample' => 1]),
            'fragment' => 'catalog',
        ]);

        $sampleKey = $filters['sample'] ?? null;
        $component = isset($filters['component']) ? $this->registry->get($filters['component']) : null;

        return view('genui.playground.index', [
            'filters' => $filters,
            'catalog' => $catalog,
            'categories' => $this->registry->categories(),
            'total' => count($this->registry->all()),
            'samples' => $this->samples->all(),
            'usage' => $usage,
            'component' => $component,
            'componentDetail' => $component?->detail(false),
            'sampleKey' => $sampleKey,
            'initial' => $sampleKey ? $this->samples->get($sampleKey) : null,
            'maxBytes' => PlaygroundPreviewRequest::MAX_BYTES,
            'assetsBuilt' => app(Frontend::class)->assetBuilt(self::ENTRY),
        ]);
    }

    /** Validate with the real validator; when valid, return a render payload with synthetic data. */
    public function preview(PlaygroundPreviewRequest $request): JsonResponse
    {
        $def = $request->definition();
        if (! is_array($def) || array_is_list($def)) {
            return response()->json(['message' => 'A definition is a JSON object, starting with {.', 'valid' => false,
                'errors' => [['path' => '', 'code' => 'type', 'message' => 'expected an object']], 'warnings' => []], 422);
        }
        $kind = DocumentService::kindOf($def);
        $result = $this->docs->validate($kind, $def, $request->user());
        $body = ['kind' => $kind] + $result->toArray();
        if (! $result->valid()) {
            $n = count($body['errors']);

            return response()->json(['message' => $n === 1 ? 'The definition has 1 problem.' : "The definition has {$n} problems."] + $body, 422);
        }

        $definition = $result->definition;

        return response()->json($body + [
            'message' => 'Valid. Previewed with synthetic figures.',
            'payload' => [
                'document' => ['id' => null, 'kind' => $kind, 'title' => $definition['meta']['title'] ?? 'Untitled', 'mode' => 'live'],
                'version' => 0,
                'definition' => $definition,
                // Every row is already here, so tables page locally and footers use exact totals.
                'data' => (object) PdfRenderer::withColumnTotals($this->synthetic->resolve($definition['data'] ?? [], $request->user())),
                'live' => false,
                'synthetic' => true,
                'resolved_at' => now()->toAtomString(),
                'branding' => $this->branding->forRender(),
            ],
        ]);
    }

    /** Save to the library: validated again, stored as a normal document (origin "playground"). */
    public function store(PlaygroundSaveRequest $request): RedirectResponse
    {
        $def = $request->definition();
        if (! is_array($def) || array_is_list($def)) {
            return back()->withInput()->withErrors(['definition' => 'A definition is a JSON object, starting with {.']);
        }
        try {
            [$doc] = $this->docs->create($request->user(), $def, 'playground', null, 'Saved from the playground');
        } catch (DefinitionException $e) {
            $first = $e->errors->all()[0] ?? null;

            return back()->withInput()->withErrors(['definition' => 'Not saved: '.($first ? trim("{$first['path']}: {$first['message']}", ': ') : 'the definition is invalid.')]);
        }

        return redirect()->route('genui.library.show', $doc)
            ->with('success', "Saved \"{$doc->title}\" to the library. It now shows real figures from the company records.");
    }

    private function matches(ComponentSpec $s, ?string $q): bool
    {
        if ($q === null || trim($q) === '') {
            return true;
        }
        $hay = mb_strtolower("{$s->type} {$s->label} {$s->description} {$s->useWhen}");

        return collect(preg_split('/\s+/', mb_strtolower(trim($q))))->every(fn ($w) => str_contains($hay, $w));
    }
}
