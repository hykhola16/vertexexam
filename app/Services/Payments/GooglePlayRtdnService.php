<?php

namespace App\Services\Payments;

use App\Exceptions\GooglePlayBillingException;
use App\Jobs\ProcessGooglePlayRtdnJob;
use App\Models\GooglePlayRtdnMessage;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class GooglePlayRtdnService
{
    protected const RETRY_DELAYS_SECONDS = [15, 60, 300, 900];

    protected const KNOWN_UNSUPPORTED_TYPES = [
        'oneTimeProductNotification',
        'voidedPurchaseNotification',
        'pendingRefundReviewNotification',
    ];

    public function __construct(
        protected GooglePlayBillingService $billingService,
    ) {}

    public function accept(array $envelope): array
    {
        if (! (bool) config('google_play.rtdn.enabled', false)) {
            return [
                'http_status' => 503,
                'message' => 'Google Play RTDN is disabled.',
            ];
        }

        $pubsub = $this->parsePubSubEnvelope($envelope);
        if (! ($pubsub['ok'] ?? false)) {
            Log::warning('google_play_rtdn.invalid_payload', [
                'reason' => $pubsub['reason'] ?? 'invalid_pubsub_envelope',
            ]);

            return [
                'http_status' => 400,
                'message' => 'Invalid RTDN payload.',
            ];
        }

        $decoded = $pubsub['decoded'];
        $messageId = $pubsub['message_id'];
        $packageName = trim((string) Arr::get($decoded, 'packageName', ''));
        $expectedPackageName = trim((string) config('google_play.rtdn.package_name', config('google_play.package_name', '')));

        if ($packageName === '' || $packageName !== $expectedPackageName) {
            Log::warning('google_play_rtdn.invalid_payload', [
                'reason' => 'package_mismatch',
                'message_id' => $messageId,
                'received_package_name' => $packageName,
                'expected_package_name' => $expectedPackageName,
            ]);

            return [
                'http_status' => 400,
                'message' => 'Package name mismatch.',
            ];
        }

        $category = $this->notificationCategory($decoded);
        $notificationType = $this->notificationTypeForCategory($decoded, $category);
        $purchaseToken = trim((string) Arr::get($decoded, 'subscriptionNotification.purchaseToken', ''));
        $purchaseTokenHash = $purchaseToken !== '' ? hash('sha256', $purchaseToken) : null;

        $message = GooglePlayRtdnMessage::query()->firstOrCreate(
            ['message_id' => $messageId],
            [
                'package_name' => $packageName,
                'notification_category' => $category,
                'notification_type' => $notificationType,
                'purchase_token_hash' => $purchaseTokenHash,
                'purchase_token_encrypted' => $purchaseToken !== '' ? $purchaseToken : null,
                'status' => 'received',
                'attempts' => 0,
                'published_at' => $pubsub['published_at'],
                'payload' => $this->redactedPayload($pubsub['message'], $decoded, $purchaseTokenHash),
            ],
        );

        if (! $message->wasRecentlyCreated) {
            Log::info('google_play_rtdn.duplicate', [
                'message_id' => $messageId,
                'status' => $message->status,
                'notification_category' => $message->notification_category,
            ]);

            return [
                'http_status' => 204,
            ];
        }

        Log::info('google_play_rtdn.received', [
            'message_id' => $messageId,
            'notification_category' => $category,
            'notification_type' => $notificationType,
            'purchase_token_hash_prefix' => $this->hashPrefix($purchaseTokenHash),
        ]);

        return $this->processIncomingMessage($message);
    }

    public function processQueuedMessage(int $messageId): array
    {
        $message = GooglePlayRtdnMessage::query()->find($messageId);

        if (! $message) {
            return [
                'outcome' => 'failed',
                'reason' => 'message_not_found',
            ];
        }

        if (in_array($message->status, ['processed', 'failed'], true)) {
            return [
                'outcome' => 'processed',
                'reason' => 'already_finalized',
            ];
        }

        return $this->processStoredMessage($message, false);
    }

    protected function processIncomingMessage(GooglePlayRtdnMessage $message): array
    {
        $result = $this->processStoredMessage($message, true);

        return match ($result['outcome'] ?? 'processed') {
            'retry' => [
                'http_status' => 204,
            ],
            'failed' => [
                'http_status' => 503,
                'message' => 'RTDN processing should be retried.',
            ],
            default => [
                'http_status' => 204,
            ],
        };
    }

    protected function processStoredMessage(GooglePlayRtdnMessage $message, bool $dispatchInitialRetry): array
    {
        $message = $this->markProcessing($message->fresh() ?: $message);

        return match ($message->notification_category) {
            'testNotification' => $this->processTestNotification($message),
            'subscriptionNotification' => $this->processSubscriptionNotification($message, $dispatchInitialRetry),
            default => $this->processUnsupportedNotification($message),
        };
    }

    protected function processTestNotification(GooglePlayRtdnMessage $message): array
    {
        $message->forceFill([
            'status' => 'processed',
            'processed_at' => now(),
            'last_error' => null,
        ])->save();

        Log::info('google_play_rtdn.test_received', [
            'message_id' => $message->message_id,
            'package_name' => $message->package_name,
        ]);

        return [
            'outcome' => 'processed',
        ];
    }

    protected function processSubscriptionNotification(GooglePlayRtdnMessage $message, bool $dispatchInitialRetry): array
    {
        $purchaseToken = trim((string) ($message->purchase_token_encrypted ?? ''));
        $productId = trim((string) Arr::get($message->payload, 'decoded.subscriptionNotification.subscriptionId', ''));

        if ($purchaseToken === '' || $productId === '') {
            $message->forceFill([
                'status' => 'failed',
                'processed_at' => now(),
                'last_error' => 'missing_subscription_fields',
            ])->save();

            Log::warning('google_play_rtdn.invalid_payload', [
                'reason' => 'missing_subscription_fields',
                'message_id' => $message->message_id,
            ]);

            return [
                'outcome' => 'processed',
                'reason' => 'missing_subscription_fields',
            ];
        }

        try {
            $result = $this->billingService->refreshSubscriptionPurchaseByToken(
                $productId,
                $purchaseToken,
                $message->package_name,
            );
        } catch (GooglePlayBillingException $exception) {
            return $this->scheduleRetry($message, $dispatchInitialRetry, $exception->category);
        } catch (ValidationException $exception) {
            $message->forceFill([
                'status' => 'failed',
                'processed_at' => now(),
                'last_error' => 'validation_failed',
            ])->save();

            Log::error('google_play_rtdn.failed', [
                'message_id' => $message->message_id,
                'reason' => 'validation_failed',
                'notification_type' => $message->notification_type,
                'purchase_token_hash_prefix' => $this->hashPrefix($message->purchase_token_hash),
            ]);

            return [
                'outcome' => 'processed',
                'reason' => 'validation_failed',
            ];
        } catch (\Throwable $exception) {
            return $this->scheduleRetry($message, $dispatchInitialRetry, 'unexpected_failure');
        }

        if ((bool) ($result['skipped'] ?? false) && ($result['reason'] ?? null) === 'purchase_not_linked') {
            return $this->scheduleRetry($message, $dispatchInitialRetry, 'purchase_not_linked');
        }

        $message->forceFill([
            'status' => 'processed',
            'processed_at' => now(),
            'last_error' => null,
        ])->save();

        Log::info('google_play_rtdn.subscription_processed', [
            'message_id' => $message->message_id,
            'notification_type' => $message->notification_type,
            'purchase_token_hash_prefix' => $this->hashPrefix($message->purchase_token_hash),
            'transaction_id' => $result['transaction_id'] ?? null,
            'user_id' => $result['user_id'] ?? null,
        ]);

        return [
            'outcome' => 'processed',
            'reason' => 'subscription_processed',
        ];
    }

    protected function processUnsupportedNotification(GooglePlayRtdnMessage $message): array
    {
        $message->forceFill([
            'status' => 'processed',
            'processed_at' => now(),
            'last_error' => null,
        ])->save();

        Log::info('google_play_rtdn.received', [
            'message_id' => $message->message_id,
            'notification_category' => $message->notification_category,
            'notification_type' => $message->notification_type,
            'handled' => 'acknowledged_unsupported',
        ]);

        return [
            'outcome' => 'processed',
            'reason' => 'unsupported_notification_acknowledged',
        ];
    }

    protected function markProcessing(GooglePlayRtdnMessage $message): GooglePlayRtdnMessage
    {
        $message->forceFill([
            'status' => 'processing',
            'attempts' => max(0, (int) $message->attempts) + 1,
            'processed_at' => null,
        ])->save();

        return $message->fresh() ?: $message;
    }

    protected function scheduleRetry(GooglePlayRtdnMessage $message, bool $dispatchInitialRetry, string $reason): array
    {
        $delaySeconds = $this->nextRetryDelaySeconds((int) $message->attempts);

        if ($delaySeconds === null) {
            $message->forceFill([
                'status' => 'failed',
                'processed_at' => now(),
                'last_error' => $reason,
            ])->save();

            Log::error('google_play_rtdn.failed', [
                'message_id' => $message->message_id,
                'reason' => $reason,
                'purchase_token_hash_prefix' => $this->hashPrefix($message->purchase_token_hash),
            ]);

            Log::warning('google_play_rtdn.unmatched_purchase', [
                'message_id' => $message->message_id,
                'reason' => $reason,
                'purchase_token_hash_prefix' => $this->hashPrefix($message->purchase_token_hash),
            ]);

            return [
                'outcome' => 'processed',
                'reason' => $reason,
            ];
        }

        $message->forceFill([
            'status' => 'retry',
            'last_error' => $reason,
        ])->save();

        Log::info('google_play_rtdn.retry_scheduled', [
            'message_id' => $message->message_id,
            'reason' => $reason,
            'delay_seconds' => $delaySeconds,
            'purchase_token_hash_prefix' => $this->hashPrefix($message->purchase_token_hash),
        ]);

        if ($dispatchInitialRetry) {
            ProcessGooglePlayRtdnJob::dispatch($message->id)
                ->delay(now()->addSeconds($delaySeconds))
                ->onQueue('billing');

            return [
                'outcome' => 'retry',
                'reason' => $reason,
                'delay_seconds' => $delaySeconds,
            ];
        }

        return [
            'outcome' => 'retry',
            'reason' => $reason,
            'delay_seconds' => $delaySeconds,
        ];
    }

    protected function parsePubSubEnvelope(array $envelope): array
    {
        $message = Arr::get($envelope, 'message');
        $data = Arr::get($message, 'data');
        $messageId = trim((string) Arr::get($message, 'messageId', ''));

        if (! is_array($message) || ! is_string($data) || $messageId === '') {
            return [
                'ok' => false,
                'reason' => 'invalid_pubsub_envelope',
            ];
        }

        $decodedJson = base64_decode($data, true);
        if ($decodedJson === false) {
            return [
                'ok' => false,
                'reason' => 'invalid_base64',
            ];
        }

        try {
            $decoded = json_decode($decodedJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [
                'ok' => false,
                'reason' => 'invalid_decoded_json',
            ];
        }

        if (! is_array($decoded)) {
            return [
                'ok' => false,
                'reason' => 'decoded_payload_not_object',
            ];
        }

        return [
            'ok' => true,
            'message_id' => $messageId,
            'message' => $message,
            'decoded' => $decoded,
            'published_at' => $this->parsePublishedAt(Arr::get($message, 'publishTime')),
        ];
    }

    protected function notificationCategory(array $decoded): string
    {
        foreach (['testNotification', 'subscriptionNotification', ...self::KNOWN_UNSUPPORTED_TYPES] as $field) {
            if (array_key_exists($field, $decoded)) {
                return $field;
            }
        }

        return 'unknown';
    }

    protected function notificationTypeForCategory(array $decoded, string $category): ?int
    {
        return match ($category) {
            'subscriptionNotification' => $this->nullableInt(Arr::get($decoded, 'subscriptionNotification.notificationType')),
            'oneTimeProductNotification' => $this->nullableInt(Arr::get($decoded, 'oneTimeProductNotification.notificationType')),
            'voidedPurchaseNotification' => $this->nullableInt(Arr::get($decoded, 'voidedPurchaseNotification.productType')),
            default => null,
        };
    }

    protected function redactedPayload(array $message, array $decoded, ?string $purchaseTokenHash): array
    {
        return [
            'message' => [
                'messageId' => Arr::get($message, 'messageId'),
                'publishTime' => Arr::get($message, 'publishTime'),
                'data' => '[redacted]',
            ],
            'decoded' => $this->redactArray($decoded, $purchaseTokenHash),
        ];
    }

    protected function redactArray(array $payload, ?string $purchaseTokenHash): array
    {
        $redacted = [];

        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $redacted[$key] = $this->redactArray($value, $purchaseTokenHash);

                continue;
            }

            if (in_array((string) $key, ['purchaseToken', 'authorization', 'jwt', 'idToken'], true)) {
                $redacted[$key] = $purchaseTokenHash
                    ? sprintf('[redacted:%s]', $this->hashPrefix($purchaseTokenHash))
                    : '[redacted]';

                continue;
            }

            $redacted[$key] = $value;
        }

        return $redacted;
    }

    protected function nextRetryDelaySeconds(int $attempts): ?int
    {
        return self::RETRY_DELAYS_SECONDS[$attempts - 1] ?? null;
    }

    protected function hashPrefix(?string $hash): ?string
    {
        $normalized = trim((string) $hash);

        return $normalized === '' ? null : substr($normalized, 0, 12);
    }

    protected function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    protected function parsePublishedAt(mixed $value): ?Carbon
    {
        $normalized = trim((string) ($value ?? ''));

        if ($normalized === '') {
            return null;
        }

        try {
            return Carbon::parse($normalized);
        } catch (\Throwable) {
            return null;
        }
    }
}
