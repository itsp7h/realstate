<?php

namespace App\GenUI\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;

/**
 * AI clients a person connected by signing in (OAuth), as opposed to the
 * personal genui_ keys in AccessToken.
 *
 * A connection is one client for one user. It is live while any of its access
 * tokens is unexpired, or while a refresh token can still mint a new one:
 * access tokens last hours, so judging by them alone would show a connection
 * that is in daily use as gone most of the time.
 */
class OAuthConnections
{
    /**
     * Live connections, one row per user and client, most recently renewed first.
     *
     * @param  User|null  $user  only this person's; null for everyone's except $except
     * @return Collection<int, object{client_id: string, name: string, return_host: ?string, user: ?User, connected_at: \Carbon\CarbonInterface, renewed_at: \Carbon\CarbonInterface}>
     */
    public function live(?User $user, ?User $except = null): Collection
    {
        $tokens = Token::query()
            ->with(['client', 'refreshToken'])
            ->where('revoked', false)
            ->when($user, fn ($q) => $q->where('user_id', $user->id))
            ->when($except, fn ($q) => $q->where('user_id', '!=', $except->id))
            ->get()
            ->filter(fn (Token $t) => $t->client !== null && ! $t->client->revoked && $this->isLive($t));

        // Loaded here, not eager-loaded: Passport's Token::user() is deprecated
        // and resolves its model through the client, which breaks under with().
        $people = User::whereIn('id', $tokens->pluck('user_id')->unique())->get(['id', 'name', 'email'])->keyBy('id');

        return $tokens
            ->groupBy(fn (Token $t) => $t->user_id.'|'.$t->client_id)
            ->map(function (Collection $group) use ($people) {
                /** @var Token $first */
                $first = $group->first();
                $uri = (string) ($first->client->redirect_uris[0] ?? '');

                return (object) [
                    'client_id' => (string) $first->client_id,
                    'name' => $first->client->name,
                    'return_host' => parse_url($uri, PHP_URL_HOST) ?: null,
                    'user' => $people->get($first->user_id),
                    'connected_at' => $group->min('created_at'),
                    'renewed_at' => $group->max('created_at'),
                ];
            })
            ->sortByDesc('renewed_at')
            ->values();
    }

    /**
     * Cut a client off for one user: every access token and every refresh
     * token it holds for them. Returns whether anything was still live.
     */
    public function revoke(User $user, string $clientId): bool
    {
        return DB::transaction(function () use ($user, $clientId) {
            $ids = Token::where('user_id', $user->id)->where('client_id', $clientId)->where('revoked', false)->pluck('id');
            if ($ids->isEmpty()) {
                return false;
            }
            Token::whereIn('id', $ids)->update(['revoked' => true]);
            RefreshToken::whereIn('access_token_id', $ids)->update(['revoked' => true]);

            return true;
        });
    }

    private function isLive(Token $token): bool
    {
        if ($token->expires_at === null || $token->expires_at->isFuture()) {
            return true;
        }
        $refresh = $token->refreshToken;

        return $refresh !== null && ! $refresh->revoked && ($refresh->expires_at === null || $refresh->expires_at->isFuture());
    }
}
