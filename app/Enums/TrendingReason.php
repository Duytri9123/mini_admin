<?php

namespace App\Enums;

/**
 * TrendingReason — why a spot is surfaced in the trending / hot-places list.
 *
 * Each trending spot is annotated with exactly one reason (req 6.4). The
 * RankingService assigns the reason by priority (highest first):
 *
 *   1. Event   — an active/imminent event is happening at the spot (categorical).
 *   2. Crowded — the decayed heat score is at/above the "very hot" threshold
 *                (sustained high activity — design 4.3 HOT_THRESHOLD).
 *   3. Viral   — the score is rising rapidly (velocity over the last recompute
 *                window exceeds the viral threshold) but is not yet "crowded".
 *   4. Rising  — default: positive activity / gentle upward trend.
 *
 * Requirements: 6.4, 6.5, 11.2
 * Design: 4.3 heatmap colour, 4.4 hot areas, 6.5 Trending.
 */
enum TrendingReason: string
{
    case Crowded = 'crowded';
    case Viral = 'viral';
    case Event = 'event';
    case Rising = 'rising';
}
