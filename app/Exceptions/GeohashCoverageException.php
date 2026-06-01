<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown by GeohashService::coverBbox when covering a viewport bbox at the
 * requested precision would exceed the allowed cell cap (maxCells).
 *
 * Mirrors the mobile `GeohashCoverageError` (geohash.util.ts) so client and
 * server share identical precision-fallback semantics: the caller catches this
 * and retries coverBbox at a lower precision (design §11.1).
 *
 * Requirements: 4.5, 2.5
 */
final class GeohashCoverageException extends RuntimeException
{
    public function __construct(
        public readonly int $required,
        public readonly int $maxCells,
        public readonly int $precision,
    ) {
        parent::__construct(
            "GeohashService::coverBbox: cover needs {$required} cells at precision "
                ."{$precision} which exceeds maxCells={$maxCells}; reduce precision"
        );
    }
}
