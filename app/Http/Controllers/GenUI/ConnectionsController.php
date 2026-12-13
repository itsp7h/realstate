<?php

namespace App\Http\Controllers\GenUI;

use App\GenUI\Support\Audit;
use App\Http\Controllers\Controller;
use App\Http\Requests\GenUI\StoreAccessTokenRequest;
use App\Models\GenUI\AccessToken;
use App\Models\GenUI\Display;
use App\Models\GenUI\Document;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Personal connections for AI assistants (MCP tokens) and the browser tabs
 * that can show what an assistant presents. A token acts as its owner, with
 * exactly the owner's permissions; its secret is shown once.
 */
class ConnectionsController extends Controller
{
    public function __construct(private Audit $audit) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('genui.connections.index', [
            'tokens' => AccessToken::where('user_id', $user->id)->latest()->get(),
            // Admins can cut off anyone's assistant (e.g. a leaked key, someone leaving).
            'others' => $user->isAdmin()
                ? AccessToken::with('user:id,name,email')->where('user_id', '!=', $user->id)->whereNull('revoked_at')
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->latest()->get()
                : collect(),
            'endpoint' => url('/mcp/genui'),
            'newToken' => $request->session()->get('genui_new_token'),
            'lifetimes' => StoreAccessTokenRequest::LIFETIMES,
        ]);
    }

    public function store(StoreAccessTokenRequest $request): RedirectResponse
    {
        $data = $request->validated();
        [$token, $plain] = AccessToken::issue($request->user(), $data['name'], (int) $data['expires_in_days']);
        $this->audit->log('token.issue', $request->user()->id, ['token' => $token->prefix, 'name' => $token->name], 'web');

        // Flashed for exactly one page view; only the hash is stored.
        return redirect()->route('genui.connections.index')
            ->with('genui_new_token', ['id' => $token->id, 'name' => $token->name, 'plain' => $plain]);
    }

    /** The owner, or an admin, cuts off a key. Anyone else gets 404 (no existence leak). */
    public function revoke(Request $request, AccessToken $token): RedirectResponse
    {
        $user = $request->user();
        $own = $token->user_id === $user->id;
        abort_unless($own || $user->isAdmin(), 404);
        if ($token->revoked_at === null) {
            $token->update(['revoked_at' => now()]);
            $this->audit->log('token.revoke', $user->id, ['token' => $token->prefix, 'owner_id' => $token->user_id, 'by_admin' => ! $own], 'web');
        }

        return redirect()->route('genui.connections.index')->with('success', $own
            ? "Disconnected \"{$token->name}\". It can no longer act for you."
            : "Disconnected \"{$token->name}\" for {$token->user?->name}. It stopped working immediately.");
    }

    public function displays(Request $request): View
    {
        $displays = Display::where('user_id', $request->user()->id)->where('last_seen_at', '>', now()->subDays(7))
            ->orderByDesc('is_default')->latest('last_seen_at')->get();
        // Titles come from the user's own documents, never from what the browser reported.
        $ids = $displays->flatMap(fn ($d) => array_column($d->context['presentations'] ?? [], 'document_id'))->filter()->unique();
        $titles = Document::ownedBy($request->user())->whereIn('id', $ids)->pluck('title', 'id');

        return view('genui.connections.displays', ['displays' => $displays, 'titles' => $titles]);
    }
}
