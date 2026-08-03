<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (! config('security_headers.enabled', true)) {
            return $response;
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');

        $referrerPolicy = trim((string) config('security_headers.referrer_policy', 'strict-origin-when-cross-origin'));
        if ($referrerPolicy !== '') {
            $response->headers->set('Referrer-Policy', $referrerPolicy);
        }

        $frameOptions = trim((string) config('security_headers.frame_options', 'SAMEORIGIN'));
        if ($frameOptions !== '') {
            $response->headers->set('X-Frame-Options', $frameOptions);
        }

        $permissionsPolicy = $this->buildPermissionsPolicy(config('security_headers.permissions_policy', []));
        if ($permissionsPolicy !== '') {
            $response->headers->set('Permissions-Policy', $permissionsPolicy);
        }

        if (config('security_headers.csp.enabled', true)) {
            $policy = $this->buildCsp(config('security_headers.csp.directives', []));
            if ($policy !== '') {
                $reportOnly = (bool) config('security_headers.csp.report_only', true);
                $response->headers->remove($reportOnly ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only');
                $response->headers->set(
                    $reportOnly ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy',
                    $policy
                );
            }
        }

        if ((bool) config('security_headers.hsts.enabled', false) && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', $this->buildHsts());
        }

        return $response;
    }

    private function buildPermissionsPolicy(mixed $configured): string
    {
        if (is_string($configured)) {
            return trim($configured);
        }

        if (! is_array($configured)) {
            return '';
        }

        $segments = [];

        foreach ($configured as $feature => $allowedList) {
            $feature = trim((string) $feature);

            if ($feature === '') {
                continue;
            }

            $values = array_values(array_filter(array_map(
                fn (mixed $value) => $this->normalizePermissionsPolicyValue($value),
                is_array($allowedList) ? $allowedList : [$allowedList]
            )));

            $segments[] = sprintf('%s=(%s)', $feature, implode(' ', $values));
        }

        return implode(', ', $segments);
    }

    private function normalizePermissionsPolicyValue(mixed $value): ?string
    {
        $normalized = trim((string) $value);

        if ($normalized === '') {
            return null;
        }

        return match ($normalized) {
            'self', 'src', '*' => $normalized,
            default => sprintf('"%s"', $normalized),
        };
    }

    private function buildCsp(mixed $configured): string
    {
        if (is_string($configured)) {
            return trim($configured);
        }

        if (! is_array($configured)) {
            return '';
        }

        $segments = [];

        foreach ($configured as $directive => $values) {
            $directive = trim((string) $directive);

            if ($directive === '') {
                continue;
            }

            $tokens = array_values(array_filter(array_map(
                static fn (mixed $value) => trim((string) $value),
                is_array($values) ? $values : [$values]
            ), static fn (string $value) => $value !== ''));

            $segments[] = trim($directive.' '.implode(' ', $tokens));
        }

        return implode('; ', $segments);
    }

    private function buildHsts(): string
    {
        $segments = [
            'max-age='.(int) config('security_headers.hsts.max_age', 31536000),
        ];

        if ((bool) config('security_headers.hsts.include_subdomains', true)) {
            $segments[] = 'includeSubDomains';
        }

        if ((bool) config('security_headers.hsts.preload', false)) {
            $segments[] = 'preload';
        }

        return implode('; ', $segments);
    }
}
