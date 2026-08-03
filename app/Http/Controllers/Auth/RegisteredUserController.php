<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\RegistrationVerification;
use App\Models\User;
use App\Services\PartnerAttributionService;
use App\Services\RegistrationVerificationService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(Request $request, RegistrationVerificationService $registrationVerificationService): View
    {
        $verification = null;
        $prefillReferralCode = trim((string) $request->string('ref', $request->string('referral_code')));

        if ($request->filled('verification')) {
            $verification = RegistrationVerification::query()
                ->where('public_token', $request->string('verification'))
                ->where('status', 'pending')
                ->first();
        }

        return view('auth.register', [
            'exams' => $registrationVerificationService->activeExams(),
            'verification' => $verification,
            'verificationSelectedExamId' => $verification ? $registrationVerificationService->selectedTaxonomyExamId($verification) : null,
            'prefillReferralCode' => $prefillReferralCode,
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request, RegistrationVerificationService $registrationVerificationService): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'country_code' => ['nullable', 'string', 'max:8'],
            'phone' => ['required', 'string', 'max:25'],
            'selected_exam_id' => ['required', 'exists:taxonomy_exams,id'],
            'referral_code' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9]+$/'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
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

        return redirect()
            ->route('register.verify', ['token' => $payload['verification_token']])
            ->with('status', 'OTP delivery started. WhatsApp is checked first, then email fallback is used if needed.');
    }

    public function verifyScreen(string $token, RegistrationVerificationService $registrationVerificationService): View
    {
        return view('auth.register-verify', [
            'verificationPayload' => $registrationVerificationService->deliveryStatusPayload(
                $registrationVerificationService->fromToken($token)
            ),
            'statusEndpoint' => route('register.verify.status', $token),
        ]);
    }

    public function verify(Request $request, string $token, RegistrationVerificationService $registrationVerificationService, PartnerAttributionService $partnerAttributionService): RedirectResponse
    {
        $data = $request->validate([
            'otp' => ['required', 'digits:6'],
        ]);

        $verification = $registrationVerificationService->fromToken($token);
        $partnerReferralCode = $registrationVerificationService->resolvedPartnerReferralCode(
            $verification,
            $partnerAttributionService->currentPartnerCode($request)
        );
        $user = $registrationVerificationService->verify($verification, $data['otp'], $partnerReferralCode);
        $partnerAttributionService->attachRegisteredUser($user, $partnerReferralCode, [
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        event(new Registered($user));
        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }

    public function resend(string $token, RegistrationVerificationService $registrationVerificationService): RedirectResponse
    {
        $payload = $registrationVerificationService->resendQueued(
            $registrationVerificationService->fromToken($token)
        );

        return back()->with('status', 'OTP delivery restarted. We will try WhatsApp first and then email if needed.');
    }

    public function deliveryStatus(string $token, RegistrationVerificationService $registrationVerificationService): \Illuminate\Http\JsonResponse
    {
        $verification = $registrationVerificationService->fromToken($token);

        return response()->json([
            'status' => $registrationVerificationService->deliveryResponseStatus($verification),
            'verification' => $registrationVerificationService->deliveryStatusPayload($verification),
        ]);
    }
}
