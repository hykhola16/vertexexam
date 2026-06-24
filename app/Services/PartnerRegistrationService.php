<?php

namespace App\Services;

use App\Mail\RegistrationOtpMail;
use App\Models\Partner;
use App\Models\PartnerAgreement;
use App\Models\PartnerAuditLog;
use App\Models\PartnerRegistrationVerification;
use App\Models\User;
use App\Services\WhatsApp\PhoneNumberFormatter;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PartnerRegistrationService
{
    protected const OTP_LENGTH = 6;
    protected const OTP_EXPIRY_MINUTES = 10;
    protected const RESEND_COOLDOWN_SECONDS = 30;
    protected const CONTACT_COOLDOWN_SECONDS = 120;
    protected const MAX_VERIFY_ATTEMPTS = 5;

    public function __construct(
        protected PhoneNumberFormatter $phoneNumberFormatter,
        protected PlatformSettingsService $platformSettings,
        protected WhatsAppManager $whatsAppManager,
        protected PartnerKycImageService $partnerKycImageService,
    ) {
    }

    public function start(
        array $data,
        ?UploadedFile $panDocument = null,
        ?UploadedFile $addressProofFront = null,
        ?UploadedFile $addressProofBack = null,
        ?PartnerRegistrationVerification $verification = null
    ): array
    {
        $countryCode = $this->phoneNumberFormatter->formatCountryCode($data['phone_country_code'] ?? null);
        $normalizedPhone = $this->phoneNumberFormatter->normalize($data['phone'], $countryCode);
        $localPhone = $this->normalizeLocalPhone($data['phone'], $countryCode);
        $desiredReferralCode = $this->normalizeReferralCode($data['referral_code'] ?? '');
        $payoutMethod = strtolower(trim((string) ($data['payout_method'] ?? '')));

        if (! $normalizedPhone || ! $localPhone) {
            throw ValidationException::withMessages([
                'phone' => 'Enter a valid WhatsApp number.',
            ]);
        }

        if ($desiredReferralCode === '') {
            throw ValidationException::withMessages([
                'referral_code' => 'Referral code is required.',
            ]);
        }

        $this->ensureDestinationAvailable(
            Str::lower(trim((string) $data['email'])),
            $localPhone,
            $normalizedPhone,
            $desiredReferralCode,
            $verification,
        );

        $verification ??= new PartnerRegistrationVerification([
            'public_token' => (string) Str::uuid(),
            'status' => 'pending',
        ]);

        $verification->fill([
            'status' => 'pending',
            'name' => trim((string) $data['name']),
            'email' => Str::lower(trim((string) $data['email'])),
            'phone_country_code' => $countryCode,
            'phone' => $localPhone,
            'normalized_phone' => $normalizedPhone,
            'desired_referral_code' => $desiredReferralCode,
            'password_hash' => Hash::make((string) $data['password']),
            'pan_number' => strtoupper(trim((string) ($data['pan_number'] ?? ''))),
            'payout_method' => $payoutMethod,
            'upi_id' => $payoutMethod === 'upi' ? trim((string) ($data['upi_id'] ?? '')) : null,
            'bank_name' => $payoutMethod === 'bank' ? trim((string) ($data['bank_name'] ?? '')) : null,
            'bank_account_name' => $payoutMethod === 'bank' ? trim((string) ($data['bank_account_name'] ?? '')) : null,
            'bank_account_number' => $payoutMethod === 'bank' ? preg_replace('/\s+/', '', (string) ($data['bank_account_number'] ?? '')) : null,
            'bank_ifsc' => $payoutMethod === 'bank' ? strtoupper(trim((string) ($data['bank_ifsc'] ?? ''))) : null,
            'kyc_address_proof_type' => strtolower(trim((string) ($data['address_proof_type'] ?? ''))),
            'terms_accepted_at' => now(),
            'verify_attempt_count' => 0,
            'verified_at' => null,
        ]);

        if ($panDocument instanceof UploadedFile) {
            $verification->kyc_pan_path = $this->partnerKycImageService->storeUploadedDocument($panDocument, 'partner/kyc', $verification->kyc_pan_path);
        }

        if ($addressProofFront instanceof UploadedFile) {
            $verification->kyc_address_front_path = $this->partnerKycImageService->storeUploadedDocument($addressProofFront, 'partner/address', $verification->kyc_address_front_path);
        }

        if ($addressProofBack instanceof UploadedFile) {
            $verification->kyc_address_back_path = $this->partnerKycImageService->storeUploadedDocument($addressProofBack, 'partner/address', $verification->kyc_address_back_path);
        }

        [$channel, $destination] = $this->dispatchOtp($verification);

        $verification->forceFill([
            'delivery_channel' => $channel,
            'delivery_destination' => $destination,
        ])->save();

        return $this->payload($verification->fresh());
    }

    public function resend(PartnerRegistrationVerification $verification): array
    {
        $this->ensurePending($verification);

        if ($verification->resend_available_at && now()->lt($verification->resend_available_at)) {
            throw ValidationException::withMessages([
                'otp' => 'Please wait '.now()->diffInSeconds($verification->resend_available_at).' seconds before requesting another OTP.',
            ]);
        }

        [$channel, $destination] = $this->dispatchOtp($verification);

        $verification->forceFill([
            'delivery_channel' => $channel,
            'delivery_destination' => $destination,
        ])->save();

        return $this->payload($verification->fresh());
    }

    public function verify(PartnerRegistrationVerification $verification, string $otp): Partner
    {
        $this->ensurePending($verification);

        if (! $verification->otp_expires_at || $verification->otp_expires_at->isPast()) {
            throw ValidationException::withMessages([
                'otp' => 'This OTP has expired. Request a new OTP and try again.',
            ]);
        }

        if ($verification->verify_attempt_count >= self::MAX_VERIFY_ATTEMPTS) {
            throw ValidationException::withMessages([
                'otp' => 'Too many wrong OTP attempts. Please request a new OTP.',
            ]);
        }

        if (! Hash::check($otp, (string) $verification->otp_hash)) {
            $verification->increment('verify_attempt_count');

            throw ValidationException::withMessages([
                'otp' => 'The OTP you entered is incorrect.',
            ]);
        }

        try {
            return DB::transaction(function () use ($verification) {
                $this->ensureDestinationAvailable(
                    $verification->email,
                    $verification->phone,
                    $verification->normalized_phone,
                    $verification->desired_referral_code,
                    $verification,
                );

                $partner = Partner::create([
                    'partner_uid' => $this->generatePartnerUid(),
                    'name' => $verification->name,
                    'email' => $verification->email,
                    'phone_country_code' => $verification->phone_country_code,
                    'phone' => $verification->phone,
                    'normalized_phone' => $verification->normalized_phone,
                    'password' => $verification->password_hash,
                    'referral_code' => $verification->desired_referral_code,
                    'status' => 'agreement_pending',
                    'fraud_status' => 'clean',
                    'agreement_status' => 'pending',
                    'kyc_status' => 'pending',
                    'pan_number' => $verification->pan_number,
                    'payout_method' => $verification->payout_method,
                    'upi_id' => $verification->upi_id,
                    'bank_name' => $verification->bank_name,
                    'bank_account_name' => $verification->bank_account_name,
                    'bank_account_number' => $verification->bank_account_number,
                    'bank_ifsc' => $verification->bank_ifsc,
                    'kyc_pan_path' => $verification->kyc_pan_path,
                    'kyc_address_proof_type' => $verification->kyc_address_proof_type,
                    'kyc_address_front_path' => $verification->kyc_address_front_path,
                    'kyc_address_back_path' => $verification->kyc_address_back_path,
                    'kyc_bank_proof_path' => $verification->kyc_bank_proof_path,
                    'meta' => [
                        'registration_verification_id' => $verification->id,
                    ],
                ]);

                PartnerAgreement::create([
                    'partner_id' => $partner->id,
                    'agreement_version' => (int) $this->platformSettings->get('partner.current_agreement_version', 1),
                    'status' => 'pending',
                ]);

                PartnerAuditLog::create([
                    'partner_id' => $partner->id,
                    'actor_type' => 'partner',
                    'action' => 'partner_registered',
                    'payload' => [
                        'verification_id' => $verification->id,
                    ],
                ]);

                $verification->forceFill([
                    'status' => 'verified',
                    'verified_at' => now(),
                ])->save();

                return $partner;
            });
        } catch (QueryException $exception) {
            throw $exception;
        }
    }

    public function fromToken(string $token): PartnerRegistrationVerification
    {
        return PartnerRegistrationVerification::query()
            ->where('public_token', $token)
            ->firstOrFail();
    }

    public function payload(PartnerRegistrationVerification $verification): array
    {
        return [
            'verification_token' => $verification->public_token,
            'channel' => $verification->delivery_channel,
            'destination' => $verification->delivery_destination,
            'resend_available_in_seconds' => $this->remainingWholeSeconds($verification->resend_available_at),
            'expires_in_seconds' => $this->remainingWholeSeconds($verification->otp_expires_at),
            'registration' => [
                'name' => $verification->name,
                'email' => $verification->email,
                'phone' => $verification->phone,
                'phone_country_code' => $verification->phone_country_code,
                'referral_code' => $verification->desired_referral_code,
            ],
        ];
    }

    protected function dispatchOtp(PartnerRegistrationVerification $verification): array
    {
        $otp = $this->generateOtp();

        $whatsAppLog = $this->whatsAppManager->sendRegistrationOtp(
            $this->phoneNumberFormatter->display($verification->phone, $verification->phone_country_code) ?: $verification->phone,
            $otp,
            [
                'event' => 'partner_registration_otp',
                'verification_token' => $verification->public_token,
            ],
        );

        if ($whatsAppLog->status === 'sent') {
            $this->updateOtpState($verification, $otp);

            return ['whatsapp', $this->phoneNumberFormatter->display($verification->phone, $verification->phone_country_code) ?: $verification->phone];
        }

        $this->platformSettings->applyRuntimeConfig();
        Mail::to($verification->email)->send(new RegistrationOtpMail(
            $this->platformSettings->publicBranding(),
            $otp,
            $verification->name,
        ));

        $this->updateOtpState($verification, $otp);

        return ['email', $verification->email];
    }

    protected function updateOtpState(PartnerRegistrationVerification $verification, string $otp): void
    {
        $verification->forceFill([
            'otp_hash' => Hash::make($otp),
            'otp_expires_at' => now()->addMinutes(self::OTP_EXPIRY_MINUTES),
            'otp_last_sent_at' => now(),
            'resend_available_at' => now()->addSeconds(self::RESEND_COOLDOWN_SECONDS),
            'send_count' => (int) $verification->send_count + 1,
        ])->save();
    }

    protected function ensurePending(PartnerRegistrationVerification $verification): void
    {
        if ($verification->status !== 'pending') {
            throw ValidationException::withMessages([
                'otp' => 'This partner registration session is no longer active. Start again.',
            ]);
        }
    }

    protected function ensureDestinationAvailable(
        string $email,
        string $localPhone,
        string $normalizedPhone,
        string $referralCode,
        ?PartnerRegistrationVerification $current = null,
    ): void {
        if (Partner::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'This email is already registered as a partner.',
            ]);
        }

        if (Partner::query()->where('normalized_phone', $normalizedPhone)->exists()) {
            throw ValidationException::withMessages([
                'phone' => 'This phone number is already registered as a partner.',
            ]);
        }

        if (Partner::query()->where('referral_code', $referralCode)->exists()) {
            throw ValidationException::withMessages([
                'referral_code' => 'This referral code is already taken.',
            ]);
        }

        if (User::query()->where('referral_code', $referralCode)->exists()) {
            throw ValidationException::withMessages([
                'referral_code' => 'This referral code is already taken.',
            ]);
        }

        $recentPhoneVerification = PartnerRegistrationVerification::query()
            ->where('normalized_phone', $normalizedPhone)
            ->where('status', 'pending')
            ->when($current, fn ($query) => $query->whereKeyNot($current->id))
            ->where('otp_last_sent_at', '>=', now()->subSeconds(self::CONTACT_COOLDOWN_SECONDS))
            ->latest('id')
            ->first();

        if ($recentPhoneVerification) {
            $seconds = max(1, now()->diffInSeconds($recentPhoneVerification->otp_last_sent_at->copy()->addSeconds(self::CONTACT_COOLDOWN_SECONDS), false));

            throw ValidationException::withMessages([
                'phone' => 'This WhatsApp number is on cooldown. Please wait '.$seconds.' seconds and try again.',
            ]);
        }

        $recentEmailVerification = PartnerRegistrationVerification::query()
            ->where('email', $email)
            ->where('status', 'pending')
            ->when($current, fn ($query) => $query->whereKeyNot($current->id))
            ->where('otp_last_sent_at', '>=', now()->subSeconds(self::CONTACT_COOLDOWN_SECONDS))
            ->latest('id')
            ->first();

        if ($recentEmailVerification) {
            $seconds = max(1, now()->diffInSeconds($recentEmailVerification->otp_last_sent_at->copy()->addSeconds(self::CONTACT_COOLDOWN_SECONDS), false));

            throw ValidationException::withMessages([
                'email' => 'This email is on cooldown. Please wait '.$seconds.' seconds and try again.',
            ]);
        }

        $duplicateVerificationCode = PartnerRegistrationVerification::query()
            ->where('desired_referral_code', $referralCode)
            ->where('status', 'pending')
            ->when($current, fn ($query) => $query->whereKeyNot($current->id))
            ->exists();

        if ($duplicateVerificationCode) {
            throw ValidationException::withMessages([
                'referral_code' => 'This referral code was just taken. Please choose another.',
            ]);
        }
    }

    protected function normalizeReferralCode(string $value): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($value)));
    }

    protected function normalizeLocalPhone(string $value, string $countryCode): string
    {
        $localPhone = preg_replace('/\D+/', '', $value);
        $countryDigits = preg_replace('/\D+/', '', $countryCode);

        if ($countryDigits !== '' && str_starts_with((string) $localPhone, $countryDigits) && strlen((string) $localPhone) > strlen($countryDigits) + 6) {
            $localPhone = substr((string) $localPhone, strlen($countryDigits));
        }

        return ltrim((string) $localPhone, '0');
    }

    protected function generateOtp(): string
    {
        $min = 10 ** (self::OTP_LENGTH - 1);
        $max = (10 ** self::OTP_LENGTH) - 1;

        return (string) random_int($min, $max);
    }

    protected function remainingWholeSeconds($value): int
    {
        if (! $value) {
            return 0;
        }

        return max(0, now()->diffInSeconds($value, false));
    }

    protected function generatePartnerUid(): string
    {
        do {
            $value = 'VEX-PART-'.random_int(100000, 999999);
        } while (Partner::query()->where('partner_uid', $value)->exists());

        return $value;
    }
}
