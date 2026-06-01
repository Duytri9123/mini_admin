<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * UserController — public profile and location update (design 5.1, 6.1).
 *
 * Requirements: 1.4 (profile), 2.2 (location update)
 */
class UserController extends Controller
{
    /**
     * GET /users/{user}
     * Public profile.
     */
    public function show(User $user): JsonResponse
    {
        $user->loadCount(['posts', 'checkins', 'stories']);

        return UserResource::make($user)->response();
    }

    /**
     * PUT /users/me
     * Update own profile (display_name, avatar_url, username).
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'display_name' => 'sometimes|string|max:100',
            'avatar_url'   => 'sometimes|url',
            'username'     => 'sometimes|string|max:50|unique:users,username,' . $request->user()->id,
        ]);

        $request->user()->update($data);

        return UserResource::make($request->user()->fresh())->response();
    }

    /**
     * POST /users/me/location
     * Update the authenticated user's last known position.
     */
    public function updateLocation(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ]);

        $request->user()->forceFill([
            'last_lat'       => $data['lat'],
            'last_lng'       => $data['lng'],
            'last_active_at' => now(),
        ])->save();

        return response()->json(['message' => 'Đã cập nhật vị trí.']);
    }
}
