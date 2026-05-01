<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CommunityUpvote extends Model
{
    protected $fillable = [
        'user_id',
        'upvoteable_type',
        'upvoteable_id',
        'vote_type',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function upvoteable(): MorphTo
    {
        return $this->morphTo();
    }
}
