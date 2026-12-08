<?php

namespace App\Http\Middleware;

use App\GenUI\Settings;
use App\GenUI\Support\Audit;
use App\Models\GenUI\AccessToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates an MCP client as one application user via a personal GenUI
 * token. Every tool then runs with exactly that user's permissions: an AI can
 * never see or display more than the person who connected it.
 */
class AuthenticateGenUIToken
{
    public function __construct(private Settings $settings, private Audit $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->settings->applyLimits();
        $token = AccessToken::findActive((string) $request->bearerToken());

        if ($token === null || $token->user === null) {
            $this->audit->log('mcp.auth_failed', null, ['reason' => 'invalid_token'], 'mcp', 'denied');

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
