<?php

namespace App\Services;

use App\Models\ProfileUpdateVerification;
use App\Models\User;
use App\Services\WhatsApp\PhoneNumberFormatter;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProfileUpdateVerificationService
{
    protected const OTP_LENGTH = 6;
    protected const OTP_EXPIRY_MINUTES = 10;
    protected const RESEND_COOLDOWN_SECONDS = 30;
    protected const MAX_VERIFY_ATTEMPTS = 5;

    public function __construct(
        protected PhoneNumberFormatter $phoneNumberFormatter,
        protected WhatsAppManager $whatsAppManager,
        protected AvatarImageService $avatarImageService,
        protected ExamCatalogBridgeService $examCatalogBridge,
    ) {
    }

    public function pendingForUser(User $user): ?ProfileUpdateVerification
    {
        return ProfileUpdateVerification::query()
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->latest('id')
            ->first();
    }

    public function pendingForUserToken(User $user, string $token): ?ProfileUpdateVerification
    {
        return ProfileUpdateVerification::query()
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->where('public_token', $token)
            ->latest('id')
            ->first();
    }

    public function forUserToken(User $user, string $token): ?ProfileUpdateVerification
    {
        return ProfileUpdateVerification::query()
            ->where('user_id', $user->id)
            ->where('public_token', $token)
            ->latest('id')
            ->first();
    }

    public function start(User $user, array $data, string $requestedFrom, ?UploadedFile $avatar = null): ProfileUpdateVerification
    {
        $payload = $this->buildPendingPayload($user, $data, $avatar);
        $this->ensureChangesExist($user, $payload);

        $verification = $this->pendingForUser($user) ?? new ProfileUpdateVerification([
            'user_id' => $user->id,
            'public_token' => (string) Str::uuid(),
            'status' => 'pending',
        ]);

        $previousPayload = (array) ($verification->pending_payload ?? []);
        $previousDraftAvatar = $this->draftAvatarPathFromPayload($previousPayload);
        $nextDraftAvatar = $this->draftAvatarPathFromPayload($payload);

        $verification->fill([
            'requested_from' => $requestedFrom,
            'requested_phone' => $payload['phone'] ?? null,
            'requested_phone_country_code' => $payload['phone_country_code'] ?? '+91',
            'requested_normalized_phone' => $payload['normalized_phone'] ?? null,
            'pending_payload' => $payload,
            'verify_attempt_count' => 0,
            'status' => 'pending',
            'verified_at' => null,
        ]);

        $this->dispatchOtp($verification);

        if ($previousDraftAvatar && $previousDraftAvatar !== $nextDraftAvatar) {
            $this->avatarImageService->deleteStoredAvatar($previousDraftAvatar);
        }

        return $verification->fresh();
    }

    public function requiresOtp(User $user, array $data): bool
    {
        if (! array_key_exists('phone', $data)) {
            return false;
        }

        $countryCode = $this->phoneNumberFormatter->formatCountryCode($user->phone_country_code ?: '+91');
        $nextNormalizedPhone = $this->phoneNumberFormatter->normalize((string) ($data['phone'] ?? ''), $countryCode);
        $currentNormalizedPhone = $this->phoneNumberFormatter->normalize((string) ($user->phone ?? ''), $countryCode);
        $nextRawPhone = trim((string) ($data['phone'] ?? ''));
        $currentRawPhone = trim((string) ($user->phone ?? ''));

        if ($nextNormalizedPhone !== null && $currentNormalizedPhone !== null) {
            return $nextNormalizedPhone !== $currentNormalizedPhone;
        }

        return $nextRawPhone !== $currentRawPhone;
    }

    public function applyDirectUpdate(User $user, array $data, ?UploadedFile $avatar = null): User
    {
        return DB::transaction(function () use ($user, $data, $avatar) {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);

            $updateData = [
                'name' => trim((string) ($data['name'] ?? $lockedUser->name)),
                'state' => array_key_exists('state', $data)
                    ? (trim((string) ($data['state'] ?? '')) ?: null)
                    : $lockedUser->state,
                'district' => array_key_exists('district', $data)
                    ? (trim((string) ($data['district'] ?? '')) ?: null)
                    : $lockedUser->district,
                'preferred_language' => trim((string) ($data['preferred_language'] ?? $lockedUser->preferred_language ?: 'english')) ?: 'english',
                'target_exam_date' => array_key_exists('target_exam_date', $data)
                    ? ($data['target_exam_date'] ?: null)
                    : optional($lockedUser->target_exam_date)->toDateString(),
                'selected_exam_id' => array_key_exists('selected_exam_id', $data)
                    ? $this->examCatalogBridge->prepareStoredSelectedExamId($data['selected_exam_id'] ?? null, 'users')
                    : $lockedUser->selected_exam_id,
            ];

            if ($avatar) {
                $updateData['avatar_url'] = $this->avatarImageService->storeUploadedAvatar($avatar, $lockedUser->avatar_url);
            }

            $lockedUser->update($updateData);

            $this->clearPendingForUser($lockedUser);

            return $lockedUser->fresh();
        });
    }

    public function resend(ProfileUpdateVerification $verification): ProfileUpdateVerification
    {
        $this->ensurePending($verification);

        if ($verification->resend_available_at && now()->lt($verification->resend_available_at)) {
            throw ValidationException::withMessages([
                'otp' => 'Please wait '.now()->diffInSeconds($verification->resend_available_at).' seconds before requesting another OTP.',
            ]);
        }

        $this->dispatchOtp($verification);

        return $verification->fresh();
    }

    public function verify(ProfileUpdateVerification $verification, string $otp): User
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

        return DB::transaction(function () use ($verification) {
            /** @var User $user */
            $user = $verification->user()->lockForUpdate()->firstOrFail();
            $payload = (array) ($verification->pending_payload ?? []);
            $draftAvatar = $this->draftAvatarPathFromPayload($payload);

            $updateData = [
                'name' => $payload['name'] ?? $user->name,
                'phone' => $payload['phone'] ?? $user->phone,
                'phone_country_code' => $payload['phone_country_code'] ?? $user->phone_country_code,
                'state' => $payload['state'] ?? null,
                'district' => $payload['district'] ?? null,
                'preferred_language' => $payload['preferred_language'] ?? $user->preferred_language,
                'target_exam_date' => $payload['target_exam_date'] ?? $user->target_exam_date,
                'selected_exam_id' => $this->examCatalogBridge->prepareStoredSelectedExamId(
                    $payload['selected_exam_id'] ?? $user->selected_exam_id,
                    'users'
                ),
            ];

            if ($draftAvatar) {
                $this->avatarImageService->deleteStoredAvatar($user->avatar_url);
                $updateData['avatar_url'] = $draftAvatar;
            }

            $user->update($updateData);

            $verification->forceFill([
                'status' => 'verified',
                'verified_at' => now(),
            ])->save();

            return $user->fresh();
        });
    }

    public function payload(?ProfileUpdateVerification $verification): ?array
    {
        if (! $verification) {
            return null;
        }

        return [
            'verification_token' => $verification->public_token,
            'status' => $verification->status,
            'channel' => $verification->delivery_channel,
            'destination' => $verification->delivery_destination,
            'requested_at' => optional($verification->created_at)->toIso8601String(),
            'resend_available_in_seconds' => $this->remainingWholeSeconds($verification->resend_available_at),
            'expires_in_seconds' => $this->remainingWholeSeconds($verification->otp_expires_at),
            'pending_profile' => [
                'name' => data_get($verification->pending_payload, 'name'),
                'phone' => data_get($verification->pending_payload, 'phone'),
                'state' => data_get($verification->pending_payload, 'state'),
                'district' => data_get($verification->pending_payload, 'district'),
                'selected_exam_id' => data_get($verification->pending_payload, 'selected_exam_id'),
                'has_avatar_change' => filled(data_get($verification->pending_payload, 'avatar_url')),
            ],
        ];
    }

    protected function buildPendingPayload(User $user, array $data, ?UploadedFile $avatar = null): array
    {
        $countryCode = $this->phoneNumberFormatter->formatCountryCode($user->phone_country_code ?: '+91');
        $normalizedPhone = $this->phoneNumberFormatter->normalize((string) ($data['phone'] ?? ''), $countryCode);
        $localPhone = preg_replace('/\D+/', '', (string) ($data['phone'] ?? ''));
        $countryDigits = preg_replace('/\D+/', '', $countryCode);

        if ($countryDigits !== '' && str_starts_with($localPhone, $countryDigits) && strlen($localPhone) > strlen($countryDigits) + 6) {
            $localPhone = substr($localPhone, strlen($countryDigits));
        }

        $localPhone = ltrim($localPhone, '0');

        if ($localPhone === '' || ! $normalizedPhone) {
            throw ValidationException::withMessages([
                'phone' => 'Enter a valid WhatsApp number to verify profile changes.',
            ]);
        }

        $payload = [
            'name' => trim((string) ($data['name'] ?? '')),
            'phone' => $localPhone,
            'phone_country_code' => $countryCode,
            'normalized_phone' => $normalizedPhone,
            'state' => array_key_exists('state', $data)
                ? (trim((string) ($data['state'] ?? '')) ?: null)
                : $user->state,
            'district' => array_key_exists('district', $data)
                ? (trim((string) ($data['district'] ?? '')) ?: null)
                : $user->district,
            'preferred_language' => trim((string) ($data['preferred_language'] ?? $user->preferred_language ?: 'english')) ?: 'english',
            'target_exam_date' => $data['target_exam_date'] ?? $user->target_exam_date?->toDateString(),
            'selected_exam_id' => array_key_exists('selected_exam_id', $data)
                ? (($data['selected_exam_id'] ?? null) ?: null)
                : $this->examCatalogBridge->resolveTaxonomyExamId($user->selected_exam_id),
        ];

        if ($avatar) {
            $payload['avatar_url'] = $this->avatarImageService->storeUploadedAvatar($avatar);
        }

        return $payload;
    }

    protected function ensureChangesExist(User $user, array $payload): void
    {
        $currentSelectedTaxonomyExamId = $this->examCatalogBridge->resolveTaxonomyExamId($user->selected_exam_id);

        $hasProfileChanges = trim((string) ($payload['name'] ?? '')) !== trim((string) $user->name)
            || trim((string) ($payload['phone'] ?? '')) !== trim((string) $user->phone)
            || trim((string) ($payload['state'] ?? '')) !== trim((string) $user->state)
            || trim((string) ($payload['district'] ?? '')) !== trim((string) $user->district)
            || trim((string) ($payload['preferred_language'] ?? '')) !== trim((string) $user->preferred_language)
            || (string) ($payload['target_exam_date'] ?? '') !== (string) optional($user->target_exam_date)->toDateString()
            || (int) ($payload['selected_exam_id'] ?? 0) !== (int) ($currentSelectedTaxonomyExamId ?? 0)
            || filled($payload['avatar_url'] ?? null);

        if (! $hasProfileChanges) {
            throw ValidationException::withMessages([
                'profile' => 'No profile changes were detected.',
            ]);
        }
    }

    protected function dispatchOtp(ProfileUpdateVerification $verification): void
    {
        $displayPhone = $this->phoneNumberFormatter->display(
            $verification->requested_phone,
            $verification->requested_phone_country_code
        ) ?: (string) $verification->requested_phone;

        $otp = $this->generateOtp();
        $log = $this->whatsAppManager->sendRegistrationOtp($displayPhone, $otp, [
            'event' => 'profile_update_otp',
            'verification_token' => $verification->public_token,
        ], $verification->user);

        if ($log->status !== 'sent') {
            $draftAvatar = $this->draftAvatarPathFromPayload((array) ($verification->pending_payload ?? []));
            if ($draftAvatar) {
                $this->avatarImageService->deleteStoredAvatar($draftAvatar);
            }

            throw ValidationException::withMessages([
                'phone' => $log->error_message ?: 'WhatsApp OTP delivery failed. Please try again.',
            ]);
        }

        $verification->forceFill([
            'delivery_channel' => 'whatsapp',
            'delivery_destination' => $displayPhone,
            'otp_hash' => Hash::make($otp),
            'otp_expires_at' => now()->addMinutes(self::OTP_EXPIRY_MINUTES),
            'otp_last_sent_at' => now(),
            'resend_available_at' => now()->addSeconds(self::RESEND_COOLDOWN_SECONDS),
            'send_count' => (int) $verification->send_count + 1,
        ])->save();
    }

    protected function ensurePending(ProfileUpdateVerification $verification): void
    {
        if ($verification->status !== 'pending') {
            throw ValidationException::withMessages([
                'otp' => 'This profile update session is no longer active. Start again.',
            ]);
        }
    }

    protected function clearPendingForUser(User $user): void
    {
        ProfileUpdateVerification::query()
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->update([
                'status' => 'cancelled',
                'verified_at' => now(),
            ]);
    }

    protected function draftAvatarPathFromPayload(array $payload): ?string
    {
        $avatarUrl = trim((string) ($payload['avatar_url'] ?? ''));

        return $avatarUrl !== '' ? $avatarUrl : null;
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

        return $seconds > 0 ? (int) ceil($seconds) : 0;
    }
}
