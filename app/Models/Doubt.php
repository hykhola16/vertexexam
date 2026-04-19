<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Doubt extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'description',
        'post_type',
        'is_admin_post',
        'pin_slot',
        'is_hidden',
        'image_url',
        'tags',
        'upvotes_count',
        'replies_count',
        'is_solved',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'is_solved' => 'boolean',
            'is_admin_post' => 'boolean',
            'is_hidden' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(DoubtReply::class);
    }

    public function upvotes(): MorphMany
    {
        return $this->morphMany(CommunityUpvote::class, 'upvoteable');
    }
}
