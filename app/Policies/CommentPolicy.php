<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;

/**
 * CommentPolicy — ownership + moderation (design 8.2).
 *
 * Ownership rule: a user may mutate only their own comment. Moderators/admins
 * pass every ability via the `before()` hook (privilege monotonicity).
 *
 * Requirements: 1.7, 5.5, 13.1, 13.3
 */
class CommentPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasAnyRole(['moderator', 'admin'])
            || in_array($user->role, ['moderator', 'admin'], true)) {
            return true;
        }

        return null;
    }

    public function update(User $user, Comment $comment): bool
    {
        return $comment->user_id === $user->id;
    }

    public function delete(User $user, Comment $comment): bool
    {
        return $comment->user_id === $user->id;
    }

    /** Hide/remove others' content — moderation only (handled by before()). */
    public function moderate(User $user, Comment $comment): bool
    {
        return false;
    }
}
