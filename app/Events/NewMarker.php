<?php

namespace App\Events;

use App\Services\GeohashService;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * NewMarker — a new map marker appeared in a coarse area cell (design 7.1).
 *
 * Broadcast as `.NewMarker` on the PUBLIC `area.{geohash}` channel so every
 * client viewing that cell adds/updates the marker without a full reload
 * (Requirement 3.6).
 *
 * Privacy (Requirement 16.3): public area channels MUST carry only coarse
 * geohash-cell activity, never raw user coordinates. This event therefore
 * snaps the broadcast lat/lng to the CENTRE of its geohash cell — even if a
 * producer passes a raw GPS fix, only the coarse cell-derived coordinate ever
 * leaves the server. The payload shape still matches design §7 (lat/lng are
 * present) so the existing client `NewMarkerEvent` interface is unchanged.
 *
 * Requirements: 3.6, 16.3
 * Design: 7.1 Realtime Event Contracts, 3.1 Channels
 */
class NewMarker implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** uuid for client idempotency (design 3.3). */
    public readonly string $id;

    /** ISO8601 creation timestamp. */
    public readonly string $createdAt;

    /**
     * @param  string  $geohash  Coarse area geohash (channel target + coordinate snapping).
     * @param  string  $markerId  Stable marker identity for upsert on the client.
     * @param  string  $type  food|cafe|event|hot_area|campus|user|post.
     * @param  float  $lat  Source latitude (will be coarsened to the cell centre).
     * @param  float  $lng  Source longitude (will be coarsened to the cell centre).
     * @param  string  $thumbnailUrl  Marker image (place photo / avatar / post thumb).
     * @param  string|null  $label  Optional marker label.
     * @param  array{kind:string,value:string}|null  $badge  Optional countdown/count badge.
     */
    public function __construct(
        public readonly string $geohash,
        public readonly string $markerId,
        public readonly string $type,
        public readonly float $lat,
        public readonly float $lng,
        public readonly string $thumbnailUrl,
        public readonly ?string $label = null,
        public readonly ?array $badge = null,
        ?string $id = null,
        ?string $createdAt = null,
    ) {
        $this->id = $id ?? (string) Str::uuid();
        $this->createdAt = $createdAt ?? now()->toIso8601String();
    }

    /**
     * Public area channel for the coarse geohash cell.
     *
     * @return Channel
     */
    public function broadcastOn(): Channel
    {
        return new Channel('area.'.$this->geohash);
    }

    /**
     * Client listens via Echo as `.NewMarker`.
     */
    public function broadcastAs(): string
    {
        return 'NewMarker';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        [$lat, $lng] = $this->coarseLatLng();

        $payload = [
            'id' => $this->id,
            'markerId' => $this->markerId,
            'type' => $this->type,
            'lat' => $lat,
            'lng' => $lng,
            'thumbnailUrl' => $this->thumbnailUrl,
            'createdAt' => $this->createdAt,
        ];

        if ($this->label !== null) {
            $payload['label'] = $this->label;
        }

        if ($this->badge !== null) {
            $payload['badge'] = $this->badge;
        }

        return $payload;
    }

    /**
     * Snap the source coordinate to the centre of its geohash cell so the
     * public broadcast carries only coarse, cell-level position (Req 16.3).
     *
     * @return array{0: float, 1: float} [lat, lng]
     */
    private function coarseLatLng(): array
    {
        [$minLat, $minLng, $maxLat, $maxLng] = app(GeohashService::class)->bounds($this->geohash);

        return [
            ($minLat + $maxLat) / 2,
            ($minLng + $maxLng) / 2,
        ];
    }
}
