<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Story — ephemeral 24h media on the map (design 5.1, 11.5).
 *
 * `expires_at` is set by StoryObserver (= created_at + 24h).
 */
class Story extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id', 'location_id', 'media_url', 'media_type',
        'lat', 'lng', 'geohash6', 'status', 'views_count', 'expires_at',
    ];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
        'views_count' => 'integer',
        'expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** Polymorphic reactions (design 5.1: REACTIONS reactable = post|story|comment). */
    public function reactions(): MorphMany
    {
        return $this->morphMany(Reaction::class, 'reactable');
    }

    /** Scope: active (not expired, not removed) stories. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->where('expires_at', '>', now());
    }
}
