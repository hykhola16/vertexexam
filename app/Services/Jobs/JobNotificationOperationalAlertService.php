<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationCampaign;
use App\Models\JobNotificationDelivery;
use App\Models\JobNotificationOperationalAlert;
use App\Models\User;
use App\Support\Jobs\JobAlertOptions;

class JobNotificationOperationalAlertService
{
    public function __construct(
        private readonly JobNotificationProviderMetricsService $providerMetricsService,
    ) {
    }

    public function open(string $type, string $severity, string $title, string $message, array $attributes = []): JobNotificationOperationalAlert
    {
        $dedupeKey = (string) ($attributes['dedupe_key'] ?? $type.'|'.($attributes['provider'] ?? 'all').'|'.($attributes['channel'] ?? 'all').'|'.($attributes['campaign_id'] ?? 'none'));

        return JobNotificationOperationalAlert::query()->updateOrCreate(
            ['active_dedupe_key' => $dedupeKey],
            [
                'alert_type' => $type,
                'severity' => $severity,
                'title' => $title,
                'message' => $message,
                'provider' => $attributes['provider'] ?? null,
                'channel' => $attributes['channel'] ?? null,
                'campaign_id' => $attributes['campaign_id'] ?? null,
                'delivery_id' => $attributes['delivery_id'] ?? null,
                'dedupe_key' => $dedupeKey,
                'active_dedupe_key' => $dedupeKey,
                'status' => 'open',
                'triggered_at' => now(),
                'metadata' => $attributes['metadata'] ?? null,
                'resolved_at' => null,
            ]
        );
    }

    public function acknowledge(JobNotificationOperationalAlert $alert, User $admin): JobNotificationOperationalAlert
    {
        $alert->forceFill([
            'status' => 'acknowledged',
            'acknowledged_at' => now(),
            'acknowledged_by' => $admin->id,
        ])->save();

        return $alert->fresh();
    }

    public function resolve(JobNotificationOperationalAlert $alert): JobNotificationOperationalAlert
    {
        $alert->forceFill([
            'status' => 'resolved',
            'resolved_at' => now(),
            'active_dedupe_key' => null,
        ])->save();

        return $alert->fresh();
    }

    public function resolveByDedupeKey(string $dedupeKey): void
    {
        JobNotificationOperationalAlert::query()
            ->where('active_dedupe_key', $dedupeKey)
            ->get()
            ->each(fn (JobNotificationOperationalAlert $alert) => $this->resolve($alert));
    }

    public function evaluate(): void
    {
        if (! config('jobs_alerts.health_monitoring_enabled', true)) {
            return;
        }

        $retryBacklog = JobNotificationDelivery::query()
            ->where('status', JobAlertOptions::DELIVERY_FAILED)
            ->where('is_retryable', true)
            ->whereNotNull('next_retry_at')
            ->count();

        if ($retryBacklog >= (int) config('jobs_alerts.health.retry_backlog_critical', 100)) {
            $this->open('retry_backlog', 'critical', 'Retry backlog is critical', 'Eligible failed deliveries are piling up and require worker attention.', [
                'channel' => 'all',
                'metadata' => ['retry_backlog' => $retryBacklog],
                'dedupe_key' => 'retry_backlog|critical',
            ]);
        } elseif ($retryBacklog >= (int) config('jobs_alerts.health.retry_backlog_warning', 25)) {
            $this->open('retry_backlog', 'warning', 'Retry backlog needs review', 'There is a growing retry backlog for jobs notifications.', [
                'channel' => 'all',
                'metadata' => ['retry_backlog' => $retryBacklog],
                'dedupe_key' => 'retry_backlog|warning',
            ]);
        } else {
            $this->resolveByDedupeKey('retry_backlog|warning');
            $this->resolveByDedupeKey('retry_backlog|critical');
        }

        JobNotificationCampaign::query()
            ->where('status', JobAlertOptions::CAMPAIGN_PROCESSING)
            ->where('started_at', '<', now()->subMinutes((int) config('jobs_alerts.health.campaign_stuck_minutes', 20)))
            ->get()
            ->each(function (JobNotificationCampaign $campaign): void {
                $this->open('campaign_stuck', 'warning', 'Notification campaign looks stuck', 'Campaign is still processing beyond the expected window.', [
                    'campaign_id' => $campaign->id,
                    'provider' => $campaign->provider,
                    'channel' => $campaign->channel,
                    'dedupe_key' => 'campaign_stuck|'.$campaign->public_id,
                ]);
            });

        foreach ($this->providerMetricsService->healthSummary() as $provider) {
            $dedupeKey = 'provider_health|'.$provider['provider'];

            if ($provider['status'] === 'outage') {
                $this->open('provider_outage', 'critical', strtoupper($provider['provider']).' appears unavailable', 'No recent successful provider acceptance was detected inside the configured health window.', [
                    'provider' => $provider['provider'],
                    'channel' => $provider['channel'],
                    'metadata' => $provider,
                    'dedupe_key' => $dedupeKey,
                ]);

                continue;
            }

            if ($provider['status'] === 'degraded') {
                $this->open('provider_degraded', 'warning', strtoupper($provider['provider']).' is degraded', 'Failure or timeout rate has crossed the configured warning threshold.', [
                    'provider' => $provider['provider'],
                    'channel' => $provider['channel'],
                    'metadata' => $provider,
                    'dedupe_key' => $dedupeKey,
                ]);

                continue;
            }

            $this->resolveByDedupeKey($dedupeKey);
        }
    }
}
