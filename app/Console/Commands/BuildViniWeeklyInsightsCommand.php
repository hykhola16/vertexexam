<?php

namespace App\Console\Commands;

use App\Jobs\BuildViniWeeklyInsights;
use App\Services\RestoreWriteGuardService;
use Illuminate\Console\Command;

class BuildViniWeeklyInsightsCommand extends Command
{
    protected $signature = 'vini:build-weekly-insights';

    protected $description = 'Aggregate Vini weekly signals for review and FAQ seeding.';

    public function handle(RestoreWriteGuardService $writeGuardService): int
    {
        if ($writeGuardService->isWritePauseActive()) {
            $this->warn('Vini weekly insights build skipped because a destructive restore write pause is active.');

            return self::SUCCESS;
        }

        BuildViniWeeklyInsights::dispatchSync();
        $this->info('Vini weekly insights built.');

        return self::SUCCESS;
    }
}
