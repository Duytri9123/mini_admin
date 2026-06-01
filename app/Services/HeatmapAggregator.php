<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * HeatmapAggregator — incremental time-decay heat scoring (design 4.2, 11.2).
 *
 * Each bucket stores a single (scoreAtRef, refTs) pair instead of an event
 * history, giving O(1) updates and O(1) reads. The decay model is:
 *
 *   score(b, tNow) = Σ_i w_i · exp(-λ·(tNow − t_i))
 *   λ = ln(2) / halfLife
 *
 * Backed by the cache repository (Redis in production, array in tests) so the
 * service is fully testable. A per-category sub-score lets `dominantCategory`
 * pick the heatmap colour (design 4.3).
 *
 * Properties (PBT task 4.5 / 13.3):
 *   - Property 1: readScore monotonically decays and stays >= 0.
 *   - Property 2: addEvent is commutative & additive (order-independent).
 *
 * Requirements: 4.1, 4.2, 4.3, 4.4, 4.6
 * Design: 4.2, 11.2 HeatmapAggregator
 */
final class HeatmapAggregator
{
    public function __construct(private float $lambda) {}

    private function prefix(): string
    {
        return (string) config('rls.heatmap.redis_prefix', 'heat:');
    }

    private function catPrefix(): string
    {
        return (string) config('rls.heatmap.redis_cat_prefix', 'heatcat:');
    }

    private function rankPrefix(): string
    {
        return (string) config('rls.heatmap.redis_rank_prefix', 'heat:rank:');
    }

    /**
     * Add an activity event of $weight to a bucket at time $now.
     *
     * Pre:  weight > 0, now >= bucket.refTs
     * Post: readScore(bucket, now) increases by exactly +weight (at the same now)
     */
    public function addEvent(string $geohash6, string $category, float $weight, int $now): void
    {
        // 1) Total bucket score (incremental decay).
        $state = Cache::get($this->prefix().$geohash6);
        $scoreOld = $state['score'] ?? 0.0;
        $refTs = $state['refTs'] ?? $now;

        $decayed = $scoreOld * exp(-$this->lambda * ($now - $refTs));
        $scoreNew = $decayed + $weight;

        Cache::forever($this->prefix().$geohash6, ['score' => $scoreNew, 'refTs' => $now]);

        // 2) Per-category sub-score (same decay mechanism).
        $catKey = $this->catPrefix().$geohash6;
        $cats = Cache::get($catKey, []);
        $catState = $cats[$category] ?? ['score' => 0.0, 'refTs' => $now];
        $catDecayed = $catState['score'] * exp(-$this->lambda * ($now - $catState['refTs']));
        $cats[$category] = ['score' => $catDecayed + $weight, 'refTs' => $now];
        Cache::forever($catKey, $cats);

        // 3) Ranking sorted set keyed by geohash5 prefix (hot-areas fast read).
        $rankKey = $this->rankPrefix().substr($geohash6, 0, 5);
        $rank = Cache::get($rankKey, []);
        $rank[$geohash6] = $scoreNew;
        Cache::forever($rankKey, $rank);
    }

    /**
     * Read the decayed score of a bucket at $now.
     *
     * Post: result >= 0; decreases monotonically with (now − refTs) when no new event.
     */
    public function readScore(string $geohash6, int $now): float
    {
        $state = Cache::get($this->prefix().$geohash6);
        if ($state === null) {
            return 0.0;
        }

        $score = (float) ($state['score'] ?? 0.0);
        $refTs = (int) ($state['refTs'] ?? $now);

        return max(0.0, $score * exp(-$this->lambda * ($now - $refTs)));
    }

    /**
     * Dominant category (largest decayed sub-score) for a bucket, or null.
     */
    public function dominantCategory(string $geohash6, int $now): ?string
    {
        $cats = Cache::get($this->catPrefix().$geohash6, []);
        if (empty($cats)) {
            return null;
        }

        $best = null;
        $bestScore = 0.0;
        foreach ($cats as $category => $state) {
            $decayed = $state['score'] * exp(-$this->lambda * ($now - $state['refTs']));
            if ($decayed > $bestScore) {
                $bestScore = $decayed;
                $best = $category;
            }
        }

        return $best;
    }

    /**
     * Top-N hottest buckets among $geohashes at $now (decayed), descending.
     *
     * @param  string[]  $geohashes
     * @return array<int, array{geohash: string, score: float, category: ?string}>
     */
    public function hotBuckets(array $geohashes, int $now, int $limit): array
    {
        $rows = [];
        foreach ($geohashes as $g) {
            $score = $this->readScore($g, $now);
            if ($score > 0) {
                $rows[] = [
                    'geohash' => $g,
                    'score' => $score,
                    'category' => $this->dominantCategory($g, $now),
                ];
            }
        }

        usort($rows, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($rows, 0, max(0, $limit));
    }
}
