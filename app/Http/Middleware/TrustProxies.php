<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;

class TrustProxies extends \Illuminate\Http\Middleware\TrustProxies
{
    public function __construct()
    {
        $this->proxies = config('trusted_proxies.proxies', '*');
        $this->headers = $this->resolveTrustedHeaders(config('trusted_proxies.headers', []));
    }

    private function resolveTrustedHeaders(mixed $configured): int
    {
        if (is_int($configured)) {
            return $configured;
        }

        $values = is_array($configured)
            ? $configured
            : preg_split('/[|,]/', (string) $configured, -1, PREG_SPLIT_NO_EMPTY);

        $map = [
            'HEADER_FORWARDED' => Request::HEADER_FORWARDED,
            'HEADER_X_FORWARDED_FOR' => Request::HEADER_X_FORWARDED_FOR,
            'HEADER_X_FORWARDED_HOST' => Request::HEADER_X_FORWARDED_HOST,
            'HEADER_X_FORWARDED_PORT' => Request::HEADER_X_FORWARDED_PORT,
            'HEADER_X_FORWARDED_PROTO' => Request::HEADER_X_FORWARDED_PROTO,
            'HEADER_X_FORWARDED_PREFIX' => Request::HEADER_X_FORWARDED_PREFIX,
            'HEADER_X_FORWARDED_AWS_ELB' => Request::HEADER_X_FORWARDED_AWS_ELB,
        ];

        $resolved = 0;

        foreach ((array) $values as $value) {
            $header = trim((string) $value);

            if ($header === '') {
                continue;
            }

            $resolved |= $map[$header] ?? 0;
        }

        if ($resolved !== 0) {
            return $resolved;
        }

        return Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO
            | Request::HEADER_X_FORWARDED_PREFIX
            | Request::HEADER_X_FORWARDED_AWS_ELB;
    }
}
