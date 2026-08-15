<?php

return [
    'target' => [
        'app_env' => 'production',
        'app_debug' => false,
        'db_drivers' => ['mysql', 'pgsql'],
        'cache_store' => 'redis',
        'session_driver' => 'redis',
        'queue_connection' => 'redis',
        'redis_client' => 'phpredis',
        'https_required' => true,
        'opcache_required' => true,
    ],

    'priority_queues' => [
        'otp',
        'billing',
        'high',
        'default',
        'analytics',
        'notifications',
    ],

    'queue_rescue' => [
        'enabled' => env('QUEUE_RESCUE_ENABLED', true),
        'stale_after_minutes' => (int) env('QUEUE_RESCUE_STALE_AFTER_MINUTES', 5),
        'lock_seconds' => (int) env('QUEUE_RESCUE_LOCK_SECONDS', 600),
        'tries' => (int) env('QUEUE_RESCUE_TRIES', 3),
        'timeout' => (int) env('QUEUE_RESCUE_TIMEOUT', 300),
        'queues' => [
            'otp',
            'billing',
            'high',
            'default',
            'analytics',
            'notifications',
            'notifications-web',
            'notifications-mobile',
            'moderation',
            'ai-questions',
            'backups',
        ],
    ],

    'smoke_routes' => [
        [
            'label' => 'Student shell route',
            'method' => 'GET',
            'uri' => 'app/{any?}',
            'route_name' => 'student.app',
        ],
        [
            'label' => 'Mobile login API',
            'method' => 'POST',
            'uri' => 'api/mobile/login',
        ],
        [
            'label' => 'Queued mobile registration API',
            'method' => 'POST',
            'uri' => 'api/v2/mobile/register',
        ],
        [
            'label' => 'Bootstrap shell API',
            'method' => 'GET',
            'uri' => 'api/v2/student/bootstrap-shell',
        ],
        [
            'label' => 'Mock start API v2',
            'method' => 'POST',
            'uri' => 'api/v2/mock-tests/{mockTest}/start',
        ],
        [
            'label' => 'Mock answer delta API v2',
            'method' => 'POST',
            'uri' => 'api/v2/mock-attempts/{mockAttempt}/answer',
        ],
    ],

    'critical_schema' => [
        'tables' => [
            'mobile_app_error_reports',
            'alternative_billing_intents',
            'cashfree_payment_attempts',
            'external_transaction_reports',
            'student_dashboard_snapshots',
            'google_play_rtdn_messages',
        ],
        'columns' => [
            ['table' => 'student_dashboard_snapshots', 'column' => 'exam_scope_key', 'label' => 'Dashboard snapshot exam scope key'],
            ['table' => 'student_dashboard_snapshots', 'column' => 'supplement', 'label' => 'Dashboard snapshot supplement'],
            ['table' => 'taxonomy_mock_attempts', 'column' => 'client_request_id', 'label' => 'Mock attempt client request id'],
            ['table' => 'taxonomy_practice_sessions', 'column' => 'client_request_id', 'label' => 'Practice session client request id'],
            ['table' => 'taxonomy_mock_attempt_answers', 'column' => 'version', 'label' => 'Mock answer version column'],
            ['table' => 'taxonomy_mock_attempt_answers', 'column' => 'last_operation_id', 'label' => 'Mock answer operation column'],
            ['table' => 'taxonomy_practice_session_questions', 'column' => 'version', 'label' => 'Practice answer version column'],
            ['table' => 'taxonomy_practice_session_questions', 'column' => 'last_operation_id', 'label' => 'Practice answer operation column'],
            ['table' => 'registration_verifications', 'column' => 'delivery_status', 'label' => 'Registration OTP delivery status'],
            ['table' => 'payment_orders', 'column' => 'public_id', 'label' => 'Payment order public id'],
            ['table' => 'payment_orders', 'column' => 'alternative_billing_intent_id', 'label' => 'Payment order alternative billing intent'],
        ],
        'indexes' => [
            ['table' => 'student_dashboard_snapshots', 'index' => 'student_dashboard_snapshots_user_scope_unique', 'label' => 'Dashboard snapshot scope uniqueness'],
            ['table' => 'payment_orders', 'index' => 'payment_orders_public_id_unique', 'label' => 'Payment order public id uniqueness'],
            ['table' => 'alternative_billing_intents', 'index' => 'alt_bill_intents_token_hash_unique', 'label' => 'Alternative billing token hash uniqueness'],
            ['table' => 'alternative_billing_intents', 'index' => 'alt_bill_intents_ext_tx_id_unique', 'label' => 'Alternative billing external transaction id uniqueness'],
            ['table' => 'external_transaction_reports', 'index' => 'ext_tx_reports_status_retry_idx', 'label' => 'External transaction retry index'],
        ],
        'foreign_keys' => [
            ['table' => 'payment_orders', 'constraint' => 'payment_orders_alt_bill_intent_fk', 'label' => 'Payment orders alternative billing FK'],
            ['table' => 'student_dashboard_snapshots', 'constraint' => 'student_dashboard_snapshots_user_id_foreign', 'label' => 'Dashboard snapshot user FK'],
            ['table' => 'student_dashboard_snapshots', 'constraint' => 'student_dashboard_snapshots_exam_id_foreign', 'label' => 'Dashboard snapshot exam FK'],
        ],
    ],
];
