<?php

namespace App\Filament\Support;

use App\Models\User;

final class AdminAccess
{
    /**
     * @param  array<int, string>  $roles
     */
    public static function hasRole(array $roles): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return $user->hasAnyRole($roles) || in_array($user->role, $roles, true);
    }

    public static function canModerate(): bool
    {
        return self::hasRole(['moderator', 'admin']);
    }

    public static function canAdmin(): bool
    {
        return self::hasRole(['admin']);
    }
}
