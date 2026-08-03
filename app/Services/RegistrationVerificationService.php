<?php

namespace App\Services;

use App\Mail\RegistrationOtpMail;
use App\Models\Partner;
use App\Models\RegistrationVerification;
use App\Models\User;
use App\Services\WhatsApp\PhoneNumberFormatter;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class RegistrationVerificationService
{
    protected const DEFAULT_REFERRAL_CODE = 'VERTEX33';
    protected const OTP_LENGTH = 6;
    protected const OTP_EXPIRY_MINUTES = 10;
    protected const RESEND_COOLDOWN_SECONDS = 30;
    protected const CONTACT_COOLDOWN_SECONDS = 120;
    protected const MAX_VERIFY_ATTEMPTS = 5;

    public function __construct(
        protected PhoneNumberFormatter $phoneNumberFormatter,
        protected PlatformSettingsService $platformSettings,
        protected WhatsAppManager $whatsAppManager,
        protected ExamCatalogBridgeService $examCatalogBridge,
    ) {
    }

    public function activeExams()
    {
        return $this->examCatalogBridge->activeExams();
    }

    public function start(array $data, ?RegistrationVerification $verification = null): array
    {
        $countryCode = $this->phoneNumberFormatter->formatCountryCode($data['country_code'] ?? null);
        $normalizedPhone = $this->phoneNumberFormatter->normalize($data['phone'], $countryCode);
        $localPhone = preg_replace('/\D+/', '', (string) $data['phone']);
        $countryDigits = preg_replace('/\D+/', '', $countryCode);
        $resolvedReferral = $this->resolveReferralInput($data['referral_code'] ?? null);

        if ($countryDigits !== '' && str_starts_with($localPhone, $countryDigits) && strlen($localPhone) > strlen($countryDigits) + 6) {
            $localPhone = substr($localPhone, strlen($countryDigits));
        }

        $localPhone = ltrim($localPhone, '0');

        if (! $normalizedPhone || ! $localPhone) {
            throw ValidationException::withMessages([
                'phone' => 'Enter a valid WhatsApp number.',
            ]);
        }

        $this->ensureDestinationAvailable($data['email'], $localPhone, $countryCode, $normalizedPhone, $verification);

        $verification ??= new RegistrationVerification([
            'public_token' => (string) Str::uuid(),
            'status' => 'pending',
        ]);

        $verification->fill([
            'name' => trim((string) $data['name']),
            'email' => Str::lower(trim((string) $data['email'])),
            'phone' => $localPhone,
            'phone_country_code' => $countryCode,
            'normalized_phone' => $normalizedPhone,
            'selected_exam_id' => $this->examCatalogBridge->prepareStoredSelectedExamId(
                $data['selected_exam_id'] ?? null,
                'registration_verifications'
            ),
            'referral_code' => $resolvedReferral['code'],
            'password_hash' => Hash::make((string) $data['password']),
            'terms_accepted_at' => now(),
            'verify_attempt_count' => 0,
            'status' => 'pending',
            'verified_at' => null,
        ]);
        $this->setSelectedTaxonomyExamId($verification, $data['selected_exam_id'] ?? null);
        $this->setResolvedReferralKind($verification, $resolvedReferral['kind']);
        $this->ensureShortToken($verification);

        [$channel, $destination] = $this->dispatchOtp($verification);

        $verification->forceFill([
            'delivery_channel' => $channel,
            'delivery_destination' => $destination,
        ])->save();

        return $this->payload($verification->fresh());
    }

    public function resend(RegistrationVerification $verification): array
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

    public function verify(RegistrationVerification $verification, string $otp, ?string $partnerReferralCode = null): User
    {
        $this->ensurePending($verification);
        $resolvedPartnerReferralCode = $this->resolvedPartnerReferralCode($verification, $partnerReferralCode);

        if ($verification->otp_expires_at->isPast()) {
            throw ValidationException::withMessages([
                'otp' => 'This OTP has expired. Request a new OTP and try again.',
            ]);
        }

        if ($verification->verify_attempt_count >= self::MAX_VERIFY_ATTEMPTS) {
            throw ValidationException::withMessages([
                'otp' => 'Too many wrong OTP attempts. Please request a new OTP.',
            ]);
        }

        if (! Hash::check($otp, $verification->otp_hash)) {
            $verification->increment('verify_attempt_count');

            throw ValidationException::withMessages([
                'otp' => 'The OTP you entered is incorrect.',
            ]);
        }

        try {
            return DB::transaction(function () use ($verification, $resolvedPartnerReferralCode) {
                $this->ensureVerificationDestinationsRemainAvailable($verification);

                $user = User::create([
                    'name' => $verification->name,
                    'email' => $verification->email,
                    'phone' => $verification->phone,
                    'phone_country_code' => $verification->phone_country_code,
                    'selected_exam_id' => $this->examCatalogBridge->prepareStoredSelectedExamId(
                        $this->selectedTaxonomyExamId($verification) ?? $verification->selected_exam_id,
                        'users'
                    ),
                    'referred_by_code' => $resolvedPartnerReferralCode ? null : ($this->storedReferralKind($verification) === 'student' ? $verification->referral_code : null),
                    'password' => $verification->password_hash,
                ]);

                $verification->forceFill([
                    'status' => 'verified',
                    'verified_at' => now(),
                ])->save();

                return $user;
            });
        } catch (QueryException $exception) {
            $this->ensureVerificationDestinationsRemainAvailable($verification);

            throw $exception;
        }
    }

    public function fromToken(string $token): RegistrationVerification
    {
        return RegistrationVerification::query()
            ->where(function ($query) use ($token) {
                $query->where('public_token', $token)
                    ->orWhere('meta->short_token', $token);
            })
            ->firstOrFail();
    }

    public function payload(RegistrationVerification $verification): array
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
                'country_code' => $verification->phone_country_code,
                'selected_exam_id' => $this->selectedTaxonomyExamId($verification),
                'referral_code' => $verification->referral_code,
            ],
        ];
    }

    public function selectedTaxonomyExamId(RegistrationVerification $verification): ?int
    {
        $stored = data_get($verification->meta ?? [], 'selected_taxonomy_exam_id');

        return $stored
            ? $this->examCatalogBridge->resolveTaxonomyExamId($stored, false)
            : $this->examCatalogBridge->resolveTaxonomyExamId($verification->selected_exam_id, false);
    }

    public function resolvedPartnerReferralCode(RegistrationVerification $verification, ?string $partnerReferralCode = null): ?string
    {
        $cookieCode = $this->normalizeReferralCode($partnerReferralCode);

        if ($cookieCode !== null && $this->registrationEligiblePartnerExists($cookieCode)) {
            return $cookieCode;
        }

        if ($this->storedReferralKind($verification) === 'partner') {
            return $this->normalizeReferralCode($verification->referral_code);
        }

        return null;
    }

    protected function dispatchOtp(RegistrationVerification $verification): array
    {
        $otp = $this->generateOtp();
        $whatsAppError = null;

        $whatsAppLog = $this->whatsAppManager->sendRegistrationOtp(
            $this->phoneNumberFormatter->display($verification->phone, $verification->phone_country_code) ?: $verification->phone,
            $otp,
            [
            'event' => 'registration_otp',
            'verification_token' => $verification->public_token,
            'verification_button_token' => $this->shortToken($verification),
            ],
        );

        if ($whatsAppLog->status === 'sent') {
            $this->updateOtpState($verification, $otp);

            return ['whatsapp', $this->phoneNumberFormatter->display($verification->phone, $verification->phone_country_code) ?: $verification->phone];
        }

        $whatsAppError = $whatsAppLog->error_message ?: 'WhatsApp OTP delivery failed.';

        try {
            $this->platformSettings->applyRuntimeConfig();
            Mail::to($verification->email)->send(new RegistrationOtpMail(
                $this->platformSettings->publicBranding(),
                $otp,
                $verification->name,
            ));

            $this->updateOtpState($verification, $otp);

            return ['email', $verification->email];
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages([
                'phone' => 'WhatsApp OTP failed: '.$whatsAppError,
                'email' => 'Email OTP also failed: '.$exception->getMessage(),
            ]);
        }
    }

    protected function updateOtpState(RegistrationVerification $verification, string $otp): void
    {
        $verification->forceFill([
            'otp_hash' => Hash::make($otp),
            'otp_expires_at' => now()->addMinutes(self::OTP_EXPIRY_MINUTES),
            'otp_last_sent_at' => now(),
            'resend_available_at' => now()->addSeconds(self::RESEND_COOLDOWN_SECONDS),
            'send_count' => (int) $verification->send_count + 1,
        ])->save();
    }

    protected function ensurePending(RegistrationVerification $verification): void
    {
        if ($verification->status !== 'pending') {
            throw ValidationException::withMessages([
                'otp' => 'This registration session is no longer active. Start again.',
            ]);
        }
    }

    protected function ensureDestinationAvailable(
        string $email,
        string $localPhone,
        string $countryCode,
        string $normalizedPhone,
        ?RegistrationVerification $current = null
    ): void
    {
        if (User::query()->where('email', Str::lower(trim($email)))->exists()) {
            throw ValidationException::withMessages([
                'email' => 'This email is already registered.',
            ]);
        }

        if ($this->findExistingUserByPhone($localPhone, $countryCode, $normalizedPhone)) {
            throw ValidationException::withMessages([
                'phone' => 'This phone number is already registered.',
            ]);
        }

        $recentPhoneVerification = RegistrationVerification::query()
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

        $recentEmailVerification = RegistrationVerification::query()
            ->where('email', Str::lower(trim($email)))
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
    }

    protected function generateOtp(): string
    {
        return str_pad((string) random_int(0, 999999), self::OTP_LENGTH, '0', STR_PAD_LEFT);
    }

    protected function remainingWholeSeconds(?\DateTimeInterface $target): int
    {
        if (! $target) {
            return 0;
        }

        $seconds = now()->floatDiffInSeconds($target, false);

        return $seconds > 0
            ? (int) ceil($seconds)
            : 0;
    }

    protected function ensureShortToken(RegistrationVerification $verification): void
    {
        if ($this->shortToken($verification) !== null) {
            return;
        }

        $meta = (array) ($verification->meta ?? []);

        do {
            $shortToken = Str::upper(Str::random(12));
        } while (RegistrationVerification::query()->where('meta->short_token', $shortToken)->exists());

        $meta['short_token'] = $shortToken;
        $verification->meta = $meta;
    }

    protected function shortToken(RegistrationVerification $verification): ?string
    {
        return data_get($verification->meta ?? [], 'short_token');
    }

    protected function ensureVerificationDestinationsRemainAvailable(RegistrationVerification $verification): void
    {
        if (User::query()->where('email', $verification->email)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'This email is already registered.',
            ]);
        }

        if ($this->findExistingUserByPhone(
            (string) $verification->phone,
            (string) $verification->phone_country_code,
            (string) $verification->normalized_phone
        )) {
            throw ValidationException::withMessages([
                'phone' => 'This phone number is already registered.',
            ]);
        }
    }

    protected function findExistingUserByPhone(string $localPhone, string $countryCode, string $normalizedPhone): ?User
    {
        $localDigits = ltrim(preg_replace('/\D+/', '', $localPhone), '0');

        if ($normalizedPhone === '' && $localDigits === '') {
            return null;
        }

        return User::query()
            ->whereNotNull('phone')
            ->where(function ($query) use ($localDigits, $normalizedPhone) {
                if ($localDigits !== '') {
                    $query->where('phone', $localDigits);
                }

                if ($normalizedPhone !== '') {
                    if ($localDigits !== '') {
                        $query->orWhere('phone', $normalizedPhone);
                    } else {
                        $query->where('phone', $normalizedPhone);
                    }
                }
            })
            ->orderBy('id')
            ->get()
            ->first(function (User $user) use ($countryCode, $normalizedPhone) {
                $userCountryCode = $user->phone_country_code ?: $countryCode;

                return $this->phoneNumberFormatter->normalize($user->phone, $userCountryCode) === $normalizedPhone;
            });
    }

    protected function setSelectedTaxonomyExamId(RegistrationVerification $verification, int|string|null $selectedExamId): void
    {
        $meta = (array) ($verification->meta ?? []);
        $meta['selected_taxonomy_exam_id'] = $this->examCatalogBridge->resolveTaxonomyExamId($selectedExamId, false);
        $verification->meta = $meta;
    }

    protected function resolveReferralInput(mixed $value): array
    {
        $code = $this->normalizeReferralCode($value);

        if ($code === null) {
            return $this->resolveBlankReferralInput();
        }

        return $this->resolveExistingReferralCode($code);
    }

    protected function resolveBlankReferralInput(): array
    {
        // Keep blank referral submissions aligned across web and mobile when the house code exists.
        return $this->resolveExistingReferralCode(self::DEFAULT_REFERRAL_CODE, [
            'code' => null,
            'kind' => null,
        ]);
    }

    protected function resolveExistingReferralCode(string $code, ?array $fallback = null): array
    {
        $studentExists = User::query()->where('referral_code', $code)->exists();
        $partnerExists = $this->registrationEligiblePartnerExists($code);

        if (! $studentExists && ! $partnerExists) {
            if ($fallback !== null) {
                return $fallback;
            }

            throw ValidationException::withMessages([
                'referral_code' => 'This referral code is invalid.',
            ]);
        }

        return [
            'code' => $code,
            // Partner precedence keeps partner portal codes working even when students type them manually.
            'kind' => $partnerExists ? 'partner' : 'student',
        ];
    }

    protected function normalizeReferralCode(mixed $value): ?string
    {
        $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim((string) $value)));

        return $code !== '' ? $code : null;
    }

    protected function registrationEligiblePartnerExists(string $code): bool
    {
        return Partner::query()
            ->where('referral_code', $code)
            ->whereIn('status', ['agreement_pending', 'pending_admin_review', 'approved'])
            ->exists();
    }

    protected function setResolvedReferralKind(RegistrationVerification $verification, ?string $kind): void
    {
        $meta = (array) ($verification->meta ?? []);
        $meta['referral_kind'] = $kind;
        $verification->meta = $meta;
    }

    protected function storedReferralKind(RegistrationVerification $verification): ?string
    {
        $kind = data_get($verification->meta ?? [], 'referral_kind');

        return in_array($kind, ['partner', 'student'], true) ? $kind : null;
    }
}
