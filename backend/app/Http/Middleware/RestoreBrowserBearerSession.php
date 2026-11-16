<?php

namespace App\Http\Middleware;

use App\Services\Auth\BrowserSessionCookies;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Response;

final class RestoreBrowserBearerSession
{
    public function __construct(private readonly BrowserSessionCookies $cookies) {}

    public function handle(Request $request, Closure $next): Response
    {
        $usedCookie = false;
        $scope = $this->cookies->scope($request);
        if (!$request->bearerToken() && $scope !== null) {
            $encrypted = $request->cookie($this->cookies->sessionCookie($scope));
            if (is_string($encrypted) && $encrypted !== '') {
                try {
                    $token = Crypt::decryptString($encrypted);
                } catch (DecryptException) {
                    $token = '';
                }
                if ($token !== '' && strlen($token) <= 4096 && str_contains($token, '|')) {
                    $request->headers->set('Authorization', 'Bearer '.$token);
                    $request->attributes->set('browser_cookie_auth', true);
                    $usedCookie = true;
                }
            }
        }

        if ($usedCookie && !in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $cookieToken = (string) $request->cookie($this->cookies->csrfCookie($scope), '');
            $headerToken = (string) $request->header('X-XSRF-TOKEN', '');
            abort_if($cookieToken === '' || $headerToken === '' || !hash_equals($cookieToken, $headerToken), 419, 'Browser session verification failed.');
        }

        $response = $next($request);
        if ($usedCookie && $response->getStatusCode() === 401) {
            $this->cookies->clear($response, $request);
        }
        return $response;
    }
}
