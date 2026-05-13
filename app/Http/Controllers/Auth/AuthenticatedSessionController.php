<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\UserActivityLog;
use App\Services\Auth\StudentSingleSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function __construct(
        protected StudentSingleSessionService $studentSingleSessionService
    ) {
    }

    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Display the admin login view.
     */
    public function createAdmin(): View
    {
        return view('auth.admin-login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        return $this->authenticateAndRedirect($request, route('dashboard', absolute: false));
    }

    /**
     * Handle an incoming admin authentication request.
     */
    public function storeAdmin(LoginRequest $request): RedirectResponse
    {
        return $this->authenticateAndRedirect(
            $request,
            route('admin.dashboard', absolute: false),
            requireAdmin: true,
        );
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        if ($request->user()) {
            UserActivityLog::query()->create([
                'user_id' => $request->user()->id,
                'action' => 'logout',
                'payload' => [
                    'ip' => $request->ip(),
                    'user_agent' => (string) $request->userAgent(),
                ],
            ]);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function authenticateAndRedirect(
        LoginRequest $request,
        string $fallbackRoute,
        bool $requireAdmin = false,
    ): RedirectResponse {
        $request->authenticate();

        $request->session()->regenerate();

        if ($requireAdmin && ! $request->user()?->isAdmin()) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'This account does not have admin access.',
            ]);
        }

        if (! $requireAdmin && $request->user()) {
            $this->studentSingleSessionService->activateWebSession(
                $request->user(),
                $request,
                'student_web',
            );
        }

        $request->user()?->forceFill([
            'last_seen_at' => now(),
        ])->saveQuietly();

        UserActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'action' => 'login',
            'payload' => [
                'ip' => $request->ip(),
                'user_agent' => (string) $request->userAgent(),
                'identifier_type' => str_contains((string) $request->input('email'), '@') ? 'email' : 'phone',
                'portal' => $requireAdmin ? 'admin' : 'student',
            ],
        ]);

        return redirect()->intended($fallbackRoute);
    }
}
