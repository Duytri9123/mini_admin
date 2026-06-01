<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Services\GeohashService;
use App\Services\GeospatialQueryService;
use App\Services\RankingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * LocationController — map/location endpoints (design 4, 6.2).
 *
 * Requirements: 2.1 (nearby), 4.1 (heatmap), 4.4 (trending)
 */
class LocationController extends Controller
{
    public function __construct(
        private readonly GeospatialQueryService $geo,
        private readonly RankingService $ranking,
        private readonly GeohashService $geohash,
    ) {}

    /**
     * GET /map/bootstrap
     * Snapshot markers + heatPoints trong bounding box cho màn hình bản đồ.
     * Query: bbox (minLng,minLat,maxLng,maxLat), zoom (integer)
     *
     * Response:
     *   markers    — mảng marker (location/user/hot_area) trong bbox
     *   heatPoints — mảng điểm nhiệt { lat, lng, weight }
     */
    public function bootstrap(Request $request): JsonResponse
    {
        $request->validate([
            'bbox' => 'required|string', // "minLng,minLat,maxLng,maxLat"
            'zoom' => 'sometimes|integer|min:1|max:22',
        ]);

        // Parse bbox
        $parts = array_map('floatval', explode(',', $request->bbox));
        if (count($parts) !== 4) {
            return response()->json(['error' => 'Invalid bbox format'], 422);
        }
        [$minLng, $minLat, $maxLng, $maxLat] = $parts;

        $zoom  = (int) ($request->zoom ?? 13);
        $limit = $zoom >= 14 ? 200 : ($zoom >= 11 ? 100 : 50);

        // Lấy locations trong bbox
        $locations = Location::query()
            ->whereBetween('lat', [$minLat, $maxLat])
            ->whereBetween('lng', [$minLng, $maxLng])
            ->withCount(['checkins' => function ($q) {
                $q->where('created_at', '>=', now()->subHours(2));
            }])
            ->orderByDesc('checkins_count')
            ->limit($limit)
            ->get();

        // Markers
        $markers = $locations->map(fn (Location $loc) => [
            'marker_id'      => 'loc_' . $loc->id,
            'lat'            => $loc->lat,
            'lng'            => $loc->lng,
            'type'           => $loc->category ?? 'default',
            'label'          => $loc->name,
            'thumbnail_url'  => $loc->thumbnail_url,
            'activity_count' => $loc->checkins_count ?? 0,
            'badge'          => ($loc->checkins_count ?? 0) > 0
                ? (string) $loc->checkins_count
                : null,
        ])->values()->toArray();

        // HeatPoints — dùng locations có activity làm điểm nhiệt
        $heatPoints = $locations
            ->filter(fn (Location $loc) => ($loc->checkins_count ?? 0) > 0)
            ->map(fn (Location $loc) => [
                'lat'    => $loc->lat,
                'lng'    => $loc->lng,
                'weight' => min(1.0, ($loc->checkins_count ?? 0) / 10.0),
            ])->values()->toArray();

        return response()->json([
            'markers'     => $markers,
            'heatPoints'  => $heatPoints,
        ]);
    }

    /**
     * GET /locations/nearby
     * Returns locations within radius_m of the given lat/lng.
     * Query: lat, lng, radius_m (default 1000), limit (default 20)
     */
    public function nearby(Request $request): JsonResponse
    {
        $request->validate([
            'lat'      => 'required|numeric|between:-90,90',
            'lng'      => 'required|numeric|between:-180,180',
            'radius_m' => 'sometimes|integer|min:50|max:50000',
            'limit'    => 'sometimes|integer|min:1|max:100',
        ]);

        $results = $this->geo->nearby(
            lat: (float) $request->lat,
            lng: (float) $request->lng,
            radiusM: (float) ($request->radius_m ?? 1000),
            limit: (int) ($request->limit ?? 20),
        );

        return response()->json(['data' => $results]);
    }

    /**
     * GET /locations/trending
     * Returns trending/hot locations near the given point.
     * Query: lat, lng, radius_m (default 2000), limit (default 10)
     */
    public function trending(Request $request): JsonResponse
    {
        $request->validate([
            'lat'      => 'required|numeric|between:-90,90',
            'lng'      => 'required|numeric|between:-180,180',
            'radius_m' => 'sometimes|integer|min:100|max:50000',
            'limit'    => 'sometimes|integer|min:1|max:50',
        ]);

        $results = $this->ranking->refreshNearbyTrending(
            lat: (float) $request->lat,
            lng: (float) $request->lng,
            limit: (int) ($request->limit ?? 10),
            radiusM: (float) ($request->radius_m ?? 2000),
        );

        return response()->json(['data' => $results]);
    }

    /**
     * GET /locations/{location}
     * Single location detail — kèm trending post, active users, heat score.
     */
    public function show(Location $location): JsonResponse
    {
        $location->loadCount(['posts', 'checkins', 'stories', 'events']);

        // Bài post trending mới nhất (nhiều reaction nhất trong 24h)
        $trendingPost = $location->posts()
            ->with('user:id,name,username,avatar_url')
            ->where('status', 'active')
            ->where('created_at', '>=', now()->subHours(24))
            ->withCount('reactions')
            ->orderByDesc('reactions_count')
            ->first();

        // Active users — check-in trong 2h gần nhất
        $activeUsers = \App\Models\Checkin::where('location_id', $location->id)
            ->where('created_at', '>=', now()->subHours(2))
            ->with('user:id,name,username,avatar_url')
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn($c) => [
                'id'         => $c->user->id ?? null,
                'name'       => $c->user->name ?? null,
                'username'   => $c->user->username ?? null,
                'avatar_url' => $c->user->avatar_url ?? null,
            ])
            ->unique('id')
            ->values();

        $activeCount = $activeUsers->count();

        // Heat score từ RankingService
        $heatScore = $this->ranking->getLocationHeatScore($location->id);

        return response()->json([
            'data' => array_merge($location->toArray(), [
                'posts_count'    => $location->posts_count,
                'checkins_count' => $location->checkins_count,
                'stories_count'  => $location->stories_count,
                'events_count'   => $location->events_count,
                'heat_score'     => $heatScore,
                'active_count'   => $activeCount,
                'active_users'   => $activeUsers,
                'trending_post'  => $trendingPost ? [
                    'id'              => $trendingPost->id,
                    'content'         => $trendingPost->content,
                    'media'           => $trendingPost->media,
                    'reactions_count' => $trendingPost->reactions_count ?? 0,
                    'comments_count'  => $trendingPost->comments_count ?? 0,
                    'created_at'      => $trendingPost->created_at,
                    'author'          => $trendingPost->user ? [
                        'id'         => $trendingPost->user->id,
                        'name'       => $trendingPost->user->name,
                        'username'   => $trendingPost->user->username,
                        'avatar_url' => $trendingPost->user->avatar_url,
                    ] : null,
                ] : null,
            ]),
        ]);
    }

    /**
     * GET /locations/{location}/posts
     * Posts attached to a specific location.
     */
    public function posts(Request $request, Location $location): JsonResponse
    {
        $request->validate([
            'limit' => 'sometimes|integer|min:1|max:50',
        ]);

        $posts = $location->posts()
            ->with('user:id,name,username,avatar_url')
            ->where('status', 'active')
            ->latest()
            ->paginate($request->integer('limit', 20));

        return response()->json($posts);
    }
}
