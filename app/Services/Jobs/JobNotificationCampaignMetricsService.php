<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationCampaign;
use App\Models\JobNotificationCampaignMetric;
use App\Models\JobNotificationClick;
use App\Models\JobNotificationDelivery;
use App\Support\Jobs\JobAlertOptions;
use App\Support\Jobs\JobNotificationFailureCategory;
use Illuminate\Support\Facades\DB;

class JobNotificationCampaignMetricsService
{
    public function __construct(
        private readonly JobNotificationAudienceResolver $audienceResolver,
    ) {
    }

    public function reconcileCampaign(JobNotificationCampaign $campaign): JobNotificationCampaignMetric
    {
        $matchedCount = $this->audienceResolver->resolveQuery($campaign)->count('job_notification_devices.id');

        $deliveryAgg = JobNotificationDelivery::query()
            ->where('campaign_id', $campaign->id)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as queued_count', [JobAlertOptions::DELIVERY_QUEUED])
            ->selectRaw('SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as sent_count', [JobAlertOptions::DELIVERY_SENT, JobAlertOptions::DELIVERY_DELIVERED])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as failed_count', [JobAlertOptions::DELIVERY_FAILED])
            ->selectRaw('SUM(CASE WHEN status IN (?, ?, ?, ?) THEN 1 ELSE 0 END) as skipped_count', [
                JobAlertOptions::DELIVERY_SKIPPED,
                JobAlertOptions::DELIVERY_INVALID_SUBSCRIPTION,
                JobAlertOptions::DELIVERY_EXPIRED_TOKEN,
                JobAlertOptions::DELIVERY_UNSUBSCRIBED,
            ])
            ->selectRaw('SUM(CASE WHEN failure_category = ? THEN 1 ELSE 0 END) as invalid_subscription_count', [JobNotificationFailureCategory::INVALID_SUBSCRIPTION])
            ->selectRaw('SUM(CASE WHEN failure_category = ? THEN 1 ELSE 0 END) as expired_subscription_count', [JobNotificationFailureCategory::EXPIRED_SUBSCRIPTION])
            ->selectRaw('SUM(CASE WHEN failure_category = ? THEN 1 ELSE 0 END) as permission_revoked_count', [JobNotificationFailureCategory::PERMISSION_REVOKED])
            ->selectRaw('SUM(CASE WHEN is_retryable = 1 THEN 1 ELSE 0 END) as retry_count')
            ->selectRaw('SUM(CASE WHEN failure_category IN (?, ?, ?, ?) THEN 1 ELSE 0 END) as transient_failure_count', [
                JobNotificationFailureCategory::TRANSIENT_NETWORK,
                JobNotificationFailureCategory::PROVIDER_TIMEOUT,
                JobNotificationFailureCategory::PROVIDER_RATE_LIMIT,
                JobNotificationFailureCategory::PROVIDER_SERVER_ERROR,
            ])
            ->selectRaw('SUM(CASE WHEN failure_category IS NOT NULL AND failure_category NOT IN (?, ?, ?, ?) THEN 1 ELSE 0 END) as permanent_failure_count', [
                JobNotificationFailureCategory::TRANSIENT_NETWORK,
                JobNotificationFailureCategory::PROVIDER_TIMEOUT,
                JobNotificationFailureCategory::PROVIDER_RATE_LIMIT,
                JobNotificationFailureCategory::PROVIDER_SERVER_ERROR,
            ])
            ->selectRaw('MIN(sent_at) as first_sent_at')
            ->selectRaw('MAX(sent_at) as last_sent_at')
            ->first();

        $clickAgg = JobNotificationClick::query()
            ->where('campaign_id', $campaign->id)
            ->selectRaw('COALESCE(SUM(click_count), 0) as clicked_count')
            ->selectRaw('COUNT(*) as unique_clicked_devices')
            ->first();

        $sentCount = (int) ($deliveryAgg->sent_count ?? 0);
        $failedCount = (int) ($deliveryAgg->failed_count ?? 0);
        $clickedDevices = (int) ($clickAgg->unique_clicked_devices ?? 0);

        $metric = JobNotificationCampaignMetric::query()->updateOrCreate(
            ['campaign_id' => $campaign->id],
            [
                'matched_count' => $matchedCount,
                'queued_count' => (int) ($deliveryAgg->queued_count ?? 0),
                'sent_count' => $sentCount,
                'provider_accepted_count' => $sentCount,
                'failed_count' => $failedCount,
                'skipped_count' => (int) ($deliveryAgg->skipped_count ?? 0),
                'clicked_count' => (int) ($clickAgg->clicked_count ?? 0),
                'unique_clicked_devices' => $clickedDevices,
                'invalid_subscription_count' => (int) ($deliveryAgg->invalid_subscription_count ?? 0),
                'expired_subscription_count' => (int) ($deliveryAgg->expired_subscription_count ?? 0),
                'permission_revoked_count' => (int) ($deliveryAgg->permission_revoked_count ?? 0),
                'transient_failure_count' => (int) ($deliveryAgg->transient_failure_count ?? 0),
                'permanent_failure_count' => (int) ($deliveryAgg->permanent_failure_count ?? 0),
                'retry_count' => (int) ($deliveryAgg->retry_count ?? 0),
                'first_sent_at' => $deliveryAgg->first_sent_at,
                'last_sent_at' => $deliveryAgg->last_sent_at,
                'completed_at' => $campaign->completed_at,
                'send_rate' => $matchedCount > 0 ? round($sentCount / $matchedCount, 4) : null,
                'failure_rate' => $matchedCount > 0 ? round($failedCount / $matchedCount, 4) : null,
                'click_rate' => $sentCount > 0 ? round($clickedDevices / $sentCount, 4) : null,
            ]
        );

        $campaign->forceFill([
            'total_matched' => $matchedCount,
            'total_queued' => (int) ($deliveryAgg->total ?? 0),
            'total_sent' => $sentCount,
            'total_delivered' => $sentCount,
            'total_failed' => $failedCount,
            'total_skipped' => (int) ($deliveryAgg->skipped_count ?? 0),
            'last_reconciled_at' => now(),
        ])->save();

        return $metric->fresh();
    }

    public function reconcileAllActiveCampaigns(): void
    {
        JobNotificationCampaign::query()
            ->whereIn('status', [
                JobAlertOptions::CAMPAIGN_QUEUED,
                JobAlertOptions::CAMPAIGN_SCHEDULED,
                JobAlertOptions::CAMPAIGN_PROCESSING,
                JobAlertOptions::CAMPAIGN_PARTIALLY_FAILED,
                JobAlertOptions::CAMPAIGN_FAILED,
            ])
            ->chunkById(100, function ($campaigns): void {
                foreach ($campaigns as $campaign) {
                    $this->reconcileCampaign($campaign);
                }
            });
    }

    public function resolveFinalStatus(JobNotificationCampaign $campaign): string
    {
        $pendingCount = JobNotificationDelivery::query()
            ->where('campaign_id', $campaign->id)
            ->where(function ($query): void {
                $query->whereIn('status', [
                    JobAlertOptions::DELIVERY_PENDING,
                    JobAlertOptions::DELIVERY_QUEUED,
                    JobAlertOptions::DELIVERY_SENDING,
                ])->orWhere(function ($retry): void {
                    $retry->where('is_retryable', true)->whereNotNull('next_retry_at');
                });
            })
            ->count();

        if ($pendingCount > 0) {
            return JobAlertOptions::CAMPAIGN_PROCESSING;
        }

        $hasSent = JobNotificationDelivery::query()
            ->where('campaign_id', $campaign->id)
            ->whereIn('status', [JobAlertOptions::DELIVERY_SENT, JobAlertOptions::DELIVERY_DELIVERED])
            ->exists();

        $hasFailed = JobNotificationDelivery::query()
            ->where('campaign_id', $campaign->id)
            ->where('status', JobAlertOptions::DELIVERY_FAILED)
            ->exists();

        return match (true) {
            $hasFailed && $hasSent => JobAlertOptions::CAMPAIGN_PARTIALLY_FAILED,
            $hasFailed && ! $hasSent => JobAlertOptions::CAMPAIGN_FAILED,
            default => JobAlertOptions::CAMPAIGN_COMPLETED,
        };
    }
}
