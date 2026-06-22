<?php

namespace App\Support\Jobs;

class JobNotificationFailureCategory
{
    public const TRANSIENT_NETWORK = 'transient_network';
    public const PROVIDER_TIMEOUT = 'provider_timeout';
    public const PROVIDER_RATE_LIMIT = 'provider_rate_limit';
    public const PROVIDER_SERVER_ERROR = 'provider_server_error';
    public const PROVIDER_CLIENT_ERROR = 'provider_client_error';
    public const INVALID_SUBSCRIPTION = 'invalid_subscription';
    public const EXPIRED_SUBSCRIPTION = 'expired_subscription';
    public const PERMISSION_REVOKED = 'permission_revoked';
    public const MALFORMED_PAYLOAD = 'malformed_payload';
    public const UNSAFE_TARGET_URL = 'unsafe_target_url';
    public const PROVIDER_REJECTED = 'provider_rejected';
    public const QUEUE_FAILURE = 'queue_failure';
    public const SERIALIZATION_FAILURE = 'serialization_failure';
    public const UNKNOWN = 'unknown';

    public static function all(): array
    {
        return array_keys(self::definitions());
    }

    public static function definitions(): array
    {
        return [
            self::TRANSIENT_NETWORK => [
                'label' => 'Transient network',
                'retryable' => true,
                'severity' => 'warning',
                'device_action' => 'none',
            ],
            self::PROVIDER_TIMEOUT => [
                'label' => 'Provider timeout',
                'retryable' => true,
                'severity' => 'warning',
                'device_action' => 'none',
            ],
            self::PROVIDER_RATE_LIMIT => [
                'label' => 'Provider rate limited',
                'retryable' => true,
                'severity' => 'warning',
                'device_action' => 'none',
            ],
            self::PROVIDER_SERVER_ERROR => [
                'label' => 'Provider server error',
                'retryable' => true,
                'severity' => 'warning',
                'device_action' => 'none',
            ],
            self::PROVIDER_CLIENT_ERROR => [
                'label' => 'Provider client error',
                'retryable' => false,
                'severity' => 'critical',
                'device_action' => 'none',
            ],
            self::INVALID_SUBSCRIPTION => [
                'label' => 'Invalid subscription',
                'retryable' => false,
                'severity' => 'critical',
                'device_action' => 'disable',
            ],
            self::EXPIRED_SUBSCRIPTION => [
                'label' => 'Expired subscription',
                'retryable' => false,
                'severity' => 'critical',
                'device_action' => 'disable',
            ],
            self::PERMISSION_REVOKED => [
                'label' => 'Permission revoked',
                'retryable' => false,
                'severity' => 'critical',
                'device_action' => 'disable',
            ],
            self::MALFORMED_PAYLOAD => [
                'label' => 'Malformed payload',
                'retryable' => false,
                'severity' => 'critical',
                'device_action' => 'none',
            ],
            self::UNSAFE_TARGET_URL => [
                'label' => 'Unsafe target URL',
                'retryable' => false,
                'severity' => 'critical',
                'device_action' => 'none',
            ],
            self::PROVIDER_REJECTED => [
                'label' => 'Provider rejected request',
                'retryable' => false,
                'severity' => 'critical',
                'device_action' => 'none',
            ],
            self::QUEUE_FAILURE => [
                'label' => 'Queue failure',
                'retryable' => true,
                'severity' => 'warning',
                'device_action' => 'none',
            ],
            self::SERIALIZATION_FAILURE => [
                'label' => 'Serialization failure',
                'retryable' => false,
                'severity' => 'critical',
                'device_action' => 'none',
            ],
            self::UNKNOWN => [
                'label' => 'Unknown failure',
                'retryable' => false,
                'severity' => 'warning',
                'device_action' => 'none',
            ],
        ];
    }

    public static function label(?string $category): string
    {
        return data_get(self::definitions(), ($category ?: self::UNKNOWN).'.label', 'Unknown failure');
    }

    public static function retryable(?string $category): bool
    {
        return (bool) data_get(self::definitions(), ($category ?: self::UNKNOWN).'.retryable', false);
    }

    public static function severity(?string $category): string
    {
        return (string) data_get(self::definitions(), ($category ?: self::UNKNOWN).'.severity', 'warning');
    }

    public static function deviceAction(?string $category): string
    {
        return (string) data_get(self::definitions(), ($category ?: self::UNKNOWN).'.device_action', 'none');
    }
}
