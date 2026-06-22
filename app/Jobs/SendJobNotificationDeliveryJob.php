<?php

namespace App\Jobs;

use App\Models\JobNotificationDelivery;
use App\Services\RestoreWriteGuardService;
use App\Services\Jobs\JobNotificationCampaignService;
use App\Services\Jobs\JobNotificationDeliveryService;
use App\Services\Jobs\JobNotificationDeviceService;
use App\Services\Jobs\JobNotificationTargetUrlService;
use App\Services\Jobs\MobilePushService;
use App\Services\Jobs\WebPushService;
use App\Support\Jobs\JobAlertOptions;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendJobNotificationDeliveryJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public function __construct(
        public int $deliveryId
    ) {
    }

    public function handle(
        RestoreWriteGuardService $writeGuardService,
        JobNotificationDeliveryService $deliveryService,
        JobNotificationDeviceService $deviceService,
        JobNotificationCampaignService $campaignService,
        JobNotificationTargetUrlService $targetUrlService,
        WebPushService $webPushService,
        MobilePushService $mobilePushService,
    ): void {
        if ($writeGuardService->isWritePauseActive()) {
            $this->release(60);

            return;
        }

        $delivery = JobNotificationDelivery::query()
            ->with(['campaign.event', 'campaign.recruitment', 'device'])
            ->find($this->deliveryId);

        if (! $delivery) {
            return;
        }

        $campaign = $delivery->campaign;
        $device = $delivery->device;

        if (! $campaign || ! $device || $campaign->status === JobAlertOptions::CAMPAIGN_CANCELLED) {
            return;
        }

        if (! $device->is_active || $device->is_paused) {
            $deliveryService->markSkipped($delivery, 'Device is inactive or paused.', JobAlertOptions::DELIVERY_UNSUBSCRIBED);
            $campaignService->updateCompletionState($campaign);

            return;
        }

        $delivery = $deliveryService->markSending($delivery);

        $payload = [
            'title' => $campaign->title,
            'body' => $campaign->body,
            'url' => $targetUrlService->buildTrackedUrl($delivery),
            'image' => $campaign->image_url,
            'icon' => '/favicon.ico',
            'badge' => '/favicon.ico',
            'campaign_id' => $campaign->public_id,
            'event_type' => $campaign->event?->event_type,
        ];

        $result = $delivery->channel === JobAlertOptions::CHANNEL_WEB_PUSH
            ? $webPushService->send($delivery, $payload)
            : $mobilePushService->send($delivery, $payload);

        $status = $result['status'] ?? JobAlertOptions::DELIVERY_FAILED;

        if ($status === 'sent') {
            $deliveryService->markSent($delivery, $result);
            $deviceService->markDeliverySuccess($device);
        } elseif (in_array($status, [JobAlertOptions::DELIVERY_SKIPPED, 'skipped'], true)) {
            $deliveryService->markSkipped($delivery, $result['error_message'] ?? 'Delivery skipped.');
        } else {
            $failedDelivery = $deliveryService->markFailed($delivery, $result);

            if (in_array($failedDelivery->status, [
                JobAlertOptions::DELIVERY_INVALID_SUBSCRIPTION,
                JobAlertOptions::DELIVERY_EXPIRED_TOKEN,
                JobAlertOptions::DELIVERY_UNSUBSCRIBED,
            ], true)) {
                $deviceService->markDeliveryFailure($device, $result['error_message'] ?? 'Invalid subscription.', true, JobAlertOptions::PERMISSION_REVOKED);
            } else {
                $deviceService->markDeliveryFailure($device, $result['error_message'] ?? 'Delivery failed.');
            }
        }

        $campaignService->updateCompletionState($campaign->fresh());
    }
}
