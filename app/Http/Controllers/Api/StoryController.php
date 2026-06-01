<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Story;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * StoryController — ephemeral 24h stories on the map (design 5.1, 11.5).
 *
 * Requirements: 11.1 (create), 11.2 (view), 11.3 (expire), 11.5 (map display)
 */
class StoryController extends Controller
{
    /**
     * GET /stories
     * Active stories near a geohash6 cell or community.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'geohash6'     => 'sometimes|string|size:6',
            'community_id' => 'sometimes|integer|exists:communities,id',
            'limit'        => 'sometimes|integer|min:1|max:50',
        ]);

        $query = Story::active()
            ->with('user:id,name,username,avatar_url', 'location:id,name')
            ->latest();

        if ($request->filled('geohash6')) {
            $query->where('geohash6', $request->geohash6);
        }

        if ($request->filled('community_id')) {
            $query->whereHas('location', fn ($q) => $q->where('community_id', $request->community_id));
        }

        return response()->json($query->paginate($request->integer('limit', 20)));
    }

    /**
     * POST /stories
     * Upload a new story (expires in 24h via StoryObserver).
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'location_id' => 'nullable|integer|exists:locations,id',
            'media_url'   => 'required|url',
            'media_type'  => 'required|in:image,video',
            'lat'         => 'nullable|numeric|between:-90,90',
            'lng'         => 'nullable|numeric|between:-180,180',
        ]);

        $story = $request->user()->stories()->create([
            ...$data,
            'status' => 'active',
        ]);

        $story->load('user:id,name,username,avatar_url', 'location:id,name');

        return response()->json(['data' => $story], 201);
    }

    /**
     * GET /stories/{story}
     * View a single story (increments views_count).
     */
    public function show(Story $story): JsonResponse
    {
        if ($story->status === 'removed' || ($story->status === 'expired')) {
            return response()->json(['message' => 'Story không còn tồn tại.'], 404);
        }

        $story->increment('views_count');
        $story->load('user:id,name,username,avatar_url', 'location:id,name');

        return response()->json(['data' => $story]);
    }

    /**
     * DELETE /stories/{story}
     * Owner deletes their story.
     */
    public function destroy(Story $story): JsonResponse
    {
        $this->authorize('delete', $story);

        $story->delete();

        return response()->json(['message' => 'Đã xóa story.']);
    }

    /**
     * PATCH /stories/{story}/moderate
     * Moderator/admin: hide or remove a story.
     */
    public function moderate(Request $request, Story $story): JsonResponse
    {
        Gate::authorize('moderate');

        $data = $request->validate([
            'status' => 'required|in:active,expired,removed',
        ]);

        $story->update(['status' => $data['status']]);

        return response()->json(['data' => $story]);
    }
}
