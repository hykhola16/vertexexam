<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class JobRecruitmentUpdate extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'effective_date' => 'datetime',
        'effective_end_date' => 'datetime',
        'published_at' => 'datetime',
        'scheduled_at' => 'datetime',
        'is_public' => 'boolean',
        'payload' => 'array',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('publish_status', 'Published');
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_public', true)->where('publish_status', 'Published');
    }

    public function scopeForType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function recruitment(): BelongsTo
    {
        return $this->belongsTo(JobRecruitment::class, 'recruitment_id');
    }

    public function dates(): HasMany
    {
        return $this->hasMany(JobRecruitmentDate::class, 'recruitment_update_id');
    }

    public function admitCards(): HasMany
    {
        return $this->hasMany(JobRecruitmentAdmitCard::class, 'recruitment_update_id');
    }

    public function answerKeyReleases(): HasMany
    {
        return $this->hasMany(JobRecruitmentAnswerKeyRelease::class, 'recruitment_update_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(JobRecruitmentResult::class, 'recruitment_update_id');
    }

    public function importantLinks(): HasMany
    {
        return $this->hasMany(JobRecruitmentImportantLink::class, 'recruitment_update_id');
    }
}
