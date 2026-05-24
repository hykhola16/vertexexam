<?php

namespace App\Http\Controllers\Partner\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\UserActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PartnerAdminAuthController extends Controller
{
    public function create(): View
    {
        return view('partner.admin.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        if (! $request->user()?->isAdmin()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'This account does not have partner admin access.',
            ]);
        }

        UserActivityLog::query()->create([
            'user_id' => $request->user()->id,
            'action' => 'login',
            'payload' => [
                'ip' => $request->ip(),
                'user_agent' => (string) $request->userAgent(),
                'identifier_type' => str_contains((string) $request->input('email'), '@') ? 'email' : 'phone',
                'portal' => 'partner_admin',
            ],
        ]);

        return redirect()->intended(route('partner.admin.dashboard'));
    }
}
