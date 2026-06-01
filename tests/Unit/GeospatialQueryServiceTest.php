<?php

namespace Tests\Unit;

use App\Models\Location;
use App\Services\GeospatialQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Unit tests for GeospatialQueryService::nearby() (design 11.3).
 *
 * Exercised on the portable sqlite path (bbox prefilter + in-PHP haversine).
 * Verifies soundness, sortedness, completeness, the result cap, the category
 * filter and the distance invariants (non-negative + symmetric).
 *
 * Requirements: 6.1, 6.2, 6.3, 16.2
 */
class GeospatialQueryServiceTest extends TestCase
{
    use RefreshDatabase;

    private GeospatialQueryService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new GeospatialQueryService;
    }

    private function makeLocation(string $name, float $lat, float $lng, string $category = 'food'): Location
    {
        return Location::create([
            'name' => $name,
            'category' => $category,
            'lat' => $lat,
            'lng' => $lng,
        ]);
    }

    public function test_distance_is_non_negative_symmetric_and_zero_on_identity(): void
    {
        $a = [10.762, 106.660];
        $b = [10.776, 106.700];

        $ab = $this->service->distance($a[0], $a[1], $b[0], $b[1]);
        $ba = $this->service->distance($b[0], $b[1], $a[0], $a[1]);

        $this->assertGreaterThan(0, $ab);
        $this->assertEqualsWithDelta($ab, $ba, 1e-6, 'distance must be symmetric');
        $this->assertSame(0.0, $this->service->distance($a[0], $a[1], $a[0], $a[1]));
    }

    public function test_nearby_returns_only_points_within_radius(): void
    {
        // Centre: District 1, Ho Chi Minh City.
        $lat = 10.7769;
        $lng = 106.7009;

        $near = $this->makeLocation('Near cafe', 10.7775, 106.7015); // ~90 m
        $this->makeLocation('Far place', 10.8500, 106.8000);          // ~12 km

        $results = $this->service->nearby($lat, $lng, 1000, [], 50);

        $this->assertCount(1, $results);
        $this->assertSame($near->id, $results[0]['location']->id);
        $this->assertLessThanOrEqual(1000, $results[0]['distance_m']);
    }

    public function test_nearby_results_are_sorted_by_ascending_distance(): void
    {
        $lat = 10.7769;
        $lng = 106.7009;

        // Created out of order on purpose.
        $this->makeLocation('Mid', 10.7820, 106.7060);   // ~ further
        $this->makeLocation('Closest', 10.7771, 106.7011);
        $this->makeLocation('Middle', 10.7790, 106.7030);

        $results = $this->service->nearby($lat, $lng, 5000, [], 50);

        $distances = array_map(fn ($r) => $r['distance_m'], $results);
        $sorted = $distances;
        sort($sorted);

        $this->assertSame($sorted, $distances, 'results must be sorted ascending by distance');
        $this->assertSame('Closest', $results[0]['location']->name);
    }

    public function test_nearby_is_complete_returns_every_in_radius_point(): void
    {
        $lat = 10.7769;
        $lng = 106.7009;

        // Five points clustered tightly within ~500 m.
        for ($i = 0; $i < 5; $i++) {
            $this->makeLocation("Spot {$i}", 10.7769 + $i * 0.0005, 106.7009 + $i * 0.0005);
        }

        $results = $this->service->nearby($lat, $lng, 2000, [], 50);

        $this->assertCount(5, $results);
    }

    public function test_nearby_filters_by_category(): void
    {
        $lat = 10.7769;
        $lng = 106.7009;

        $this->makeLocation('Coffee', 10.7771, 106.7011, 'cafe');
        $this->makeLocation('Bar', 10.7772, 106.7012, 'nightlife');
        $this->makeLocation('Diner', 10.7773, 106.7013, 'food');

        $results = $this->service->nearby($lat, $lng, 2000, ['cafe', 'food'], 50);

        $categories = array_map(fn ($r) => $r['location']->category, $results);
        sort($categories);

        $this->assertSame(['cafe', 'food'], $categories);
    }

    public function test_nearby_caps_result_size_to_limit(): void
    {
        $lat = 10.7769;
        $lng = 106.7009;

        for ($i = 0; $i < 10; $i++) {
            $this->makeLocation("Spot {$i}", 10.7769 + $i * 0.0002, 106.7009);
        }

        $results = $this->service->nearby($lat, $lng, 5000, [], 3);

        $this->assertCount(3, $results);
    }

    public function test_nearby_rejects_non_positive_radius(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->nearby(10.7769, 106.7009, 0, [], 10);
    }

    public function test_nearby_rejects_out_of_range_coordinates(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->nearby(95.0, 106.7009, 1000, [], 10);
    }

    public function test_nearby_returns_empty_when_limit_is_zero(): void
    {
        $this->makeLocation('Near', 10.7771, 106.7011);

        $results = $this->service->nearby(10.7769, 106.7009, 1000, [], 0);

        $this->assertSame([], $results);
    }
}
