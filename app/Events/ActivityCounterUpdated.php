<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * ActivityCounterUpdated — live activity counter delta for a coarse cell (design 7.1).
 *
 * Broadcast as `.ActivityCounterUpdated` on the PUBLIC `area.{geohash}` channel
 * (typically debounced ~1s — design 3.3) so the client updates the displayed
 * counter to the broadcast value (Requirement 4.7).
 *
 * Privacy (Requirement 16.3): the payload carries only the coarse `geohash6`
 * cell plus aggregate scores — no raw user coordinates ever appear on this
 * public channel.
 *
 * Requirements: 4.7, 16.3
 * Design: 7.1 Realtime Event Contracts, 3.1 Channels, 3.3 Backpressure
 */
class ActivityCounterUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** uuid for client idempotency (design 3.3). */
    public readonly string $id;

    /**
     * @param  string  $geohash6  Coarse cell whose counter changed (channel target).
     * @param  int  $activeCount  Activity count in the recent window (never negative).
     * @param  float  $heatScore  Decayed heat score for the cell.
     * @param  string|null  $category  food|cafe|event|nightlife|trend|null (dominant).
     */
    public function __construct(
        public readonly string $geohash6,
        public readonly int $activeCount,
        public readonly float $heatScore,
        public readonly ?string $category = null,
        ?string $id = null,
    ) {
        $this->id = $id ?? (string) Str::uuid();
    }

    /**
     * Public area channel for the coarse geohash cell.
     */
    public function broadcastOn(): Channel
    {
        return new Channel('area.'.$this->geohash6);
    }

    /**
     * Client listens via Echo as `.ActivityCounterUpdated`.
     */
    public function broadcastAs(): string
    {
        return 'ActivityCounterUpdated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->id,
            'geohash6' => $this->geohash6,
            'activeCount' => max(0, $this->activeCount),
            'heatScore' => $this->heatScore,
            'category' => $this->category,
        ];
    }
}
