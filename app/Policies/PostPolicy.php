<?php

namespace App\Policies;

use App\Models\Post;
use App\Models\User;

/**
 * PostPolicy — ownership + moderation privilege (design 8.2).
 *
 * Ownership rule: a user may mutate only their own post. Moderators/admins may
 * act on anyone's content (privilege monotonicity admin ⊇ moderator ⊇ user),
 * enforced structurally by the `before()` hook.
 *
 * Requirements: 1.7, 5.5, 13.1, 13.3
 */
class PostPolicy
{
    /**
     * Privilege monotonicity: moderator/admin may perform any ability a user
     * can. Returning null defers to the ability method for regular users.
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasAnyRole(['moderator', 'admin'])
            || in_array($user->role, ['moderator', 'admin'], true)) {
            return true;
        }

        return null;
    }

    public function update(User $user, Post $post): bool
    {
        return $post->user_id === $user->id;
    }

    public function delete(User $user, Post $post): bool
    {
        return $post->user_id === $user->id;
    }

    /** Hide/remove others' content — moderation only (handled by before()). */
    public function moderate(User $user, Post $post): bool
    {
        return false;
    }
}
