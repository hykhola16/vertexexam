<?php

return [
    'version' => env('APP_VERSION', '2.0.15'),
    'release' => ['android_version_code' => 36, 'android_application_id' => 'in.vertexexam.app'],
    'features' => [
        'community' => false, 'vini_chat' => false, 'jobs' => false,
        'referrals' => false, 'partners' => false, 'youtube_video_v1' => false,
        'gsm' => (bool) env('GSM_ENABLED', false),
        'billing' => (bool) env('BILLING_ENABLED', false),
    ],
    'otp' => [
        'digits' => (int) env('OTP_LENGTH', 6),
        'ttl_seconds' => (int) env('OTP_TTL_SECONDS', 600),
        'cooldown_seconds' => (int) env('OTP_COOLDOWN_SECONDS', 30),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'email_fallback' => (bool) env('WHATSAPP_EMAIL_FALLBACK', true),
    ],
    'gsm_demo_otp' => [
        'enabled' => filter_var(env('GSM_DEMO_OTP_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'phone' => (string) env('GSM_DEMO_PHONE', ''),
        'code' => (string) env('GSM_DEMO_OTP', ''),
    ],
    'gsm_receipt' => [
        'series' => (string) env('GSM_RECEIPT_SERIES', 'GSM-2027'),
        'supplier_name' => (string) env('GSM_SUPPLIER_NAME', 'VERTEX GROUPS'),
        'gstin' => (string) env('GSM_SUPPLIER_GSTIN', ''),
        'sac' => (string) env('GSM_SERVICE_SAC', ''),
    ],
    'whatsapp' => [
        'msg91_enabled' => (bool) env('MSG91_WHATSAPP_ENABLED', false),
        'auth_key' => env('MSG91_AUTH_KEY'),
        'integrated_number' => env('MSG91_INTEGRATED_NUMBER'),
        'language' => env('MSG91_TEMPLATE_LANGUAGE', 'en_US'),
        'templates' => [
            'register' => env('MSG91_REGISTRATION_TEMPLATE'),
            'login' => env('MSG91_LOGIN_TEMPLATE'),
            'password_reset' => env('MSG91_PASSWORD_RESET_TEMPLATE'),
        ],
    ],
];
