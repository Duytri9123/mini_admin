<?php

namespace Tests\Feature;

use App\Models\Checkin;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Story;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Verifies the ownership rule, privilege monotonicity, and the `moderate` gate
 * registered in AuthServiceProvider (design 8 / 8.2).
 *
 * Requirements: 1.7, 5.5, 13.1, 13.3
 */
class PolicyAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['user', 'moderator', 'admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $user->assignRole($role);

        return $user;
    }

    public function test_owner_can_mutate_own_post_but_other_user_cannot(): void
    {
        $owner = $this->userWithRole('user');
        $stranger = $this->userWithRole('user');
        $post = new Post(['user_id' => $owner->id]);

        $this->assertTrue(Gate::forUser($owner)->allows('update', $post));
        $this->assertTrue(Gate::forUser($owner)->allows('delete', $post));

        $this->assertFalse(Gate::forUser($stranger)->allows('update', $post));
        $this->assertFalse(Gate::forUser($stranger)->allows('delete', $post));
    }

    public function test_moderator_and_admin_can_moderate_others_content(): void
    {
        $owner = $this->userWithRole('user');
        $moderator = $this->userWithRole('moderator');
        $admin = $this->userWithRole('admin');

        $post = new Post(['user_id' => $owner->id]);

        // Privilege monotonicity: staff pass ownership-gated abilities too.
        $this->assertTrue(Gate::forUser($moderator)->allows('update', $post));
        $this->assertTrue(Gate::forUser($moderator)->allows('delete', $post));
        $this->assertTrue(Gate::forUser($admin)->allows('delete', $post));

        // The explicit moderation ability is staff-only.
        $this->assertTrue(Gate::forUser($moderator)->allows('moderate', $post));
        $this->assertTrue(Gate::forUser($admin)->allows('moderate', $post));
    }

    public function test_regular_user_cannot_moderate_others_content(): void
    {
        $owner = $this->userWithRole('user');
        $stranger = $this->userWithRole('user');
        $post = new Post(['user_id' => $owner->id]);

        $this->assertFalse(Gate::forUser($stranger)->allows('moderate', $post));
        // Even the owner has no special "moderate" privilege over their own post.
        $this->assertFalse(Gate::forUser($owner)->allows('moderate', $post));
    }

    public function test_moderate_gate_grants_only_staff(): void
    {
        $this->assertFalse(Gate::forUser($this->userWithRole('user'))->allows('moderate'));
        $this->assertTrue(Gate::forUser($this->userWithRole('moderator'))->allows('moderate'));
        $this->assertTrue(Gate::forUser($this->userWithRole('admin'))->allows('moderate'));
    }

    public function test_ownership_rule_applies_to_story_checkin_and_comment(): void
    {
        $owner = $this->userWithRole('user');
        $stranger = $this->userWithRole('user');
        $moderator = $this->userWithRole('moderator');

        $story = new Story(['user_id' => $owner->id]);
        $checkin = new Checkin(['user_id' => $owner->id]);
        $comment = new Comment(['user_id' => $owner->id]);

        // Owner may delete/update their own; stranger may not.
        $this->assertTrue(Gate::forUser($owner)->allows('delete', $story));
        $this->assertFalse(Gate::forUser($stranger)->allows('delete', $story));

        $this->assertTrue(Gate::forUser($owner)->allows('delete', $checkin));
        $this->assertFalse(Gate::forUser($stranger)->allows('delete', $checkin));

        $this->assertTrue(Gate::forUser($owner)->allows('update', $comment));
        $this->assertFalse(Gate::forUser($stranger)->allows('update', $comment));

        // Moderator overrides ownership on every resource (monotonicity).
        $this->assertTrue(Gate::forUser($moderator)->allows('delete', $story));
        $this->assertTrue(Gate::forUser($moderator)->allows('delete', $checkin));
        $this->assertTrue(Gate::forUser($moderator)->allows('update', $comment));
        $this->assertTrue(Gate::forUser($moderator)->allows('moderate', $comment));
    }
}
