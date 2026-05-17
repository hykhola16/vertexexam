<?php

namespace App\Services;

use App\Mail\PasswordResetOtpMail;
use App\Models\PasswordResetVerification;
use App\Models\User;
use App\Services\WhatsApp\PhoneNumberFormatter;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetVerificationService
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
    ) {
    }

    public function start(string $identifier): array
    {
        $user = $this->userForIdentifier($identifier);

        $this->ensureDestinationAvailable($user);

        $verification = new PasswordResetVerification([
            'public_token' => (string) Str::uuid(),
            'status' => 'pending',
        ]);

        $verification->fill([
            'user_id' => $user->id,
            'email' => $user->email,
            'phone' => $user->phone,
            'phone_country_code' => $this->phoneNumberFormatter->formatCountryCode($user->phone_country_code),
            'normalized_phone' => $this->phoneNumberFormatter->normalize($user->phone, $user->phone_country_code),
            'verify_attempt_count' => 0,
            'status' => 'pending',
            'verified_at' => null,
        ]);

        $this->dispatchOtp($verification, $user);

        return $this->payload($verification->fresh());
    }

    public function userForIdentifier(string $identifier): User
    {
        $normalized = trim($identifier);

        if ($this->looksLikePhoneIdentifier($normalized)) {
            $user = User::query()
                ->where('phone', $this->normalizePhoneIdentifier($normalized))
                ->first();

            if (! $user) {
                throw ValidationException::withMessages([
                    'identifier' => 'No account found with this mobile number.',
                ]);
            }

            return $user;
        }

        $user = User::query()
            ->where('email', Str::lower($normalized))
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'identifier' => 'No account found with this email address.',
            ]);
        }

        return $user;
    }

    public function resend(PasswordResetVerification $verification): array
    {
        $this->ensurePending($verification);

        if ($verification->resend_available_at && now()->lt($verification->resend_available_at)) {
            throw ValidationException::withMessages([
                'otp' => 'Please wait '.now()->diffInSeconds($verification->resend_available_at).' seconds before requesting another OTP.',
            ]);
        }

        $user = $verification->user()->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => 'Password reset session is not available anymore.',
            ]);
        }

        $this->dispatchOtp($verification, $user);

        return $this->payload($verification->fresh());
    }

    public function verifyOtp(PasswordResetVerification $verification, string $otp): void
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

        if (! Hash::check($otp, $verification->otp_hash)) {
            $verification->increment('verify_attempt_count');

            throw ValidationException::withMessages([
                'otp' => 'The OTP you entered is incorrect.',
            ]);
        }

        $verification->forceFill([
            'status' => 'otp_verified',
            'verified_at' => now(),
        ])->save();
    }

    public function reset(PasswordResetVerification $verification, string $password): User
    {
        $this->ensureVerified($verification);

        $user = $verification->user()->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'email' => 'This password reset session is no longer available.',
            ]);
        }

        $user->forceFill([
            'password' => $password,
        ])->save();

        $verification->forceFill([
            'status' => 'verified',
        ])->save();

        return $user;
    }

    public function fromToken(string $token): PasswordResetVerification
    {
        return PasswordResetVerification::query()
            ->where('public_token', $token)
            ->firstOrFail();
    }

    public function payload(PasswordResetVerification $verification): array
    {
        $successfulChannels = collect(data_get($verification->meta ?? [], 'successful_channels', []))
            ->filter(fn ($channel) => in_array($channel, ['whatsapp', 'email'], true))
            ->values()
            ->all();
        $displayPhone = $this->phoneNumberFormatter->display($verification->phone, $verification->phone_country_code) ?: $verification->phone;

        return [
            'verification_token' => $verification->public_token,
            'channels' => $successfulChannels,
            'primary_channel' => $successfulChannels[0] ?? null,
            'resend_available_in_seconds' => $this->remainingWholeSeconds($verification->resend_available_at),
            'expires_in_seconds' => $this->remainingWholeSeconds($verification->otp_expires_at),
            'destinations' => [
                'whatsapp' => in_array('whatsapp', $successfulChannels, true) ? $displayPhone : null,
                'email' => in_array('email', $successfulChannels, true) ? $verification->email : null,
            ],
        ];
    }

    protected function dispatchOtp(PasswordResetVerification $verification, User $user): void
    {
        $otp = $this->generateOtp();
        $successfulChannels = [];
        $failedChannels = [];
        $displayPhone = $this->phoneNumberFormatter->display($user->phone, $user->phone_country_code) ?: $user->phone;

        if (filled($user->phone)) {
            $whatsAppLog = $this->whatsAppManager->sendRegistrationOtp(
                $displayPhone,
                $otp,
                [
                    'event' => 'password_reset_otp',
                    'verification_token' => $verification->public_token,
                ],
                $user,
            );

            if ($whatsAppLog->status === 'sent') {
                $successfulChannels[] = 'whatsapp';
            } else {
                $failedChannels['whatsapp'] = $whatsAppLog->error_message ?: 'WhatsApp OTP delivery failed.';
            }
        } else {
            $failedChannels['whatsapp'] = 'A WhatsApp number is not available for this account.';
        }

        if (filled($verification->email)) {
            try {
                $this->platformSettings->applyRuntimeConfig();
                Mail::to($verification->email)->send(new PasswordResetOtpMail(
                    $this->platformSettings->publicBranding(),
                    $otp,
                    $user->name,
                ));
                $successfulChannels[] = 'email';
            } catch (\Throwable $exception) {
                $failedChannels['email'] = 'Email OTP delivery failed.';
            }
        } else {
            $failedChannels['email'] = 'An email address is not available for this account.';
        }

        if ($successfulChannels === []) {
            throw ValidationException::withMessages([
                'identifier' => 'Unable to send password reset OTP right now. Please try again shortly.',
            ]);
        }

        $verification->forceFill([
            'otp_hash' => Hash::make($otp),
            'otp_expires_at' => now()->addMinutes(self::OTP_EXPIRY_MINUTES),
            'otp_last_sent_at' => now(),
            'resend_available_at' => now()->addSeconds(self::RESEND_COOLDOWN_SECONDS),
            'send_count' => (int) $verification->send_count + 1,
            'meta' => [
                'successful_channels' => $successfulChannels,
                'failed_channels' => $failedChannels,
                'whatsapp_destination' => in_array('whatsapp', $successfulChannels, true) ? $displayPhone : null,
                'email_destination' => in_array('email', $successfulChannels, true) ? $verification->email : null,
            ],
        ])->save();
    }

    protected function ensurePending(PasswordResetVerification $verification): void
    {
        if ($verification->status !== 'pending') {
            throw ValidationException::withMessages([
                'otp' => 'This password reset session is no longer active. Start again.',
            ]);
        }
    }

    protected function ensureVerified(PasswordResetVerification $verification): void
    {
        if ($verification->status !== 'otp_verified') {
            throw ValidationException::withMessages([
                'otp' => 'Please verify your OTP first.',
            ]);
        }
    }

    protected function ensureDestinationAvailable(User $user): void
    {
        $normalizedEmail = Str::lower(trim((string) $user->email));
        $normalizedPhone = $this->phoneNumberFormatter->normalize($user->phone, $user->phone_country_code);

        $recentEmailVerification = PasswordResetVerification::query()
            ->where('email', $normalizedEmail)
            ->where('status', 'pending')
            ->where('otp_last_sent_at', '>=', now()->subSeconds(self::CONTACT_COOLDOWN_SECONDS))
            ->latest('id')
            ->first();

        if ($recentEmailVerification) {
            $seconds = max(1, now()->diffInSeconds($recentEmailVerification->otp_last_sent_at->copy()->addSeconds(self::CONTACT_COOLDOWN_SECONDS), false));

            throw ValidationException::withMessages([
                'email' => 'This email is on cooldown. Please wait '.$seconds.' seconds and try again.',
            ]);
        }

        if ($normalizedPhone) {
            $recentPhoneVerification = PasswordResetVerification::query()
                ->where('normalized_phone', $normalizedPhone)
                ->where('status', 'pending')
                ->where('otp_last_sent_at', '>=', now()->subSeconds(self::CONTACT_COOLDOWN_SECONDS))
                ->latest('id')
                ->first();

            if ($recentPhoneVerification) {
                $seconds = max(1, now()->diffInSeconds($recentPhoneVerification->otp_last_sent_at->copy()->addSeconds(self::CONTACT_COOLDOWN_SECONDS), false));

                throw ValidationException::withMessages([
                    'email' => 'This account is on cooldown. Please wait '.$seconds.' seconds and try again.',
                ]);
            }
        }
    }

    protected function generateOtp(): string
    {
        return str_pad((string) random_int(0, 999999), self::OTP_LENGTH, '0', STR_PAD_LEFT);
    }

    protected function looksLikePhoneIdentifier(string $identifier): bool
    {
        if (str_contains($identifier, '@')) {
            return false;
        }

        $digits = preg_replace('/\D+/', '', $identifier);

        return in_array(strlen($digits), [10, 11, 12], true);
    }

    protected function normalizePhoneIdentifier(string $identifier): string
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

    protected function remainingWholeSeconds(?\DateTimeInterface $target): int
    {
        if (! $target) {
            return 0;
        }

        $seconds = now()->floatDiffInSeconds($target, false);

        return $seconds > 0 ? (int) ceil($seconds) : 0;
    }
}
