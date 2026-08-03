<?php

namespace App\Http\Middleware;

use App\Services\UserPresenceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TouchAuthenticatedUserLastSeen
{
    public function __construct(
        protected UserPresenceService $userPresenceService,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->userPresenceService->touch($request->user(), $request);

        return $next($request);
    }
}
