<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AttachRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $incomingRequestId = trim((string) $request->headers->get('X-Request-ID'));
        $requestId = $this->isValidRequestId($incomingRequestId)
            ? $incomingRequestId
            : (string) Str::uuid();

        $request->attributes->set('request_id', $requestId);
        app()->instance('vertex.request_id', $requestId);

        Log::withContext([
            'request_id' => $requestId,
        ]);

        if (method_exists(Log::getFacadeRoot(), 'shareContext')) {
            Log::shareContext([
                'request_id' => $requestId,
            ]);
        }

        $response = $next($request);
        $response->headers->set('X-Request-ID', $requestId);

        return $response;
    }

    protected function isValidRequestId(string $value): bool
    {
        return $value !== ''
            && strlen($value) <= 100
            && preg_match('/\A[a-zA-Z0-9._:-]+\z/', $value) === 1;
    }
}
