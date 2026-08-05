<?php

namespace App\Console\Commands;

use App\Services\Monitoring\SystemMetricService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

class RescueStaleQueueCommand extends Command
{
    protected $signature = 'queue:rescue-stale {--force : Drain the configured queues even if the backlog is not stale yet}';

    protected $description = 'Drain stale queued jobs with a one-shot worker as a safety net when persistent workers stop consuming jobs.';

    public function handle(SystemMetricService $metrics): int
    {
        if (! config('production_infrastructure.queue_rescue.enabled', true) && ! $this->option('force')) {
            $this->line('Queue rescue is disabled.');

            return self::SUCCESS;
        }

        $status = $metrics->queueStatus();
        $hasStaleBacklog = (int) ($status['stale_pending_jobs'] ?? 0) > 0;
        $hasPendingBacklog = (int) ($status['pending_jobs'] ?? 0) > 0;

        if (! $this->option('force') && ! $hasStaleBacklog) {
            $this->line('No stale queue backlog detected.');

            return self::SUCCESS;
        }

        if (! $hasPendingBacklog) {
            $this->line('Queue rescue skipped because there are no pending jobs.');

            return self::SUCCESS;
        }

        $lockKey = 'queue:rescue-stale';
        $lockSeconds = max(60, (int) config('production_infrastructure.queue_rescue.lock_seconds', 600));
        $lock = Cache::lock($lockKey, $lockSeconds);

        if (! $lock->get()) {
            $this->line('Queue rescue is already running in another process.');

            return self::SUCCESS;
        }

        try {
            $queues = collect((array) config('production_infrastructure.queue_rescue.queues', []))
                ->map(fn ($queue) => trim((string) $queue))
                ->filter()
                ->unique()
                ->values();

            if ($queues->isEmpty()) {
                $this->error('Queue rescue has no queues configured.');

                return self::FAILURE;
            }

            $this->info(sprintf(
                'Draining stale backlog with one-shot worker. pending=%d stale=%d failed=%d queues=%s',
                (int) ($status['pending_jobs'] ?? 0),
                (int) ($status['stale_pending_jobs'] ?? 0),
                (int) ($status['recent_failed_jobs'] ?? 0),
                $queues->implode(',')
            ));

            Artisan::call('queue:work', [
                '--queue' => $queues->implode(','),
                '--stop-when-empty' => true,
                '--tries' => max(1, (int) config('production_infrastructure.queue_rescue.tries', 1)),
                '--timeout' => max(60, (int) config('production_infrastructure.queue_rescue.timeout', 300)),
            ]);

            $output = trim(Artisan::output());
            if ($output !== '') {
                $this->line($output);
            }

            $after = $metrics->queueStatus();

            if ((int) ($after['pending_jobs'] ?? 0) === 0 && (int) ($after['stale_pending_jobs'] ?? 0) === 0) {
                $this->info('Queue rescue cleared the backlog.');

                return self::SUCCESS;
            }

            $this->warn(sprintf(
                'Queue rescue completed but backlog remains. pending=%d stale=%d failed=%d',
                (int) ($after['pending_jobs'] ?? 0),
                (int) ($after['stale_pending_jobs'] ?? 0),
                (int) ($after['recent_failed_jobs'] ?? 0),
            ));

            return self::FAILURE;
        } finally {
            optional($lock)->release();
        }
    }
}
