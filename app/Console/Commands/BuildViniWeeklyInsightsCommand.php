<?php

namespace App\Console\Commands;

use App\Jobs\BuildViniWeeklyInsights;
use Illuminate\Console\Command;

class BuildViniWeeklyInsightsCommand extends Command
{
    protected $signature = 'vini:build-weekly-insights';

    protected $description = 'Aggregate Vini weekly signals for review and FAQ seeding.';

    public function handle(): int
    {
        BuildViniWeeklyInsights::dispatchSync();
        $this->info('Vini weekly insights built.');

        return self::SUCCESS;
    }
}
