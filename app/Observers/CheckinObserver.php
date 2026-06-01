<?php

namespace App\Observers;

use App\Models\Checkin;
use App\Services\GeohashService;

/**
 * CheckinObserver — compute geohash6 from lat/lng on save (task 2.3).
 *
 * Requirements: 4.1
 * Design: 5.2, 11.1
 */
class CheckinObserver
{
    public function __construct(private GeohashService $geohash) {}

    public function saving(Checkin $checkin): void
    {
        if ($checkin->lat !== null && $checkin->lng !== null) {
            $checkin->geohash6 = $this->geohash->encode((float) $checkin->lat, (float) $checkin->lng, 6);
        }
    }
}
