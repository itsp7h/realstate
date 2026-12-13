<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks any DELETE-method request from a Staff account, applied globally
 * rather than per-controller — new destroy routes are covered automatically
 * without needing to remember to add a check to each one.
 */
class RestrictDestructiveActions
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('delete') && ! $request->user()?->canDelete() && ! $this->isExempt($request)) {
            abort(403, 'Your role does not allow deleting records.');
        }

        return $next($request);
    }

    /**
     * DELETE requests that remove nothing. Passport's "Cancel" on the AI
     * consent screen is a DELETE to /oauth/authorize: it only refuses an
     * access request, and every role that may use AI reports must be able to
     * say no to one.
     */
    private function isExempt(Request $request): bool
    {
        return $request->routeIs('passport.authorizations.deny');
    }
}
