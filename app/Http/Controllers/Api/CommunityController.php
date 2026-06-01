<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Community;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * CommunityController — campus/neighborhood groups (design 5.1).
 *
 * Requirements: 6.1 (list), 6.2 (join/leave), 6.3 (feed)
 */
class CommunityController extends Controller
{
    /**
     * GET /communities
     * List all communities.
     */
    public function index(): JsonResponse
    {
        $communities = Community::withCount('members')->get();

        return response()->json(['data' => $communities]);
    }

    /**
     * GET /communities/{community}
     * Single community detail.
     */
    public function show(Community $community): JsonResponse
    {
        $community->loadCount(['members', 'posts', 'events']);

        return response()->json(['data' => $community]);
    }

    /**
     * POST /communities/{community}/join
     * Join a community.
     */
    public function join(Request $request, Community $community): JsonResponse
    {
        $user = $request->user();

        if ($user->communities()->where('community_id', $community->id)->exists()) {
            return response()->json(['message' => 'Bạn đã là thành viên.'], 422);
        }

        $user->communities()->attach($community->id, ['role' => 'member']);

        // Set as primary community if user has none.
        if (! $user->community_id) {
            $user->forceFill(['community_id' => $community->id])->save();
        }

        return response()->json(['message' => 'Đã tham gia cộng đồng.']);
    }

    /**
     * DELETE /communities/{community}/leave
     * Leave a community.
     */
    public function leave(Request $request, Community $community): JsonResponse
    {
        $request->user()->communities()->detach($community->id);

        return response()->json(['message' => 'Đã rời cộng đồng.']);
    }

    /**
     * GET /communities/{community}/feed
     * Posts in this community.
     */
    public function feed(Request $request, Community $community): JsonResponse
    {
        $posts = $community->posts()
            ->with('user:id,name,username,avatar_url', 'location:id,name,category')
            ->where('status', 'active')
            ->latest()
            ->paginate($request->integer('limit', 20));

        return response()->json($posts);
    }
}
