<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationCampaign;
use App\Models\JobNotificationDailyMetric;
use App\Models\JobNotificationDelivery;
use App\Models\JobNotificationDevice;
use App\Models\JobNotificationPreference;
use App\Support\Jobs\JobAlertOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class JobNotificationAnalyticsService
{
    public function overview(?Carbon $from = null, ?Carbon $to = null): array
    {
        $from = ($from ?: now()->subDays(29))->copy()->startOfDay();
        $to = ($to ?: now())->copy()->endOfDay();

        $devices = JobNotificationDevice::query();
        $campaigns = JobNotificationCampaign::query()->whereBetween('created_at', [$from, $to]);
        $deliveries = JobNotificationDelivery::query()->whereBetween('created_at', [$from, $to]);

        return [
            'cards' => [
                'active_devices' => JobNotificationDevice::query()->active()->count(),
                'web_devices' => JobNotificationDevice::query()->active()->where('channel', JobAlertOptions::CHANNEL_WEB_PUSH)->count(),
                'mobile_devices' => JobNotificationDevice::query()->active()->where('channel', JobAlertOptions::CHANNEL_MOBILE_PUSH)->count(),
                'new_devices' => JobNotificationDevice::query()->whereBetween('created_at', [$from, $to])->count(),
                'campaigns_created' => (clone $campaigns)->count(),
                'campaigns_sent' => (clone $campaigns)->whereNotNull('started_at')->count(),
                'queued' => (clone $deliveries)->where('status', JobAlertOptions::DELIVERY_QUEUED)->count(),
                'provider_accepted' => (clone $deliveries)->whereIn('status', [JobAlertOptions::DELIVERY_SENT, JobAlertOptions::DELIVERY_DELIVERED])->count(),
                'failed' => (clone $deliveries)->where('status', JobAlertOptions::DELIVERY_FAILED)->count(),
                'retry_pending' => JobNotificationDelivery::query()->where('is_retryable', true)->whereNotNull('next_retry_at')->count(),
            ],
            'daily_trend' => JobNotificationDailyMetric::query()
                ->whereBetween('metric_date', [$from->toDateString(), $to->toDateString()])
                ->whereNull('channel')
                ->orderBy('metric_date')
                ->get(),
            'channel_split' => [
                'web_push' => JobNotificationDevice::query()->active()->where('channel', JobAlertOptions::CHANNEL_WEB_PUSH)->count(),
                'mobile_push' => JobNotificationDevice::query()->active()->where('channel', JobAlertOptions::CHANNEL_MOBILE_PUSH)->count(),
            ],
            'queue_health' => $this->queueHealthSummary(),
            'preference_rankings' => $this->preferenceInsights(),
            'event_performance' => $this->eventPerformance($from, $to),
        ];
    }

    public function aggregateDate(Carbon $date): void
    {
        $date = $date->copy()->startOfDay();

        $rows = [
            ['channel' => null, 'provider' => null, 'platform' => null],
            ['channel' => JobAlertOptions::CHANNEL_WEB_PUSH, 'provider' => JobAlertOptions::PROVIDER_WEB_PUSH, 'platform' => JobAlertOptions::PLATFORM_WEB],
            ['channel' => JobAlertOptions::CHANNEL_MOBILE_PUSH, 'provider' => JobAlertOptions::PROVIDER_ONESIGNAL, 'platform' => null],
        ];

        foreach ($rows as $dimensions) {
            $deviceQuery = JobNotificationDevice::query();
            $deliveryQuery = JobNotificationDelivery::query()->whereDate('created_at', $date);

            if ($dimensions['channel']) {
                $deviceQuery->where('channel', $dimensions['channel']);
                $deliveryQuery->where('channel', $dimensions['channel']);
            }
            if ($dimensions['platform']) {
                $deviceQuery->where('platform', $dimensions['platform']);
            }
            if ($dimensions['provider']) {
                $deviceQuery->where('provider', $dimensions['provider']);
                $deliveryQuery->where('provider', $dimensions['provider']);
            }

            $payload = [
                'metric_date' => $date->toDateString(),
                'dimensions_hash' => $this->dimensionsHash($dimensions),
                'channel' => $dimensions['channel'],
                'provider' => $dimensions['provider'],
                'platform' => $dimensions['platform'],
                'event_type' => null,
                'devices_total' => (clone $deviceQuery)->count(),
                'devices_active' => (clone $deviceQuery)->active()->count(),
                'devices_new' => (clone $deviceQuery)->whereDate('created_at', $date)->count(),
                'devices_paused' => (clone $deviceQuery)->where('is_paused', true)->count(),
                'devices_disabled' => (clone $deviceQuery)->whereNotNull('disabled_at')->count(),
                'devices_invalid' => (clone $deviceQuery)->whereIn('permission_status', [JobAlertOptions::PERMISSION_DENIED, JobAlertOptions::PERMISSION_REVOKED])->count(),
                'preferences_created' => JobNotificationPreference::query()
                    ->whereDate('created_at', $date)
                    ->when($dimensions['channel'], fn ($query) => $query->whereHas('device', fn ($device) => $device->where('channel', $dimensions['channel'])))
                    ->count(),
                'preferences_removed' => 0,
                'campaigns_created' => JobNotificationCampaign::query()
                    ->whereDate('created_at', $date)
                    ->when($dimensions['channel'], fn ($query) => $query->where('channel', $dimensions['channel']))
                    ->count(),
                'campaigns_sent' => JobNotificationCampaign::query()
                    ->whereDate('started_at', $date)
                    ->when($dimensions['channel'], fn ($query) => $query->where('channel', $dimensions['channel']))
                    ->count(),
                'deliveries_matched' => JobNotificationCampaign::query()
                    ->whereDate('created_at', $date)
                    ->when($dimensions['channel'], fn ($query) => $query->where('channel', $dimensions['channel']))
                    ->sum('total_matched'),
                'deliveries_queued' => (clone $deliveryQuery)->count(),
                'deliveries_sent' => (clone $deliveryQuery)->whereIn('status', [JobAlertOptions::DELIVERY_SENT, JobAlertOptions::DELIVERY_DELIVERED])->count(),
                'deliveries_provider_accepted' => (clone $deliveryQuery)->whereIn('status', [JobAlertOptions::DELIVERY_SENT, JobAlertOptions::DELIVERY_DELIVERED])->count(),
                'deliveries_failed' => (clone $deliveryQuery)->where('status', JobAlertOptions::DELIVERY_FAILED)->count(),
                'deliveries_skipped' => (clone $deliveryQuery)->whereIn('status', [
                    JobAlertOptions::DELIVERY_SKIPPED,
                    JobAlertOptions::DELIVERY_INVALID_SUBSCRIPTION,
                    JobAlertOptions::DELIVERY_EXPIRED_TOKEN,
                    JobAlertOptions::DELIVERY_UNSUBSCRIBED,
                ])->count(),
                'clicks' => DB::table('job_notification_clicks')->whereDate('created_at', $date)->sum('click_count'),
                'unique_click_devices' => DB::table('job_notification_clicks')->whereDate('created_at', $date)->count(),
            ];

            JobNotificationDailyMetric::query()->updateOrCreate(
                ['metric_date' => $payload['metric_date'], 'dimensions_hash' => $payload['dimensions_hash']],
                $payload
            );
        }
    }

    public function preferenceInsights(): array
    {
        return [
            'total_preferences' => JobNotificationPreference::query()->count(),
            'average_preferences_per_device' => round((float) JobNotificationPreference::query()->count() / max(1, JobNotificationDevice::query()->count()), 2),
            'most_followed_recruitments' => JobNotificationPreference::query()
                ->selectRaw('recruitment_id, COUNT(*) as total')
                ->whereNotNull('recruitment_id')
                ->groupBy('recruitment_id')
                ->with('recruitment:id,title')
                ->orderByDesc('total')
                ->limit(10)
                ->get(),
            'most_followed_exams' => JobNotificationPreference::query()
                ->selectRaw('exam_name, COUNT(*) as total')
                ->whereNotNull('exam_name')
                ->groupBy('exam_name')
                ->orderByDesc('total')
                ->limit(10)
                ->get(),
            'most_followed_organizations' => JobNotificationPreference::query()
                ->selectRaw('organization_name, COUNT(*) as total')
                ->whereNotNull('organization_name')
                ->groupBy('organization_name')
                ->orderByDesc('total')
                ->limit(10)
                ->get(),
            'most_followed_states' => JobNotificationPreference::query()
                ->selectRaw('state_name, COUNT(*) as total')
                ->whereNotNull('state_name')
                ->groupBy('state_name')
                ->orderByDesc('total')
                ->limit(10)
                ->get(),
            'most_followed_categories' => JobNotificationPreference::query()
                ->selectRaw('category_name, COUNT(*) as total')
                ->whereNotNull('category_name')
                ->groupBy('category_name')
                ->orderByDesc('total')
                ->limit(10)
                ->get(),
            'event_type_preferences' => JobNotificationPreference::query()
                ->selectRaw('event_type, SUM(CASE WHEN is_enabled = 1 THEN 1 ELSE 0 END) as enabled_total, SUM(CASE WHEN is_enabled = 0 THEN 1 ELSE 0 END) as disabled_total')
                ->whereNotNull('event_type')
                ->groupBy('event_type')
                ->orderByDesc('enabled_total')
                ->get(),
        ];
    }

    public function eventPerformance(Carbon $from, Carbon $to): Collection
    {
        return JobNotificationCampaign::query()
            ->whereBetween('created_at', [$from, $to])
            ->get()
            ->groupBy(fn (JobNotificationCampaign $campaign) => (string) data_get($campaign->metadata, 'event_type', 'unknown'))
            ->map(function (Collection $campaigns, string $eventType) {
                $sentCount = (int) $campaigns->sum('total_sent');
                $failedCount = (int) $campaigns->sum('total_failed');
                $clicks = DB::table('job_notification_clicks')
                    ->join('job_notification_deliveries', 'job_notification_deliveries.id', '=', 'job_notification_clicks.delivery_id')
                    ->join('job_notification_campaigns', 'job_notification_campaigns.id', '=', 'job_notification_deliveries.campaign_id')
                    ->whereIn('job_notification_campaigns.id', $campaigns->pluck('id'))
                    ->sum('job_notification_clicks.click_count');

                return [
                    'event_type' => $eventType,
                    'campaign_count' => $campaigns->count(),
                    'average_audience' => round((float) $campaigns->avg('total_matched'), 2),
                    'sent_count' => $sentCount,
                    'failure_rate' => $sentCount > 0 ? round($failedCount / max(1, ($sentCount + $failedCount)), 4) : 0,
                    'click_count' => (int) $clicks,
                    'click_rate' => $sentCount > 0 ? round((int) $clicks / max(1, $sentCount), 4) : 0,
                ];
            })
            ->sortByDesc('campaign_count')
            ->values();
    }

    private function dimensionsHash(array $dimensions): string
    {
        ksort($dimensions);

        return hash('sha256', json_encode($dimensions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function queueHealthSummary(): array
    {
        if (! Schema::hasTable('jobs')) {
            return [
                'pending_jobs' => 0,
                'oldest_job_age_minutes' => null,
                'queues' => [],
            ];
        }

        $queues = DB::table('jobs')
            ->selectRaw('queue, COUNT(*) as total, MIN(created_at) as oldest_created_at')
            ->whereIn('queue', ['notifications', 'notifications-web', 'notifications-mobile'])
            ->groupBy('queue')
            ->get();

        $oldestCreatedAt = $queues->pluck('oldest_created_at')->filter()->min();

        return [
            'pending_jobs' => (int) $queues->sum('total'),
            'oldest_job_age_minutes' => $oldestCreatedAt ? now()->diffInMinutes(Carbon::createFromTimestamp($oldestCreatedAt)) : null,
            'queues' => $queues,
        ];
    }
}
