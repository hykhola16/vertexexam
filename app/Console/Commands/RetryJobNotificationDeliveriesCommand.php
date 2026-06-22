<?php

namespace App\Console\Commands;

use App\Services\Jobs\JobNotificationRetryService;
use App\Services\RestoreWriteGuardService;
use Illuminate\Console\Command;

class RetryJobNotificationDeliveriesCommand extends Command
{
    protected $signature = 'jobs:alerts-retry-deliveries {--chunk=200 : Deliveries per batch}';

    protected $description = 'Retry due transient job notification deliveries.';

    public function handle(JobNotificationRetryService $retryService, RestoreWriteGuardService $writeGuardService): int
    {
        if ($writeGuardService->isWritePauseActive()) {
            $this->warn('Jobs alert delivery retries skipped because a destructive restore write pause is active.');

            return self::SUCCESS;
        }

        $processed = $retryService->processDue((int) $this->option('chunk'));

        $this->info("Due jobs alert delivery retries dispatched: {$processed}.");

        return self::SUCCESS;
    }
}
