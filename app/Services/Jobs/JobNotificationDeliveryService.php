<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationCampaign;
use App\Models\JobNotificationDelivery;
use App\Models\JobNotificationDeliveryAttempt;
use App\Models\JobNotificationDevice;
use App\Support\Jobs\JobAlertOptions;
use App\Support\Jobs\JobNotificationFailureCategory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class JobNotificationDeliveryService
{
    public function __construct(
        private readonly JobNotificationFailureClassifier $failureClassifier,
    ) {
    }

    public function queue(JobNotificationCampaign $campaign, JobNotificationDevice $device, string $channel): JobNotificationDelivery
    {
        return JobNotificationDelivery::query()->updateOrCreate([
            'campaign_id' => $campaign->id,
            'device_id' => $device->id,
            'channel' => $channel,
        ], [
            'provider' => $channel === JobAlertOptions::CHANNEL_MOBILE_PUSH ? JobAlertOptions::PROVIDER_ONESIGNAL : JobAlertOptions::PROVIDER_WEB_PUSH,
            'status' => JobAlertOptions::DELIVERY_QUEUED,
            'queued_at' => now(),
            'error_code' => null,
            'error_message' => null,
            'response_code' => null,
            'response_body' => null,
            'failure_category' => null,
            'is_retryable' => false,
            'next_retry_at' => null,
        ]);
    }

    public function markSending(JobNotificationDelivery $delivery): JobNotificationDelivery
    {
        $attemptNumber = (int) $delivery->attempt_count + 1;

        $delivery->forceFill([
            'status' => JobAlertOptions::DELIVERY_SENDING,
            'attempt_count' => $attemptNumber,
            'last_attempt_at' => now(),
        ])->save();

        $this->startAttempt($delivery->fresh(), $attemptNumber);

        return $delivery->fresh();
    }

    public function markSent(JobNotificationDelivery $delivery, array $result): JobNotificationDelivery
    {
        $delivery->forceFill([
            'status' => JobAlertOptions::DELIVERY_SENT,
            'provider_message_id' => $result['provider_message_id'] ?? null,
            'response_code' => $result['response_code'] ?? null,
            'response_body' => $this->sanitizeResponseBody($result['response_body'] ?? null),
            'error_code' => null,
            'error_message' => null,
            'failure_category' => null,
            'is_retryable' => false,
            'sent_at' => now(),
            'delivered_at' => null,
            'failed_at' => null,
            'next_retry_at' => null,
            'retry_exhausted_at' => null,
        ])->save();

        $this->completeAttempt($delivery->fresh(), 'accepted', [
            'response_code' => $result['response_code'] ?? null,
            'provider_message_id' => $result['provider_message_id'] ?? null,
            'metadata' => $this->attemptMetadata($result),
        ]);

        return $delivery->fresh();
    }

    public function markSkipped(JobNotificationDelivery $delivery, string $reason, string $status = JobAlertOptions::DELIVERY_SKIPPED): JobNotificationDelivery
    {
        $delivery->forceFill([
            'status' => $status,
            'error_message' => $reason,
            'failed_at' => now(),
            'next_retry_at' => null,
            'is_retryable' => false,
        ])->save();

        $this->completeAttempt($delivery->fresh(), 'skipped', [
            'error_message' => $reason,
            'metadata' => ['status' => $status],
        ]);

        return $delivery->fresh();
    }

    public function markFailed(JobNotificationDelivery $delivery, array $result): JobNotificationDelivery
    {
        $classification = $this->failureClassifier->classify(
            (string) ($delivery->provider ?: JobAlertOptions::PROVIDER_WEB_PUSH),
            $result,
            $delivery->channel
        );
        $status = $classification['delivery_status'] ?? ($result['status'] ?? JobAlertOptions::DELIVERY_FAILED);
        $retryAt = ($classification['is_retryable'] ?? false)
            ? $this->nextRetryAt((int) $delivery->attempt_count, JobAlertOptions::DELIVERY_FAILED)
            : null;

        $delivery->forceFill([
            'status' => $status,
            'provider_message_id' => $result['provider_message_id'] ?? null,
            'response_code' => $result['response_code'] ?? null,
            'response_body' => $this->sanitizeResponseBody($result['response_body'] ?? null),
            'error_code' => $result['error_code'] ?? null,
            'error_message' => $result['error_message'] ?? null,
            'failure_category' => $classification['failure_category'] ?? null,
            'is_retryable' => (bool) ($classification['is_retryable'] ?? false),
            'failed_at' => now(),
            'next_retry_at' => $retryAt,
            'retry_exhausted_at' => $retryAt ? null : (($classification['is_retryable'] ?? false) ? now() : null),
        ])->save();

        $this->completeAttempt($delivery->fresh(), 'failed', [
            'response_code' => $result['response_code'] ?? null,
            'provider_message_id' => $result['provider_message_id'] ?? null,
            'failure_category' => $classification['failure_category'] ?? null,
            'is_retryable' => (bool) ($classification['is_retryable'] ?? false),
            'error_message' => $result['error_message'] ?? null,
            'metadata' => $this->attemptMetadata($result),
        ]);

        return $delivery->fresh();
    }

    public function nextRetryAt(int $attemptCount, string $status = JobAlertOptions::DELIVERY_FAILED): ?Carbon
    {
        if ($status !== JobAlertOptions::DELIVERY_FAILED) {
            return null;
        }

        $maxAttempts = (int) config('jobs_alerts.retry.max_attempts', 3);
        if ($attemptCount >= $maxAttempts) {
            return null;
        }

        $backoff = (array) config('jobs_alerts.retry.backoff_seconds', [60, 300, 1800]);
        $seconds = (int) ($backoff[max(0, $attemptCount - 1)] ?? end($backoff) ?: 1800);

        return now()->addSeconds($seconds);
    }

    private function startAttempt(JobNotificationDelivery $delivery, int $attemptNumber): JobNotificationDeliveryAttempt
    {
        return JobNotificationDeliveryAttempt::query()->create([
            'delivery_id' => $delivery->id,
            'attempt_number' => $attemptNumber,
            'provider' => $delivery->provider ?: JobAlertOptions::PROVIDER_WEB_PUSH,
            'channel' => $delivery->channel,
            'started_at' => now(),
            'status' => 'started',
            'is_retryable' => false,
        ]);
    }

    private function completeAttempt(JobNotificationDelivery $delivery, string $status, array $payload = []): void
    {
        /** @var JobNotificationDeliveryAttempt|null $attempt */
        $attempt = $delivery->attempts()->latest('id')->first();

        if (! $attempt) {
            return;
        }

        $attempt->forceFill([
            'completed_at' => now(),
            'status' => $status,
            'response_code' => $payload['response_code'] ?? null,
            'provider_message_id' => $payload['provider_message_id'] ?? null,
            'failure_category' => $payload['failure_category'] ?? null,
            'is_retryable' => (bool) ($payload['is_retryable'] ?? false),
            'error_message' => $payload['error_message'] ?? null,
            'latency_ms' => optional($attempt->started_at)->diffInMilliseconds(now()),
            'metadata' => $payload['metadata'] ?? null,
        ])->save();
    }

    private function sanitizeResponseBody(?string $body): ?string
    {
        $body = trim((string) $body);

        if ($body === '') {
            return null;
        }

        return Str::limit($body, 4000, '');
    }

    private function attemptMetadata(array $result): array
    {
        return array_filter([
            'status' => $result['status'] ?? null,
            'provider' => $result['provider'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    }
}
