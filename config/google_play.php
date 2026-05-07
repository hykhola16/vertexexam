<?php

return [
    'credentials_path' => env('GOOGLE_PLAY_CREDENTIALS_PATH', 'storage/app/google-play/credentials.json'),
    'package_name' => env('GOOGLE_PLAY_PACKAGE_NAME', 'in.vertexexam.app'),
    'products' => [
        'premium_monthly' => [
            'type' => 'subscription',
            'pricing_plan_slug' => 'premium-30-day-pack',
            'billing_cycle' => 'monthly',
            'duration_days' => 30,
            'bonus_coins' => 60,
        ],
        'ai_coin_30' => [
            'type' => 'consumable',
            'coin_pack_slug' => 'play-ai-30',
            'coins' => 30,
            'price' => 29,
        ],
        'ai_coin_100' => [
            'type' => 'consumable',
            'coin_pack_slug' => 'play-ai-100',
            'coins' => 100,
            'price' => 79,
        ],
    ],
];
