<?php

/**
 * Realtime Local Social — domain configuration (single source of truth).
 *
 * Heat weights, time-decay half-life, geohash precision and Redis key prefixes.
 * Mirrors the frontend `rls-config.constants.ts` so client and server agree.
 *
 * Design: 4.1 Geohash bucketing, 4.2 Heatmap score, 3.1 Channels.
 */
return [

    'heatmap' => [
        // Exponential decay half-life in seconds (design 4.2). 30 min default.
        'half_life_seconds' => (int) env('RLS_HEAT_HALF_LIFE', 1800),

        // Event weights added to a bucket (design 4.2).
        'weights' => [
            'checkin' => 3.0,
            'post' => 2.0,
            'story' => 2.0,
            'reaction' => 1.0,
            'comment' => 1.0,
        ],

        // Total score above which a cell is "very hot" (design 4.3).
        'hot_threshold' => (float) env('RLS_HOT_THRESHOLD', 10),

        // Redis key prefixes for incremental bucket state + ranking sorted sets.
        'redis_prefix' => 'heat:',
        'redis_cat_prefix' => 'heatcat:',
        'redis_rank_prefix' => 'heat:rank:',
    ],

    'geohash' => [
        'channel_precision' => 5,  // area.{geohash5}
        'area_precision' => 6,     // hot area / heatmap detail
        'fine_precision' => 7,     // cluster / nearby
    ],

    'map' => [
        'max_markers' => (int) env('RLS_MAX_MARKERS', 300),
        'max_viewport_cells' => (int) env('RLS_MAX_VIEWPORT_CELLS', 12),
        'cache_ttl_seconds' => (int) env('RLS_MAP_CACHE_TTL', 15),
    ],

    'ranking' => [
        // Default search radius (metres) for "nearby trending" (design 6.5).
        'default_radius_m' => (float) env('RLS_TRENDING_RADIUS_M', 3000),

        // Max nearby candidates pulled before scoring, and max spots returned.
        'max_candidates' => (int) env('RLS_TRENDING_MAX_CANDIDATES', 200),
        'max_results' => (int) env('RLS_TRENDING_MAX_RESULTS', 50),

        // Score gained per second above which a rising spot is "viral" (design 6.5).
        // Velocity = Δscore / Δseconds between two recomputes; 0.05/s ≈ 3 score
        // over a 60s recompute window. Below "crowded" (hot_threshold) in priority.
        'viral_velocity_threshold' => (float) env('RLS_TRENDING_VIRAL_VELOCITY', 0.05),

        // An event counts as "active/imminent" if it starts within this window.
        'event_window_seconds' => (int) env('RLS_TRENDING_EVENT_WINDOW', 3600),

        // Cached-result TTL (seconds). A scheduled job recomputes; controllers
        // serve the cached payload (req 6.5).
        'cache_ttl_seconds' => (int) env('RLS_TRENDING_CACHE_TTL', 60),

        // Cache key prefixes for cached trending payloads + velocity snapshots.
        'cache_prefix' => 'rls:trending:',
        'velocity_prefix' => 'rls:trending:vel:',
    ],

    'story' => [
        'ttl_hours' => 24,
    ],

    'realtime' => [
        // Debounce window (seconds) for the activity counter broadcast.
        'activity_debounce_seconds' => 1,
    ],
];
