<?php

namespace App\Services\Jobs;

use App\Jobs\SendJobNotificationDeliveryJob;
use App\Models\JobNotificationDelivery;
use App\Support\Jobs\JobAlertOptions;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class JobNotificationRetryService
{
    public function dueQuery()
    {
        return JobNotificationDelivery::query()
            ->with(['campaign', 'device'])
            ->where('status', JobAlertOptions::DELIVERY_FAILED)
            ->where('is_retryable', true)
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now())
            ->orderBy('next_retry_at');
    }

    public function processDue(int $chunk = 200): int
    {
        $processed = 0;

        $this->dueQuery()->chunkById($chunk, function ($deliveries) use (&$processed): void {
            foreach ($deliveries as $delivery) {
                $this->retry($delivery);
                $processed++;
            }
        });

        return $processed;
    }

    public function retry(JobNotificationDelivery $delivery): JobNotificationDelivery
    {
        if (! $delivery->is_retryable) {
            throw ValidationException::withMessages([
                'delivery' => 'This delivery is not eligible for retry.',
            ]);
        }

        if ((int) $delivery->attempt_count >= (int) config('jobs_alerts.retry.max_attempts', 3)) {
            $delivery->forceFill([
                'retry_exhausted_at' => now(),
                'next_retry_at' => null,
                'is_retryable' => false,
            ])->save();

            throw ValidationException::withMessages([
                'delivery' => 'Retry limit already exhausted for this delivery.',
            ]);
        }

        $delivery->forceFill([
            'status' => JobAlertOptions::DELIVERY_QUEUED,
            'queued_at' => now(),
            'next_retry_at' => null,
            'retry_cancelled_at' => null,
        ])->save();

        SendJobNotificationDeliveryJob::dispatch($delivery->id)
            ->onQueue($delivery->channel === JobAlertOptions::CHANNEL_WEB_PUSH ? 'notifications-web' : 'notifications-mobile');

        return $delivery->fresh();
    }

    public function cancel(JobNotificationDelivery $delivery): JobNotificationDelivery
    {
        $delivery->forceFill([
            'is_retryable' => false,
            'next_retry_at' => null,
            'retry_cancelled_at' => now(),
        ])->save();

        return $delivery->fresh();
    }
}
