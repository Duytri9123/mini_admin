<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * RolesAndPermissionsSeeder — create user / moderator / admin roles plus the
 * moderation permissions, and wire the privilege monotonicity admin ⊇ moderator
 * ⊇ user (design 8, Requirement 1.7, 13.1).
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles/permissions before (re)seeding.
        Artisan::call('permission:cache-reset');

        $guard = 'web';

        // Permissions (design 8.1 matrix).
        $permissions = [
            'moderate.content',   // hide/remove others' content
            'resolve.reports',    // moderation queue
            'manage.locations',   // CRUD locations
            'manage.events',      // CRUD events
            'manage.communities', // CRUD communities
            'manage.users',       // assign roles, ban
            'view.analytics',     // dashboard analytics
        ];

        foreach ($permissions as $name) {
            Permission::findOrCreate($name, $guard);
        }

        // user — baseline (own content only, no extra permissions).
        $user = Role::findOrCreate('user', $guard);

        // moderator — moderation + content/locations/events/communities + analytics.
        $moderator = Role::findOrCreate('moderator', $guard);
        $moderator->syncPermissions([
            'moderate.content', 'resolve.reports', 'manage.locations',
            'manage.events', 'manage.communities', 'view.analytics',
        ]);

        // admin — everything (privilege monotonicity admin ⊇ moderator ⊇ user).
        $admin = Role::findOrCreate('admin', $guard);
        $admin->syncPermissions(Permission::all());

        Artisan::call('permission:cache-reset');
    }
}
