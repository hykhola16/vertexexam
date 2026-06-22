<?php

namespace App\Console\Commands;

use App\Services\Jobs\JobNotificationAnalyticsService;
use App\Services\Jobs\JobNotificationProviderMetricsService;
use App\Services\RestoreWriteGuardService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class AggregateJobNotificationAnalyticsCommand extends Command
{
    protected $signature = 'jobs:notifications:aggregate {--date=} {--provider=}';

    protected $description = 'Aggregate daily and provider metrics for jobs notifications.';

    public function handle(
        JobNotificationAnalyticsService $analyticsService,
        JobNotificationProviderMetricsService $providerMetricsService,
        RestoreWriteGuardService $writeGuardService,
    ): int
    {
        if ($writeGuardService->isWritePauseActive()) {
            $this->warn('Jobs notification analytics aggregation skipped because a destructive restore write pause is active.');

            return self::SUCCESS;
        }

        $date = $this->option('date') ? Carbon::parse((string) $this->option('date')) : now();
        $provider = $this->option('provider') ? (string) $this->option('provider') : null;

        $analyticsService->aggregateDate($date);
        $providerMetricsService->aggregateHour(now(), $provider);

        $this->info('Jobs notification analytics aggregation complete.');

        return self::SUCCESS;
    }
}
