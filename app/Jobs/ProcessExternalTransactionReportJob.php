<?php

namespace App\Jobs;

use App\Models\ExternalTransactionReport;
use App\Services\Payments\GooglePlayExternalTransactionsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

class ProcessExternalTransactionReportJob implements ShouldQueue, ShouldBeUnique
{
    use InteractsWithQueue;
    use Queueable;

    public int $uniqueFor = 1800;

    public function __construct(
        public int $reportId
    ) {
    }

    public function uniqueId(): string
    {
        return 'external-report-'.$this->reportId;
    }

    public function handle(GooglePlayExternalTransactionsService $service): void
    {
        $report = DB::transaction(function () {
            $lockedReport = ExternalTransactionReport::query()
                ->lockForUpdate()
                ->find($this->reportId);

            if (! $lockedReport || in_array($lockedReport->status, ['reported', 'processing'], true)) {
                return null;
            }

            $lockedReport->forceFill([
                'status' => 'processing',
            ])->save();

            return $lockedReport;
        });

        if (! $report) {
            return;
        }

        try {
            $service->processReport($report);
        } catch (\Throwable $exception) {
            ExternalTransactionReport::query()
                ->whereKey($this->reportId)
                ->where('status', 'processing')
                ->update([
                    'status' => 'pending',
                    'next_retry_at' => now()->addMinutes(5),
                    'error_code' => class_basename($exception),
                    'error_message' => $exception->getMessage(),
                    'failed_at' => null,
                ]);

            throw $exception;
        }
    }
}
