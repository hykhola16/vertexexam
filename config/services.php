<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'platform' => [
        'branding' => [],
    ],

    'ai' => [
        'active_provider' => env('AI_ACTIVE_PROVIDER', 'gemini'),
        'live_cost' => (int) env('AI_LIVE_COST', 1),
        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
            'endpoint' => env('OPENAI_ENDPOINT', 'https://api.openai.com/v1/chat/completions'),
            'timeout' => (int) env('OPENAI_TIMEOUT', 20),
            'temperature' => (float) env('OPENAI_TEMPERATURE', 0.2),
            'max_output_tokens' => (int) env('OPENAI_MAX_OUTPUT_TOKENS', 320),
        ],
    ],

    'msg91' => [
        'authkey' => env('MSG91_AUTH_KEY'),
        'number' => env('MSG91_SENDER_ID'),
        'endpoint' => env('MSG91_WHATSAPP_ENDPOINT', 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/'),
        'timeout' => (int) env('MSG91_TIMEOUT', 20),
    ],

    'whatsapp' => [
        'active_provider' => env('WHATSAPP_ACTIVE_PROVIDER', 'none'),
        'template_language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'en_US'),
        'meta_template_namespace' => env('WHATSAPP_META_TEMPLATE_NAMESPACE'),
        'meta' => [
            'enabled' => (bool) env('WHATSAPP_META_ENABLED', false),
            'access_token' => env('WHATSAPP_META_ACCESS_TOKEN'),
            'phone_number_id' => env('WHATSAPP_META_PHONE_NUMBER_ID'),
            'business_account_id' => env('WHATSAPP_META_BUSINESS_ACCOUNT_ID'),
            'verify_token' => env('WHATSAPP_META_VERIFY_TOKEN'),
            'graph_version' => env('WHATSAPP_META_GRAPH_VERSION', 'v23.0'),
        ],
        'msg91' => [
            'enabled' => (bool) env('MSG91_ENABLED', false),
            'auth_key' => env('MSG91_AUTH_KEY'),
            'sender_id' => env('MSG91_SENDER_ID'),
            'template_id' => env('MSG91_TEMPLATE_ID'),
            'endpoint' => env('MSG91_WHATSAPP_ENDPOINT', 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/'),
            'template_ids' => [],
        ],
    ],

    'cashfree' => [
        'enabled' => (bool) env('CASHFREE_ENABLED', false),
        'app_id' => env('CASHFREE_APP_ID'),
        'secret_key' => env('CASHFREE_SECRET_KEY'),
        'environment' => env('CASHFREE_ENVIRONMENT', 'sandbox'),
        'api_version' => env('CASHFREE_API_VERSION', '2023-08-01'),
        'return_url' => env('CASHFREE_RETURN_URL'),
        'mobile_return_url' => env('CASHFREE_MOBILE_RETURN_URL'),
        'notify_url' => env('CASHFREE_NOTIFY_URL'),
        'webhook_secret' => env('CASHFREE_WEBHOOK_SECRET'),
        'upgrade_mode' => env('CASHFREE_UPGRADE_MODE', 'website_redirect'),
    ],

    'onesignal' => [
        'enabled' => (bool) env('ONESIGNAL_ENABLED', false),
        'app_id' => env('ONESIGNAL_APP_ID'),
        'rest_api_key' => env('ONESIGNAL_REST_API_KEY'),
        'user_auth_key' => env('ONESIGNAL_USER_AUTH_KEY'),
        'android_channel_id' => env('ONESIGNAL_ANDROID_CHANNEL_ID'),
    ],

];
