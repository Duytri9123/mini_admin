<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * CommentController — threaded comments on posts (design 5.1).
 *
 * Requirements: 5.1 (comment), 5.5 (ownership), 13.1 (moderation)
 */
class CommentController extends Controller
{
    /**
     * GET /posts/{post}/comments
     * Top-level comments with first-level replies.
     */
    public function index(Post $post): JsonResponse
    {
        $comments = $post->comments()
            ->whereNull('parent_id')
            ->where('status', 'active')
            ->with([
                'user:id,name,username,avatar_url',
                'replies' => fn ($q) => $q->where('status', 'active')
                    ->with('user:id,name,username,avatar_url'),
            ])
            ->latest()
            ->paginate(30);

        return response()->json($comments);
    }

    /**
     * POST /posts/{post}/comments
     * Add a comment (or reply when parent_id is provided).
     */
    public function store(Request $request, Post $post): JsonResponse
    {
        $data = $request->validate([
            'content'   => 'required|string|max:1000',
            'parent_id' => 'nullable|integer|exists:comments,id',
        ]);

        $comment = $post->comments()->create([
            'user_id'   => $request->user()->id,
            'parent_id' => $data['parent_id'] ?? null,
            'content'   => $data['content'],
            'status'    => 'active',
        ]);

        // Increment denormalized counter on the post.
        $post->increment('comments_count');

        $comment->load('user:id,name,username,avatar_url');

        return response()->json(['data' => $comment], 201);
    }

    /**
     * PUT /comments/{comment}
     * Edit own comment.
     */
    public function update(Request $request, Comment $comment): JsonResponse
    {
        $this->authorize('update', $comment);

        $data = $request->validate([
            'content' => 'required|string|max:1000',
        ]);

        $comment->update($data);

        return response()->json(['data' => $comment]);
    }

    /**
     * DELETE /comments/{comment}
     * Soft-delete own comment.
     */
    public function destroy(Comment $comment): JsonResponse
    {
        $this->authorize('delete', $comment);

        $comment->delete();

        return response()->json(['message' => 'Đã xóa bình luận.']);
    }

    /**
     * PATCH /comments/{comment}/moderate
     * Moderator/admin: hide or remove a comment.
     */
    public function moderate(Request $request, Comment $comment): JsonResponse
    {
        Gate::authorize('moderate');

        $data = $request->validate([
            'status' => 'required|in:active,hidden,removed',
        ]);

        $comment->update(['status' => $data['status']]);

        return response()->json(['data' => $comment]);
    }
}
