<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\PartnerAuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PartnerSessionController extends Controller
{
    public function create(): View
    {
        return view('partner.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim((string) $data['email']);
        $throttleKey = Str::transliterate(Str::lower($identifier).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'email' => trans('auth.throttle', [
                    'seconds' => RateLimiter::availableIn($throttleKey),
                    'minutes' => ceil(RateLimiter::availableIn($throttleKey) / 60),
                ]),
            ]);
        }

        $partner = $this->findPartner($identifier);
        if (! $partner || ! Hash::check((string) $data['password'], $partner->password)) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'email' => 'Your partner login ID or password is incorrect.',
            ]);
        }

        Auth::guard('partner')->login($partner, $request->boolean('remember'));
        $request->session()->regenerate();
        RateLimiter::clear($throttleKey);

        PartnerAuditLog::create([
            'partner_id' => $partner->id,
            'actor_type' => 'partner',
            'action' => 'login',
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return redirect()->intended(route('partner.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $partner = $request->user('partner');

        if ($partner) {
            PartnerAuditLog::create([
                'partner_id' => $partner->id,
                'actor_type' => 'partner',
                'action' => 'logout',
                'ip_address' => $request->ip(),
                'user_agent' => (string) $request->userAgent(),
            ]);
        }

        Auth::guard('partner')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('partner.login');
    }

    protected function findPartner(string $identifier): ?Partner
    {
        if (! str_contains($identifier, '@')) {
            $digits = preg_replace('/\D+/', '', $identifier);

            if ($digits) {
                return Partner::query()->where('phone', ltrim($digits, '0'))->first();
            }
        }

        return Partner::query()->where('email', Str::lower($identifier))->first();
    }
}
