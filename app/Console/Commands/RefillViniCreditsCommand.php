<?php

namespace App\Console\Commands;

use App\Jobs\RefillViniCreditsMonthly;
use Illuminate\Console\Command;

class RefillViniCreditsCommand extends Command
{
    protected $signature = 'vini:refill-credits';

    protected $description = 'Refill monthly Vini AI coins for premium users.';

    public function handle(): int
    {
        RefillViniCreditsMonthly::dispatchSync();
        $this->info('Vini monthly AI coin refill completed.');

        return self::SUCCESS;
    }
}
