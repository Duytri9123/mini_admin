<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * PostController — CRUD for user posts (design 5.1, 6.3).
 *
 * Requirements: 5.1 (create), 5.2 (read), 5.3 (update), 5.4 (delete), 5.5 (moderate)
 */
class PostController extends Controller
{
    /**
     * GET /posts
     * Area feed: posts near lat/lng filtered by geohash6.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'geohash6' => 'sometimes|string|size:6',
            'community_id' => 'sometimes|integer|exists:communities,id',
            'limit' => 'sometimes|integer|min:1|max:50',
        ]);

        $query = Post::with('user:id,name,display_name,username,avatar_url', 'location:id,name,category')
            ->where('status', 'active')
            ->latest();

        if ($request->filled('geohash6')) {
            $query->where('geohash6', $request->geohash6);
        }

        if ($request->filled('community_id')) {
            $query->where('community_id', $request->community_id);
        }

        $paginator = $query->paginate($request->integer('limit', 20));

        return response()->json([
            'data' => PostResource::collection($paginator->items()),
            'meta' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * POST /posts
     * Create a new post.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'location_id'  => 'nullable|integer|exists:locations,id',
            'community_id' => 'nullable|integer|exists:communities,id',
            'type'         => 'required|in:checkin,review,video,meme,text',
            'content'      => 'nullable|string|max:2000',
            'media'        => 'nullable|array',
            'media.*'      => 'url',
            'lat'          => 'nullable|numeric|between:-90,90',
            'lng'          => 'nullable|numeric|between:-180,180',
        ]);

        $post = $request->user()->posts()->create([
            ...$data,
            'status' => 'active',
        ]);

        $post->load('user:id,name,display_name,username,avatar_url', 'location:id,name,category');

        return response()->json(['data' => PostResource::make($post)], 201);
    }

    /**
     * GET /posts/{post}
     * Single post detail with comments.
     */
    public function show(Post $post): JsonResponse
    {
        if ($post->status === 'removed') {
            return response()->json(['message' => 'Bài viết không tồn tại.'], 404);
        }

        $post->load(
            'user:id,name,display_name,username,avatar_url',
            'location:id,name,category',
            'comments.user:id,name,username,avatar_url',
        );

        return response()->json(['data' => PostResource::make($post)]);
    }

    /**
     * PUT /posts/{post}
     * Update own post.
     */
    public function update(Request $request, Post $post): JsonResponse
    {
        $this->authorize('update', $post);

        $data = $request->validate([
            'content' => 'sometimes|string|max:2000',
            'media'   => 'sometimes|array',
            'media.*' => 'url',
        ]);

        $post->update($data);

        return response()->json(['data' => $post]);
    }

    /**
     * DELETE /posts/{post}
     * Soft-delete own post (or moderator removes).
     */
    public function destroy(Request $request, Post $post): JsonResponse
    {
        $this->authorize('delete', $post);

        $post->delete();

        return response()->json(['message' => 'Đã xóa bài viết.']);
    }

    /**
     * PATCH /posts/{post}/moderate
     * Moderator/admin: hide or remove a post.
     */
    public function moderate(Request $request, Post $post): JsonResponse
    {
        Gate::authorize('moderate');

        $data = $request->validate([
            'status' => 'required|in:active,hidden,removed',
        ]);

        $post->update(['status' => $data['status']]);

        return response()->json(['data' => $post]);
    }
}
