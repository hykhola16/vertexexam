<?php

namespace App\Console\Commands;

use App\Services\Monitoring\SystemHealthService;
use Illuminate\Console\Command;
use Throwable;

class CheckSystemHealthCommand extends Command
{
    protected $signature = 'system:check-health';

    protected $description = 'Collect a system health snapshot and trigger monitoring alerts.';

    public function handle(SystemHealthService $healthService): int
    {
        try {
            $snapshot = $healthService->runCheck();

            $this->info(sprintf(
                'System health checked at %s | Current CPU: %s | CPU 1m Avg: %s | Load Avg: %s | RAM: %s | Disk: %s | Queue: %s | DB: %s',
                $snapshot->checked_at?->toDateTimeString() ?? now()->toDateTimeString(),
                $snapshot->current_cpu !== null ? $snapshot->current_cpu.'%' : 'n/a',
                $snapshot->cpu_1min_avg !== null ? $snapshot->cpu_1min_avg.'%' : 'n/a',
                $snapshot->load_average_1min !== null ? $snapshot->load_average_1min : 'n/a',
                $snapshot->ram_usage !== null ? $snapshot->ram_usage.'%' : 'n/a',
                $snapshot->disk_usage !== null ? $snapshot->disk_usage.'%' : 'n/a',
                $snapshot->queue_status,
                $snapshot->db_status,
            ));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('System health check failed: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}
