<?php

namespace App\Services;

use App\Exceptions\GeohashCoverageException;
use InvalidArgumentException;

/**
 * GeohashService — encode coordinates to geohash + viewport cover (design 11.1).
 *
 * Pure, deterministic geospatial helpers used by observers (geohash columns),
 * the HeatmapAggregator (bucket keys) and the map endpoints (viewport cover).
 *
 * Mirrors the frontend `geohash.util.ts` so client and server bucket identically
 * (single source of truth — design 4.1). encode/bounds/coverBbox produce the same
 * results on both stacks, including the coverBbox grid-index algorithm and the
 * maxCells precision-fallback contract.
 *
 * Requirements: 4.1, 4.5, 2.5
 * Design: 11.1 GeohashService
 */
final class GeohashService
{
    private const BASE32 = '0123456789bcdefghjkmnpqrstuvwxyz';

    /** Minimum / maximum supported geohash precision (string length). */
    private const MIN_PRECISION = 1;

    private const MAX_PRECISION = 12;

    /** Valid world coordinate ranges. */
    private const LAT_MIN = -90.0;

    private const LAT_MAX = 90.0;

    private const LNG_MIN = -180.0;

    private const LNG_MAX = 180.0;

    /**
     * Encode (lat,lng) into a geohash of length $precision.
     *
     * Pre:  -90 <= lat <= 90, -180 <= lng <= 180, 1 <= precision <= 12
     * Post: strlen(result) === precision, every char in BASE32, the point lies
     *       inside bounds(result), and a lower precision is a prefix of a higher
     *       one (prefix monotonicity — same deterministic subdivision).
     */
    public function encode(float $lat, float $lng, int $precision): string
    {
        $this->assertLatLng($lat, $lng);
        $this->assertPrecision($precision);

        $latRange = [-90.0, 90.0];
        $lngRange = [-180.0, 180.0];

        $bits = 0;
        $bit = 0;
        $evenBit = true;
        $hash = '';

        while (strlen($hash) < $precision) {
            if ($evenBit) {
                // bisect longitude
                $mid = ($lngRange[0] + $lngRange[1]) / 2;
                if ($lng >= $mid) {
                    $bits = ($bits << 1) | 1;
                    $lngRange[0] = $mid;
                } else {
                    $bits = ($bits << 1);
                    $lngRange[1] = $mid;
                }
            } else {
                // bisect latitude
                $mid = ($latRange[0] + $latRange[1]) / 2;
                if ($lat >= $mid) {
                    $bits = ($bits << 1) | 1;
                    $latRange[0] = $mid;
                } else {
                    $bits = ($bits << 1);
                    $latRange[1] = $mid;
                }
            }

            $evenBit = ! $evenBit;
            $bit++;

            if ($bit === 5) {
                $hash .= self::BASE32[$bits];
                $bits = 0;
                $bit = 0;
            }
        }

        return $hash;
    }

    /**
     * Return the bounding box [minLat, minLng, maxLat, maxLng] of a geohash cell.
     *
     * Post: the cell's original point always lies within the returned bbox.
     */
    public function bounds(string $hash): array
    {
        if ($hash === '') {
            throw new InvalidArgumentException('hash must be a non-empty string');
        }

        $latRange = [-90.0, 90.0];
        $lngRange = [-180.0, 180.0];
        $evenBit = true;

        $len = strlen($hash);
        for ($i = 0; $i < $len; $i++) {
            $char = $hash[$i];
            $idx = strpos(self::BASE32, $char);
            if ($idx === false) {
                throw new InvalidArgumentException("invalid geohash char: {$char}");
            }

            for ($n = 4; $n >= 0; $n--) {
                $bitN = ($idx >> $n) & 1;
                if ($evenBit) {
                    $mid = ($lngRange[0] + $lngRange[1]) / 2;
                    if ($bitN === 1) {
                        $lngRange[0] = $mid;
                    } else {
                        $lngRange[1] = $mid;
                    }
                } else {
                    $mid = ($latRange[0] + $latRange[1]) / 2;
                    if ($bitN === 1) {
                        $latRange[0] = $mid;
                    } else {
                        $latRange[1] = $mid;
                    }
                }
                $evenBit = ! $evenBit;
            }
        }

        return [$latRange[0], $lngRange[0], $latRange[1], $lngRange[1]];
    }

    /**
     * List the geohash cells (at $precision) covering a viewport bbox.
     *
     * Geohash cells at a fixed precision form a uniform grid aligned to the
     * world origin, so we compute the covering cell-index range directly and
     * sample each cell's interior centre to obtain its geohash. This guarantees
     * full coverage (design Property 4): the union of bounds(cell) over the
     * result contains every point of the input bbox. This mirrors the mobile
     * `geohash.util.ts` coverBbox exactly (single source of truth).
     *
     * @param  array  $bbox  [minLat, minLng, maxLat, maxLng]
     * Pre:  minLat <= maxLat, minLng <= maxLng (within world ranges);
     *       1 <= precision <= 12; maxCells >= 1
     * Post: union of bounds(each hash) covers the whole input bbox;
     *       count(result) <= maxCells, otherwise throws GeohashCoverageException
     *       so the caller can lower the precision (design §11.1)
     *
     * @return string[]
     *
     * @throws GeohashCoverageException when the cover would exceed $maxCells.
     */
    public function coverBbox(array $bbox, int $precision, int $maxCells): array
    {
        $this->assertBbox($bbox);
        $this->assertPrecision($precision);
        if ($maxCells < 1) {
            throw new InvalidArgumentException("maxCells must be >= 1, got {$maxCells}");
        }

        [$minLatRaw, $minLngRaw, $maxLatRaw, $maxLngRaw] = $bbox;

        // Clamp the requested bbox to the valid world rectangle.
        $minLat = $this->clamp($minLatRaw, self::LAT_MIN, self::LAT_MAX);
        $maxLat = $this->clamp($maxLatRaw, self::LAT_MIN, self::LAT_MAX);
        $minLng = $this->clamp($minLngRaw, self::LNG_MIN, self::LNG_MAX);
        $maxLng = $this->clamp($maxLngRaw, self::LNG_MIN, self::LNG_MAX);

        // Bit budget: even bits encode longitude, odd bits encode latitude.
        $totalBits = 5 * $precision;
        $lngBits = (int) ceil($totalBits / 2);
        $latBits = (int) floor($totalBits / 2);
        $lngCount = 2 ** $lngBits;
        $latCount = 2 ** $latBits;
        $cellWidth = 360.0 / $lngCount;  // degrees of longitude per cell
        $cellHeight = 180.0 / $latCount; // degrees of latitude per cell

        // Covering index ranges (clamped to valid grid indices at the edges).
        $iMin = $this->clampIndex((int) floor(($minLng - self::LNG_MIN) / $cellWidth), $lngCount);
        $iMax = $this->clampIndex((int) floor(($maxLng - self::LNG_MIN) / $cellWidth), $lngCount);
        $jMin = $this->clampIndex((int) floor(($minLat - self::LAT_MIN) / $cellHeight), $latCount);
        $jMax = $this->clampIndex((int) floor(($maxLat - self::LAT_MIN) / $cellHeight), $latCount);

        $cols = $iMax - $iMin + 1;
        $rows = $jMax - $jMin + 1;
        $estimate = $cols * $rows;
        if ($estimate > $maxCells) {
            throw new GeohashCoverageException($estimate, $maxCells, $precision);
        }

        $cells = [];
        $seen = [];
        for ($j = $jMin; $j <= $jMax; $j++) {
            // Sample the cell-row centre to stay safely interior (avoids
            // boundary float ambiguity when encoding).
            $lat = self::LAT_MIN + ($j + 0.5) * $cellHeight;
            for ($i = $iMin; $i <= $iMax; $i++) {
                $lng = self::LNG_MIN + ($i + 0.5) * $cellWidth;
                $hash = $this->encode($lat, $lng, $precision);
                if (! isset($seen[$hash])) {
                    $seen[$hash] = true;
                    $cells[] = $hash;
                }
            }
        }

        return $cells;
    }

    /** Convenience: coarse-prefix a geohash6 down to N chars (e.g. geohash5). */
    public function prefix(string $hash, int $length): string
    {
        return substr($hash, 0, $length);
    }

    // ── internal helpers (pure) ──────────────────────────────────────────────

    private function clamp(float $value, float $lo, float $hi): float
    {
        return min(max($value, $lo), $hi);
    }

    /** Clamp a grid index into the valid [0, count - 1] range. */
    private function clampIndex(int $index, int $count): int
    {
        if ($index < 0) {
            return 0;
        }
        if ($index > $count - 1) {
            return $count - 1;
        }

        return $index;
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

    private function assertPrecision(int $precision): void
    {
        if ($precision < self::MIN_PRECISION || $precision > self::MAX_PRECISION) {
            throw new InvalidArgumentException("precision out of range: {$precision}");
        }
    }

    /** @param  array  $bbox  [minLat, minLng, maxLat, maxLng] */
    private function assertBbox(array $bbox): void
    {
        if (count($bbox) !== 4) {
            throw new InvalidArgumentException('bbox must be [minLat, minLng, maxLat, maxLng]');
        }
        [$minLat, $minLng, $maxLat, $maxLng] = $bbox;
        foreach ([$minLat, $minLng, $maxLat, $maxLng] as $v) {
            if (! is_numeric($v) || ! is_finite((float) $v)) {
                throw new InvalidArgumentException('bbox values must be finite numbers');
            }
        }
        if ($minLat > $maxLat || $minLng > $maxLng) {
            throw new InvalidArgumentException('invalid bbox: require minLat<=maxLat and minLng<=maxLng');
        }
    }
}
