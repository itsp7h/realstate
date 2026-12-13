<?php

namespace App\Http\Middleware;

use App\GenUI\Settings;
use App\GenUI\Support\Audit;
use App\Models\GenUI\AccessToken;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates an MCP client as one application user. Every tool then runs
 * with exactly that user's permissions: an AI can never see or display more
 * than the person who connected it.
 *
 * Two kinds of bearer token are accepted, and both end in the same checks:
 *  - a personal GenUI token (`genui_…`), created on AI reports → Connections
 *    and pasted into clients that can send a header (Claude Code, mcp-remote);
 *  - an OAuth access token issued by Passport after the user approved the
 *    client on the consent screen (claude.ai, Claude Desktop/mobile connectors,
 *    which cannot send a custom header). It must carry the `mcp:use` scope.
 */
class AuthenticateGenUIToken
{
    /** Failed attempts allowed per address in the window before it is refused outright. */
    public const MAX_FAILURES = 20;

    public const FAILURE_WINDOW = 600;

    public function __construct(private Settings $settings, private Audit $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        // An address that keeps guessing is refused before any lookup or audit write,
        // so a flood of bad keys cannot grow the database.
        $failKey = 'genui-mcp-fail:'.$request->ip();
        if (RateLimiter::tooManyAttempts($failKey, self::MAX_FAILURES)) {
            return response()->json(['error' => 'Too many failed attempts. Try again later.'], 429, ['Retry-After' => (string) RateLimiter::availableIn($failKey)]);
        }

        $this->settings->applyLimits();
        $plain = (string) $request->bearerToken();
        $token = null;
        $user = null;
        $clientName = null;

        if (str_starts_with($plain, (string) config('genui.mcp.token_prefix', 'genui_'))) {
            $token = AccessToken::findActive($plain);
            $user = $token?->user;
            $clientName = $token?->name;
        } elseif ($plain !== '') {
            [$user, $clientName] = $this->oauthUser();
        }

        if ($user === null) {
            RateLimiter::hit($failKey, self::FAILURE_WINDOW);
            // One audit row per address per window, not one per request.
            if (Cache::add('genui-mcp-fail-logged:'.$request->ip(), true, self::FAILURE_WINDOW)) {
                $this->audit->log('mcp.auth_failed', null, ['reason' => 'invalid_token', 'ip' => $request->ip()], 'mcp', 'denied');
            }

            return response()->json(['error' => 'Invalid or expired GenUI token.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }
        if (! $this->settings->get('mcp_enabled', true) || ! $this->settings->userMayUse($user)) {
            $this->audit->log('mcp.auth_failed', $user->id, ['reason' => 'disabled'], 'mcp', 'denied');

            return response()->json(['error' => 'GenUI MCP access is disabled for this account.'], 403);
        }

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('genui_client_name', $clientName);

        if ($token !== null) {
            $request->attributes->set('genui_token', $token);
            if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
                $token->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->saveQuietly();
            }
        }

        return $next($request);
    }

    /**
     * The user behind an OAuth access token, and the connected client's name.
     *
     * Passport's guard verifies the signature, expiry and revocation. A token
     * without the `mcp:use` scope is refused here, so a token issued for any
     * other purpose later can never reach these tools.
     *
     * @return array{0: ?User, 1: ?string}
     */
    private function oauthUser(): array
    {
        try {
            $user = Auth::guard('api')->user();
        } catch (\Throwable $e) {
            // Passport throws (rather than refusing) when it cannot read its
            // signing keys. Refuse the token like any other bad one, but report
            // it: every OAuth-connected app is locked out until the keys exist.
            report($e);

            return [null, null];
        }
        if (! $user instanceof User || ! $user->tokenCan('mcp:use')) {
            return [null, null];
        }

        return [$user, $user->token()?->client?->name];
    }
}
