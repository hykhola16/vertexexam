<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ModerationReport extends Model
{
    protected $fillable = [
        'reportable_type',
        'reportable_id',
        'reporter_user_id',
        'target_user_id',
        'reason',
        'details',
        'status',
        'weight',
        'auto_hidden_at',
        'reviewed_by',
        'reviewed_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'weight' => 'integer',
            'auto_hidden_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
