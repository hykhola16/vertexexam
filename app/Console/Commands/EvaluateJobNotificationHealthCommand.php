<?php

namespace App\Console\Commands;

use App\Services\Jobs\JobNotificationOperationalAlertService;
use App\Services\Jobs\JobNotificationProviderMetricsService;
use App\Services\RestoreWriteGuardService;
use Illuminate\Console\Command;

class EvaluateJobNotificationHealthCommand extends Command
{
    protected $signature = 'jobs:notifications:evaluate-health';

    protected $description = 'Evaluate provider health and operational alerts for jobs notifications.';

    public function handle(
        JobNotificationProviderMetricsService $providerMetricsService,
        JobNotificationOperationalAlertService $alertService,
        RestoreWriteGuardService $writeGuardService,
    ): int
    {
        if ($writeGuardService->isWritePauseActive()) {
            $this->warn('Jobs notification health evaluation skipped because a destructive restore write pause is active.');

            return self::SUCCESS;
        }

        $providerMetricsService->aggregateHour(now());
        $alertService->evaluate();

        $this->info('Jobs notification health evaluation complete.');

        return self::SUCCESS;
    }
}
