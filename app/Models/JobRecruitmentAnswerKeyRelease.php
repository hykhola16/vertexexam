<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class JobRecruitmentAnswerKeyRelease extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'release_date' => 'date',
        'objection_allowed' => 'boolean',
        'objection_start_at' => 'datetime',
        'objection_end_at' => 'datetime',
        'is_public' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_public', true)->where('publish_status', 'Published');
    }

    public function recruitment(): BelongsTo
    {
        return $this->belongsTo(JobRecruitment::class, 'recruitment_id');
    }

    public function recruitmentUpdate(): BelongsTo
    {
        return $this->belongsTo(JobRecruitmentUpdate::class, 'recruitment_update_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(JobRecruitmentAnswerKeyItem::class, 'answer_key_release_id');
    }
}
