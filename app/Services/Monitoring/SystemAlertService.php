<?php

namespace App\Services\Monitoring;

use App\Models\SystemAlert;
use App\Models\SystemAlertSetting;
use App\Models\SystemHealthSnapshot;
use App\Notifications\SystemAlertNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

class SystemAlertService
{
    public function currentSettings(): SystemAlertSetting
    {
        return SystemAlertSetting::query()->firstOrCreate(
            ['id' => 1],
            [
                'admin_email' => $this->defaultAdminEmail(),
                'cpu_threshold' => 60,
                'ram_threshold' => 75,
                'disk_threshold' => 80,
                'alert_cooldown_minutes' => 15,
                'enable_email_alerts' => true,
                'error_threshold' => 5,
                'payment_failure_threshold' => 3,
                'ai_failure_threshold' => 5,
            ]
        );
    }

    public function evaluate(array $metrics): Collection
    {
        $settings = $this->currentSettings();
        $definitions = collect($this->alertDefinitions($metrics, $settings));
        $activeKeys = $definitions->pluck('alert_key')->all();

        $alerts = $definitions->map(function (array $definition) use ($settings) {
            return $this->openOrUpdateAlert($definition, $settings);
        });

        $this->resolveRecoveredAlerts($activeKeys);

        return $alerts;
    }

    public function markResolved(SystemAlert $alert): SystemAlert
    {
        $alert->forceFill([
            'status' => 'resolved',
            'resolved_at' => now(),
        ])->save();

        return $alert->fresh();
    }

    public function sendTestAlert(): void
    {
        $settings = $this->currentSettings();
        $testAlert = new SystemAlert([
            'alert_key' => 'test_alert',
            'title' => 'System health test email',
            'message' => 'This is a manual test notification from the Vertex Exam system health center.',
            'severity' => 'info',
            'status' => 'open',
            'source' => 'manual',
            'metric_value' => 'n/a',
        ]);

        $this->dispatchNotification($settings, $testAlert);
    }

    public function recentAlerts(?string $filter = null, int $limit = 25)
    {
        $query = SystemAlert::query()->latest();

        if (in_array($filter, ['info', 'warning', 'critical'], true)) {
            $query->where('severity', $filter);
        }

        if (in_array($filter, ['open', 'resolved'], true)) {
            $query->where('status', $filter);
        }

        return $query->limit($limit)->get();
    }

    protected function openOrUpdateAlert(array $definition, SystemAlertSetting $settings): SystemAlert
    {
        $existing = SystemAlert::query()
            ->where('alert_key', $definition['alert_key'])
            ->where('status', 'open')
            ->latest()
            ->first();

        if (! $existing) {
            $existing = new SystemAlert([
                'alert_key' => $definition['alert_key'],
                'status' => 'open',
            ]);
        }

        $previousSeverity = $existing->severity;

        $existing->fill([
            'title' => $definition['title'],
            'message' => $definition['message'],
            'severity' => $definition['severity'],
            'source' => $definition['source'],
            'metric_value' => $definition['metric_value'],
            'resolved_at' => null,
        ])->save();

        if ($this->shouldSendNotification($existing, $settings, $previousSeverity)
            && $this->dispatchNotification($settings, $existing)) {
            $existing->forceFill([
                'email_sent_at' => now(),
                'cooldown_until' => now()->addMinutes($settings->alert_cooldown_minutes),
            ])->save();
        }

        return $existing->fresh();
    }

    protected function shouldSendNotification(SystemAlert $alert, SystemAlertSetting $settings, ?string $previousSeverity): bool
    {
        if (! $settings->enable_email_alerts || blank($settings->admin_email)) {
            return false;
        }

        if (! $alert->email_sent_at) {
            return true;
        }

        if ($this->severityRank($alert->severity) > $this->severityRank($previousSeverity)) {
            return true;
        }

        return ! $alert->cooldown_until || now()->greaterThanOrEqualTo($alert->cooldown_until);
    }

    protected function dispatchNotification(SystemAlertSetting $settings, SystemAlert $alert): bool
    {
        try {
            Notification::route('mail', $settings->admin_email)
                ->notify(new SystemAlertNotification($alert));

            return true;
        } catch (Throwable $exception) {
            Log::error('System monitoring email notification failed.', [
                'alert_key' => $alert->alert_key,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    protected function resolveRecoveredAlerts(array $activeKeys): void
    {
        SystemAlert::query()
            ->where('status', 'open')
            ->when($activeKeys !== [], fn ($query) => $query->whereNotIn('alert_key', $activeKeys))
            ->when($activeKeys === [], fn ($query) => $query)
            ->get()
            ->each(function (SystemAlert $alert) {
                $alert->forceFill([
                    'status' => 'resolved',
                    'resolved_at' => now(),
                ])->save();
            });
    }

    protected function alertDefinitions(array $metrics, SystemAlertSetting $settings): array
    {
        $definitions = [];

        if ($this->shouldTriggerCpuAlert($metrics, $settings)) {
            $cpuAverage = (float) ($metrics['cpu_1min_avg'] ?? 0);
            $currentCpu = $metrics['current_cpu'] ?? $metrics['cpu_usage'] ?? null;
            $definitions[] = [
                'alert_key' => 'cpu_high',
                'title' => 'CPU usage is high',
                'message' => 'CPU 1-minute average stayed above threshold for 3 consecutive checks.',
                'severity' => 'warning',
                'source' => 'server',
                'metric_value' => sprintf(
                    'avg=%s | current=%s',
                    number_format($cpuAverage, 2).'%',
                    $currentCpu !== null ? number_format((float) $currentCpu, 2).'%' : 'n/a'
                ),
            ];
        }

        if (($metrics['ram_usage'] ?? null) !== null && $metrics['ram_usage'] >= $settings->ram_threshold) {
            $definitions[] = [
                'alert_key' => 'ram_high',
                'title' => 'RAM usage is high',
                'message' => 'RAM usage crossed the configured warning threshold.',
                'severity' => 'warning',
                'source' => 'server',
                'metric_value' => number_format((float) $metrics['ram_usage'], 2).'%',
            ];
        }

        if (($metrics['disk_usage'] ?? null) !== null && $metrics['disk_usage'] >= $settings->disk_threshold) {
            $definitions[] = [
                'alert_key' => 'disk_high',
                'title' => 'Disk usage is high',
                'message' => 'Disk usage crossed the configured critical threshold.',
                'severity' => 'critical',
                'source' => 'server',
                'metric_value' => number_format((float) $metrics['disk_usage'], 2).'%',
            ];
        }

        if (($metrics['db_status'] ?? 'unknown') !== 'up') {
            $definitions[] = [
                'alert_key' => 'db_down',
                'title' => 'DB Down',
                'message' => 'Database connectivity check failed.',
                'severity' => 'critical',
                'source' => 'database',
                'metric_value' => (string) ($metrics['db_status'] ?? 'down'),
            ];
        }

        if (($metrics['queue_status'] ?? 'unknown') === 'stuck') {
            $queueMeta = (array) ($metrics['queue_meta'] ?? []);
            $definitions[] = [
                'alert_key' => 'queue_stuck',
                'title' => 'Queue is stuck',
                'message' => 'Queue has stale pending jobs or recent failed jobs and needs attention.',
                'severity' => 'critical',
                'source' => 'queue',
                'metric_value' => sprintf(
                    'pending=%d, stale=%d, failed=%d',
                    (int) ($queueMeta['pending_jobs'] ?? 0),
                    (int) ($queueMeta['stale_pending_jobs'] ?? 0),
                    (int) ($queueMeta['recent_failed_jobs'] ?? 0),
                ),
            ];
        }

        if (($metrics['recent_500_errors'] ?? 0) >= $settings->error_threshold) {
            $errorCount = (int) $metrics['recent_500_errors'];
            $definitions[] = [
                'alert_key' => 'laravel_errors_high',
                'title' => 'Laravel errors are elevated',
                'message' => 'Recent application error volume crossed the configured threshold.',
                'severity' => $errorCount >= ($settings->error_threshold * 2) ? 'critical' : 'warning',
                'source' => 'application',
                'metric_value' => (string) $errorCount,
            ];
        }

        if (($metrics['payment_failures'] ?? 0) >= $settings->payment_failure_threshold) {
            $definitions[] = [
                'alert_key' => 'payment_failures_high',
                'title' => 'Payment failures are elevated',
                'message' => 'Recent payment failure count crossed the configured critical threshold.',
                'severity' => 'critical',
                'source' => 'payments',
                'metric_value' => (string) ((int) $metrics['payment_failures']),
            ];
        }

        $otpSampleSize = (int) config('observability.otp_delivery.minimum_sample_size', 5);
        $otpFailureRate = (float) ($metrics['otp_delivery_failure_rate'] ?? 0);
        $otpTotal = (int) ($metrics['otp_delivery_total'] ?? 0);
        $otpFailures = (int) ($metrics['otp_delivery_failures'] ?? 0);
        if ((bool) config('observability.otp_delivery.enabled', true)
            && $otpTotal >= $otpSampleSize
            && $otpFailureRate >= (float) config('observability.otp_delivery.warning_rate_percent', 5)) {
            $criticalThreshold = (float) config('observability.otp_delivery.critical_rate_percent', 15);
            $definitions[] = [
                'alert_key' => 'otp_delivery_failure_rate_high',
                'title' => 'OTP delivery failure rate is elevated',
                'message' => 'Recent OTP delivery failures crossed the configured threshold.',
                'severity' => $otpFailureRate >= $criticalThreshold ? 'critical' : 'warning',
                'source' => 'otp',
                'metric_value' => sprintf('%d/%d failed (%.2f%%)', $otpFailures, $otpTotal, $otpFailureRate),
            ];
        }

        if ((int) ($metrics['alternative_billing_overdue_reports'] ?? 0) > 0) {
            $definitions[] = [
                'alert_key' => 'alternative_billing_reports_overdue',
                'title' => 'Alternative billing reports are overdue',
                'message' => 'At least one Google external transaction report appears overdue for the configured deadline.',
                'severity' => 'critical',
                'source' => 'payments',
                'metric_value' => (string) ((int) $metrics['alternative_billing_overdue_reports']),
            ];
        }

        if (($metrics['ai_api_failures'] ?? 0) >= $settings->ai_failure_threshold) {
            $definitions[] = [
                'alert_key' => 'ai_failures_high',
                'title' => 'AI API failures are elevated',
                'message' => 'Recent AI API failure count crossed the configured warning threshold.',
                'severity' => 'warning',
                'source' => 'ai',
                'metric_value' => (string) ((int) $metrics['ai_api_failures']),
            ];
        }

        return $definitions;
    }

    protected function severityRank(?string $severity): int
    {
        return match ($severity) {
            'critical' => 3,
            'warning' => 2,
            'info' => 1,
            default => 0,
        };
    }

    protected function defaultAdminEmail(): string
    {
        return (string) (
            \App\Models\User::query()
                ->where('role', 'admin')
                ->where('is_super_admin', true)
                ->value('email')
            ?: config('mail.from.address')
            ?: 'admin@example.com'
        );
    }

    protected function shouldTriggerCpuAlert(array $metrics, SystemAlertSetting $settings): bool
    {
        $cpuAverage = $metrics['cpu_1min_avg'] ?? null;
        if ($cpuAverage === null || $cpuAverage < $settings->cpu_threshold) {
            return false;
        }

        $recentAverages = SystemHealthSnapshot::query()
            ->whereNotNull('cpu_1min_avg')
            ->latest('checked_at')
            ->limit(3)
            ->pluck('cpu_1min_avg')
            ->all();

        return count($recentAverages) === 3
            && collect($recentAverages)->every(fn ($value) => (float) $value >= $settings->cpu_threshold);
    }
}
