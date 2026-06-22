<?php

namespace App\Services\Jobs;

use App\Support\Jobs\JobAlertOptions;
use App\Support\Jobs\JobNotificationFailureCategory;
use Illuminate\Support\Str;

class JobNotificationFailureClassifier
{
    public function classify(string $provider, array $result, ?string $channel = null): array
    {
        $status = (string) ($result['status'] ?? '');
        $responseCode = (string) ($result['response_code'] ?? '');
        $error = Str::lower(trim((string) ($result['error_message'] ?? '')));
        $body = Str::lower(trim((string) ($result['response_body'] ?? '')));

        if (in_array($status, ['sent', JobAlertOptions::DELIVERY_SENT, JobAlertOptions::DELIVERY_DELIVERED], true)) {
            return $this->resolved(null, false, JobAlertOptions::DELIVERY_SENT);
        }

        if (in_array($status, ['skipped', JobAlertOptions::DELIVERY_SKIPPED], true)) {
            return $this->resolved(null, false, JobAlertOptions::DELIVERY_SKIPPED);
        }

        if ($status === 'invalid_subscription') {
            return $this->resolved(JobNotificationFailureCategory::INVALID_SUBSCRIPTION, false, JobAlertOptions::DELIVERY_INVALID_SUBSCRIPTION);
        }

        if ($status === 'expired_token') {
            return $this->resolved(JobNotificationFailureCategory::EXPIRED_SUBSCRIPTION, false, JobAlertOptions::DELIVERY_EXPIRED_TOKEN);
        }

        if ($status === 'unsubscribed') {
            return $this->resolved(JobNotificationFailureCategory::PERMISSION_REVOKED, false, JobAlertOptions::DELIVERY_UNSUBSCRIBED);
        }

        if ($provider === JobAlertOptions::PROVIDER_ONESIGNAL) {
            return $this->classifyOneSignal($responseCode, $error, $body);
        }

        return $this->classifyWebPush($responseCode, $error, $body);
    }

    private function classifyOneSignal(string $responseCode, string $error, string $body): array
    {
        if (in_array($responseCode, ['429'], true)) {
            return $this->resolved(JobNotificationFailureCategory::PROVIDER_RATE_LIMIT, true);
        }

        if ($this->isTimeout($error, $body)) {
            return $this->resolved(JobNotificationFailureCategory::PROVIDER_TIMEOUT, true);
        }

        if ($this->containsAny($error.' '.$body, ['subscription', 'not subscribed', 'opted out', 'permission revoked'])) {
            return $this->resolved(JobNotificationFailureCategory::PERMISSION_REVOKED, false, JobAlertOptions::DELIVERY_UNSUBSCRIBED);
        }

        if ($this->containsAny($error.' '.$body, ['invalid subscription', 'subscription id', 'no subscription assigned', 'not found'])) {
            return $this->resolved(JobNotificationFailureCategory::INVALID_SUBSCRIPTION, false, JobAlertOptions::DELIVERY_INVALID_SUBSCRIPTION);
        }

        if ($this->containsAny($error.' '.$body, ['malformed', 'invalid json', 'payload'])) {
            return $this->resolved(JobNotificationFailureCategory::MALFORMED_PAYLOAD, false);
        }

        if (Str::startsWith($responseCode, '5')) {
            return $this->resolved(JobNotificationFailureCategory::PROVIDER_SERVER_ERROR, true);
        }

        if (Str::startsWith($responseCode, '4')) {
            return $this->resolved(JobNotificationFailureCategory::PROVIDER_CLIENT_ERROR, false);
        }

        if ($this->containsAny($error.' '.$body, ['connection', 'network', 'curl error'])) {
            return $this->resolved(JobNotificationFailureCategory::TRANSIENT_NETWORK, true);
        }

        return $this->resolved(JobNotificationFailureCategory::UNKNOWN, false);
    }

    private function classifyWebPush(string $responseCode, string $error, string $body): array
    {
        if (in_array($responseCode, ['404', '410'], true) || $this->containsAny($error.' '.$body, ['expired', 'gone'])) {
            return $this->resolved(JobNotificationFailureCategory::INVALID_SUBSCRIPTION, false, JobAlertOptions::DELIVERY_INVALID_SUBSCRIPTION);
        }

        if (in_array($responseCode, ['403'], true) || $this->containsAny($error.' '.$body, ['permission', 'denied', 'revoked'])) {
            return $this->resolved(JobNotificationFailureCategory::PERMISSION_REVOKED, false, JobAlertOptions::DELIVERY_UNSUBSCRIBED);
        }

        if ($responseCode === '429') {
            return $this->resolved(JobNotificationFailureCategory::PROVIDER_RATE_LIMIT, true);
        }

        if ($this->isTimeout($error, $body)) {
            return $this->resolved(JobNotificationFailureCategory::PROVIDER_TIMEOUT, true);
        }

        if ($this->containsAny($error.' '.$body, ['payload', 'encoding', 'malformed'])) {
            return $this->resolved(JobNotificationFailureCategory::MALFORMED_PAYLOAD, false);
        }

        if (Str::startsWith($responseCode, '5')) {
            return $this->resolved(JobNotificationFailureCategory::PROVIDER_SERVER_ERROR, true);
        }

        if (Str::startsWith($responseCode, '4')) {
            return $this->resolved(JobNotificationFailureCategory::PROVIDER_CLIENT_ERROR, false);
        }

        if ($this->containsAny($error.' '.$body, ['connection', 'network', 'ssl'])) {
            return $this->resolved(JobNotificationFailureCategory::TRANSIENT_NETWORK, true);
        }

        return $this->resolved(JobNotificationFailureCategory::UNKNOWN, false);
    }

    private function resolved(?string $category, bool $retryable, string $deliveryStatus = JobAlertOptions::DELIVERY_FAILED): array
    {
        $category = $category ?: null;

        return [
            'failure_category' => $category,
            'is_retryable' => $category ? JobNotificationFailureCategory::retryable($category) : $retryable,
            'delivery_status' => $deliveryStatus,
            'severity' => $category ? JobNotificationFailureCategory::severity($category) : 'info',
            'device_action' => $category ? JobNotificationFailureCategory::deviceAction($category) : 'none',
        ];
    }

    private function isTimeout(string $error, string $body): bool
    {
        return $this->containsAny($error.' '.$body, ['timeout', 'timed out', 'operation timed out']);
    }

    private function containsAny(string $haystack, array $needles): bool
    {
        return Str::contains($haystack, $needles);
    }
}
