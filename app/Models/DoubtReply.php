<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class DoubtReply extends Model
{
    protected $fillable = [
        'doubt_id',
        'user_id',
        'text',
        'image_url',
        'upvotes_count',
        'downvotes_count',
        'moderation_status',
        'visibility_status',
        'moderation_score',
        'moderation_reason',
        'moderation_meta',
        'moderated_at',
        'is_edited',
        'content_fingerprint',
    ];

    protected function casts(): array
    {
        return [
            'moderation_meta' => 'array',
            'moderated_at' => 'datetime',
            'is_edited' => 'boolean',
        ];
    }

    public function doubt(): BelongsTo
    {
        return $this->belongsTo(Doubt::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function upvotes(): MorphMany
    {
        return $this->morphMany(CommunityUpvote::class, 'upvoteable');
    }

    public function moderationReports(): MorphMany
    {
        return $this->morphMany(ModerationReport::class, 'reportable');
    }

    public function editHistories(): MorphMany
    {
        return $this->morphMany(PostEditHistory::class, 'editable');
    }
}
