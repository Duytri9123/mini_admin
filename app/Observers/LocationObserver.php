<?php

namespace App\Observers;

use App\Models\Location;
use App\Services\GeohashService;

/**
 * LocationObserver — compute geohash6 / geohash5 from lat/lng on save (task 2.3).
 *
 * Requirements: 4.1
 * Design: 5.2 (app-layer geohash), 11.1
 */
class LocationObserver
{
    public function __construct(private GeohashService $geohash) {}

    public function saving(Location $location): void
    {
        if ($location->lat !== null && $location->lng !== null) {
            $location->geohash6 = $this->geohash->encode((float) $location->lat, (float) $location->lng, 6);
            $location->geohash5 = substr($location->geohash6, 0, 5);
        }
    }
}
