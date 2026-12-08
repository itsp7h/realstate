<?php

namespace App\Providers;

use App\GenUI\Adapters\RealEstate\RealEstateDatasets;
use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Data\DatasetRegistry;
use Illuminate\Support\ServiceProvider;

class GenUIServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ComponentRegistry::class);

        $this->app->singleton(DatasetRegistry::class, function ($app) {
            return new DatasetRegistry(array_map(fn (string $class) => $app->make($class), RealEstateDatasets::classes()));
        });
    }
}
