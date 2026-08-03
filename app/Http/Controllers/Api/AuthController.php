<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RegistrationVerification;
use App\Models\User;
use App\Services\PartnerAttributionService;
use App\Services\Auth\StudentSingleSessionService;
use App\Services\PasswordResetVerificationService;
use App\Services\RegistrationVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const INVALID_LOGIN_MESSAGE = 'Your login ID or password is incorrect.';

    private const INVALID_PASSWORD_MESSAGE = 'The password you entered is incorrect.';

    public function login(Request $request, StudentSingleSessionService $studentSingleSessionService): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim((string) $credentials['email']);
        $user = $this->findLoginUser($identifier);

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => [self::INVALID_LOGIN_MESSAGE],
            ]);
        }

        if (! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'password' => [self::INVALID_PASSWORD_MESSAGE],
            ]);
        }

        $token = $studentSingleSessionService->issueMobileToken($user)->plainTextToken;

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
            'selected_exam_id' => ['required', 'exists:taxonomy_exams,id'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'referral_code' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9]+$/'],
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

    public function registerV2(Request $request, RegistrationVerificationService $registrationVerificationService): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'country_code' => ['nullable', 'string', 'max:8'],
            'phone' => ['required', 'string', 'max:25'],
            'selected_exam_id' => ['required', 'exists:taxonomy_exams,id'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'referral_code' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9]+$/'],
            'accepted_legal' => ['accepted'],
            'verification_token' => ['nullable', 'string', 'exists:registration_verifications,public_token'],
        ]);

        $verification = filled($data['verification_token'] ?? null)
            ? RegistrationVerification::query()->where('public_token', $data['verification_token'])->first()
            : null;

        $payload = $registrationVerificationService->startQueued([
            'name' => $data['name'],
            'email' => $data['email'],
            'country_code' => $data['country_code'] ?? '+91',
            'phone' => $data['phone'],
            'selected_exam_id' => $data['selected_exam_id'],
            'referral_code' => $data['referral_code'] ?? null,
            'password' => $data['password'],
        ], $verification, trim((string) $request->header('X-Request-ID')));

        $verificationRecord = $registrationVerificationService->fromToken($payload['verification_token']);

        return response()->json([
            'status' => $registrationVerificationService->deliveryResponseStatus($verificationRecord),
            'verification' => $payload,
        ], 202);
    }

    public function verifyRegistration(
        Request $request,
        RegistrationVerificationService $registrationVerificationService,
        StudentSingleSessionService $studentSingleSessionService,
        PartnerAttributionService $partnerAttributionService,
    ): JsonResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string', 'exists:registration_verifications,public_token'],
            'otp' => ['required', 'digits:6'],
        ]);

        $verification = $registrationVerificationService->fromToken($data['verification_token']);
        $partnerReferralCode = $registrationVerificationService->resolvedPartnerReferralCode(
            $verification,
            $partnerAttributionService->currentPartnerCode($request)
        );
        $user = $registrationVerificationService->verify(
            $verification,
            $data['otp'],
            $partnerReferralCode,
        );
        $partnerAttributionService->attachRegisteredUser($user, $partnerReferralCode, [
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        $token = $studentSingleSessionService->issueMobileToken($user)->plainTextToken;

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

    public function registrationDeliveryStatus(string $token, RegistrationVerificationService $registrationVerificationService): JsonResponse
    {
        $verification = $registrationVerificationService->fromToken($token);

        return response()->json([
            'status' => $registrationVerificationService->deliveryResponseStatus($verification),
            'verification' => $registrationVerificationService->deliveryStatusPayload($verification),
        ]);
    }

    public function resendRegistrationOtpV2(Request $request, RegistrationVerificationService $registrationVerificationService): JsonResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string', 'exists:registration_verifications,public_token'],
        ]);

        $verification = $registrationVerificationService->fromToken($data['verification_token']);

        return response()->json([
            'status' => 'otp_delivery_pending',
            'verification' => $registrationVerificationService->resendQueued($verification),
        ], 202);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['status' => 'ok']);
    }

    private function findLoginUser(string $identifier): ?User
    {
        if ($this->looksLikePhoneLogin($identifier)) {
            return User::query()
                ->where('phone', $this->normalizePhoneLogin($identifier))
                ->first();
        }

        return User::query()
            ->where('email', Str::lower($identifier))
            ->first();
    }

    private function looksLikePhoneLogin(string $identifier): bool
    {
        if (str_contains($identifier, '@')) {
            return false;
        }

        $digits = preg_replace('/\D+/', '', $identifier);

        return in_array(strlen($digits), [10, 11, 12], true);
    }

    private function normalizePhoneLogin(string $identifier): string
    {
        $digits = preg_replace('/\D+/', '', $identifier);

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }

        return $digits;
    }

    public function requestPasswordReset(Request $request, PasswordResetVerificationService $passwordResetVerificationService): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
        ]);

        $identifier = trim((string) ($data['identifier'] ?? $data['email'] ?? ''));

        if ($identifier === '') {
            throw ValidationException::withMessages([
                'identifier' => 'Enter your registered email address or mobile number.',
            ]);
        }

        return response()->json([
            'status' => 'otp_sent',
            'verification' => $passwordResetVerificationService->start($identifier),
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
