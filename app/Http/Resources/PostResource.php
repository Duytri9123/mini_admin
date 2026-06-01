<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'userId' => $this->user_id,
            'author' => [
                'id' => $this->user?->id,
                'displayName' => $this->user?->display_name ?: $this->user?->name,
                'avatarUrl' => $this->user?->avatar_url,
            ],
            'locationId' => $this->location_id,
            'communityId' => $this->community_id,
            'type' => $this->type,
            'content' => $this->content ?? '',
            'media' => $this->media ?? [],
            'lat' => $this->lat,
            'lng' => $this->lng,
            'geohash6' => $this->geohash6,
            'status' => $this->status,
            'reactionsCount' => (int) $this->reactions_count,
            'commentsCount' => (int) $this->comments_count,
            'myReaction' => null,
            'createdAt' => optional($this->created_at)->toIso8601String(),
            'updatedAt' => optional($this->updated_at)->toIso8601String(),
        ];
    }
}
