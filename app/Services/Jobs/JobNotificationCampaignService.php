<?php

namespace App\Services\Jobs;

use App\Jobs\SendJobNotificationCampaignJob;
use App\Models\JobNotificationCampaign;
use App\Models\JobNotificationDelivery;
use App\Models\User;
use App\Support\Jobs\JobAlertOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JobNotificationCampaignService
{
    public function __construct(
        private readonly JobNotificationAudienceResolver $audienceResolver,
        private readonly JobNotificationDeliveryService $deliveryService,
        private readonly JobNotificationCampaignMetricsService $campaignMetricsService,
        private readonly JobNotificationRetryService $retryService,
    ) {
    }

    public function createDraft(User $admin, array $payload): JobNotificationCampaign
    {
        return DB::transaction(function () use ($admin, $payload): JobNotificationCampaign {
            $existing = null;

            if (! empty($payload['notification_event_id'])) {
                $existing = JobNotificationCampaign::query()
                    ->where('notification_event_id', $payload['notification_event_id'])
                    ->where('channel', $payload['channel'])
                    ->where('audience_type', $payload['audience_type'])
                    ->whereIn('status', [
                        JobAlertOptions::CAMPAIGN_DRAFT,
                        JobAlertOptions::CAMPAIGN_SCHEDULED,
                        JobAlertOptions::CAMPAIGN_QUEUED,
                        JobAlertOptions::CAMPAIGN_PROCESSING,
                    ])
                    ->first();
            }

            $campaign = $existing ?: new JobNotificationCampaign([
                'public_id' => $this->generatePublicId(),
            ]);

            $campaign->fill([
                'notification_event_id' => $payload['notification_event_id'] ?? null,
                'recruitment_id' => $payload['recruitment_id'] ?? null,
                'title' => trim((string) $payload['title']),
                'body' => trim((string) $payload['body']),
                'target_url' => trim((string) $payload['target_url']),
                'image_url' => $payload['image_url'] ?? null,
                'audience_type' => $payload['audience_type'],
                'channel' => $payload['channel'],
                'provider' => $this->resolveProvider($payload['channel']),
                'status' => $payload['status'] ?? JobAlertOptions::CAMPAIGN_DRAFT,
                'scheduled_at' => $payload['scheduled_at'] ?? null,
                'is_test_devices_only' => (bool) ($payload['is_test_devices_only'] ?? false),
                'created_by' => $campaign->exists ? $campaign->created_by : $admin->id,
                'approved_by' => $campaign->approved_by,
                'metadata' => array_merge((array) $campaign->metadata, [
                    'event_type' => $payload['event_type'] ?? null,
                ]),
            ]);
            $campaign->save();

            $this->refreshCounters($campaign);

            return $campaign->fresh(['event', 'recruitment', 'deliveries']);
        });
    }

    public function preview(JobNotificationCampaign $campaign): array
    {
        return $this->audienceResolver->counts($campaign);
    }

    public function sendNow(JobNotificationCampaign $campaign, User $admin): JobNotificationCampaign
    {
        if ($campaign->status === JobAlertOptions::CAMPAIGN_CANCELLED) {
            throw ValidationException::withMessages([
                'campaign' => 'Cancelled campaigns cannot be sent.',
            ]);
        }

        $campaign->forceFill([
            'status' => JobAlertOptions::CAMPAIGN_QUEUED,
            'approved_by' => $admin->id,
            'scheduled_at' => null,
            'cancelled_at' => null,
        ])->save();

        SendJobNotificationCampaignJob::dispatch($campaign->id)->onQueue('notifications');

        return $campaign->fresh();
    }

    public function schedule(JobNotificationCampaign $campaign, User $admin, string $scheduledAt): JobNotificationCampaign
    {
        $campaign->forceFill([
            'status' => JobAlertOptions::CAMPAIGN_SCHEDULED,
            'approved_by' => $admin->id,
            'scheduled_at' => $scheduledAt,
            'cancelled_at' => null,
        ])->save();

        return $campaign->fresh();
    }

    public function cancel(JobNotificationCampaign $campaign): JobNotificationCampaign
    {
        $campaign->forceFill([
            'status' => JobAlertOptions::CAMPAIGN_CANCELLED,
            'cancelled_at' => now(),
        ])->save();

        return $campaign->fresh();
    }

    public function duplicate(JobNotificationCampaign $campaign, User $admin): JobNotificationCampaign
    {
        $copy = $campaign->replicate([
            'public_id',
            'status',
            'scheduled_at',
            'started_at',
            'completed_at',
            'cancelled_at',
            'total_matched',
            'total_queued',
            'total_sent',
            'total_delivered',
            'total_failed',
            'total_skipped',
        ]);
        $copy->public_id = $this->generatePublicId();
        $copy->status = JobAlertOptions::CAMPAIGN_DRAFT;
        $copy->created_by = $admin->id;
        $copy->approved_by = null;
        $copy->save();

        return $copy->fresh();
    }

    public function refreshCounters(JobNotificationCampaign $campaign): JobNotificationCampaign
    {
        $this->campaignMetricsService->reconcileCampaign($campaign);

        return $campaign->fresh('metric');
    }

    public function updateCompletionState(JobNotificationCampaign $campaign): JobNotificationCampaign
    {
        $campaign = $this->refreshCounters($campaign);
        $resolvedStatus = $this->campaignMetricsService->resolveFinalStatus($campaign);

        if ($resolvedStatus === JobAlertOptions::CAMPAIGN_PROCESSING) {
            $campaign->forceFill([
                'status' => JobAlertOptions::CAMPAIGN_PROCESSING,
                'started_at' => $campaign->started_at ?: now(),
            ])->save();

            return $campaign->fresh();
        }

        $campaign->forceFill([
            'status' => $resolvedStatus,
            'started_at' => $campaign->started_at ?: now(),
            'completed_at' => now(),
        ])->save();

        $this->campaignMetricsService->reconcileCampaign($campaign->fresh());

        return $campaign->fresh();
    }

    public function retryDelivery(JobNotificationDelivery $delivery): JobNotificationDelivery
    {
        return $this->retryService->retry($delivery);
    }

    private function generatePublicId(): string
    {
        do {
            $publicId = 'JCP-'.strtoupper(Str::random(10));
        } while (JobNotificationCampaign::query()->where('public_id', $publicId)->exists());

        return $publicId;
    }

    private function resolveProvider(string $channel): string
    {
        return $channel === JobAlertOptions::CHANNEL_MOBILE_PUSH
            ? JobAlertOptions::PROVIDER_ONESIGNAL
            : JobAlertOptions::PROVIDER_WEB_PUSH;
    }
}
