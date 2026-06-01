<?php

namespace App\Policies;

use App\Models\Story;
use App\Models\User;

/**
 * StoryPolicy — ownership + moderation (design 8.2).
 *
 * Ownership rule: a user may delete only their own story. Moderators/admins
 * pass every ability via the `before()` hook (privilege monotonicity).
 *
 * Requirements: 1.7, 13.1, 13.3
 */
class StoryPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if ($user->hasAnyRole(['moderator', 'admin'])
            || in_array($user->role, ['moderator', 'admin'], true)) {
            return true;
        }

        return null;
    }

    public function delete(User $user, Story $story): bool
    {
        return $story->user_id === $user->id;
    }

    /** Hide/remove others' content — moderation only (handled by before()). */
    public function moderate(User $user, Story $story): bool
    {
        return false;
    }
}
