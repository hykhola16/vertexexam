<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationDevice;
use App\Support\Jobs\JobAlertOptions;
use App\Support\Jobs\JobNotificationFailureCategory;
use Illuminate\Support\Carbon;

class JobNotificationDeviceHealthService
{
    public function summarize(JobNotificationDevice $device): array
    {
        $reason = 'Healthy - active and recently seen.';
        $health = 'healthy';

        if (! $device->is_active || $device->disabled_at) {
            return ['health' => 'disabled', 'reason' => 'Disabled - sending is turned off for this device.'];
        }

        if (in_array($device->permission_status, [JobAlertOptions::PERMISSION_REVOKED, JobAlertOptions::PERMISSION_DENIED], true)) {
            return ['health' => 'unhealthy', 'reason' => 'Unhealthy - notification permission was revoked or denied.'];
        }

        $latestFailure = $device->deliveries()
            ->whereNotNull('failure_category')
            ->latest('failed_at')
            ->value('failure_category');

        if (in_array($latestFailure, [
            JobNotificationFailureCategory::INVALID_SUBSCRIPTION,
            JobNotificationFailureCategory::EXPIRED_SUBSCRIPTION,
            JobNotificationFailureCategory::PERMISSION_REVOKED,
        ], true)) {
            return ['health' => 'unhealthy', 'reason' => 'Unhealthy - provider reports the subscription is no longer valid.'];
        }

        $warningSince = now()->subDays(14);
        if ((int) $device->failure_count >= 3) {
            $health = 'warning';
            $reason = 'Warning - repeated transient failures need review.';
        } elseif ($device->last_success_at instanceof Carbon && $device->last_success_at->lt($warningSince)) {
            $health = 'warning';
            $reason = 'Warning - no recent successful notification send.';
        }

        return ['health' => $health, 'reason' => $reason];
    }

    public function staleSummary(): array
    {
        $staleCutoff = now()->subDays((int) config('jobs_alerts.device_stale_days', 90));

        return [
            'inactive_30_plus' => JobNotificationDevice::query()->where('last_seen_at', '<', now()->subDays(30))->count(),
            'stale' => JobNotificationDevice::query()->where('last_seen_at', '<', $staleCutoff)->count(),
            'disabled_old' => JobNotificationDevice::query()
                ->whereNotNull('disabled_at')
                ->where('disabled_at', '<', now()->subDays((int) config('jobs_alerts.device_disable_days', 180)))
                ->count(),
        ];
    }
}
