<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * User — account, profile and RBAC subject (design 5.1, 8).
 *
 * - Sanctum tokens for API auth (design 6.1).
 * - spatie roles/permissions (design 8).
 * - FilamentUser: only moderator/admin may enter the admin panel (design 9.1 / 10).
 */
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'username', 'phone', 'phone_verified_at', 'email', 'password',
        'display_name', 'age', 'gender', 'avatar_url', 'role', 'status',
        'last_lat', 'last_lng', 'last_geohash6', 'last_active_at',
        'community_id', 'fcm_token',
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_active_at' => 'datetime',
            'age' => 'integer',
            'last_lat' => 'float',
            'last_lng' => 'float',
            'password' => 'hashed',
        ];
    }

    /**
     * Admin panel access (design 9.1): only privileged roles enter Filament.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasAnyRole(['moderator', 'admin']) || in_array($this->role, ['moderator', 'admin'], true);
    }

    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    public function communities(): BelongsToMany
    {
        return $this->belongsToMany(Community::class, 'community_user');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function stories(): HasMany
    {
        return $this->hasMany(Story::class);
    }

    public function checkins(): HasMany
    {
        return $this->hasMany(Checkin::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(Reaction::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function sentFriendships(): HasMany
    {
        return $this->hasMany(Friendship::class, 'requester_id');
    }

    public function receivedFriendships(): HasMany
    {
        return $this->hasMany(Friendship::class, 'addressee_id');
    }

    /** Events this user created (events.created_by). */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'created_by');
    }

    /** Reports filed by this user (reports.reporter_id). */
    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'reporter_id');
    }
}
