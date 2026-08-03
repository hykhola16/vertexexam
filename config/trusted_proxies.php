<?php

$configuredProxies = array_values(array_filter(array_map(
    static fn (string $value) => trim($value),
    explode(',', (string) env('TRUSTED_PROXIES', '*'))
), static fn (string $value) => $value !== ''));

$trustedProxies = match (true) {
    $configuredProxies === [],
    $configuredProxies === ['*'],
    $configuredProxies === ['**'] => '*',
    default => $configuredProxies,
};

$configuredHeaders = array_values(array_filter(array_map(
    static fn (string $value) => trim($value),
    explode(',', (string) env(
        'TRUSTED_PROXY_HEADERS',
        'HEADER_X_FORWARDED_FOR,HEADER_X_FORWARDED_HOST,HEADER_X_FORWARDED_PORT,HEADER_X_FORWARDED_PROTO,HEADER_X_FORWARDED_PREFIX,HEADER_X_FORWARDED_AWS_ELB'
    ))
), static fn (string $value) => $value !== ''));

return [
    'proxies' => $trustedProxies,
    'headers' => $configuredHeaders,
];
