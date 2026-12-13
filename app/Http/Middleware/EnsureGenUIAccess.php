<?php

namespace App\Http\Middleware;

use App\GenUI\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** GenUI routes: feature enabled + role allowed (admin settings, §26). */
class EnsureGenUIAccess
{
    public function __construct(private Settings $settings) {}

    public function handle(Request $request, Closure $next, ?string $feature = null): Response
    {
        $this->settings->applyLimits();
        if (! $this->settings->userMayUse($request->user())) {
            abort(403, 'GenUI is not enabled for your account.');
        }
        if ($feature !== null && ! $this->settings->get($feature, true)) {
            abort(403, 'This GenUI feature is disabled by your administrator.');
        }

        return $next($request);
    }
}
