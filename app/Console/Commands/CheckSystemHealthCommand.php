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
                'System health checked at %s | CPU: %s | RAM: %s | Disk: %s | Queue: %s | DB: %s',
                $snapshot->checked_at?->toDateTimeString() ?? now()->toDateTimeString(),
                $snapshot->cpu_usage !== null ? $snapshot->cpu_usage.'%' : 'n/a',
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
