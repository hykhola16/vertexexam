<?php

$configuredProgram = strtoupper((string) env('ALTERNATIVE_BILLING_PROGRAM', 'BILLING_CHOICE'));
$billingProgram = $configuredProgram === 'USER_CHOICE_BILLING' ? 'BILLING_CHOICE' : $configuredProgram;

return [
    'enabled' => (bool) env('ALTERNATIVE_BILLING_ENABLED', false),
    'countries' => array_values(array_filter(array_map(
        static fn ($value) => strtoupper(trim((string) $value)),
        explode(',', (string) env('ALTERNATIVE_BILLING_COUNTRIES', 'IN'))
    ))),
    'program' => $billingProgram,
    'report_deadline_hours' => max(1, (int) env('ALTERNATIVE_BILLING_REPORT_DEADLINE_HOURS', 24)),
    'report_alert_hours' => array_values(array_filter(array_map(
        static fn ($value) => max(0, (int) trim((string) $value)),
        explode(',', (string) env('ALTERNATIVE_BILLING_REPORT_ALERT_HOURS', '1,12,20'))
    ), static fn ($value) => $value >= 0)),
    'transaction_id_prefix' => trim((string) env('ALTERNATIVE_BILLING_TRANSACTION_PREFIX', 'vtx_ab')),
    'tax' => [
        'prices_include_tax' => (bool) env('ALTERNATIVE_BILLING_PRICES_INCLUDE_TAX', true),
        'default_rate' => env('ALTERNATIVE_BILLING_TAX_RATE'),
    ],
    'queue' => [
        'connection' => env('ALTERNATIVE_BILLING_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database')),
        'name' => env('ALTERNATIVE_BILLING_QUEUE', 'billing'),
    ],
    'processing_timeout_minutes' => max(5, (int) env('ALTERNATIVE_BILLING_PROCESSING_TIMEOUT_MINUTES', 20)),
    'retry_backoff_minutes' => [5, 15, 60, 180, 360],
];
