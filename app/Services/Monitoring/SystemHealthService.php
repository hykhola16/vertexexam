<?php

namespace App\Services\Monitoring;

use App\Models\SystemHealthSnapshot;
use Illuminate\Support\Facades\Log;
use Throwable;

class SystemHealthService
{
    public function __construct(
        protected SystemMetricService $metrics,
        protected SystemAlertService $alerts,
    ) {
    }

    public function runCheck(): SystemHealthSnapshot
    {
        $checkedAt = now();

        try {
            $metrics = $this->metrics->collect($checkedAt);
        } catch (Throwable $exception) {
            Log::error('System health metrics collection failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            $metrics = [
                'cpu_usage' => null,
                'ram_usage' => null,
                'disk_usage' => null,
                'queue_status' => 'unknown',
                'queue_meta' => [],
                'db_status' => 'down',
                'recent_500_errors' => 0,
                'payment_failures' => 0,
                'ai_api_failures' => 0,
                'checked_at' => $checkedAt,
            ];
        }

        $snapshot = SystemHealthSnapshot::query()->create([
            'cpu_usage' => $metrics['cpu_usage'],
            'ram_usage' => $metrics['ram_usage'],
            'disk_usage' => $metrics['disk_usage'],
            'queue_status' => $metrics['queue_status'],
            'db_status' => $metrics['db_status'],
            'recent_500_errors' => $metrics['recent_500_errors'],
            'payment_failures' => $metrics['payment_failures'],
            'ai_api_failures' => $metrics['ai_api_failures'],
            'checked_at' => $metrics['checked_at'],
        ]);

        try {
            $this->alerts->evaluate($metrics);
        } catch (Throwable $exception) {
            Log::error('System health alert evaluation failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
        }

        return $snapshot;
    }

    public function latestSnapshot(): ?SystemHealthSnapshot
    {
        return SystemHealthSnapshot::query()->latest('checked_at')->first();
    }
}
