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
    ];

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
}
