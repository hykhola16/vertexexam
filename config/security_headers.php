<?php

$defaultCspDirectives = [
    'default-src' => ["'self'"],
    'base-uri' => ["'self'"],
    'form-action' => ["'self'", 'https://sdk.cashfree.com', 'https://*.cashfree.com'],
    'object-src' => ["'none'"],
    'frame-ancestors' => ["'self'"],
    'img-src' => ["'self'", 'data:', 'blob:', 'https:'],
    'font-src' => ["'self'", 'data:', 'https://fonts.gstatic.com'],
    'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'],
    'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'", 'https://sdk.cashfree.com', 'https://cdn.onesignal.com', 'https://onesignal.com', 'https://*.onesignal.com'],
    'connect-src' => ["'self'", 'http:', 'https:', 'ws:', 'wss:'],
    'frame-src' => ["'self'", 'https://sdk.cashfree.com', 'https://*.cashfree.com'],
    'worker-src' => ["'self'", 'blob:'],
    'manifest-src' => ["'self'"],
];

return [
    'enabled' => env('SECURITY_HEADERS_ENABLED', true),

    'referrer_policy' => env('SECURITY_HEADERS_REFERRER_POLICY', 'strict-origin-when-cross-origin'),

    'frame_options' => env('SECURITY_HEADERS_FRAME_OPTIONS', 'SAMEORIGIN'),

    'permissions_policy' => [
        'accelerometer' => [],
        'autoplay' => ['self'],
        'camera' => [],
        'display-capture' => [],
        'fullscreen' => ['self'],
        'geolocation' => [],
        'gyroscope' => [],
        'microphone' => [],
        'payment' => ['self'],
        'usb' => [],
    ],

    'csp' => [
        'enabled' => env('SECURITY_HEADERS_CSP_ENABLED', true),
        'report_only' => env('SECURITY_HEADERS_CSP_REPORT_ONLY', true),
        'directives' => $defaultCspDirectives,
    ],

    'hsts' => [
        'enabled' => env('SECURITY_HEADERS_HSTS_ENABLED', false),
        'max_age' => (int) env('SECURITY_HEADERS_HSTS_MAX_AGE', 31536000),
        'include_subdomains' => env('SECURITY_HEADERS_HSTS_INCLUDE_SUBDOMAINS', true),
        'preload' => env('SECURITY_HEADERS_HSTS_PRELOAD', false),
    ],
];
