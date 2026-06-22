<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class JobNotificationOperationalAlert extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (self $alert): void {
            if (! filled($alert->public_id)) {
                do {
                    $candidate = 'JAL-'.strtoupper(Str::random(10));
                } while (self::query()->where('public_id', $candidate)->exists());

                $alert->public_id = $candidate;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'triggered_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(JobNotificationCampaign::class, 'campaign_id');
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(JobNotificationDelivery::class, 'delivery_id');
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
