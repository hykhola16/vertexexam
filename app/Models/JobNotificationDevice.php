<?php

namespace App\Models;

use App\Support\Jobs\JobAlertOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class JobNotificationDevice extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_paused' => 'boolean',
            'is_test_device' => 'boolean',
            'metadata' => 'array',
            'last_seen_at' => 'datetime',
            'last_success_at' => 'datetime',
            'last_failure_at' => 'datetime',
            'disabled_at' => 'datetime',
        ];
    }

    public function preferences(): HasMany
    {
        return $this->hasMany(JobNotificationPreference::class, 'device_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(JobNotificationDelivery::class, 'device_id');
    }

    public function clicks(): HasMany
    {
        return $this->hasMany(JobNotificationClick::class, 'device_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereNull('disabled_at');
    }

    public function scopeGranted(Builder $query): Builder
    {
        return $query->where('permission_status', JobAlertOptions::PERMISSION_GRANTED);
    }

    public function scopeNotPaused(Builder $query): Builder
    {
        return $query->where('is_paused', false);
    }

    public function scopeWebPush(Builder $query): Builder
    {
        return $query->where('channel', JobAlertOptions::CHANNEL_WEB_PUSH);
    }

    public function scopeMobilePush(Builder $query): Builder
    {
        return $query->where('channel', JobAlertOptions::CHANNEL_MOBILE_PUSH);
    }

    public function getMaskedEndpointAttribute(): ?string
    {
        return $this->maskValue($this->push_endpoint);
    }

    public function getMaskedPushTokenAttribute(): ?string
    {
        // For mobile_push rows this masks the OneSignal subscription ID.
        return $this->maskValue($this->push_token);
    }

    private function maskValue(?string $value): ?string
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return null;
        }

        if (Str::length($raw) <= 12) {
            return Str::mask($raw, '*', 2, max(1, Str::length($raw) - 4));
        }

        return Str::substr($raw, 0, 4).'••••••••'.Str::substr($raw, -4);
    }
}
