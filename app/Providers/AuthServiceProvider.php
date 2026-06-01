<?php

namespace App\Providers;

use App\Models\Checkin;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Story;
use App\Models\User;
use App\Policies\CheckinPolicy;
use App\Policies\CommentPolicy;
use App\Policies\PostPolicy;
use App\Policies\StoryPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

/**
 * AuthServiceProvider — maps models to ownership policies and defines the
 * `moderate` gate (design 8 / 8.2).
 *
 * - Policies enforce the ownership rule: a user may mutate a resource only when
 *   `resource.user_id === auth()->id()`.
 * - The `moderate` gate grants moderator/admin the right to act on others'
 *   content (hide/remove, report handling).
 * - Privilege monotonicity (admin ⊇ moderator ⊇ user) is guaranteed by each
 *   policy's `before()` hook, which lets moderator/admin pass any ability a
 *   regular user can perform.
 *
 * Requirements: 1.7, 5.5, 13.1, 13.3
 */
class AuthServiceProvider extends ServiceProvider
{
    /**
     * Model → policy map (registered via the base provider's booting hook).
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Post::class => PostPolicy::class,
        Story::class => StoryPolicy::class,
        Checkin::class => CheckinPolicy::class,
        Comment::class => CommentPolicy::class,
    ];

    /**
     * Register policies and gates.
     */
    public function boot(): void
    {
        // Ensure the model→policy map above is active even if auto-discovery
        // naming conventions change.
        $this->registerPolicies();

        // 'moderate' gate: only moderator/admin may act on others' content —
        // used by moderation endpoints (hide/remove) and report handling.
        Gate::define('moderate', static function (User $user): bool {
            return $user->hasAnyRole(['moderator', 'admin'])
                || in_array($user->role, ['moderator', 'admin'], true);
        });
    }
}
