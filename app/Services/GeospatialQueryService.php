<?php

namespace App\Services;

use App\Models\Location;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * GeospatialQueryService — "nearby" place lookup (design 4.4, 11.3).
 *
 * Finds locations within a radius of a centre point, sorted by ascending
 * distance. The algorithm always runs a cheap bounding-box prefilter first
 * (lat/lng B-Tree index, design 4.4 "Bounding-box prefilter") to shrink the
 * candidate set, then applies an exact distance filter + ascending sort, then
 * caps the result size (req 16.2).
 *
 * Three engine paths share one contract:
 *   - PostGIS  (pgsql)         : ST_DWithin + KNN `<->` over the geography column.
 *   - MySQL 8  (mysql/mariadb) : bbox prefilter + ST_Distance_Sphere.
 *   - Portable (sqlite/other)  : bbox prefilter + in-PHP haversine.
 *
 * The portable haversine mirrors the mobile `distance.util.ts` (single source of
 * truth — design 11.3) so client and server agree on distance and ordering.
 *
 * Contract (design 11.3):
 *   Pre:  radiusM > 0, valid lat/lng
 *   Post: every result has distance_m <= radiusM (soundness)
 *         results sorted non-decreasing by distance_m (sortedness)
 *         no in-radius location is dropped before the limit cap (completeness)
 *         distance_m is non-negative and symmetric (req 6.3)
 *
 * Requirements: 6.1, 6.2, 6.3, 16.2
 * Design: 4.4 nearby/hot-areas, 11.3 GeospatialQueryService, Property 6.
 */
final class GeospatialQueryService
{
    /** Mean Earth radius in metres (WGS-84 spherical approximation). */
    public const EARTH_RADIUS_M = 6_371_000.0;

    /** Metres per degree of latitude (design 11.3 bbox prefilter constant). */
    private const METRES_PER_DEG_LAT = 111_320.0;

    /** Hard upper bound on the returned result size (req 16.2). */
    private const MAX_LIMIT = 500;

    /**
     * Safety cap on the prefiltered candidate rows pulled into PHP on the
     * portable path. The radius-bounded bbox already keeps this small in
     * practice; the cap only guards against pathological/abusive inputs.
     */
    private const MAX_CANDIDATES = 5_000;

    /** Valid world coordinate ranges. */
    private const LAT_MIN = -90.0;

    private const LAT_MAX = 90.0;

    private const LNG_MIN = -180.0;

    private const LNG_MAX = 180.0;

    /**
     * Find locations within $radiusM of ($lat,$lng), sorted by ascending
     * distance, optionally filtered by category, capped at $limit.
     *
     * @param  string[]  $types  category filter; empty means "all categories"
     * @return array<int, array{location: Location, distance_m: float}>
     *
     * @throws InvalidArgumentException when radiusM <= 0 or lat/lng out of range
     */
    public function nearby(float $lat, float $lng, float $radiusM, array $types = [], int $limit = 100): array
    {
        $this->assertLatLng($lat, $lng);
        if (! is_finite($radiusM) || $radiusM <= 0.0) {
            throw new InvalidArgumentException("radiusM must be a positive finite number, got {$radiusM}");
        }

        $limit = $this->clampLimit($limit);
        if ($limit === 0) {
            return [];
        }

        $bbox = $this->boundingBox($lat, $lng, $radiusM);
        $driver = Location::query()->getConnection()->getDriverName();

        return match ($driver) {
            'pgsql' => $this->nearbyPostgis($lat, $lng, $radiusM, $types, $limit),
            'mysql', 'mariadb' => $this->nearbySpatialSql($lat, $lng, $radiusM, $types, $limit, $bbox),
            default => $this->nearbyPortable($lat, $lng, $radiusM, $types, $limit, $bbox),
        };
    }

    /**
     * Great-circle distance (metres) between two coordinates via haversine.
     *
     * Post: non-negative; symmetric (distance(a,b) == distance(b,a));
     *       identity (distance(a,a) == 0). (req 6.3)
     */
    public function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $dPhi = deg2rad($lat2 - $lat1);
        $dLambda = deg2rad($lng2 - $lng1);

        $sinDPhi = sin($dPhi / 2);
        $sinDLambda = sin($dLambda / 2);

        $a = $sinDPhi * $sinDPhi
            + cos($phi1) * cos($phi2) * $sinDLambda * $sinDLambda;

        // Clamp to [0,1] to guard against float overshoot before sqrt/atan2.
        $clamped = min(1.0, max(0.0, $a));
        $c = 2 * atan2(sqrt($clamped), sqrt(1 - $clamped));

        // abs() preserves the non-negativity invariant under rounding.
        return abs(self::EARTH_RADIUS_M * $c);
    }

    /**
     * Compute the [minLat, minLng, maxLat, maxLng] prefilter box around a point
     * for a given radius (design 11.3). Clamped to valid world ranges; near the
     * poles (cos(lat) ~ 0) the longitude span widens to the full range.
     *
     * @return array{minLat: float, minLng: float, maxLat: float, maxLng: float}
     */
    public function boundingBox(float $lat, float $lng, float $radiusM): array
    {
        $dLat = $radiusM / self::METRES_PER_DEG_LAT;

        $cosLat = cos(deg2rad($lat));
        // Guard against division by ~0 at the poles -> span all longitudes.
        $dLng = abs($cosLat) < 1e-9
            ? 360.0
            : $radiusM / (self::METRES_PER_DEG_LAT * abs($cosLat));

        return [
            'minLat' => max(self::LAT_MIN, $lat - $dLat),
            'minLng' => max(self::LNG_MIN, $lng - $dLng),
            'maxLat' => min(self::LAT_MAX, $lat + $dLat),
            'maxLng' => min(self::LNG_MAX, $lng + $dLng),
        ];
    }

    // ── engine paths ─────────────────────────────────────────────────────────

    /**
     * Portable path: bbox prefilter (indexed) + in-PHP haversine + sort + cap.
     * Works on every driver (used for sqlite tests and as a universal fallback).
     *
     * @param  string[]  $types
     * @param  array{minLat: float, minLng: float, maxLat: float, maxLng: float}  $bbox
     * @return array<int, array{location: Location, distance_m: float}>
     */
    private function nearbyPortable(float $lat, float $lng, float $radiusM, array $types, int $limit, array $bbox): array
    {
        $candidates = $this->bboxQuery($types, $bbox)
            ->limit(self::MAX_CANDIDATES)
            ->get();

        $within = [];
        foreach ($candidates as $loc) {
            $d = $this->distance($lat, $lng, (float) $loc->lat, (float) $loc->lng);
            if ($d <= $radiusM) {
                $within[] = ['location' => $loc, 'distance_m' => $d];
            }
        }

        // Sortedness: non-decreasing by distance, stable on id for determinism.
        usort($within, function (array $a, array $b): int {
            return [$a['distance_m'], $a['location']->getKey()]
                <=> [$b['distance_m'], $b['location']->getKey()];
        });

        return array_slice($within, 0, $limit);
    }

    /**
     * MySQL 8 path: bbox prefilter + ST_Distance_Sphere exact distance.
     *
     * ST_Distance_Sphere(POINT(lng,lat), POINT(:lng,:lat)) returns metres and
     * does not require the optional `geom` column, so it is robust to schema
     * variation. The bbox prefilter lets the lat/lng B-Tree indexes do the work.
     *
     * @param  string[]  $types
     * @param  array{minLat: float, minLng: float, maxLat: float, maxLng: float}  $bbox
     * @return array<int, array{location: Location, distance_m: float}>
     */
    private function nearbySpatialSql(float $lat, float $lng, float $radiusM, array $types, int $limit, array $bbox): array
    {
        $rows = $this->bboxQuery($types, $bbox)
            ->select('locations.*')
            ->selectRaw(
                'ST_Distance_Sphere(POINT(lng, lat), POINT(?, ?)) AS distance_m',
                [$lng, $lat]
            )
            ->having('distance_m', '<=', $radiusM)
            ->orderBy('distance_m')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        return $this->mapRowsWithDistance($rows);
    }

    /**
     * PostGIS path: ST_DWithin radius filter + KNN `<->` ordering over the
     * geography column (design 4.4 / 11.3). ST_Distance on geography yields
     * metres for the exact distance_m output.
     *
     * @param  string[]  $types
     * @return array<int, array{location: Location, distance_m: float}>
     */
    private function nearbyPostgis(float $lat, float $lng, float $radiusM, array $types, int $limit): array
    {
        $query = Location::query()
            ->select('locations.*')
            ->selectRaw(
                'ST_Distance(geom, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography) AS distance_m',
                [$lng, $lat]
            )
            ->whereRaw(
                'ST_DWithin(geom, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                [$lng, $lat, $radiusM]
            )
            // KNN distance operator uses the GiST index for ascending order.
            ->orderByRaw('geom <-> ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography', [$lng, $lat])
            ->orderBy('id')
            ->limit($limit);

        if (! empty($types)) {
            $query->whereIn('category', array_values($types));
        }

        return $this->mapRowsWithDistance($query->get());
    }

    // ── helpers ────────────────────────────────────────────────────────────

    /**
     * Base bbox-prefilter query shared by the portable + MySQL paths.
     *
     * @param  string[]  $types
     * @param  array{minLat: float, minLng: float, maxLat: float, maxLng: float}  $bbox
     */
    private function bboxQuery(array $types, array $bbox): Builder
    {
        $query = Location::query()
            ->whereBetween('lat', [$bbox['minLat'], $bbox['maxLat']])
            ->whereBetween('lng', [$bbox['minLng'], $bbox['maxLng']]);

        if (! empty($types)) {
            $query->whereIn('category', array_values($types));
        }

        return $query;
    }

    /**
     * Map DB rows carrying a raw `distance_m` column into the result shape,
     * forcing a non-negative float distance (req 6.3).
     *
     * @param  Collection<int, Location>  $rows
     * @return array<int, array{location: Location, distance_m: float}>
     */
    private function mapRowsWithDistance($rows): array
    {
        return $rows->map(fn (Location $loc) => [
            'location' => $loc,
            'distance_m' => abs((float) $loc->getAttribute('distance_m')),
        ])->all();
    }

    private function clampLimit(int $limit): int
    {
        return max(0, min($limit, self::MAX_LIMIT));
    }

    private function assertLatLng(float $lat, float $lng): void
    {
        if (! is_finite($lat) || $lat < self::LAT_MIN || $lat > self::LAT_MAX) {
            throw new InvalidArgumentException("lat out of range: {$lat}");
        }
        if (! is_finite($lng) || $lng < self::LNG_MIN || $lng > self::LNG_MAX) {
            throw new InvalidArgumentException("lng out of range: {$lng}");
        }
    }
}
