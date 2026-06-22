<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationDelivery;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class WebPushService
{
    public function send(JobNotificationDelivery $delivery, array $payload): array
    {
        $device = $delivery->device;

        if (! config('jobs_alerts.send_enabled')) {
            return [
                'status' => 'skipped',
                'provider' => 'web_push',
                'error_message' => 'Jobs alert sending is currently disabled.',
            ];
        }

        if (! config('jobs_alerts.web_push_enabled')) {
            return [
                'status' => 'skipped',
                'provider' => 'web_push',
                'error_message' => 'Web push is disabled.',
            ];
        }

        if (! filled(config('jobs_alerts.web_push.public_key')) || ! filled(config('jobs_alerts.web_push.private_key')) || ! filled(config('jobs_alerts.web_push.subject'))) {
            return [
                'status' => 'failed',
                'provider' => 'web_push',
                'error_message' => 'Web push VAPID credentials are incomplete.',
            ];
        }

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('jobs_alerts.web_push.subject'),
                    'publicKey' => config('jobs_alerts.web_push.public_key'),
                    'privateKey' => config('jobs_alerts.web_push.private_key'),
                ],
            ], [
                'TTL' => (int) config('jobs_alerts.web_push.ttl', 900),
                'urgency' => (string) config('jobs_alerts.web_push.urgency', 'normal'),
            ]);

            $subscription = Subscription::create([
                'endpoint' => $device->push_endpoint,
                'keys' => [
                    'p256dh' => $device->push_p256dh,
                    'auth' => $device->push_auth,
                ],
                'contentEncoding' => 'aes128gcm',
            ]);

            $report = $webPush->sendOneNotification($subscription, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $response = $report->getResponse();

            if ($report->isSuccess()) {
                return [
                    'status' => 'sent',
                    'provider' => 'web_push',
                    'response_code' => $response?->getStatusCode(),
                    'response_body' => $report->getResponseContent(),
                    'provider_message_id' => null,
                ];
            }

            if ($report->isSubscriptionExpired()) {
                return [
                    'status' => 'invalid_subscription',
                    'provider' => 'web_push',
                    'response_code' => $response?->getStatusCode(),
                    'response_body' => $report->getResponseContent(),
                    'error_message' => $report->getReason(),
                ];
            }

            return [
                'status' => 'failed',
                'provider' => 'web_push',
                'response_code' => $response?->getStatusCode(),
                'response_body' => $report->getResponseContent(),
                'error_message' => $report->getReason(),
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'failed',
                'provider' => 'web_push',
                'error_message' => $exception->getMessage(),
            ];
        }
    }
}
