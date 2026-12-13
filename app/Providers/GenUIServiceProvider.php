<?php

namespace App\Providers;

use App\GenUI\Adapters\RealEstate\BuildingImageAssets;
use App\GenUI\Adapters\RealEstate\RealEstateDatasets;
use App\GenUI\Assets\AssetRegistry;
use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Data\DatasetRegistry;
use App\GenUI\Settings;
use App\GenUI\Support\LiveEpochs;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class GenUIServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ComponentRegistry::class);

        $this->app->singleton(DatasetRegistry::class, function ($app) {
            return new DatasetRegistry(array_map(fn (string $class) => $app->make($class), RealEstateDatasets::classes()));
        });

        $this->app->singleton(AssetRegistry::class, fn ($app) => new AssetRegistry([$app->make(BuildingImageAssets::class)]));
        $this->app->singleton(Settings::class);
        $this->app->singleton(LiveEpochs::class);
    }

    public function boot(): void
    {
        $this->configureMcpOAuth();

        RateLimiter::for('genui-web', fn (Request $r) => Limit::perMinute(240)->by($r->user()?->id ?: $r->ip()));
        // One tab polls ~40×/min; allow several tabs per user.
        RateLimiter::for('genui-poll', fn (Request $r) => Limit::perMinute(400)->by($r->user()?->id ?: $r->ip()));
        // Before authentication: generous enough for several assistants behind one address.
        RateLimiter::for('genui-mcp-ip', fn (Request $r) => Limit::perMinute(600)->by('mcp-ip:'.$r->ip()));
        RateLimiter::for('genui-mcp', fn (Request $r) => Limit::perMinute((int) config('genui.limits.mcp_requests_per_minute', 120))
            ->by('mcp:'.($r->user()?->id ?: $r->ip())));

        // Live reports: every business write bumps its table's change counter.
        Event::listen(['eloquent.saved: *', 'eloquent.deleted: *', 'eloquent.restored: *'], function (string $event, array $payload) {
            $model = $payload[0] ?? null;
            if ($model instanceof Model && ! str_starts_with($model->getTable(), 'genui_')) {
                $this->app->make(LiveEpochs::class)->bump($model->getTable());
            }
        });
    }

    /**
     * OAuth for the GenUI MCP server, so claude.ai and the Claude apps can
     * connect with a sign-in and a consent screen instead of a pasted token.
     *
     * The scope is registered here and not only by Mcp::oauthRoutes() in
     * routes/ai.php: with routes cached (every deploy runs route:cache) that
     * file never executes, and Passport would refuse `mcp:use` as unknown.
     * It is also the default, because a client that asks for no scope at all
     * would otherwise get a token the MCP endpoint refuses.
     */
    private function configureMcpOAuth(): void
    {
        Passport::tokensCan(['mcp:use' => 'Use AI reports on your behalf']);
        Passport::defaultScopes(['mcp:use']);

        // Short-lived access, refreshed silently by the client; a connection
        // left unused for as long as a personal token lives has to be approved again.
        Passport::tokensExpireIn(now()->addHours(8));
        Passport::refreshTokensExpireIn(now()->addDays((int) config('genui.mcp.token_ttl_days', 90)));

        // The device-code flow is not offered (registered clients never get it), so its pages are simply not here.
        Passport::deviceUserCodeView(fn () => abort(404));
        Passport::deviceAuthorizationView(fn () => abort(404));

        Passport::authorizationView(fn (array $parameters) => response()->view('genui.oauth.authorize', $parameters + [
            'allowed' => $this->app->make(Settings::class)->userMayUse($parameters['user'] ?? null),
            'returnHost' => parse_url((string) ($parameters['request']?->query('redirect_uri') ?? ''), PHP_URL_HOST) ?: null,
        ]));
    }
}
