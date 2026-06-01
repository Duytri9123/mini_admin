<?php

namespace App\Providers;

use App\Models\Checkin;
use App\Models\Location;
use App\Models\Post;
use App\Models\Story;
use App\Observers\CheckinObserver;
use App\Observers\LocationObserver;
use App\Observers\PostObserver;
use App\Observers\StoryObserver;
use App\Services\GeohashService;
use App\Services\GeospatialQueryService;
use App\Services\HeatmapAggregator;
use App\Services\RankingService;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // GeohashService is stateless — share a single instance.
        $this->app->singleton(GeohashService::class);

        // GeospatialQueryService is stateless — share a single instance.
        $this->app->singleton(GeospatialQueryService::class);

        // HeatmapAggregator with the configured decay constant (design 4.2).
        $this->app->singleton(HeatmapAggregator::class, function ($app) {
            $halfLife = (float) config('rls.heatmap.half_life_seconds', 1800);

            return new HeatmapAggregator(M_LN2 / $halfLife);
        });

        // RankingService composes the geospatial + heatmap read paths into a
        // cacheable trending list (design 4.4, 6.5). Singleton — it holds no
        // request state, only its injected service collaborators.
        $this->app->singleton(RankingService::class, function ($app) {
            return new RankingService(
                $app->make(GeospatialQueryService::class),
                $app->make(HeatmapAggregator::class),
                $app->make(GeohashService::class),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Serve API + WebSocket traffic over TLS at the admin host (req 16.4).
        // Force HTTPS URL generation (and honor proxy TLS termination) outside
        // local/testing, or whenever FORCE_HTTPS is explicitly enabled. This
        // keeps generated asset/route/broadcasting-auth URLs on https:// so the
        // mobile client (which uses the https admin host from environment.ts)
        // never gets redirected cross-scheme.
        if ($this->app->environment('production') || env('FORCE_HTTPS', false)) {
            URL::forceScheme('https');
            $this->app['request']->server->set('HTTPS', 'on');
        }

        // Geohash + story-expiry computation on save (task 2.3).
        Location::observe(LocationObserver::class);
        Post::observe(PostObserver::class);
        Checkin::observe(CheckinObserver::class);
        Story::observe(StoryObserver::class);

        // Policies and the 'moderate' gate live in AuthServiceProvider (design 8).
    }
}
