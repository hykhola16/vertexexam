<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\PasswordResetVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset OTP request.
     *
     * @throws ValidationException
     */
    public function store(Request $request, PasswordResetVerificationService $passwordResetVerificationService): RedirectResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
        ]);

        $verification = $passwordResetVerificationService->start($data['identifier']);
        $channels = collect($verification['channels'] ?? [])->filter()->values();
        $status = $channels->count() > 1
            ? 'OTP sent to your available WhatsApp and email channels.'
            : 'OTP sent to your available '.($channels->first() === 'whatsapp' ? 'WhatsApp number.' : 'email address.');

        return redirect()
            ->route('password.reset', $verification['verification_token'])
            ->with('status', $status);
    }

    public function resend(Request $request, PasswordResetVerificationService $passwordResetVerificationService): RedirectResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string', 'exists:password_reset_verifications,public_token'],
        ]);

        $verification = $passwordResetVerificationService->resend(
            $passwordResetVerificationService->fromToken($data['verification_token'])
        );
        $channels = collect($verification['channels'] ?? [])->filter()->values();
        $status = $channels->count() > 1
            ? 'OTP sent again to your available WhatsApp and email channels.'
            : 'OTP sent again to your available '.($channels->first() === 'whatsapp' ? 'WhatsApp number.' : 'email address.');

        return redirect()
            ->route('password.reset', $verification['verification_token'])
            ->with('status', $status);
    }
}
