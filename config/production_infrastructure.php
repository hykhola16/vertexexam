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
];
