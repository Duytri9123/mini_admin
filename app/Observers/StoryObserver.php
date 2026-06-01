<?php

namespace App\Observers;

use App\Models\Story;
use App\Services\GeohashService;

/**
 * StoryObserver — compute geohash6 + set expires_at = created_at + 24h (task 2.3).
 *
 * Requirements: 4.1, 8.1
 * Design: 5.2, 11.5 Story expiry
 */
class StoryObserver
{
    public function __construct(private GeohashService $geohash) {}

    public function creating(Story $story): void
    {
        // Pin created_at now so expires_at is derived from the exact same value
        // (Eloquent fires `creating` BEFORE it stamps created_at via its own
        // freshTimestamp() call, so deriving from a second freshTimestamp() here
        // could drift sub-seconds). Setting created_at marks it dirty, so
        // Model::updateTimestamps() will not overwrite it on insert.
        if ($story->created_at === null) {
            $story->created_at = $story->freshTimestamp();
        }

        // expires_at = created_at + 24h (invariant — design 11.5).
        if ($story->expires_at === null) {
            $story->expires_at = $story->created_at->copy()->addDay();
        }
    }

    public function saving(Story $story): void
    {
        if ($story->lat !== null && $story->lng !== null) {
            $story->geohash6 = $this->geohash->encode((float) $story->lat, (float) $story->lng, 6);
        }
    }
}
