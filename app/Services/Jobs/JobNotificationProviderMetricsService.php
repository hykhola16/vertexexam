<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationDeliveryAttempt;
use App\Models\JobNotificationProviderMetric;
use App\Support\Jobs\JobNotificationFailureCategory;
use Illuminate\Support\Carbon;

class JobNotificationProviderMetricsService
{
    public function aggregateHour(?Carbon $hour = null, ?string $provider = null): void
    {
        $hour = ($hour ?: now())->copy()->startOfHour();
        $query = JobNotificationDeliveryAttempt::query()
            ->whereBetween('created_at', [$hour, $hour->copy()->endOfHour()]);

        if ($provider) {
            $query->where('provider', $provider);
        }

        $query->get()
            ->groupBy(fn (JobNotificationDeliveryAttempt $attempt) => $attempt->provider.'|'.$attempt->channel)
            ->each(function ($attempts, $key) use ($hour): void {
                [$providerValue, $channel] = explode('|', $key);
                $latencies = $attempts->pluck('latency_ms')->filter()->sort()->values();

                JobNotificationProviderMetric::query()->updateOrCreate(
                    [
                        'metric_hour' => $hour,
                        'provider' => $providerValue,
                        'channel' => $channel,
                    ],
                    [
                        'requests_total' => $attempts->count(),
                        'requests_accepted' => $attempts->where('status', 'accepted')->count(),
                        'requests_failed' => $attempts->where('status', 'failed')->count(),
                        'rate_limited_count' => $attempts->where('failure_category', JobNotificationFailureCategory::PROVIDER_RATE_LIMIT)->count(),
                        'timeout_count' => $attempts->where('failure_category', JobNotificationFailureCategory::PROVIDER_TIMEOUT)->count(),
                        'invalid_subscription_count' => $attempts->where('failure_category', JobNotificationFailureCategory::INVALID_SUBSCRIPTION)->count(),
                        'permission_revoked_count' => $attempts->where('failure_category', JobNotificationFailureCategory::PERMISSION_REVOKED)->count(),
                        'provider_4xx_count' => $attempts->filter(fn ($attempt) => str_starts_with((string) $attempt->response_code, '4'))->count(),
                        'provider_5xx_count' => $attempts->filter(fn ($attempt) => str_starts_with((string) $attempt->response_code, '5'))->count(),
                        'average_latency_ms' => $latencies->isNotEmpty() ? (int) round($latencies->avg()) : null,
                        'p95_latency_ms' => $latencies->isNotEmpty() ? (int) $latencies->get((int) floor(($latencies->count() - 1) * 0.95)) : null,
                    ]
                );
            });
    }

    public function healthSummary(): array
    {
        return JobNotificationProviderMetric::query()
            ->where('metric_hour', '>=', now()->subHours(6)->startOfHour())
            ->orderByDesc('metric_hour')
            ->get()
            ->groupBy('provider')
            ->map(function ($rows, $provider): array {
                $requestsTotal = (int) $rows->sum('requests_total');
                $failed = (int) $rows->sum('requests_failed');
                $timeouts = (int) $rows->sum('timeout_count');
                $failureRate = $requestsTotal > 0 ? $failed / $requestsTotal : 0;
                $timeoutRate = $requestsTotal > 0 ? $timeouts / $requestsTotal : 0;
                $lastAcceptedRow = $rows->first(fn ($row) => $row->requests_accepted > 0);
                $lastFailedRow = $rows->first(fn ($row) => $row->requests_failed > 0);

                $status = 'operational';
                if (! $lastAcceptedRow || optional($lastAcceptedRow->metric_hour)->lt(now()->subMinutes((int) config('jobs_alerts.health.provider_no_success_minutes', 30)))) {
                    $status = 'outage';
                } elseif (
                    $failureRate >= (float) config('jobs_alerts.health.failure_rate_critical', 0.25) ||
                    $timeoutRate >= (float) config('jobs_alerts.health.timeout_rate_warning', 0.08)
                ) {
                    $status = 'degraded';
                }

                return [
                    'provider' => $provider,
                    'channel' => $rows->first()?->channel,
                    'requests_total' => $requestsTotal,
                    'requests_accepted' => (int) $rows->sum('requests_accepted'),
                    'requests_failed' => $failed,
                    'failure_rate' => round($failureRate, 4),
                    'rate_limited_count' => (int) $rows->sum('rate_limited_count'),
                    'timeout_count' => $timeouts,
                    'timeout_rate' => round($timeoutRate, 4),
                    'invalid_subscription_count' => (int) $rows->sum('invalid_subscription_count'),
                    'permission_revoked_count' => (int) $rows->sum('permission_revoked_count'),
                    'average_latency_ms' => (int) round($rows->avg('average_latency_ms') ?: 0),
                    'p95_latency_ms' => (int) round($rows->max('p95_latency_ms') ?: 0),
                    'last_successful_request_at' => optional($lastAcceptedRow?->metric_hour)->toDateTimeString(),
                    'last_failure_at' => optional($lastFailedRow?->metric_hour)->toDateTimeString(),
                    'status' => $status,
                ];
            })
            ->values()
            ->all();
    }
}
