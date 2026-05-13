<?php

namespace App\Http\Middleware;

use App\Services\Auth\StudentSingleSessionService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSingleStudentSession
{
    public function __construct(
        protected StudentSingleSessionService $studentSingleSessionService
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->isAdmin()) {
            return $next($request);
        }

        $activeLoginUuid = $this->studentSingleSessionService->activeLoginUuid($user);
        if ($activeLoginUuid === '') {
            return $next($request);
        }

        $requestLoginUuid = $this->studentSingleSessionService->requestLoginUuid($request);
        if ($requestLoginUuid !== '' && hash_equals($activeLoginUuid, $requestLoginUuid)) {
            return $next($request);
        }

        $request->user()?->currentAccessToken()?->delete();

        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $this->unauthorizedResponse($request);
    }

    protected function unauthorizedResponse(Request $request): JsonResponse|RedirectResponse
    {
        $message = 'Your account was signed in on another device. Please log in again.';
        $loginUrl = route('login');

        if ($request->expectsJson() || $request->is('api/*') || $request->is('student-api/*')) {
            return response()->json([
                'message' => $message,
                'reason' => 'single_device_login',
                'redirect' => $loginUrl,
            ], 401);
        }

        return redirect()->guest($loginUrl)->withErrors([
            'email' => $message,
        ]);
    }
}
