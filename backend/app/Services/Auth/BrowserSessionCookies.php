<?php

namespace App\Services\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class BrowserSessionCookies
{
    public const STUDENT_SESSION_COOKIE = 'vertexexam_student_session';
    public const STUDENT_CSRF_COOKIE = 'vertexexam_student_csrf';
    public const ADMIN_SESSION_COOKIE = 'vertexexam_admin_session';
    public const ADMIN_CSRF_COOKIE = 'vertexexam_admin_csrf';

    public function scope(Request $request): ?string
    {
        $scope = strtolower((string) $request->header('X-Vertex-Session-Scope', ''));
        return in_array($scope, ['student', 'admin'], true) ? $scope : null;
    }

    public function sessionCookie(string $scope): string
    {
        return $scope === 'admin' ? self::ADMIN_SESSION_COOKIE : self::STUDENT_SESSION_COOKIE;
    }

    public function csrfCookie(string $scope): string
    {
        return $scope === 'admin' ? self::ADMIN_CSRF_COOKIE : self::STUDENT_CSRF_COOKIE;
    }

    public function attach(JsonResponse $response, string $plainTextToken, Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        if ($scope === null) return $response;
        if ($plainTextToken === '' || strlen($plainTextToken) > 4096) {
            throw new \RuntimeException('INVALID_BROWSER_SESSION_TOKEN');
        }

        $minutes = max(1, (int) config('auth_flows.token_expiry_days', 30)) * 1440;
        $secure = $request->isSecure() || str_starts_with((string) config('app.url'), 'https://');
        $response->cookie($this->sessionCookie($scope), Crypt::encryptString($plainTextToken), $minutes, '/', null, $secure, true, false, 'strict');
        $response->cookie($this->csrfCookie($scope), Str::random(64), $minutes, '/', null, $secure, false, false, 'strict');

        return $response;
    }

    public function clear(Response $response, Request $request): Response
    {
        $secure = $request->isSecure() || str_starts_with((string) config('app.url'), 'https://');
        $selected = $this->scope($request);
        foreach ($selected ? [$selected] : ['student', 'admin'] as $scope) {
            $response->headers->clearCookie($this->sessionCookie($scope), '/', null, $secure, true, 'strict');
            $response->headers->clearCookie($this->csrfCookie($scope), '/', null, $secure, false, 'strict');
        }
        return $response;
    }
}
