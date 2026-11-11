<?php

return [
    'version' => env('APP_VERSION','2.0.15'),
    'api_version' => 'v1',
    'queue_heartbeat_ttl_seconds' => 300,
    'scheduler_heartbeat_ttl_seconds' => 180,
    'readiness_cache_ttl_seconds' => 0,
    'max_media_size_kb' => (int) env('MEDIA_MAX_KB',5120),
    'allowed_media_mimes' => ['image/jpeg','image/png','image/webp'],
];
