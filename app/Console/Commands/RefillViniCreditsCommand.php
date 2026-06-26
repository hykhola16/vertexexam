<?php

namespace App\Console\Commands;

use App\Jobs\RefillViniCreditsMonthly;
use App\Services\RestoreWriteGuardService;
use Illuminate\Console\Command;

class RefillViniCreditsCommand extends Command
{
    protected $signature = 'vini:refill-credits';

    protected $description = 'Refill premium Vini AI coins for users whose 30-day cycle is due.';

    public function handle(RestoreWriteGuardService $writeGuardService): int
    {
        if ($writeGuardService->isWritePauseActive()) {
            $this->warn('Vini monthly credit refill skipped because a destructive restore write pause is active.');

            return self::SUCCESS;
        }

        RefillViniCreditsMonthly::dispatchSync();
        $this->info('Vini monthly AI coin refill completed.');

        return self::SUCCESS;
    }
}
