<?php

namespace App\Models;

use App\Support\Jobs\JobAlertOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class JobNotificationDelivery extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (self $delivery): void {
            if (! filled($delivery->public_id)) {
                do {
                    $candidate = 'JDL-'.strtoupper(Str::random(10));
                } while (self::query()->where('public_id', $candidate)->exists());

                $delivery->public_id = $candidate;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_retryable' => 'boolean',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
            'next_retry_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'retry_exhausted_at' => 'datetime',
            'retry_cancelled_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(JobNotificationCampaign::class, 'campaign_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(JobNotificationDevice::class, 'device_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(JobNotificationDeliveryAttempt::class, 'delivery_id');
    }

    public function click(): HasOne
    {
        return $this->hasOne(JobNotificationClick::class, 'delivery_id');
    }

    public function scopePendingRetry(Builder $query): Builder
    {
        return $query->where('status', JobAlertOptions::DELIVERY_FAILED)
            ->where('is_retryable', true)
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now());
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
