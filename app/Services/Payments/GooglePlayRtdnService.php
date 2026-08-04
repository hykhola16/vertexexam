<?php

namespace App\Services\Payments;

use App\Exceptions\GooglePlayBillingException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class GooglePlayRtdnService
{
    protected const SUBSCRIPTION_NOTIFICATION_TYPES = [
        1 => 'SUBSCRIPTION_RECOVERED',
        2 => 'SUBSCRIPTION_RENEWED',
        3 => 'SUBSCRIPTION_CANCELED',
        4 => 'SUBSCRIPTION_PURCHASED',
        5 => 'SUBSCRIPTION_ON_HOLD',
        6 => 'SUBSCRIPTION_IN_GRACE_PERIOD',
        7 => 'SUBSCRIPTION_RESTARTED',
        9 => 'SUBSCRIPTION_DEFERRED',
        10 => 'SUBSCRIPTION_PAUSED',
        11 => 'SUBSCRIPTION_PAUSE_SCHEDULE_CHANGED',
        12 => 'SUBSCRIPTION_REVOKED',
        13 => 'SUBSCRIPTION_EXPIRED',
        19 => 'SUBSCRIPTION_PRICE_CHANGE_UPDATED',
        20 => 'SUBSCRIPTION_PENDING_PURCHASE_CANCELED',
    ];

    public function __construct(
        protected GooglePlayBillingService $billingService,
    ) {
    }

    public function handle(array $envelope): array
    {
        if (! (bool) config('google_play.rtdn.enabled', true)) {
            return [
                'status' => 'skipped',
                'processed' => false,
                'reason' => 'rtdn_disabled',
            ];
        }

        $decoded = $this->decodeEnvelope($envelope);
        $notification = Arr::get($decoded, 'subscriptionNotification', []);
        $messageId = trim((string) Arr::get($envelope, 'message.messageId', Arr::get($envelope, 'messageId', '')));
        $packageName = trim((string) Arr::get($decoded, 'packageName', ''));
        $expectedPackageName = trim((string) config('google_play.package_name', ''));
        $productId = trim((string) Arr::get($notification, 'subscriptionId', ''));
        $purchaseToken = trim((string) Arr::get($notification, 'purchaseToken', ''));
        $notificationType = (int) Arr::get($notification, 'notificationType', 0);
        $notificationLabel = self::SUBSCRIPTION_NOTIFICATION_TYPES[$notificationType] ?? 'UNKNOWN_SUBSCRIPTION_NOTIFICATION';

        if ($notification === [] || $productId === '' || $purchaseToken === '') {
            return [
                'status' => 'skipped',
                'processed' => false,
                'reason' => 'unsupported_or_incomplete_payload',
                'message_id' => $messageId !== '' ? $messageId : null,
            ];
        }

        if ($expectedPackageName !== '' && $packageName !== '' && $packageName !== $expectedPackageName) {
            Log::warning('google_play.rtdn.package_mismatch', [
                'expected_package_name' => $expectedPackageName,
                'received_package_name' => $packageName,
                'message_id' => $messageId !== '' ? $messageId : null,
                'product_id' => $productId,
                'notification_type' => $notificationLabel,
            ]);

            return [
                'status' => 'skipped',
                'processed' => false,
                'reason' => 'package_mismatch',
                'message_id' => $messageId !== '' ? $messageId : null,
            ];
        }

        try {
            $result = $this->billingService->refreshSubscriptionPurchaseByToken(
                productId: $productId,
                purchaseToken: $purchaseToken,
                packageName: $packageName !== '' ? $packageName : null,
            );
        } catch (GooglePlayBillingException $exception) {
            Log::warning('google_play.rtdn.refresh_failed', [
                'message_id' => $messageId !== '' ? $messageId : null,
                'product_id' => $productId,
                'notification_type' => $notificationLabel,
                'category' => $exception->category,
                'error' => $exception->getMessage(),
            ]);

            return [
                'status' => 'retry',
                'processed' => false,
                'should_retry' => true,
                'reason' => $exception->category,
                'message_id' => $messageId !== '' ? $messageId : null,
            ];
        } catch (ValidationException $exception) {
            Log::info('google_play.rtdn.refresh_skipped', [
                'message_id' => $messageId !== '' ? $messageId : null,
                'product_id' => $productId,
                'notification_type' => $notificationLabel,
                'errors' => $exception->errors(),
            ]);

            return [
                'status' => 'skipped',
                'processed' => false,
                'reason' => 'validation_failed',
                'message_id' => $messageId !== '' ? $messageId : null,
            ];
        } catch (\Throwable $exception) {
            Log::error('google_play.rtdn.unhandled_failure', [
                'message_id' => $messageId !== '' ? $messageId : null,
                'product_id' => $productId,
                'notification_type' => $notificationLabel,
                'error' => $exception->getMessage(),
            ]);

            return [
                'status' => 'retry',
                'processed' => false,
                'should_retry' => true,
                'reason' => 'unexpected_failure',
                'message_id' => $messageId !== '' ? $messageId : null,
            ];
        }

        return [
            'status' => 'processed',
            'processed' => ! (bool) ($result['skipped'] ?? false),
            'reason' => $result['reason'] ?? null,
            'message_id' => $messageId !== '' ? $messageId : null,
            'notification_type' => $notificationLabel,
            'product_id' => $productId,
            'purchase_token_hash' => hash('sha256', $purchaseToken),
            'result' => $result['result'] ?? null,
        ];
    }

    protected function decodeEnvelope(array $envelope): array
    {
        $messageData = Arr::get($envelope, 'message.data');

        if (! is_string($messageData) || trim($messageData) === '') {
            return $envelope;
        }

        $decoded = $this->decodeBase64Payload($messageData);
        $parsed = json_decode($decoded, true);

        return is_array($parsed) ? $parsed : $envelope;
    }

    protected function decodeBase64Payload(string $payload): string
    {
        $decoded = base64_decode($payload, true);

        if ($decoded !== false) {
            return $decoded;
        }

        $normalized = strtr($payload, '-_', '+/');
        $padding = strlen($normalized) % 4;

        if ($padding > 0) {
            $normalized .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($normalized, true);

        return $decoded !== false ? $decoded : '{}';
    }
}
