<?php

return [
    'credentials_path' => env('GOOGLE_PLAY_CREDENTIALS_PATH', 'storage/app/google-play/credentials.json'),
    'package_name' => env('GOOGLE_PLAY_PACKAGE_NAME', 'in.vertexexam.app'),
    'rtdn' => [
        'enabled' => env('GOOGLE_PLAY_RTDN_ENABLED', false),
        'audience' => env(
            'GOOGLE_PLAY_RTDN_AUDIENCE',
            'https://vertexexam.in/api/google-play/rtdn'
        ),
        'push_service_account' => env(
            'GOOGLE_PLAY_RTDN_PUSH_SERVICE_ACCOUNT',
            'vertexexam-rtdn-push@vertex-exam.iam.gserviceaccount.com'
        ),
        'package_name' => env(
            'GOOGLE_PLAY_PACKAGE_NAME',
            'in.vertexexam.app'
        ),
    ],
    'products' => [
        'premium_half_yearly' => [
            'type' => 'subscription',
            'pricing_plan_slug' => 'premium-half-yearly-pack',
            'internal_plan' => 'half_yearly',
            'display_name' => 'Half Yearly',
            'billing_cycle' => 'custom',
            'duration_days' => 180,
            'external_subscription_type' => 'PREPAID',
            'google_play_subscription_type' => 'AUTO_RENEWING',
            'allowed_base_plan_ids' => ['half-yearly-auto'],
            'allowed_offer_ids' => [],
            'bonus_coins' => 0,
            'price' => 399,
            'aliases' => ['premium_half_yearly_899'],
        ],
        'premium_yearly' => [
            'type' => 'subscription',
            'pricing_plan_slug' => 'premium-1-year-pack',
            'internal_plan' => 'yearly',
            'display_name' => 'Yearly',
            'billing_cycle' => 'yearly',
            'duration_days' => 365,
            'external_subscription_type' => 'PREPAID',
            'google_play_subscription_type' => 'AUTO_RENEWING',
            'allowed_base_plan_ids' => ['yearly-auto'],
            'allowed_offer_ids' => [],
            'bonus_coins' => 0,
            'price' => 599,
            'aliases' => ['premium_yearly_1499'],
        ],
        'premium_monthly_129' => [
            'type' => 'subscription',
            'pricing_plan_slug' => 'premium-30-day-pack',
            'internal_plan' => 'monthly',
            'display_name' => 'Monthly',
            'billing_cycle' => 'monthly',
            'duration_days' => 30,
            'external_subscription_type' => 'PREPAID',
            'google_play_subscription_type' => 'AUTO_RENEWING',
            'allowed_base_plan_ids' => ['monthly-auto'],
            'allowed_offer_ids' => [],
            'bonus_coins' => 0,
            'price' => 99,
            'aliases' => ['premium_monthly'],
        ],
        'ai_coins_30_29' => [
            'type' => 'consumable',
            'coin_pack_slug' => 'play-ai-30',
            'coins' => 30,
            'price' => 29,
            'aliases' => ['ai_coin_30'],
            'deprecated' => true,
        ],
        'ai_coins_100_79' => [
            'type' => 'consumable',
            'coin_pack_slug' => 'play-ai-100',
            'coins' => 100,
            'price' => 79,
            'aliases' => ['ai_coin_100'],
            'deprecated' => true,
        ],
    ],
];
