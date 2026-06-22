<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class JobNotificationClick extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (self $click): void {
            if (! filled($click->public_id)) {
                do {
                    $candidate = 'JCL-'.strtoupper(Str::random(10));
                } while (self::query()->where('public_id', $candidate)->exists());

                $click->public_id = $candidate;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'first_clicked_at' => 'datetime',
            'last_clicked_at' => 'datetime',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(JobNotificationDelivery::class, 'delivery_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(JobNotificationCampaign::class, 'campaign_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(JobNotificationDevice::class, 'device_id');
    }
}
