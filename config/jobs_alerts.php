<?php

return [
    'enabled' => (bool) env('JOBS_ALERTS_ENABLED', false),
    'web_push_enabled' => (bool) env('JOBS_WEB_PUSH_ENABLED', false),
    'mobile_push_enabled' => (bool) env('JOBS_MOBILE_PUSH_ENABLED', false),
    'send_enabled' => (bool) env('JOBS_ALERTS_SEND_ENABLED', false),
    'analytics_enabled' => (bool) env('JOBS_ALERTS_ANALYTICS_ENABLED', true),
    'click_tracking_enabled' => (bool) env('JOBS_ALERTS_CLICK_TRACKING_ENABLED', true),
    'health_monitoring_enabled' => (bool) env('JOBS_ALERTS_HEALTH_MONITORING_ENABLED', true),
    'export_enabled' => (bool) env('JOBS_ALERTS_EXPORT_ENABLED', true),
    'management_secret_length' => (int) env('JOBS_ALERTS_DEVICE_SECRET_LENGTH', 48),
    'delivery_chunk_size' => (int) env('JOBS_ALERTS_DELIVERY_CHUNK_SIZE', 200),
    'device_stale_days' => (int) env('JOBS_ALERTS_DEVICE_STALE_DAYS', 90),
    'device_disable_days' => (int) env('JOBS_ALERTS_DEVICE_DISABLE_DAYS', 180),
    'retention' => [
        'deliveries_days' => (int) env('JOBS_ALERTS_DELIVERY_RETENTION_DAYS', 365),
        'attempts_days' => (int) env('JOBS_ALERTS_ATTEMPT_RETENTION_DAYS', 180),
        'clicks_days' => (int) env('JOBS_ALERTS_CLICK_RETENTION_DAYS', 365),
        'disabled_devices_days' => (int) env('JOBS_ALERTS_DISABLED_DEVICE_RETENTION_DAYS', 365),
        'operational_alerts_days' => (int) env('JOBS_ALERTS_OPERATIONAL_ALERT_RETENTION_DAYS', 180),
    ],
    'retry' => [
        'max_attempts' => (int) env('JOBS_ALERTS_RETRY_MAX_ATTEMPTS', 3),
        'backoff_seconds' => [
            (int) env('JOBS_ALERTS_RETRY_BACKOFF_1', 60),
            (int) env('JOBS_ALERTS_RETRY_BACKOFF_2', 300),
            (int) env('JOBS_ALERTS_RETRY_BACKOFF_3', 1800),
        ],
    ],
    'health' => [
        'failure_rate_warning' => (float) env('JOBS_ALERTS_HEALTH_FAILURE_RATE_WARNING', 0.10),
        'failure_rate_critical' => (float) env('JOBS_ALERTS_HEALTH_FAILURE_RATE_CRITICAL', 0.25),
        'timeout_rate_warning' => (float) env('JOBS_ALERTS_HEALTH_TIMEOUT_RATE_WARNING', 0.08),
        'retry_backlog_warning' => (int) env('JOBS_ALERTS_HEALTH_RETRY_BACKLOG_WARNING', 25),
        'retry_backlog_critical' => (int) env('JOBS_ALERTS_HEALTH_RETRY_BACKLOG_CRITICAL', 100),
        'campaign_stuck_minutes' => (int) env('JOBS_ALERTS_HEALTH_CAMPAIGN_STUCK_MINUTES', 20),
        'provider_no_success_minutes' => (int) env('JOBS_ALERTS_HEALTH_PROVIDER_NO_SUCCESS_MINUTES', 30),
    ],
    'web_push' => [
        'subject' => env('WEB_PUSH_SUBJECT'),
        'public_key' => env('WEB_PUSH_VAPID_PUBLIC_KEY'),
        'private_key' => env('WEB_PUSH_VAPID_PRIVATE_KEY'),
        'ttl' => (int) env('WEB_PUSH_TTL', 900),
        'urgency' => env('WEB_PUSH_URGENCY', 'normal'),
        'service_worker_path' => '/jobs-alerts-sw.js',
    ],
    'mobile_push' => [
        'provider' => env('JOBS_MOBILE_PUSH_PROVIDER', 'onesignal'),
    ],
];
