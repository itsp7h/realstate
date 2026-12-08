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
}
