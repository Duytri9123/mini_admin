<?php

namespace App\Events;

use App\Models\Notification;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * NotificationReceived — a realtime inbox notification for one user (design 7.3).
 *
 * Broadcast as `.NotificationReceived` on the PRIVATE `private-user.{userId}`
 * channel (Requirement 9.2). The channel is authorized server-side via Sanctum
 * at /api/broadcasting/auth (routes/channels.php — Requirement 9.3), so the
 * payload is delivered only to its owner. This is the one event that is allowed
 * to carry user-scoped deep-link data because it is NOT a public channel.
 *
 * Requirements: 9.2
 * Design: 7.3 Realtime Event Contracts, 3.1 Channels
 */
class NotificationReceived implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** uuid for client idempotency (design 3.3). */
    public readonly string $id;

    /** ISO8601 creation timestamp. */
    public readonly string $createdAt;

    /**
     * @param  int  $userId  Recipient user id (private channel target).
     * @param  string  $type  hot_area|friend_checkin|nearby_event|trending.
     * @param  string  $title  Notification title.
     * @param  string  $body  Notification body.
     * @param  array<string, mixed>  $data  Deep-link payload (locationId, eventId, ...).
     */
    public function __construct(
        public readonly int $userId,
        public readonly string $type,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
        ?string $id = null,
        ?string $createdAt = null,
    ) {
        $this->id = $id ?? (string) Str::uuid();
        $this->createdAt = $createdAt ?? now()->toIso8601String();
    }

    /**
     * Build the event from a persisted Notification model.
     */
    public static function fromModel(Notification $notification): self
    {
        $data = is_array($notification->data) ? $notification->data : [];

        return new self(
            userId: (int) $notification->user_id,
            type: (string) $notification->type,
            title: (string) ($data['title'] ?? ''),
            body: (string) ($data['body'] ?? ''),
            data: $data,
            createdAt: $notification->created_at?->toIso8601String(),
        );
    }

    /**
     * Private per-user channel (resolves to `private-user.{userId}`).
     */
    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('user.'.$this->userId);
    }

    /**
     * Client listens via Echo as `.NotificationReceived`.
     */
    public function broadcastAs(): string
    {
        return 'NotificationReceived';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'data' => $this->data,
            'createdAt' => $this->createdAt,
        ];
    }
}
