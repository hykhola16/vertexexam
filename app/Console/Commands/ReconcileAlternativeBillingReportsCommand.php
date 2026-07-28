<?php

namespace App\Console\Commands;

use App\Services\Payments\AlternativeBillingService;
use Illuminate\Console\Command;

class ReconcileAlternativeBillingReportsCommand extends Command
{
    protected $signature = 'billing:reconcile-alternative-reports {--chunk=100}';

    protected $description = 'Dispatch due alternative billing Google report jobs and emit deadline alerts.';

    public function handle(AlternativeBillingService $service): int
    {
        $processed = $service->dispatchDueReports((int) $this->option('chunk'));
        $service->logDeadlineAlerts();

        $this->info(sprintf('Alternative billing reconciliation dispatched %d report job(s).', $processed));

        return self::SUCCESS;
    }
}
