<?php

namespace App\Services\Admin;

use App\Models\User;
use App\Services\PlatformSettingsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class OneSignalNotificationService
{
    public function __construct(
        protected PlatformSettingsService $platformSettings,
    ) {
    }

    public function send(User $user, string $title, string $body, ?string $actionUrl = null): array
    {
        $this->platformSettings->applyRuntimeConfig();

        if (! config('services.onesignal.enabled')) {
            return [
                'status' => 'skipped',
                'error_message' => 'OneSignal is not enabled.',
            ];
        }

        if (! filled(config('services.onesignal.app_id')) || ! filled(config('services.onesignal.rest_api_key'))) {
            return [
                'status' => 'failed',
                'error_message' => 'OneSignal app credentials are incomplete.',
            ];
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Key '.config('services.onesignal.rest_api_key'),
                'Content-Type' => 'application/json',
            ])->post('https://api.onesignal.com/notifications', array_filter([
                'app_id' => config('services.onesignal.app_id'),
                'target_channel' => 'push',
                'include_aliases' => [
                    'external_id' => [(string) $user->id],
                ],
                'headings' => ['en' => $title],
                'contents' => ['en' => $body],
                'url' => $actionUrl,
                'android_channel_id' => config('services.onesignal.android_channel_id') ?: null,
            ], fn ($value) => $value !== null && $value !== ''));

            if (! $response->successful()) {
                return [
                    'status' => 'failed',
                    'http_status' => $response->status(),
                    'error_message' => 'OneSignal request failed with status '.$response->status(),
                    'response' => $response->json() ?: Str::limit($response->body(), 500),
                ];
            }

            return [
                'status' => 'sent',
                'message_id' => data_get($response->json(), 'id'),
                'response' => $response->json(),
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
            ];
        }
    }
}
