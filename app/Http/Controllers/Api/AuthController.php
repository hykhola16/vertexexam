<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RegistrationVerification;
use App\Models\User;
use App\Services\PasswordResetVerificationService;
use App\Services\RegistrationVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials do not match our records.'],
            ]);
        }

        $token = $user->createToken('mobile-app')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function register(Request $request, RegistrationVerificationService $registrationVerificationService): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'country_code' => ['nullable', 'string', 'max:8'],
            'phone' => ['required', 'string', 'max:25'],
            'selected_exam_id' => ['required', 'exists:exams,id'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'referral_code' => ['nullable', 'string', 'exists:users,referral_code'],
            'accepted_legal' => ['accepted'],
            'verification_token' => ['nullable', 'string', 'exists:registration_verifications,public_token'],
        ]);

        $verification = filled($data['verification_token'] ?? null)
            ? RegistrationVerification::query()->where('public_token', $data['verification_token'])->first()
            : null;

        return response()->json([
            'status' => 'otp_sent',
            'verification' => $registrationVerificationService->start([
                'name' => $data['name'],
                'email' => $data['email'],
                'country_code' => $data['country_code'] ?? '+91',
                'phone' => $data['phone'],
                'selected_exam_id' => $data['selected_exam_id'],
                'referral_code' => $data['referral_code'] ?? null,
                'password' => $data['password'],
            ], $verification),
        ], 202);
    }

    public function verifyRegistration(Request $request, RegistrationVerificationService $registrationVerificationService): JsonResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string', 'exists:registration_verifications,public_token'],
            'otp' => ['required', 'digits:6'],
        ]);

        $user = $registrationVerificationService->verify(
            $registrationVerificationService->fromToken($data['verification_token']),
            $data['otp'],
        );

        $token = $user->createToken('mobile-app')->plainTextToken;

        return response()->json([
            'status' => 'verified',
            'token' => $token,
            'user' => $user,
        ], 201);
    }

    public function resendRegistrationOtp(Request $request, RegistrationVerificationService $registrationVerificationService): JsonResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string', 'exists:registration_verifications,public_token'],
        ]);

        return response()->json([
            'status' => 'otp_sent',
            'verification' => $registrationVerificationService->resend(
                $registrationVerificationService->fromToken($data['verification_token'])
            ),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['status' => 'ok']);
    }

    public function requestPasswordReset(Request $request, PasswordResetVerificationService $passwordResetVerificationService): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
        ]);

        return response()->json([
            'status' => 'otp_sent',
            'verification' => $passwordResetVerificationService->start($data['email']),
        ], 202);
    }

    public function resendPasswordResetOtp(Request $request, PasswordResetVerificationService $passwordResetVerificationService): JsonResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string', 'exists:password_reset_verifications,public_token'],
        ]);

        return response()->json([
            'status' => 'otp_sent',
            'verification' => $passwordResetVerificationService->resend(
                $passwordResetVerificationService->fromToken($data['verification_token'])
            ),
        ]);
    }

    public function verifyPasswordResetOtp(Request $request, PasswordResetVerificationService $passwordResetVerificationService): JsonResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string', 'exists:password_reset_verifications,public_token'],
            'otp' => ['required', 'digits:6'],
        ]);

        $verification = $passwordResetVerificationService->fromToken($data['verification_token']);
        $passwordResetVerificationService->verifyOtp($verification, $data['otp']);

        return response()->json([
            'status' => 'otp_verified',
            'verification' => $passwordResetVerificationService->payload($verification->fresh()),
        ]);
    }

    public function resetPasswordWithOtp(Request $request, PasswordResetVerificationService $passwordResetVerificationService): JsonResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string', 'exists:password_reset_verifications,public_token'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $passwordResetVerificationService->reset(
            $passwordResetVerificationService->fromToken($data['verification_token']),
            $data['password'],
        );

        return response()->json([
            'status' => 'password_reset',
            'message' => 'Password updated successfully.',
        ]);
    }
}
