<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class JobNotificationDeliveryAttempt extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (self $attempt): void {
            if (! filled($attempt->public_id)) {
                do {
                    $candidate = 'JAT-'.strtoupper(Str::random(10));
                } while (self::query()->where('public_id', $candidate)->exists());

                $attempt->public_id = $candidate;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'is_retryable' => 'boolean',
            'metadata' => 'array',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(JobNotificationDelivery::class, 'delivery_id');
    }
}
