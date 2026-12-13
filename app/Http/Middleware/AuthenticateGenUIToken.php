<?php

namespace App\Http\Middleware;

use App\GenUI\Settings;
use App\GenUI\Support\Audit;
use App\Models\GenUI\AccessToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates an MCP client as one application user via a personal GenUI
 * token. Every tool then runs with exactly that user's permissions: an AI can
 * never see or display more than the person who connected it.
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
        $token = AccessToken::findActive((string) $request->bearerToken());

        if ($token === null || $token->user === null) {
            RateLimiter::hit($failKey, self::FAILURE_WINDOW);
            // One audit row per address per window, not one per request.
            if (Cache::add('genui-mcp-fail-logged:'.$request->ip(), true, self::FAILURE_WINDOW)) {
                $this->audit->log('mcp.auth_failed', null, ['reason' => 'invalid_token', 'ip' => $request->ip()], 'mcp', 'denied');
            }

            return response()->json(['error' => 'Invalid or expired GenUI token.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }
        if (! $this->settings->get('mcp_enabled', true) || ! $this->settings->userMayUse($token->user)) {
            $this->audit->log('mcp.auth_failed', $token->user_id, ['reason' => 'disabled'], 'mcp', 'denied');

            return response()->json(['error' => 'GenUI MCP access is disabled for this account.'], 403);
        }

        Auth::setUser($token->user);
        $request->setUserResolver(fn () => $token->user);
        $request->attributes->set('genui_token', $token);

        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now(), 'last_used_ip' => $request->ip()])->saveQuietly();
        }

        return $next($request);
    }
}
