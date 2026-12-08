<?php

namespace App\Http\Controllers\GenUI;

use App\GenUI\Display\DisplayService;
use App\GenUI\Documents\DocumentService;
use App\GenUI\Publishing\ExportService;
use App\GenUI\Support\Audit;
use App\Http\Controllers\Controller;
use App\Http\Requests\GenUI\LibraryIndexRequest;
use App\Models\GenUI\Document;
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
        ]);
    }

    public function show(Request $request, Document $document): View
    {
        $this->authorizeOwner($request, $document);

        return view('genui.library.show', [
            'document' => $document,
            'versions' => $document->versions()->latest('version')->limit(15)->get(),
            'exports' => $document->exports()->where('user_id', $request->user()->id)->latest()->limit(10)->get(),
            'showingOn' => array_map(fn ($d) => $d->name, app(DisplayService::class)->showing($request->user(), $document)),
            'exportFormats' => ExportService::FORMATS,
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

    public function destroy(Request $request, Document $document): RedirectResponse
    {
        $this->authorizeOwner($request, $document);
        $title = $document->title;
        $this->audit->log('library.delete', $request->user()->id, ['title' => $title], 'web', documentId: $document->id);
        $document->delete();

        return redirect()->route('genui.library.index')->with('success', "Deleted \"{$title}\".");
    }

    private function authorizeOwner(Request $request, Document $document): void
    {
        abort_unless($this->docs->canView($request->user(), $document), 404);
    }
}
