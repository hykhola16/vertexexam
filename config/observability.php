<?php

return [
    'api_latency' => [
        'enabled' => env('API_LATENCY_MONITORING_ENABLED', true),
        'sample_rate' => max(0, min(1, (float) env('API_LATENCY_LOG_SAMPLE_RATE', 1))),
        'slow_threshold_ms' => max(1, (int) env('API_SLOW_REQUEST_THRESHOLD_MS', 1500)),
        'log_channel' => env('API_LATENCY_LOG_CHANNEL'),
    ],

    'slow_queries' => [
        'enabled' => env('DB_SLOW_QUERY_MONITORING_ENABLED', true),
        'threshold_ms' => max(1, (int) env('DB_SLOW_QUERY_THRESHOLD_MS', 500)),
        'log_channel' => env('DB_SLOW_QUERY_LOG_CHANNEL'),
    ],

    'otp_delivery' => [
        'enabled' => env('OTP_DELIVERY_MONITORING_ENABLED', true),
        'window_minutes' => max(1, (int) env('OTP_DELIVERY_MONITOR_WINDOW_MINUTES', 15)),
        'warning_rate_percent' => max(0, (float) env('OTP_DELIVERY_FAILURE_WARNING_RATE', 5)),
        'critical_rate_percent' => max(0, (float) env('OTP_DELIVERY_FAILURE_CRITICAL_RATE', 15)),
        'minimum_sample_size' => max(1, (int) env('OTP_DELIVERY_MONITOR_MIN_SAMPLE', 5)),
    ],
];
