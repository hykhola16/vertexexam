<?php

namespace App\Jobs;

use App\Models\JobNotificationCampaign;
use App\Services\RestoreWriteGuardService;
use App\Services\Jobs\JobNotificationAudienceResolver;
use App\Services\Jobs\JobNotificationCampaignService;
use App\Services\Jobs\JobNotificationDeliveryService;
use App\Support\Jobs\JobAlertOptions;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendJobNotificationCampaignJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public function __construct(
        public int $campaignId
    ) {
    }

    public function handle(
        RestoreWriteGuardService $writeGuardService,
        JobNotificationAudienceResolver $audienceResolver,
        JobNotificationDeliveryService $deliveryService,
        JobNotificationCampaignService $campaignService,
    ): void {
        if ($writeGuardService->isWritePauseActive()) {
            $this->release(60);

            return;
        }

        $campaign = JobNotificationCampaign::query()->with(['event', 'recruitment'])->find($this->campaignId);

        if (! $campaign || $campaign->status === JobAlertOptions::CAMPAIGN_CANCELLED) {
            return;
        }

        if ($campaign->scheduled_at && $campaign->scheduled_at->isFuture()) {
            return;
        }

        $campaign->forceFill([
            'status' => JobAlertOptions::CAMPAIGN_PROCESSING,
            'started_at' => $campaign->started_at ?: now(),
            'completed_at' => null,
            'cancelled_at' => null,
        ])->save();

        $chunkSize = max(50, (int) config('jobs_alerts.delivery_chunk_size', 200));

        $audienceResolver->resolveQuery($campaign)
            ->orderBy('job_notification_devices.id')
            ->chunkById($chunkSize, function ($devices) use ($campaign, $deliveryService): void {
                foreach ($devices as $device) {
                    $delivery = $deliveryService->queue($campaign, $device, $device->channel);

                    SendJobNotificationDeliveryJob::dispatch($delivery->id)
                        ->onQueue($device->channel === JobAlertOptions::CHANNEL_WEB_PUSH ? 'notifications-web' : 'notifications-mobile');
                }
            }, 'job_notification_devices.id', 'id');

        $campaignService->updateCompletionState($campaign->fresh());
    }
}
