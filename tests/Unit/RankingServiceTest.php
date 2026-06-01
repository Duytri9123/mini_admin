<?php

namespace Tests\Unit;

use App\Enums\TrendingReason;
use App\Models\Event;
use App\Models\Location;
use App\Models\User;
use App\Services\GeohashService;
use App\Services\GeospatialQueryService;
use App\Services\HeatmapAggregator;
use App\Services\RankingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Unit tests for RankingService::nearbyTrending() and reason annotation
 * (design 4.4, 6.5).
 *
 * Runs on the portable sqlite path + the array cache store (phpunit.xml).
 * Verifies the reason priority (event > crowded > viral > rising), descending
 * score ranking, radius scoping, result caching, and input validation.
 *
 * Requirements: 6.4, 6.5, 11.2
 */
class RankingServiceTest extends TestCase
{
    use RefreshDatabase;

    /** Half-life decay constant used by the test aggregator. */
    private const LAMBDA = 0.000385; // ~ ln(2)/1800

    private RankingService $service;

    private HeatmapAggregator $heatmap;

    /** Ho Chi Minh City District 1 centre. */
    private float $lat = 10.7769;

    private float $lng = 106.7009;

    protected function setUp(): void
    {
        parent::setUp();

        $this->heatmap = new HeatmapAggregator(self::LAMBDA);
        $this->service = new RankingService(
            new GeospatialQueryService,
            $this->heatmap,
            new GeohashService,
        );
    }

    private function makeLocation(string $name, float $lat, float $lng, string $category = 'food'): Location
    {
        // Observer fills geohash6 / geohash5 from lat/lng on save.
        return Location::create([
            'name' => $name,
            'category' => $category,
            'lat' => $lat,
            'lng' => $lng,
        ]);
    }

    public function test_crowded_reason_when_score_meets_hot_threshold(): void
    {
        config(['rls.heatmap.hot_threshold' => 10]);
        $now = 1_700_000_000;

        $loc = $this->makeLocation('Busy spot', 10.7771, 106.7011);
        // Push the bucket well above the hot threshold.
        $this->heatmap->addEvent($loc->geohash6, 'food', 20.0, $now);

        $result = $this->service->computeNearbyTrending($this->lat, $this->lng, 10, 3000, $now);

        $this->assertCount(1, $result);
        $this->assertSame($loc->id, $result[0]['location_id']);
        $this->assertSame(TrendingReason::Crowded->value, $result[0]['reason']);
        $this->assertGreaterThanOrEqual(10, $result[0]['heat_score']);
    }

    public function test_rising_reason_for_low_steady_activity(): void
    {
        config(['rls.heatmap.hot_threshold' => 10]);
        $now = 1_700_000_000;

        $loc = $this->makeLocation('Quiet cafe', 10.7771, 106.7011, 'cafe');
        // Small score, no prior velocity snapshot -> velocity 0 -> rising.
        $this->heatmap->addEvent($loc->geohash6, 'cafe', 2.0, $now);

        $result = $this->service->computeNearbyTrending($this->lat, $this->lng, 10, 3000, $now);

        $this->assertCount(1, $result);
        $this->assertSame(TrendingReason::Rising->value, $result[0]['reason']);
    }

    public function test_viral_reason_when_score_rising_fast(): void
    {
        config([
            'rls.heatmap.hot_threshold' => 50,            // keep out of "crowded"
            'rls.ranking.viral_velocity_threshold' => 0.05,
        ]);

        $loc = $this->makeLocation('Rising spot', 10.7771, 106.7011);

        // First compute seeds the velocity snapshot at t0 with a small score.
        $t0 = 1_700_000_000;
        $this->heatmap->addEvent($loc->geohash6, 'food', 1.0, $t0);
        $this->service->computeNearbyTrending($this->lat, $this->lng, 10, 3000, $t0);

        // 60s later the score jumps -> velocity ≈ (new-old)/60 >> 0.05/s.
        $t1 = $t0 + 60;
        $this->heatmap->addEvent($loc->geohash6, 'food', 9.0, $t1);
        $result = $this->service->computeNearbyTrending($this->lat, $this->lng, 10, 3000, $t1);

        $this->assertCount(1, $result);
        $this->assertSame(TrendingReason::Viral->value, $result[0]['reason']);
        $this->assertGreaterThanOrEqual(0.05, $result[0]['velocity']);
    }

    public function test_event_reason_takes_priority_over_score(): void
    {
        config(['rls.heatmap.hot_threshold' => 10]);
        $now = 1_700_000_000;

        $loc = $this->makeLocation('Concert hall', 10.7771, 106.7011, 'event');
        // Even with a crowded-level score, an active event wins the reason.
        $this->heatmap->addEvent($loc->geohash6, 'event', 30.0, $now);

        $user = User::factory()->create();
        Event::create([
            'location_id' => $loc->id,
            'created_by' => $user->id,
            'title' => 'Live show',
            'status' => 'live',
            'starts_at' => now(),
        ]);

        $result = $this->service->computeNearbyTrending($this->lat, $this->lng, 10, 3000, $now);

        $this->assertCount(1, $result);
        $this->assertSame(TrendingReason::Event->value, $result[0]['reason']);
    }

    public function test_results_sorted_by_descending_heat_score(): void
    {
        $now = 1_700_000_000;

        $low = $this->makeLocation('Low', 10.7771, 106.7011);
        $high = $this->makeLocation('High', 10.7790, 106.7030);
        $mid = $this->makeLocation('Mid', 10.7780, 106.7020);

        $this->heatmap->addEvent($low->geohash6, 'food', 2.0, $now);
        $this->heatmap->addEvent($high->geohash6, 'food', 9.0, $now);
        $this->heatmap->addEvent($mid->geohash6, 'food', 5.0, $now);

        $result = $this->service->computeNearbyTrending($this->lat, $this->lng, 10, 5000, $now);

        $scores = array_map(fn ($r) => $r['heat_score'], $result);
        $sorted = $scores;
        rsort($sorted);

        $this->assertSame($sorted, $scores, 'results must be sorted by descending heat score');
        $this->assertSame('High', $result[0]['name']);
    }

    public function test_excludes_cold_spots_without_activity_or_event(): void
    {
        $now = 1_700_000_000;

        $hot = $this->makeLocation('Hot', 10.7771, 106.7011);
        $this->makeLocation('Cold', 10.7790, 106.7030); // no heat, no event

        $this->heatmap->addEvent($hot->geohash6, 'food', 5.0, $now);

        $result = $this->service->computeNearbyTrending($this->lat, $this->lng, 10, 5000, $now);

        $this->assertCount(1, $result);
        $this->assertSame('Hot', $result[0]['name']);
    }

    public function test_only_includes_spots_within_radius(): void
    {
        $now = 1_700_000_000;

        $near = $this->makeLocation('Near', 10.7775, 106.7015);  // ~90 m
        $far = $this->makeLocation('Far', 10.8500, 106.8000);    // ~12 km

        $this->heatmap->addEvent($near->geohash6, 'food', 5.0, $now);
        $this->heatmap->addEvent($far->geohash6, 'food', 50.0, $now);

        $result = $this->service->computeNearbyTrending($this->lat, $this->lng, 10, 1000, $now);

        $this->assertCount(1, $result);
        $this->assertSame('Near', $result[0]['name']);
    }

    public function test_nearby_trending_caches_results(): void
    {
        config(['rls.ranking.cache_ttl_seconds' => 300]);

        $loc = $this->makeLocation('Cached spot', 10.7771, 106.7011);
        $this->heatmap->addEvent($loc->geohash6, 'food', 5.0, now()->getTimestamp());

        $first = $this->service->nearbyTrending($this->lat, $this->lng, 10, 3000);
        $this->assertCount(1, $first);

        // A new location added after the first call must not appear until the
        // cache expires / is refreshed — proving the payload was cached.
        $new = $this->makeLocation('Appeared later', 10.7772, 106.7012);
        $this->heatmap->addEvent($new->geohash6, 'food', 8.0, now()->getTimestamp());

        $cached = $this->service->nearbyTrending($this->lat, $this->lng, 10, 3000);
        $this->assertEquals($first, $cached, 'second call must return the cached payload');

        // Refresh bypasses + rewrites the cache and now sees both spots.
        $refreshed = $this->service->refreshNearbyTrending($this->lat, $this->lng, 10, 3000);
        $this->assertGreaterThanOrEqual(2, count($refreshed));
    }

    public function test_returns_empty_when_limit_is_zero(): void
    {
        $loc = $this->makeLocation('Spot', 10.7771, 106.7011);
        $this->heatmap->addEvent($loc->geohash6, 'food', 5.0, now()->getTimestamp());

        $this->assertSame([], $this->service->nearbyTrending($this->lat, $this->lng, 0, 3000));
    }

    public function test_rejects_negative_limit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->nearbyTrending($this->lat, $this->lng, -1, 3000);
    }

    public function test_rejects_non_positive_radius(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->nearbyTrending($this->lat, $this->lng, 10, 0);
    }

    public function test_each_spot_is_annotated_with_a_valid_reason(): void
    {
        $now = 1_700_000_000;

        $a = $this->makeLocation('A', 10.7771, 106.7011);
        $b = $this->makeLocation('B', 10.7780, 106.7020);

        $this->heatmap->addEvent($a->geohash6, 'food', 5.0, $now);
        $this->heatmap->addEvent($b->geohash6, 'cafe', 15.0, $now);

        $result = $this->service->computeNearbyTrending($this->lat, $this->lng, 10, 5000, $now);

        $valid = array_map(fn (TrendingReason $r) => $r->value, TrendingReason::cases());
        foreach ($result as $spot) {
            $this->assertContains($spot['reason'], $valid);
        }
    }
}
