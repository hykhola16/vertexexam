<?php

namespace App\Jobs;

use App\Models\ExternalTransactionReport;
use App\Services\Payments\GooglePlayExternalTransactionsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

class ProcessExternalTransactionReportJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public function __construct(
        public int $reportId
    ) {
    }

    public function handle(GooglePlayExternalTransactionsService $service): void
    {
        $report = ExternalTransactionReport::query()->find($this->reportId);

        if (! $report || $report->status === 'reported') {
            return;
        }

        $service->processReport($report);
    }
}
