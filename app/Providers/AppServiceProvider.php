<?php

namespace App\Providers;

use App\Contracts\EmbeddingProvider;
use App\Contracts\PlaceSemanticSearch;
use App\Models\Place;
use App\Models\PlaceDemographic;
use App\Models\PlaceTag;
use App\Observers\PlaceDemographicObserver;
use App\Observers\PlaceObserver;
use App\Observers\PlaceTagObserver;
use App\Services\Embeddings\FastApiEmbeddingProvider;
use App\Services\Embeddings\PlaceSemanticSearchService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(EmbeddingProvider::class, FastApiEmbeddingProvider::class);
        $this->app->bind(PlaceSemanticSearch::class, PlaceSemanticSearchService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Place::observe(PlaceObserver::class);
        PlaceTag::observe(PlaceTagObserver::class);
        PlaceDemographic::observe(PlaceDemographicObserver::class);
    }
}
