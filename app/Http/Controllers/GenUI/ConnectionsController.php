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
        return view('genui.connections.index', [
            'tokens' => AccessToken::where('user_id', $request->user()->id)->latest()->get(),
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

    public function destroy(Request $request, AccessToken $token): RedirectResponse
    {
        abort_unless($token->user_id === $request->user()->id, 404);
        if ($token->revoked_at === null) {
            $token->update(['revoked_at' => now()]);
            $this->audit->log('token.revoke', $request->user()->id, ['token' => $token->prefix], 'web');
        }

        return redirect()->route('genui.connections.index')->with('success', "Disconnected \"{$token->name}\". It can no longer act for you.");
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
