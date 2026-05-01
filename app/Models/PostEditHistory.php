<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class PostEditHistory extends Model
{
    protected $fillable = [
        'editable_type',
        'editable_id',
        'user_id',
        'version_no',
        'title',
        'description',
        'text',
        'image_url',
        'tags',
        'moderation_status',
        'moderation_reason',
        'moderation_score',
        'moderation_meta',
        'is_applied',
        'submitted_at',
        'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
            'tags' => 'array',
            'moderation_score' => 'integer',
            'moderation_meta' => 'array',
            'is_applied' => 'boolean',
            'submitted_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public function editable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
