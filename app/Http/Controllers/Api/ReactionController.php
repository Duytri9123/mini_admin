<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\Story;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ReactionController — toggle reactions on posts / stories / comments (design 5.1).
 *
 * One reaction per user per target (Requirement 5.5).
 * Supported types: like, love, fire, wow.
 */
class ReactionController extends Controller
{
    /** POST /posts/{post}/reactions — set the current user's reaction on a post. */
    public function reactPost(Request $request, Post $post): JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|in:like,love,fire,wow',
        ]);

        $existing = Reaction::where([
            'user_id' => $request->user()->id,
            'reactable_type' => $post->getMorphClass(),
            'reactable_id' => $post->id,
        ])->first();

        if ($existing) {
            $existing->update(['type' => $data['type']]);

            return response()->json(['data' => $existing]);
        }

        $reaction = Reaction::create([
            'user_id' => $request->user()->id,
            'reactable_type' => $post->getMorphClass(),
            'reactable_id' => $post->id,
            'type' => $data['type'],
        ]);

        $post->increment('reactions_count');

        return response()->json(['data' => $reaction], 201);
    }

    /** DELETE /posts/{post}/reactions — remove the current user's reaction. */
    public function removePostReaction(Request $request, Post $post): JsonResponse
    {
        $existing = Reaction::where([
            'user_id' => $request->user()->id,
            'reactable_type' => $post->getMorphClass(),
            'reactable_id' => $post->id,
        ])->first();

        if (! $existing) {
            return response()->json(['data' => null]);
        }

        $existing->delete();
        if ((int) $post->reactions_count > 0) {
            $post->decrement('reactions_count');
        }

        return response()->json(['data' => null]);
    }

    /**
     * POST /reactions
     * Toggle a reaction on a reactable target.
     * Body: { reactable_type: 'post'|'story'|'comment', reactable_id: int, type: 'like'|'love'|'fire'|'wow' }
     *
     * - If no reaction exists → create it.
     * - If same type exists → remove it (toggle off).
     * - If different type exists → update it.
     */
    public function toggle(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reactable_type' => 'required|in:post,story,comment',
            'reactable_id'   => 'required|integer',
            'type'           => 'required|in:like,love,fire,wow',
        ]);

        $modelClass = match ($data['reactable_type']) {
            'post'    => Post::class,
            'story'   => Story::class,
            'comment' => Comment::class,
        };

        /** @var Model $target */
        $target = $modelClass::findOrFail($data['reactable_id']);

        $existing = Reaction::where([
            'user_id'        => $request->user()->id,
            'reactable_type' => $target->getMorphClass(),
            'reactable_id'   => $target->id,
        ])->first();

        if ($existing) {
            if ($existing->type === $data['type']) {
                // Toggle off — remove reaction.
                $existing->delete();
                $this->adjustCounter($target, -1);

                return response()->json(['data' => null, 'toggled' => false]);
            }

            // Switch reaction type.
            $existing->update(['type' => $data['type']]);

            return response()->json(['data' => $existing, 'toggled' => true]);
        }

        $reaction = Reaction::create([
            'user_id'        => $request->user()->id,
            'reactable_type' => $target->getMorphClass(),
            'reactable_id'   => $target->id,
            'type'           => $data['type'],
        ]);

        $this->adjustCounter($target, 1);

        return response()->json(['data' => $reaction, 'toggled' => true], 201);
    }

    /** Adjust the denormalized reactions_count on Post/Story if the column exists. */
    private function adjustCounter(Model $target, int $delta): void
    {
        if ($target instanceof Post || $target instanceof Story) {
            if ($delta > 0) {
                $target->increment('reactions_count', $delta);
            } elseif ((int) $target->reactions_count > 0) {
                $target->decrement('reactions_count', abs($delta));
            }
        }
    }
}
