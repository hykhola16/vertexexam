<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserModerationProfile extends Model
{
    protected $fillable = [
        'user_id',
        'approved_posts_count',
        'held_posts_count',
        'blocked_posts_count',
        'violation_count',
        'warning_count',
        'is_force_hold',
        'force_hold_reason',
        'muted_until',
        'banned_until',
        'shadow_ban_until',
        'trusted_score',
        'last_violation_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'approved_posts_count' => 'integer',
            'held_posts_count' => 'integer',
            'blocked_posts_count' => 'integer',
            'violation_count' => 'integer',
            'warning_count' => 'integer',
            'is_force_hold' => 'boolean',
            'trusted_score' => 'integer',
            'muted_until' => 'datetime',
            'banned_until' => 'datetime',
            'shadow_ban_until' => 'datetime',
            'last_violation_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
