<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Location — a place anchoring posts/check-ins/stories/events (design 5.1).
 */
class Location extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'category', 'lat', 'lng', 'geohash6', 'geohash5',
        'community_id', 'thumbnail_url',
    ];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
    ];

    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function checkins(): HasMany
    {
        return $this->hasMany(Checkin::class);
    }

    public function stories(): HasMany
    {
        return $this->hasMany(Story::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
