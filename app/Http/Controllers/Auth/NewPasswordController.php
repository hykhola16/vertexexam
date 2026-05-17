<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\PasswordResetVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    /**
     * Display the password reset view.
     */
    public function create(Request $request, string $token, PasswordResetVerificationService $passwordResetVerificationService): View
    {
        $verification = $passwordResetVerificationService->fromToken($token);

        return view('auth.reset-password', [
            'request' => $request,
            'verification' => $verification,
            'verificationPayload' => $passwordResetVerificationService->payload($verification),
        ]);
    }

    public function verify(Request $request, PasswordResetVerificationService $passwordResetVerificationService): RedirectResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string', 'exists:password_reset_verifications,public_token'],
            'otp' => ['required', 'digits:6'],
        ]);

        $verification = $passwordResetVerificationService->fromToken($data['verification_token']);
        $passwordResetVerificationService->verifyOtp($verification, $data['otp']);

        return redirect()
            ->route('password.reset', $verification->public_token)
            ->with('status', 'OTP verified. Choose your new password.');
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws ValidationException
     */
    public function store(Request $request, PasswordResetVerificationService $passwordResetVerificationService): RedirectResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string', 'exists:password_reset_verifications,public_token'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $verification = $passwordResetVerificationService->fromToken($data['verification_token']);
        $passwordResetVerificationService->reset($verification, $data['password']);

        return redirect()->route('login')->with('status', 'Password updated successfully. You can log in now.');
    }
}
