<?php

return [
    'data_source' => env('JOBS_PORTAL_DATA_SOURCE', 'static'),
    'allow_static_fallback' => env('JOBS_PORTAL_ALLOW_STATIC_FALLBACK', true),
    'cache' => [
        'enabled' => env('JOBS_PORTAL_CACHE_ENABLED', true),
        'ttl_seconds' => (int) env('JOBS_PORTAL_CACHE_TTL_SECONDS', 300),
        'filter_options_ttl_seconds' => (int) env('JOBS_PORTAL_FILTER_CACHE_TTL_SECONDS', 600),
        'sitemap_ttl_seconds' => (int) env('JOBS_PORTAL_SITEMAP_CACHE_TTL_SECONDS', 900),
    ],
];
