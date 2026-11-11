<?php

return [
    'stateful' => array_filter(array_map('trim', explode(',', (string) env('SANCTUM_STATEFUL_DOMAINS', 'localhost,127.0.0.1,localhost:8000,127.0.0.1:8000')))),
    'guard' => ['web'],
    // Explicit per-token expiry is issued by SessionIssuer (default 30 days).
    // A global 120-minute expiry silently overrode those dates in the old foundation.
    'expiration' => env('SANCTUM_EXPIRATION') === null ? null : (int) env('SANCTUM_EXPIRATION'),
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),
    'middleware' => [
        'authenticate_session' => Laravel\Sanctum\Http\Middleware\AuthenticateSession::class,
        'encrypt_cookies' => Illuminate\Cookie\Middleware\EncryptCookies::class,
        'validate_csrf_token' => Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ],
];
