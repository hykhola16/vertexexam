<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationDelivery;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class MobilePushService
{
    public function send(JobNotificationDelivery $delivery, array $payload): array
    {
        // For mobile_push devices, push_token stores the OneSignal subscription ID.
        if (! config('jobs_alerts.send_enabled')) {
            return [
                'status' => 'skipped',
                'provider' => 'onesignal',
                'error_message' => 'Jobs alert sending is currently disabled.',
            ];
        }

        if (! config('jobs_alerts.mobile_push_enabled')) {
            return [
                'status' => 'skipped',
                'provider' => 'onesignal',
                'error_message' => 'Mobile push is disabled.',
            ];
        }

        if (! config('services.onesignal.enabled') || ! filled(config('services.onesignal.app_id')) || ! filled(config('services.onesignal.rest_api_key'))) {
            return [
                'status' => 'failed',
                'provider' => 'onesignal',
                'error_message' => 'OneSignal mobile push credentials are incomplete.',
            ];
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Key '.config('services.onesignal.rest_api_key'),
                'Content-Type' => 'application/json',
            ])->post('https://api.onesignal.com/notifications', array_filter([
                'app_id' => config('services.onesignal.app_id'),
                'target_channel' => 'push',
                'include_subscription_ids' => [$delivery->device->push_token],
                'headings' => ['en' => $payload['title'] ?? 'Job Update'],
                'contents' => ['en' => $payload['body'] ?? 'A new recruitment update is available.'],
                'url' => $payload['url'] ?? null,
                'android_channel_id' => config('services.onesignal.android_channel_id') ?: null,
                'data' => [
                    'campaign_id' => $payload['campaign_id'] ?? null,
                    'event_type' => $payload['event_type'] ?? null,
                    'action_url' => $payload['url'] ?? null,
                ],
            ], fn ($value) => $value !== null && $value !== ''));

            if (! $response->successful()) {
                $body = Str::limit($response->body(), 2000, '');
                $normalizedBody = Str::lower($body);

                return [
                    'status' => $response->status() === 400 && Str::contains($normalizedBody, ['subscription id', 'no subscription assigned', 'invalid subscription', 'not found'])
                        ? 'invalid_subscription'
                        : 'failed',
                    'provider' => 'onesignal',
                    'response_code' => (string) $response->status(),
                    'response_body' => $body,
                    'error_message' => 'OneSignal request failed with status '.$response->status(),
                ];
            }

            return [
                'status' => 'sent',
                'provider' => 'onesignal',
                'provider_message_id' => data_get($response->json(), 'id'),
                'response_code' => (string) $response->status(),
                'response_body' => json_encode($response->json(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'failed',
                'provider' => 'onesignal',
                'error_message' => $exception->getMessage(),
            ];
        }
    }
}
