<?php

namespace App\Console\Commands;

use App\Models\JobNotificationClick;
use App\Models\JobNotificationDeliveryAttempt;
use App\Models\JobNotificationDevice;
use App\Models\JobNotificationOperationalAlert;
use App\Services\RestoreWriteGuardService;
use Illuminate\Console\Command;

class CleanupJobNotificationAnalyticsCommand extends Command
{
    protected $signature = 'jobs:notifications:cleanup {--dry-run}';

    protected $description = 'Clean up old jobs notification analytics records according to retention rules.';

    public function handle(RestoreWriteGuardService $writeGuardService): int
    {
        if ($writeGuardService->isWritePauseActive()) {
            $this->warn('Jobs notification analytics cleanup skipped because a destructive restore write pause is active.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');

        $attemptsCutoff = now()->subDays((int) config('jobs_alerts.retention.attempts_days', 180));
        $clicksCutoff = now()->subDays((int) config('jobs_alerts.retention.clicks_days', 365));
        $alertsCutoff = now()->subDays((int) config('jobs_alerts.retention.operational_alerts_days', 180));
        $disabledDevicesCutoff = now()->subDays((int) config('jobs_alerts.retention.disabled_devices_days', 365));

        $attempts = JobNotificationDeliveryAttempt::query()->where('created_at', '<', $attemptsCutoff);
        $clicks = JobNotificationClick::query()->where('created_at', '<', $clicksCutoff);
        $alerts = JobNotificationOperationalAlert::query()->whereNotNull('resolved_at')->where('resolved_at', '<', $alertsCutoff);
        $devices = JobNotificationDevice::query()->whereNotNull('disabled_at')->where('disabled_at', '<', $disabledDevicesCutoff);

        $summary = [
            'attempts' => (clone $attempts)->count(),
            'clicks' => (clone $clicks)->count(),
            'alerts' => (clone $alerts)->count(),
            'disabled_devices' => (clone $devices)->count(),
        ];

        if ($dryRun) {
            foreach ($summary as $label => $count) {
                $this->line($label.': '.$count);
            }

            return self::SUCCESS;
        }

        $attempts->delete();
        $clicks->delete();
        $alerts->delete();
        $devices->update([
            'push_endpoint' => null,
            'push_p256dh' => null,
            'push_auth' => null,
            'push_token' => null,
        ]);

        $this->info('Jobs notification analytics cleanup complete.');

        return self::SUCCESS;
    }
}
