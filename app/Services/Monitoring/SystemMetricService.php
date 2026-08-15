<?php

namespace App\Services\Monitoring;

use App\Models\ExternalTransactionReport;
use App\Models\PaymentOrder;
use App\Models\RegistrationVerification;
use App\Models\ViniLog;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Queue\RedisQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SystemMetricService
{
    public function collect(?CarbonInterface $checkedAt = null): array
    {
        $checkedAt ??= now();

        $cpuMetrics = $this->cpuMetrics();
        $ramUsage = $this->ramUsage();
        $diskUsage = $this->diskUsage();
        $queue = $this->queueStatus($checkedAt);
        $dbStatus = $this->databaseStatus();
        $recentErrors = $this->recentApplicationErrors($checkedAt);
        $paymentFailures = $this->recentPaymentFailures($checkedAt);
        $aiFailures = $this->recentAiFailures($checkedAt);
        $otpDelivery = $this->otpDeliveryHealth($checkedAt);
        $alternativeBilling = $this->alternativeBillingHealth($checkedAt);

        return [
            'current_cpu' => $cpuMetrics['current_cpu'],
            'cpu_usage' => $cpuMetrics['current_cpu'],
            'load_average_1min' => $cpuMetrics['load_average_1min'],
            'ram_usage' => $ramUsage,
            'disk_usage' => $diskUsage,
            'queue_status' => $queue['status'],
            'queue_meta' => $queue,
            'db_status' => $dbStatus ? 'up' : 'down',
            'recent_500_errors' => $recentErrors,
            'payment_failures' => $paymentFailures,
            'ai_api_failures' => $aiFailures,
            'otp_delivery_total' => $otpDelivery['total'],
            'otp_delivery_failures' => $otpDelivery['failures'],
            'otp_delivery_failure_rate' => $otpDelivery['failure_rate'],
            'alternative_billing_overdue_reports' => $alternativeBilling['overdue_reports'],
            'alternative_billing_due_soon_reports' => $alternativeBilling['due_soon_reports'],
            'checked_at' => $checkedAt,
        ];
    }

    public function cpuUsage(): ?float
    {
        return $this->cpuMetrics()['current_cpu'];
    }

    public function cpuMetrics(): array
    {
        try {
            if (! $this->isLinux()) {
                return [
                    'current_cpu' => null,
                    'load_average_1min' => null,
                ];
            }

            return [
                'current_cpu' => $this->currentCpuUsageFromProcStat(),
                'load_average_1min' => $this->loadAverageOneMinute(),
            ];
        } catch (Throwable $exception) {
            Log::warning('System monitoring could not determine CPU usage.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return [
                'current_cpu' => null,
                'load_average_1min' => null,
            ];
        }
    }

    public function ramUsage(): ?float
    {
        try {
            if (! $this->isLinux()) {
                return null;
            }

            $memInfo = @file('/proc/meminfo', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (! is_array($memInfo)) {
                return null;
            }

            $values = [];
            foreach ($memInfo as $line) {
                [$key, $value] = array_pad(explode(':', $line, 2), 2, null);
                if ($key === null || $value === null) {
                    continue;
                }

                preg_match('/(\d+)/', $value, $matches);
                $values[$key] = isset($matches[1]) ? (int) $matches[1] : null;
            }

            $total = (int) ($values['MemTotal'] ?? 0);
            $available = (int) ($values['MemAvailable'] ?? 0);
            if ($total <= 0 || $available < 0) {
                return null;
            }

            return round((1 - ($available / $total)) * 100, 2);
        } catch (Throwable $exception) {
            Log::warning('System monitoring could not determine RAM usage.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    public function diskUsage(): ?float
    {
        try {
            $path = DIRECTORY_SEPARATOR === '\\' ? base_path() : '/';
            $total = @disk_total_space($path);
            $free = @disk_free_space($path);

            if (! is_numeric($total) || ! is_numeric($free) || $total <= 0) {
                return null;
            }

            return round((1 - ($free / $total)) * 100, 2);
        } catch (Throwable $exception) {
            Log::warning('System monitoring could not determine disk usage.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    public function databaseStatus(): bool
    {
        try {
            DB::connection()->getPdo();
            DB::select('select 1');

            return true;
        } catch (Throwable $exception) {
            Log::warning('System monitoring database connectivity check failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    public function queueStatus(?CarbonInterface $checkedAt = null): array
    {
        $checkedAt ??= now();

        try {
            $recentFailed = Schema::hasTable('failed_jobs')
                ? DB::table('failed_jobs')->where('failed_at', '>=', $checkedAt->copy()->subMinutes(15))->count()
                : 0;

            $backlog = $this->queueBacklog($checkedAt);
            $pendingJobs = (int) $backlog['pending_jobs'];
            $stalePendingJobs = (int) $backlog['stale_pending_jobs'];
            $oldestPendingMinutes = $backlog['oldest_pending_minutes'];

            $status = 'healthy';
            if ($recentFailed > 0 || $stalePendingJobs > 0) {
                $status = 'stuck';
            } elseif ($pendingJobs > 0) {
                $status = 'busy';
            }

            return [
                'status' => $status,
                'recent_failed_jobs' => (int) $recentFailed,
                'pending_jobs' => (int) $pendingJobs,
                'stale_pending_jobs' => (int) $stalePendingJobs,
                'oldest_pending_minutes' => $oldestPendingMinutes,
                'driver' => $backlog['driver'],
                'queues' => $backlog['queues'],
            ];
        } catch (Throwable $exception) {
            Log::warning('System monitoring queue status check failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return [
                'status' => 'unknown',
                'recent_failed_jobs' => 0,
                'pending_jobs' => 0,
                'stale_pending_jobs' => 0,
                'oldest_pending_minutes' => null,
                'driver' => (string) config('queue.default'),
                'queues' => [],
            ];
        }
    }

    protected function queueBacklog(CarbonInterface $checkedAt): array
    {
        $connectionName = (string) config('queue.default', 'sync');
        $driver = (string) config("queue.connections.{$connectionName}.driver", $connectionName);
        $queues = collect((array) config('production_infrastructure.queue_rescue.queues', ['default']))
            ->map(fn ($queue) => trim((string) $queue))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($driver === 'database') {
            return $this->databaseQueueBacklog($checkedAt, $driver, $queues);
        }

        if (in_array($driver, ['sync', 'null', 'deferred', 'background'], true)) {
            return $this->emptyQueueBacklog($driver, $queues);
        }

        $connection = Queue::connection($connectionName);
        if ($driver === 'redis' && $connection instanceof RedisQueue) {
            return $this->redisQueueBacklog($connection, $checkedAt, $driver, $queues);
        }

        $pending = collect($queues)->sum(fn (string $queue) => (int) $connection->size($queue));

        return [
            'pending_jobs' => $pending,
            'stale_pending_jobs' => 0,
            'oldest_pending_minutes' => null,
            'driver' => $driver,
            'queues' => $queues,
        ];
    }

    protected function databaseQueueBacklog(CarbonInterface $checkedAt, string $driver, array $queues): array
    {
        if (! Schema::hasTable('jobs')) {
            return $this->emptyQueueBacklog($driver, $queues);
        }

        $staleThreshold = $checkedAt->copy()->subMinutes(
            max(1, (int) config('production_infrastructure.queue_rescue.stale_after_minutes', 5))
        )->timestamp;
        $oldestPendingTimestamp = DB::table('jobs')->min('available_at');

        return [
            'pending_jobs' => (int) DB::table('jobs')->count(),
            'stale_pending_jobs' => (int) DB::table('jobs')->where('available_at', '<=', $staleThreshold)->count(),
            'oldest_pending_minutes' => $oldestPendingTimestamp
                ? max(0, (int) floor(($checkedAt->timestamp - (int) $oldestPendingTimestamp) / 60))
                : null,
            'driver' => $driver,
            'queues' => $queues,
        ];
    }

    protected function redisQueueBacklog(
        RedisQueue $connection,
        CarbonInterface $checkedAt,
        string $driver,
        array $queues
    ): array {
        $redis = $connection->getConnection();
        $staleThreshold = $checkedAt->copy()->subMinutes(
            max(1, (int) config('production_infrastructure.queue_rescue.stale_after_minutes', 5))
        )->timestamp;
        $pending = 0;
        $stale = 0;
        $oldestTimestamp = null;

        foreach ($queues as $queue) {
            $pending += (int) $connection->size($queue);
            $queueKey = $connection->getQueue($queue);

            foreach ((array) $redis->lrange($queueKey, 0, -1) as $payload) {
                $decoded = json_decode((string) $payload, true);
                $pushedAt = (int) floor((float) ($decoded['pushedAt'] ?? 0));
                if ($pushedAt <= 0) {
                    continue;
                }

                $oldestTimestamp = $oldestTimestamp === null ? $pushedAt : min($oldestTimestamp, $pushedAt);
                if ($pushedAt <= $staleThreshold) {
                    $stale++;
                }
            }

            $stale += (int) $redis->zcount($queueKey.':delayed', '-inf', $staleThreshold);
            $stale += (int) $redis->zcount($queueKey.':reserved', '-inf', $staleThreshold);
        }

        return [
            'pending_jobs' => $pending,
            'stale_pending_jobs' => min($pending, $stale),
            'oldest_pending_minutes' => $oldestTimestamp
                ? max(0, (int) floor(($checkedAt->timestamp - $oldestTimestamp) / 60))
                : null,
            'driver' => $driver,
            'queues' => $queues,
        ];
    }

    protected function emptyQueueBacklog(string $driver, array $queues): array
    {
        return [
            'pending_jobs' => 0,
            'stale_pending_jobs' => 0,
            'oldest_pending_minutes' => null,
            'driver' => $driver,
            'queues' => $queues,
        ];
    }

    public function recentApplicationErrors(?CarbonInterface $checkedAt = null): int
    {
        $checkedAt ??= now();

        try {
            $logPath = $this->latestLaravelLogPath();
            if ($logPath === null || ! is_file($logPath)) {
                return 0;
            }

            $size = filesize($logPath) ?: 0;
            $tailBytes = min($size, 2 * 1024 * 1024);
            $handle = @fopen($logPath, 'rb');
            if (! $handle) {
                return 0;
            }

            try {
                if ($tailBytes > 0) {
                    fseek($handle, -1 * $tailBytes, SEEK_END);
                }
                $chunk = stream_get_contents($handle) ?: '';
            } finally {
                fclose($handle);
            }

            $cutoff = $checkedAt->copy()->subMinutes(15);
            $count = 0;

            foreach (preg_split("/\r\n|\n|\r/", $chunk) ?: [] as $line) {
                if (! preg_match('/^\[(?<timestamp>[^\]]+)\]\s+\w+\.(?<level>ERROR|CRITICAL|ALERT|EMERGENCY):/i', $line, $matches)) {
                    continue;
                }

                try {
                    $timestamp = Carbon::parse($matches['timestamp']);
                } catch (Throwable) {
                    continue;
                }

                if ($timestamp->lt($cutoff)) {
                    continue;
                }

                $count++;
            }

            return $count;
        } catch (Throwable $exception) {
            Log::warning('System monitoring application error scan failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return 0;
        }
    }

    public function recentPaymentFailures(?CarbonInterface $checkedAt = null): int
    {
        $checkedAt ??= now();

        try {
            $cutoff = $checkedAt->copy()->subMinutes(15);

            return PaymentOrder::query()
                ->where('created_at', '>=', $cutoff)
                ->whereIn('status', ['failed', 'payment_failed', 'cancelled', 'expired', 'user_dropped'])
                ->count();
        } catch (Throwable $exception) {
            Log::warning('System monitoring payment failure scan failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return 0;
        }
    }

    public function recentAiFailures(?CarbonInterface $checkedAt = null): int
    {
        $checkedAt ??= now();

        try {
            if (! Schema::hasTable('vini_logs')) {
                return 0;
            }

            return ViniLog::query()
                ->where('created_at', '>=', $checkedAt->copy()->subMinutes(15))
                ->get(['meta'])
                ->filter(fn (ViniLog $log) => filled(data_get($log->meta, 'failure')))
                ->count();
        } catch (Throwable $exception) {
            Log::warning('System monitoring AI failure scan failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return 0;
        }
    }

    public function otpDeliveryHealth(?CarbonInterface $checkedAt = null): array
    {
        $checkedAt ??= now();

        try {
            if (! config('observability.otp_delivery.enabled', true) || ! Schema::hasTable('registration_verifications')) {
                return [
                    'total' => 0,
                    'failures' => 0,
                    'failure_rate' => 0.0,
                ];
            }

            $windowMinutes = (int) config('observability.otp_delivery.window_minutes', 15);
            $cutoff = $checkedAt->copy()->subMinutes($windowMinutes);

            $query = RegistrationVerification::query()
                ->where(function ($builder) use ($cutoff): void {
                    $builder->where('delivery_requested_at', '>=', $cutoff)
                        ->orWhere('delivery_started_at', '>=', $cutoff)
                        ->orWhere('delivery_failed_at', '>=', $cutoff)
                        ->orWhere('delivered_at', '>=', $cutoff)
                        ->orWhere('created_at', '>=', $cutoff);
                });

            $total = (clone $query)->count();
            $failures = (clone $query)
                ->where('delivery_status', 'failed')
                ->count();
            $failureRate = $total > 0 ? round(($failures / $total) * 100, 2) : 0.0;

            return [
                'total' => (int) $total,
                'failures' => (int) $failures,
                'failure_rate' => $failureRate,
            ];
        } catch (Throwable $exception) {
            Log::warning('System monitoring OTP delivery health check failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return [
                'total' => 0,
                'failures' => 0,
                'failure_rate' => 0.0,
            ];
        }
    }

    public function alternativeBillingHealth(?CarbonInterface $checkedAt = null): array
    {
        $checkedAt ??= now();

        try {
            if (! Schema::hasTable('external_transaction_reports') || ! Schema::hasTable('alternative_billing_intents')) {
                return [
                    'overdue_reports' => 0,
                    'due_soon_reports' => 0,
                ];
            }

            $deadlineHours = max(1, (int) config('alternative_billing.report_deadline_hours', 24));
            $alertHours = collect((array) config('alternative_billing.report_alert_hours', [1, 12, 20]))
                ->map(fn ($value) => (int) $value)
                ->filter(fn ($value) => $value >= 0)
                ->sort()
                ->values();
            $soonThresholdHours = max(1, $deadlineHours - (int) ($alertHours->max() ?? 0));
            $overdueCutoff = $checkedAt->copy()->subHours($deadlineHours);
            $soonCutoff = $checkedAt->copy()->subHours($soonThresholdHours);

            $baseQuery = ExternalTransactionReport::query()
                ->where('type', 'create')
                ->whereIn('status', ['pending', 'failed'])
                ->whereNull('reported_at')
                ->whereHas('alternativeBillingIntent', fn ($builder) => $builder->whereNotNull('authorized_at'));

            $overdueReports = (clone $baseQuery)
                ->whereHas('alternativeBillingIntent', fn ($builder) => $builder->where('authorized_at', '<=', $overdueCutoff))
                ->count();

            $dueSoonReports = (clone $baseQuery)
                ->whereHas('alternativeBillingIntent', fn ($builder) => $builder->where('authorized_at', '<=', $soonCutoff))
                ->count();

            return [
                'overdue_reports' => (int) $overdueReports,
                'due_soon_reports' => (int) $dueSoonReports,
            ];
        } catch (Throwable $exception) {
            Log::warning('System monitoring alternative billing health check failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return [
                'overdue_reports' => 0,
                'due_soon_reports' => 0,
            ];
        }
    }

    protected function latestLaravelLogPath(): ?string
    {
        $paths = glob(storage_path('logs/laravel*.log')) ?: [];
        if ($paths === []) {
            return null;
        }

        usort($paths, fn (string $a, string $b) => (filemtime($b) ?: 0) <=> (filemtime($a) ?: 0));

        return $paths[0] ?? null;
    }

    protected function currentCpuUsageFromProcStat(): ?float
    {
        $firstSample = $this->readProcStatSnapshot();
        if ($firstSample === null) {
            return null;
        }

        $this->pauseForCpuSample();

        $secondSample = $this->readProcStatSnapshot();
        if ($secondSample === null) {
            return null;
        }

        $deltaTotal = $secondSample['total'] - $firstSample['total'];
        $deltaIdle = $secondSample['idle'] - $firstSample['idle'];

        if ($deltaTotal <= 0) {
            return null;
        }

        $idlePercentage = ($deltaIdle / $deltaTotal) * 100;
        $calculatedCpu = round(max(0, min(100, 100 - $idlePercentage)), 2);

        Log::debug('System monitoring CPU sample calculated.', [
            'raw_idle_start' => $firstSample['idle'],
            'raw_total_start' => $firstSample['total'],
            'raw_idle_end' => $secondSample['idle'],
            'raw_total_end' => $secondSample['total'],
            'deltaIdle' => $deltaIdle,
            'deltaTotal' => $deltaTotal,
            'calculatedCpu' => $calculatedCpu,
        ]);

        return $calculatedCpu;
    }

    protected function readProcStatSnapshot(): ?array
    {
        $raw = @file('/proc/stat', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (! is_array($raw) || $raw === []) {
            return null;
        }

        $cpuLine = collect($raw)->first(fn (string $line) => str_starts_with($line, 'cpu '));
        if (! is_string($cpuLine)) {
            return null;
        }

        $parts = preg_split('/\s+/', trim($cpuLine)) ?: [];
        $values = array_map('intval', array_slice($parts, 1));

        if (count($values) < 4) {
            return null;
        }

        return [
            'idle' => $values[3],
            'total' => array_sum($values),
        ];
    }

    protected function pauseForCpuSample(): void
    {
        usleep(1000000);
    }

    protected function loadAverageOneMinute(): ?float
    {
        $loadAverages = sys_getloadavg();
        $oneMinuteLoad = is_array($loadAverages) ? (float) ($loadAverages[0] ?? 0.0) : 0.0;
        if ($oneMinuteLoad > 0) {
            return round($oneMinuteLoad, 2);
        }

        $raw = @file_get_contents('/proc/loadavg');
        if ($raw === false) {
            return null;
        }

        return round((float) explode(' ', trim($raw))[0], 2);
    }

    protected function isLinux(): bool
    {
        return PHP_OS_FAMILY === 'Linux';
    }
}
