<?php

return [
    'credentials_path' => env('GOOGLE_PLAY_CREDENTIALS_PATH', 'storage/app/google-play/credentials.json'),
    'package_name' => env('GOOGLE_PLAY_PACKAGE_NAME', 'in.vertexexam.app'),
    'products' => [
        'premium_half_yearly' => [
            'type' => 'subscription',
            'pricing_plan_slug' => 'premium-half-yearly-pack',
            'billing_cycle' => 'custom',
            'duration_days' => 180,
            'bonus_coins' => 0,
            'price' => 699,
            'aliases' => ['premium_half_yearly_899'],
        ],
        'premium_yearly' => [
            'type' => 'subscription',
            'pricing_plan_slug' => 'premium-1-year-pack',
            'billing_cycle' => 'yearly',
            'duration_days' => 365,
            'bonus_coins' => 0,
            'price' => 1249,
            'aliases' => ['premium_yearly_1499'],
        ],
        'premium_monthly_129' => [
            'type' => 'subscription',
            'pricing_plan_slug' => 'premium-30-day-pack',
            'billing_cycle' => 'monthly',
            'duration_days' => 30,
            'bonus_coins' => 0,
            'price' => 129,
            'aliases' => ['premium_monthly'],
            'deprecated' => true,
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
