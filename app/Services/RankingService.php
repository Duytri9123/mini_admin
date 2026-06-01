<?php

namespace App\Services;

use App\Enums\TrendingReason;
use App\Models\Event;
use App\Models\Location;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * RankingService — trending / hot places near a point (design 4.4, 6.5).
 *
 * Combines the two read paths of the geospatial subsystem into a single,
 * cacheable "trending" list:
 *
 *   1. Nearby candidates  — {@see GeospatialQueryService::nearby()} returns the
 *      places within a radius of the centre, sorted by distance (design 11.3).
 *   2. Decayed hot buckets — {@see HeatmapAggregator::hotBuckets()} supplies the
 *      time-decayed activity score + dominant category for each candidate's
 *      geohash6 bucket (design 4.2 / 4.3).
 *
 * Each surfaced spot is annotated with exactly one {@see TrendingReason}
 * (req 6.4), assigned by priority:
 *
 *   Event   > Crowded            > Viral                  > Rising
 *   (active   (score >= hot         (rising fast: velocity   (default positive
 *    event)    threshold, 4.3)       >= viral threshold)      activity / trend)
 *
 * Results are cached in the cache repository (Redis in production) so a
 * scheduled queue job can recompute periodically and controllers serve the
 * cached payload (req 6.5). The returned rows are plain arrays (not Eloquent
 * models) so the cached value is cheap and serialisable.
 *
 * Velocity (the "viral" signal) is derived from the score delta between two
 * recomputes: a per-bucket (score, ts) snapshot is persisted on each compute,
 * and the next compute divides Δscore by Δseconds.
 *
 * Contract:
 *   Pre:  valid lat/lng, limit >= 0, radiusM > 0
 *   Post: every returned spot lies within radiusM of the centre (delegated to
 *         GeospatialQueryService), each spot carries exactly one reason, the
 *         list is sorted by descending heat score (stable distance/id tie-break),
 *         and is capped at min(limit, configured max_results).
 *
 * Requirements: 6.4, 6.5, 11.2
 * Design: 4.3 heatmap colour, 4.4 nearby/hot-areas, 6.5 Trending.
 */
final class RankingService
{
    public function __construct(
        private GeospatialQueryService $geo,
        private HeatmapAggregator $heatmap,
        private GeohashService $geohash,
    ) {}

    /**
     * Get the current heat score for a single location (dùng cho location detail).
     * Tra cứu từ cache bucket của geohash6 — không tính lại.
     */
    public function getLocationHeatScore(int $locationId): float
    {
        $location = Location::find($locationId);
        if (! $location || ! $location->geohash6) {
            return 0.0;
        }

        $buckets = $this->heatmap->hotBuckets([(string) $location->geohash6], Carbon::now()->getTimestamp(), 1);
        return (float) ($buckets[0]['score'] ?? 0.0);
    }

    /**
     * Nearby trending / hot spots around ($lat,$lng), served from cache.
     *
     * On a cache miss the list is recomputed and stored for
     * `rls.ranking.cache_ttl_seconds`. A scheduled job should call
     * {@see refreshNearbyTrending()} to keep the cache warm and the velocity
     * snapshots advancing.
     *
     * @return array<int, array{
     *     location_id: int, name: string, category: string,
     *     lat: float, lng: float, thumbnail_url: ?string,
     *     distance_m: float, heat_score: float, velocity: float,
     *     dominant_category: ?string, reason: string
     * }>
     */
    public function nearbyTrending(float $lat, float $lng, int $limit = 20, ?float $radiusM = null): array
    {
        [$limit, $radiusM] = $this->normalise($limit, $radiusM);
        $ttl = (int) config('rls.ranking.cache_ttl_seconds', 60);

        return Cache::remember(
            $this->cacheKey($lat, $lng, $radiusM, $limit),
            $ttl,
            fn () => $this->computeNearbyTrending($lat, $lng, $limit, $radiusM),
        );
    }

    /**
     * Force a recompute and refresh the cache (for the scheduled UpdateRankings
     * job). Returns the freshly computed list.
     *
     * @return array<int, array<string, mixed>>
     */
    public function refreshNearbyTrending(float $lat, float $lng, int $limit = 20, ?float $radiusM = null): array
    {
        [$limit, $radiusM] = $this->normalise($limit, $radiusM);
        $ttl = (int) config('rls.ranking.cache_ttl_seconds', 60);

        $result = $this->computeNearbyTrending($lat, $lng, $limit, $radiusM);
        Cache::put($this->cacheKey($lat, $lng, $radiusM, $limit), $result, $ttl);

        return $result;
    }

    /**
     * Compute the trending list without touching the result cache.
     *
     * @return array<int, array<string, mixed>>
     */
    public function computeNearbyTrending(float $lat, float $lng, int $limit, float $radiusM, ?int $now = null): array
    {
        $now ??= Carbon::now()->getTimestamp();

        if ($limit === 0) {
            return [];
        }

        // 1) Nearby candidates within the radius (sorted by distance).
        $maxCandidates = (int) config('rls.ranking.max_candidates', 200);
        $candidates = $this->geo->nearby($lat, $lng, $radiusM, [], $maxCandidates);
        if ($candidates === []) {
            return [];
        }

        // 2) Decayed hot buckets for the candidate geohash6 cells, indexed by hash.
        $geohashes = $this->candidateGeohashes($candidates);
        $buckets = $this->heatmap->hotBuckets($geohashes, $now, count($geohashes));
        $bucketByHash = [];
        foreach ($buckets as $b) {
            $bucketByHash[$b['geohash']] = $b;
        }

        // 3) Velocity snapshots (the "viral" signal) — read previous, write new.
        $velocityByHash = $this->velocities($geohashes, $bucketByHash, $now);

        // 4) Locations hosting an active / imminent event (the "event" signal).
        $eventLocationIds = $this->activeEventLocationIds(
            array_map(static fn ($c) => $c['location']->getKey(), $candidates),
            $now,
        );

        // 5) Annotate each candidate, keeping only spots that are actually
        //    trending (positive heat) or carry an active event.
        $hotThreshold = (float) config('rls.heatmap.hot_threshold', 10);
        $viralVelocity = (float) config('rls.ranking.viral_velocity_threshold', 0.05);

        $spots = [];
        foreach ($candidates as $candidate) {
            /** @var Location $location */
            $location = $candidate['location'];
            $hash = (string) $location->geohash6;

            $score = (float) ($bucketByHash[$hash]['score'] ?? 0.0);
            $dominant = $bucketByHash[$hash]['category'] ?? null;
            $velocity = (float) ($velocityByHash[$hash] ?? 0.0);
            $hasEvent = isset($eventLocationIds[$location->getKey()]);

            if ($score <= 0.0 && ! $hasEvent) {
                continue;
            }

            $spots[] = [
                'location_id' => (int) $location->getKey(),
                'name' => (string) $location->name,
                'category' => (string) $location->category,
                'lat' => (float) $location->lat,
                'lng' => (float) $location->lng,
                'thumbnail_url' => $location->thumbnail_url,
                'distance_m' => (float) $candidate['distance_m'],
                'heat_score' => $score,
                'velocity' => $velocity,
                'dominant_category' => $dominant,
                'reason' => $this->reasonFor($score, $velocity, $hasEvent, $hotThreshold, $viralVelocity)->value,
            ];
        }

        // 6) Rank by descending heat score; stable distance / id tie-break.
        usort($spots, static function (array $a, array $b): int {
            return [$b['heat_score'], -$a['distance_m'], -$a['location_id']]
                <=> [$a['heat_score'], -$b['distance_m'], -$b['location_id']];
        });

        return array_slice($spots, 0, $limit);
    }

    /**
     * Assign the single trending reason by priority (design 6.5).
     */
    public function reasonFor(
        float $score,
        float $velocity,
        bool $hasActiveEvent,
        float $hotThreshold,
        float $viralVelocity,
    ): TrendingReason {
        return match (true) {
            $hasActiveEvent => TrendingReason::Event,
            $score >= $hotThreshold => TrendingReason::Crowded,
            $velocity >= $viralVelocity => TrendingReason::Viral,
            default => TrendingReason::Rising,
        };
    }

    // ── internals ────────────────────────────────────────────────────────────

    /**
     * Validate + clamp the limit / radius inputs against config bounds.
     *
     * @return array{0: int, 1: float}
     */
    private function normalise(int $limit, ?float $radiusM): array
    {
        if ($limit < 0) {
            throw new InvalidArgumentException("limit must be >= 0, got {$limit}");
        }

        $maxResults = (int) config('rls.ranking.max_results', 50);
        $limit = min($limit, $maxResults);

        $radiusM ??= (float) config('rls.ranking.default_radius_m', 3000);
        if (! is_finite($radiusM) || $radiusM <= 0.0) {
            throw new InvalidArgumentException("radiusM must be a positive finite number, got {$radiusM}");
        }

        return [$limit, $radiusM];
    }

    /**
     * Distinct, non-empty geohash6 cells for the candidate set.
     *
     * @param  array<int, array{location: Location, distance_m: float}>  $candidates
     * @return string[]
     */
    private function candidateGeohashes(array $candidates): array
    {
        $hashes = [];
        foreach ($candidates as $candidate) {
            $hash = (string) $candidate['location']->geohash6;
            if ($hash !== '') {
                $hashes[$hash] = true;
            }
        }

        return array_keys($hashes);
    }

    /**
     * Read the previous (score, ts) snapshot per bucket, compute the velocity
     * (Δscore / Δseconds) and persist the new snapshot for the next recompute.
     *
     * @param  string[]  $geohashes
     * @param  array<string, array{geohash: string, score: float, category: ?string}>  $bucketByHash
     * @return array<string, float>  velocity (score units per second) by geohash
     */
    private function velocities(array $geohashes, array $bucketByHash, int $now): array
    {
        $prefix = (string) config('rls.ranking.velocity_prefix', 'rls:trending:vel:');
        $ttl = max(60, 4 * (int) config('rls.ranking.cache_ttl_seconds', 60));

        $velocities = [];
        foreach ($geohashes as $hash) {
            $current = (float) ($bucketByHash[$hash]['score'] ?? 0.0);
            $snapshot = Cache::get($prefix.$hash);

            $velocity = 0.0;
            if (is_array($snapshot)) {
                $deltaT = $now - (int) ($snapshot['ts'] ?? $now);
                if ($deltaT > 0) {
                    $velocity = ($current - (float) ($snapshot['score'] ?? 0.0)) / $deltaT;
                }
            }

            $velocities[$hash] = $velocity;
            Cache::put($prefix.$hash, ['score' => $current, 'ts' => $now], $ttl);
        }

        return $velocities;
    }

    /**
     * Location ids hosting an event that is live now or imminent within the
     * configured window (design 6.5 "event" reason).
     *
     * @param  array<int, int>  $locationIds
     * @return array<int, true>  set of location ids (id => true)
     */
    private function activeEventLocationIds(array $locationIds, int $now): array
    {
        $locationIds = array_values(array_unique(array_filter($locationIds)));
        if ($locationIds === []) {
            return [];
        }

        $window = (int) config('rls.ranking.event_window_seconds', 3600);
        $nowAt = Carbon::createFromTimestamp($now);
        $windowEnd = $nowAt->copy()->addSeconds($window);

        $ids = Event::query()
            ->whereIn('location_id', $locationIds)
            ->where(function ($q) use ($nowAt, $windowEnd) {
                // Currently live.
                $q->where('status', 'live')
                    // Ongoing window (started, not yet ended).
                    ->orWhere(function ($q2) use ($nowAt) {
                        $q2->whereNotNull('starts_at')
                            ->where('starts_at', '<=', $nowAt)
                            ->where(function ($q3) use ($nowAt) {
                                $q3->whereNull('ends_at')->orWhere('ends_at', '>=', $nowAt);
                            });
                    })
                    // Imminent (starts soon).
                    ->orWhere(function ($q2) use ($nowAt, $windowEnd) {
                        $q2->where('status', '!=', 'ended')
                            ->whereNotNull('starts_at')
                            ->whereBetween('starts_at', [$nowAt, $windowEnd]);
                    });
            })
            ->pluck('location_id')
            ->all();

        $set = [];
        foreach ($ids as $id) {
            $set[(int) $id] = true;
        }

        return $set;
    }

    private function cacheKey(float $lat, float $lng, float $radiusM, int $limit): string
    {
        $prefix = (string) config('rls.ranking.cache_prefix', 'rls:trending:');
        // Bucket by geohash6 so nearby callers share one cached payload.
        $cell = $this->geohash->encode($lat, $lng, 6);

        return $prefix."near:{$cell}:r".((int) round($radiusM)).":l{$limit}";
    }
}
