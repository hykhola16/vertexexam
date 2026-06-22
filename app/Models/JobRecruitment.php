<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class JobRecruitment extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'tags' => 'array',
        'is_featured' => 'boolean',
        'is_pinned' => 'boolean',
        'is_public' => 'boolean',
        'last_verified_at' => 'datetime',
        'published_at' => 'datetime',
        'scheduled_at' => 'datetime',
        'archived_at' => 'datetime',
        'latest_public_update_at' => 'datetime',
        'legacy_source_id' => 'integer',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('publish_status', 'Published');
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('is_public', true)->where('publish_status', 'Published');
    }

    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('verification_status', 'Verified');
    }

    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('latest_public_update_at')->orderByDesc('published_at');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(JobRecruitmentUpdate::class, 'recruitment_id');
    }

    public function latestUpdate(): BelongsTo
    {
        return $this->belongsTo(JobRecruitmentUpdate::class, 'latest_update_id');
    }

    public function dates(): HasMany
    {
        return $this->hasMany(JobRecruitmentDate::class, 'recruitment_id');
    }

    public function admitCards(): HasMany
    {
        return $this->hasMany(JobRecruitmentAdmitCard::class, 'recruitment_id');
    }

    public function answerKeyReleases(): HasMany
    {
        return $this->hasMany(JobRecruitmentAnswerKeyRelease::class, 'recruitment_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(JobRecruitmentResult::class, 'recruitment_id');
    }

    public function importantLinks(): HasMany
    {
        return $this->hasMany(JobRecruitmentImportantLink::class, 'recruitment_id');
    }

    public function requiredDocuments(): HasMany
    {
        return $this->hasMany(JobRecruitmentRequiredDocument::class, 'recruitment_id');
    }

    public function selectionStages(): HasMany
    {
        return $this->hasMany(JobRecruitmentSelectionStage::class, 'recruitment_id');
    }

    public function feeRules(): HasMany
    {
        return $this->hasMany(JobRecruitmentFeeRule::class, 'recruitment_id');
    }

    public function vacancyDistributions(): HasMany
    {
        return $this->hasMany(JobRecruitmentVacancyDistribution::class, 'recruitment_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(JobRecruitmentRevision::class, 'recruitment_id');
    }

    public function notificationEvents(): HasMany
    {
        return $this->hasMany(JobNotificationEvent::class, 'recruitment_id');
    }

    public function notificationCampaigns(): HasMany
    {
        return $this->hasMany(JobNotificationCampaign::class, 'recruitment_id');
    }

    public function relatedRecruitments(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'job_recruitment_related_recruitments',
            'recruitment_id',
            'related_recruitment_id'
        )->withTimestamps()->withPivot('sort_order');
    }
}
