<?php

namespace App\Events;

use App\Models\Post;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * NewFeedItem — a new post for an area's local feed (design 7.1).
 *
 * Broadcast as `.NewFeedItem` on the PUBLIC `area.{geohash}` channel so the
 * client prepends the new item to the relevant feed (Requirement 5.4).
 *
 * Privacy (Requirement 16.3): the payload is a feed-card summary keyed to the
 * coarse area cell — it intentionally carries no raw user coordinates on this
 * public channel.
 *
 * Requirements: 5.4, 16.3
 * Design: 7.1 Realtime Event Contracts, 3.1 Channels
 */
class NewFeedItem implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** uuid for client idempotency (design 3.3). */
    public readonly string $id;

    /** ISO8601 creation timestamp. */
    public readonly string $createdAt;

    /**
     * @param  string  $geohash  Coarse area cell for the feed (channel target).
     * @param  int  $postId  Underlying post id.
     * @param  string  $type  checkin|review|video|meme|text.
     * @param  string  $authorName  Display name of the author.
     * @param  string  $authorAvatar  Author avatar URL.
     * @param  string  $excerpt  Short text preview.
     * @param  string|null  $thumbnailUrl  Optional media thumbnail.
     * @param  string|null  $locationName  Optional location label.
     */
    public function __construct(
        public readonly string $geohash,
        public readonly int $postId,
        public readonly string $type,
        public readonly string $authorName,
        public readonly string $authorAvatar,
        public readonly string $excerpt,
        public readonly ?string $thumbnailUrl = null,
        public readonly ?string $locationName = null,
        ?string $id = null,
        ?string $createdAt = null,
    ) {
        $this->id = $id ?? (string) Str::uuid();
        $this->createdAt = $createdAt ?? now()->toIso8601String();
    }

    /**
     * Build the event from a persisted Post + its coarse area geohash.
     */
    public static function fromPost(Post $post, string $geohash): self
    {
        $author = $post->user;

        return new self(
            geohash: $geohash,
            postId: (int) $post->id,
            type: (string) $post->type,
            authorName: (string) ($author->display_name ?? $author->username ?? ''),
            authorAvatar: (string) ($author->avatar_url ?? ''),
            excerpt: Str::limit((string) $post->content, 140),
            thumbnailUrl: is_array($post->media) ? ($post->media[0] ?? null) : null,
            locationName: $post->location?->name,
            createdAt: $post->created_at?->toIso8601String(),
        );
    }

    /**
     * Public area channel for the coarse geohash cell.
     */
    public function broadcastOn(): Channel
    {
        return new Channel('area.'.$this->geohash);
    }

    /**
     * Client listens via Echo as `.NewFeedItem`.
     */
    public function broadcastAs(): string
    {
        return 'NewFeedItem';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $payload = [
            'id' => $this->id,
            'postId' => $this->postId,
            'type' => $this->type,
            'authorName' => $this->authorName,
            'authorAvatar' => $this->authorAvatar,
            'excerpt' => $this->excerpt,
            'createdAt' => $this->createdAt,
        ];

        if ($this->thumbnailUrl !== null) {
            $payload['thumbnailUrl'] = $this->thumbnailUrl;
        }

        if ($this->locationName !== null) {
            $payload['locationName'] = $this->locationName;
        }

        return $payload;
    }
}
