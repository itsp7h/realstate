<?php

namespace App\Http\Controllers\GenUI;

use App\GenUI\Display\DisplayService;
use App\GenUI\Documents\DocumentService;
use App\GenUI\Publishing\ExportService;
use App\GenUI\Support\Audit;
use App\Http\Controllers\Controller;
use App\Http\Requests\GenUI\LibraryIndexRequest;
use App\Http\Requests\GenUI\ReportPageRequest;
use App\Models\GenUI\Document;
use App\Models\GenUI\Snapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "AI reports" library: the reports and presentations an assistant made for
 * this user. Owner-only; anyone else gets 404 (no existence leak).
 */
class LibraryController extends Controller
{
    public function __construct(private DocumentService $docs, private Audit $audit) {}

    public function index(LibraryIndexRequest $request): View
    {
        $filters = $request->validated();
        $documents = Document::ownedBy($request->user())->library($filters)->paginate(20)->withQueryString();

        return view('genui.library.index', [
            'documents' => $documents,
            'filters' => $filters,
            'counts' => Document::ownedBy($request->user())->where('status', '!=', 'archived')
                ->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind'),
            'deletedCount' => Document::ownedBy($request->user())->where('status', 'archived')->count(),
        ]);
    }

    public function show(Request $request, Document $document): View
    {
        $this->authorizeOwner($request, $document);

        return view('genui.library.show', [
            'document' => $document,
            'versions' => $document->versions()->latest('version')->paginate(15, ['*'], 'versions')->withQueryString(),
            // The figures each version was first shown with, to reopen it exactly as it was.
            'shown' => Snapshot::where('document_id', $document->id)->where('reason', 'shown')
                ->get(['id', 'version', 'data_as_of'])->keyBy('version'),
            'exports' => $document->exports()->where('user_id', $request->user()->id)->latest()->limit(10)->get(),
            'showingOn' => array_map(fn ($d) => $d->name, app(DisplayService::class)->showing($request->user(), $document)),
            'exportFormats' => ExportService::FORMATS,
        ]);
    }

    /**
     * A report on its own browser tab. The page is a shell: the GenUI runtime
     * renders the report into it and registers the tab as a display, so the
     * assistant's follow-ups for this report land here.
     */
    public function view(ReportPageRequest $request, Document $document): View
    {
        $this->authorizeOwner($request, $document);
        $q = $request->validated();
        if (! empty($q['snapshot'])) {
            abort_unless(Snapshot::where('document_id', $document->id)->whereKey($q['snapshot'])->exists(), 404);
        }

        return view('genui.report.page', [
            'document' => $document,
            'version' => isset($q['version']) ? (int) $q['version'] : null,
            'snapshot' => $q['snapshot'] ?? null,
            'view' => $q['view'] ?? null,
            'enabled' => app(\App\GenUI\Support\Frontend::class)->enabledFor($request->user()),
        ]);
    }

    public function duplicate(Request $request, Document $document): RedirectResponse
    {
        $this->authorizeOwner($request, $document);
        $copy = $this->docs->duplicate($document, $request->user());

        return redirect()->route('genui.library.show', $copy)->with('success', "Saved a copy of \"{$document->title}\".");
    }

    public function favorite(Request $request, Document $document): RedirectResponse
    {
        $this->authorizeOwner($request, $document);
        $document->update(['is_favorite' => ! $document->is_favorite]);

        return back()->with('success', $document->is_favorite ? 'Added to favourites.' : 'Removed from favourites.');
    }

    /** Deleting keeps the report: it moves to Deleted, with every version, and can be restored. */
    public function destroy(Request $request, Document $document): RedirectResponse
    {
        $this->authorizeOwner($request, $document);
        $title = $document->title;
        $this->docs->archive($document);
        $this->audit->log('library.delete', $request->user()->id, ['title' => $title, 'kept' => true], 'web', documentId: $document->id);

        return redirect()->route('genui.library.index')->with('success', "Moved \"{$title}\" to Deleted. You can restore it from there.");
    }

    public function restore(Request $request, Document $document): RedirectResponse
    {
        $this->authorizeOwner($request, $document);
        $this->docs->unarchive($document);
        $this->audit->log('library.restore', $request->user()->id, ['title' => $document->title], 'web', documentId: $document->id);

        return redirect()->route('genui.library.show', $document)->with('success', "Restored \"{$document->title}\" to the library.");
    }

    private function authorizeOwner(Request $request, Document $document): void
    {
        abort_unless($this->docs->canView($request->user(), $document), 404);
    }
}
