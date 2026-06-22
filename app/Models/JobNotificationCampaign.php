<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class JobNotificationCampaign extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_test_devices_only' => 'boolean',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(JobNotificationEvent::class, 'notification_event_id');
    }

    public function recruitment(): BelongsTo
    {
        return $this->belongsTo(JobRecruitment::class, 'recruitment_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(JobNotificationDelivery::class, 'campaign_id');
    }

    public function metric(): HasOne
    {
        return $this->hasOne(JobNotificationCampaignMetric::class, 'campaign_id');
    }

    public function clicks(): HasMany
    {
        return $this->hasMany(JobNotificationClick::class, 'campaign_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function scopeSendable(Builder $query): Builder
    {
        return $query->whereIn('status', ['draft', 'queued', 'scheduled', 'partially_failed', 'failed']);
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
