<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Reaction — polymorphic reaction on posts / stories / comments (design 5.1).
 *
 * Unique (user_id, reactable_type, reactable_id): one reaction per user per
 * target (Requirement 5.5).
 */
class Reaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'reactable_type', 'reactable_id', 'type',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reactable(): MorphTo
    {
        return $this->morphTo();
    }
}
