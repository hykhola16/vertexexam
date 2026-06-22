<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationClick;
use App\Models\JobNotificationDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class JobNotificationClickTrackingService
{
    public function record(JobNotificationDelivery $delivery, ?string $userAgent = null, ?string $ipAddress = null): JobNotificationClick
    {
        return DB::transaction(function () use ($delivery, $userAgent, $ipAddress): JobNotificationClick {
            $now = now();
            $click = JobNotificationClick::query()->firstOrNew([
                'delivery_id' => $delivery->id,
            ]);

            if (! $click->exists) {
                $click->campaign_id = $delivery->campaign_id;
                $click->device_id = $delivery->device_id;
                $click->target_url = (string) $delivery->campaign?->target_url;
                $click->first_clicked_at = $now;
            }

            $click->last_clicked_at = $now;
            $click->click_count = (int) $click->click_count + 1;
            $click->user_agent_hash = $this->hash($userAgent);
            $click->ip_hash = $this->hash($ipAddress);
            $click->save();

            return $click->fresh();
        });
    }

    private function hash(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return hash('sha256', 'jobs-alerts|'.config('app.key').'|'.$value);
    }
}
