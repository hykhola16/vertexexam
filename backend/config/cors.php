<?php

// First-party SPA CORS; never set wildcards with credentials.
return [
    'paths' => ['api/*','sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('WEB_ALLOWED_ORIGINS', 'http://localhost:8080,http://127.0.0.1:8080'))))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Content-Type','Accept','Authorization','X-Requested-With','X-XSRF-TOKEN','X-Request-ID','X-Vertex-Session-Scope'],
    'exposed_headers' => ['X-Request-ID'],
    'max_age' => 0,
    'supports_credentials' => true,
];
