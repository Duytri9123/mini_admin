<?php

namespace App\Observers;

use App\Models\Post;
use App\Services\GeohashService;

/**
 * PostObserver — compute geohash6 from lat/lng on save (task 2.3).
 *
 * Requirements: 4.1
 * Design: 5.2, 11.1
 */
class PostObserver
{
    public function __construct(private GeohashService $geohash) {}

    public function saving(Post $post): void
    {
        if ($post->lat !== null && $post->lng !== null) {
            $post->geohash6 = $this->geohash->encode((float) $post->lat, (float) $post->lng, 6);
        }
    }
}
