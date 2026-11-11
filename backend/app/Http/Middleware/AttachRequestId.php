<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class AttachRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $fromClient = $request->header('X-Request-ID');
        $requestId = is_string($fromClient) && Str::isUuid($fromClient) ? $fromClient : (string) Str::uuid();
        $request->attributes->set('request_id', $requestId);
        $response = $next($request);
        $response->headers->set('X-Request-ID', $requestId);
        return $response;
    }
}
