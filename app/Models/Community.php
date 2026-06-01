<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Community — campus / neighborhood group (design 5.1).
 */
class Community extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'type', 'center_lat', 'center_lng',
        'geohash5', 'radius_m', 'banner_url',
    ];

    protected $casts = [
        'center_lat' => 'float',
        'center_lng' => 'float',
        'radius_m' => 'float',
    ];

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'community_user');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
