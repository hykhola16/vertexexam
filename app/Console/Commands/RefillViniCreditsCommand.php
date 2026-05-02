<?php

namespace App\Console\Commands;

use App\Jobs\RefillViniCreditsMonthly;
use Illuminate\Console\Command;

class RefillViniCreditsCommand extends Command
{
    protected $signature = 'vini:refill-credits';

    protected $description = 'Refill monthly Vini credits for premium users.';

    public function handle(): int
    {
        RefillViniCreditsMonthly::dispatchSync();
        $this->info('Vini monthly credits refill completed.');

        return self::SUCCESS;
    }
}
