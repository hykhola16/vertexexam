<?php

return [
    'enabled' => env('COMMUNITY_MODERATION_ENABLED', true),

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODERATION_MODEL', 'gemini-1.5-flash-8b'),
        'base_url' => env('GEMINI_API_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout_seconds' => (int) env('GEMINI_MODERATION_TIMEOUT', 8),
        'cache_ttl_seconds' => 3600,
    ],

    'vision' => [
        'api_key' => env('GOOGLE_CLOUD_VISION_API_KEY'),
        'bearer_token' => env('GOOGLE_CLOUD_VISION_BEARER_TOKEN'),
        'base_url' => env('GOOGLE_CLOUD_VISION_BASE_URL', 'https://vision.googleapis.com/v1'),
        'timeout_seconds' => (int) env('GOOGLE_CLOUD_VISION_TIMEOUT', 10),
        'cache_ttl_seconds' => 86400,
    ],

    'limits' => [
        'new_user_force_hold_posts' => 3,
        'duplicate_window_hours' => 24,
        'report_auto_hide_weight' => 3,
        'report_admin_review_weight' => 5,
    ],

    'whitelist_phrases' => [
        'sex ratio',
        'sexual reproduction',
        'reproductive system',
        'gender ratio',
        'sexual dimorphism',
        'sex linked inheritance',
    ],

    'safe_messages' => [
        'approve_post' => 'Post published',
        'approve_reply' => 'Reply published',
        'hold' => 'Under review',
        'block' => 'Contains restricted content',
        'edit_hold' => 'Your edit is under review. The previous approved version is still visible.',
        'edit_block' => 'Contains restricted content',
    ],
];
