<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Services\PartnerRegistrationService;
use App\Services\PlatformSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class PartnerRegistrationController extends Controller
{
    public function create(PlatformSettingsService $platformSettings): View
    {
        return view('partner.register', [
            'partnerSettings' => $platformSettings->section('partner'),
        ]);
    }

    public function store(Request $request, PartnerRegistrationService $partnerRegistrationService): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'phone_country_code' => ['nullable', 'string', 'max:8'],
            'phone' => ['required', 'string', 'max:25'],
            'referral_code' => ['required', 'string', 'min:5', 'max:32', 'regex:/^[A-Za-z0-9]+$/'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'pan_number' => ['required', 'string', 'size:10'],
            'payout_method' => ['required', 'in:upi,bank'],
            'upi_id' => ['nullable', 'string', 'max:255', 'required_if:payout_method,upi'],
            'bank_name' => ['nullable', 'string', 'max:255', 'required_if:payout_method,bank'],
            'bank_account_name' => ['nullable', 'string', 'max:255', 'required_if:payout_method,bank'],
            'bank_account_number' => ['nullable', 'string', 'max:32', 'required_if:payout_method,bank'],
            'bank_ifsc' => ['nullable', 'string', 'max:32', 'required_if:payout_method,bank'],
            'address_proof_type' => ['required', 'in:aadhaar,voter'],
            'pan_document' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'address_proof_front_document' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'address_proof_back_document' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
            'accepted_legal' => ['accepted'],
        ]);

        $payload = $partnerRegistrationService->start(
            $data,
            $request->file('pan_document'),
            $request->file('address_proof_front_document'),
            $request->file('address_proof_back_document'),
        );

        return redirect()
            ->route('partner.verify', ['token' => $payload['verification_token']])
            ->with('status', 'OTP sent to your '.($payload['channel'] === 'whatsapp' ? 'WhatsApp number' : 'email').'.');
    }

    public function verifyScreen(string $token, PartnerRegistrationService $partnerRegistrationService): View
    {
        return view('partner.verify', [
            'verificationPayload' => $partnerRegistrationService->payload(
                $partnerRegistrationService->fromToken($token)
            ),
        ]);
    }

    public function verify(Request $request, string $token, PartnerRegistrationService $partnerRegistrationService): RedirectResponse
    {
        $data = $request->validate([
            'otp' => ['required', 'digits:6'],
        ]);

        $partner = $partnerRegistrationService->verify(
            $partnerRegistrationService->fromToken($token),
            $data['otp'],
        );

        auth()->guard('partner')->login($partner);
        $request->session()->regenerate();

        return redirect()->route('partner.dashboard')
            ->with('status', 'Partner registration completed. Read and sign the agreement to submit your application for admin review.');
    }

    public function resend(string $token, PartnerRegistrationService $partnerRegistrationService): RedirectResponse
    {
        $payload = $partnerRegistrationService->resend(
            $partnerRegistrationService->fromToken($token)
        );

        return back()->with('status', 'OTP resent to your '.($payload['channel'] === 'whatsapp' ? 'WhatsApp number' : 'email').'.');
    }
}
