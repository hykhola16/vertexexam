<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ModerationLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'moderatable_type',
        'moderatable_id',
        'user_id',
        'stage',
        'provider',
        'action',
        'risk_score',
        'reason',
        'matched_terms',
        'meta',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'matched_terms' => 'array',
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function moderatable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
