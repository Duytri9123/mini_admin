<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * UserResource — public user representation (design 6.1).
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'phone' => $this->phone,
            'phoneVerifiedAt' => optional($this->phone_verified_at)->toIso8601String(),
            'email' => $this->email,
            'displayName' => $this->display_name,
            'age' => $this->age,
            'gender' => $this->gender,
            'avatarUrl' => $this->avatar_url,
            'role' => $this->role,
            'roles' => $this->getRoleNames(),
            'status' => $this->status,
            'communityId' => $this->community_id,
            'lastActiveAt' => optional($this->last_active_at)->toIso8601String(),
            'createdAt' => optional($this->created_at)->toIso8601String(),
        ];
    }
}
