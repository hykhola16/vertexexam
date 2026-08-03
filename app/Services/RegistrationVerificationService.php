<?php

namespace App\Services;

use App\Jobs\DeliverRegistrationOtp;
use App\Mail\RegistrationOtpMail;
use App\Models\Partner;
use App\Models\RegistrationVerification;
use App\Models\User;
use App\Services\WhatsApp\PhoneNumberFormatter;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Database\QueryException;
use Illuminate\Support\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegistrationVerificationService
{
    protected const DEFAULT_REFERRAL_CODE = 'VERTEX33';

    protected const OTP_LENGTH = 6;

    protected const OTP_EXPIRY_MINUTES = 10;

    protected const RESEND_COOLDOWN_SECONDS = 30;

    protected const CONTACT_COOLDOWN_SECONDS = 120;

    protected const MAX_VERIFY_ATTEMPTS = 5;

    protected const DELIVERY_STATUSES_PENDING = [
        'queued',
        'sending_whatsapp',
        'sending_email',
    ];

    protected const DELIVERY_STATUSES_SENT = [
        'sent_whatsapp',
        'sent_email',
    ];

    public function __construct(
        protected PhoneNumberFormatter $phoneNumberFormatter,
        protected PlatformSettingsService $platformSettings,
        protected WhatsAppManager $whatsAppManager,
        protected ExamCatalogBridgeService $examCatalogBridge,
    ) {}

    public function activeExams()
    {
        return $this->examCatalogBridge->activeExams();
    }

    public function start(array $data, ?RegistrationVerification $verification = null): array
    {
        $verification = $this->prepareVerification($data, $verification);

        [$channel, $destination] = $this->dispatchOtp($verification);

        $verification->forceFill([
            'delivery_channel' => $channel,
            'delivery_destination' => $destination,
        ])->save();

        return $this->payload($verification->fresh());
    }

    public function startQueued(
        array $data,
        ?RegistrationVerification $verification = null,
        ?string $idempotencyKey = null,
    ): array {
        $normalizedCountryCode = $this->phoneNumberFormatter->formatCountryCode($data['country_code'] ?? null);
        $normalizedPhone = $this->phoneNumberFormatter->normalize($data['phone'], $normalizedCountryCode);
        $normalizedEmail = Str::lower(trim((string) $data['email']));

        if ($verification === null && $idempotencyKey) {
            $existing = $this->findPendingVerificationByIdempotencyKey(
                $idempotencyKey,
                $normalizedEmail,
                $normalizedPhone,
            );

            if ($existing) {
                return $this->deliveryStatusPayload($existing);
            }
        }

        $verification = $this->prepareVerification($data, $verification);

        if ($idempotencyKey) {
            $this->setMetaValue($verification, 'register_request_id', $idempotencyKey);
        }

        $this->queueOtpDelivery($verification);

        return $this->deliveryStatusPayload($verification->fresh());
    }

    public function resend(RegistrationVerification $verification): array
    {
        $this->ensurePending($verification);

        if ($verification->resend_available_at && now()->lt($verification->resend_available_at)) {
            throw ValidationException::withMessages([
                'otp' => 'Please wait '.$this->remainingWholeSeconds($verification->resend_available_at).' seconds before requesting another OTP.',
            ]);
        }

        [$channel, $destination] = $this->dispatchOtp($verification);

        $verification->forceFill([
            'delivery_channel' => $channel,
            'delivery_destination' => $destination,
        ])->save();

        return $this->payload($verification->fresh());
    }

    public function resendQueued(RegistrationVerification $verification): array
    {
        $this->ensurePending($verification);

        if ($verification->resend_available_at && now()->lt($verification->resend_available_at)) {
            throw ValidationException::withMessages([
                'otp' => 'Please wait '.$this->remainingWholeSeconds($verification->resend_available_at).' seconds before requesting another OTP.',
            ]);
        }

        $this->queueOtpDelivery($verification);

        return $this->deliveryStatusPayload($verification->fresh());
    }

    public function verify(RegistrationVerification $verification, string $otp, ?string $partnerReferralCode = null): User
    {
        $this->ensurePending($verification);
        $resolvedPartnerReferralCode = $this->resolvedPartnerReferralCode($verification, $partnerReferralCode);

        if (in_array($verification->delivery_status, self::DELIVERY_STATUSES_PENDING, true)) {
            throw ValidationException::withMessages([
                'otp' => 'OTP is still being sent. Please wait a moment.',
            ]);
        }

        if ($verification->delivery_status === 'failed') {
            throw ValidationException::withMessages([
                'otp' => 'OTP could not be delivered. Please resend.',
            ]);
        }

        if (! in_array($verification->delivery_status, self::DELIVERY_STATUSES_SENT, true)
            || ! $verification->otp_hash
            || ! $verification->otp_expires_at) {
            throw ValidationException::withMessages([
                'otp' => 'OTP could not be delivered. Please resend.',
            ]);
        }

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

    public function deliverQueuedOtp(int $verificationId, string $attemptToken): void
    {
        $prepared = DB::transaction(function () use ($verificationId, $attemptToken) {
            $verification = RegistrationVerification::query()
                ->lockForUpdate()
                ->find($verificationId);

            if (! $verification) {
                return null;
            }

            if ($verification->status !== 'pending'
                || $verification->delivery_attempt_token !== $attemptToken
                || $verification->delivery_status !== 'queued') {
                return null;
            }

            $otp = $this->generateOtp();

            $verification->forceFill([
                'otp_hash' => Hash::make($otp),
                'otp_expires_at' => now()->addMinutes(self::OTP_EXPIRY_MINUTES),
                'delivery_status' => 'sending_whatsapp',
                'delivery_started_at' => now(),
                'delivery_failed_at' => null,
                'delivery_error_code' => null,
            ])->save();

            return [
                'otp' => $otp,
                'email' => $verification->email,
                'name' => $verification->name,
                'phone' => $this->phoneNumberFormatter->display($verification->phone, $verification->phone_country_code) ?: $verification->phone,
                'request_id' => $this->requestIdForVerification($verification),
            ];
        });

        if (! $prepared) {
            return;
        }

        $whatsAppLog = $this->whatsAppManager->sendRegistrationOtp(
            $prepared['phone'],
            $prepared['otp'],
            array_filter([
                'event' => 'registration_otp',
                'request_id' => $prepared['request_id'],
            ])
        );

        if ($whatsAppLog->status === 'sent') {
            $this->completeQueuedDelivery(
                $verificationId,
                $attemptToken,
                'sent_whatsapp',
                'whatsapp',
                $this->maskPhone($prepared['phone']),
            );

            return;
        }

        if (! $this->transitionQueuedDelivery($verificationId, $attemptToken, 'sending_email', ['sending_whatsapp'])) {
            return;
        }

        try {
            $this->platformSettings->applyRuntimeConfig();
            Mail::to($prepared['email'])->send(new RegistrationOtpMail(
                $this->platformSettings->publicBranding(),
                $prepared['otp'],
                $prepared['name'],
            ));

            $this->completeQueuedDelivery(
                $verificationId,
                $attemptToken,
                'sent_email',
                'email',
                $this->maskEmail($prepared['email']),
            );
        } catch (\Throwable) {
            $this->markQueuedDeliveryFailed($verificationId, $attemptToken, 'whatsapp_and_email_failed');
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
            'delivery_status' => $verification->delivery_status,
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

    public function deliveryStatusPayload(RegistrationVerification $verification): array
    {
        return [
            'verification_token' => $verification->public_token,
            'delivery_status' => $verification->delivery_status,
            'channel' => in_array($verification->delivery_status, self::DELIVERY_STATUSES_SENT, true)
                ? $verification->delivery_channel
                : null,
            'destination' => in_array($verification->delivery_status, self::DELIVERY_STATUSES_SENT, true)
                ? $verification->delivery_destination
                : null,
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

    public function deliveryResponseStatus(RegistrationVerification $verification): string
    {
        return match ($verification->delivery_status) {
            'sent_whatsapp', 'sent_email' => 'otp_sent',
            'failed' => 'otp_delivery_failed',
            default => 'otp_delivery_pending',
        };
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

    public function queueOtpDelivery(RegistrationVerification $verification): RegistrationVerification
    {
        $attemptToken = (string) Str::uuid();
        $requestedAt = now();

        $verification->forceFill([
            'delivery_channel' => null,
            'delivery_destination' => null,
            'delivery_status' => 'queued',
            'delivery_attempt_token' => $attemptToken,
            'delivery_requested_at' => $requestedAt,
            'delivery_started_at' => null,
            'delivered_at' => null,
            'delivery_failed_at' => null,
            'delivery_error_code' => null,
            'otp_hash' => null,
            'otp_expires_at' => null,
            'otp_last_sent_at' => null,
            'resend_available_at' => $requestedAt->copy()->addSeconds(self::RESEND_COOLDOWN_SECONDS),
            'verify_attempt_count' => 0,
        ])->save();

        DeliverRegistrationOtp::dispatch($verification->id, $attemptToken)
            ->afterCommit()
            ->onQueue('otp');

        return $verification;
    }

    protected function prepareVerification(array $data, ?RegistrationVerification $verification = null): RegistrationVerification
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
        $this->setMetaValue($verification, 'last_request_id', $this->currentRequestId());

        return $verification;
    }

    protected function dispatchOtp(RegistrationVerification $verification): array
    {
        $otp = $this->generateOtp();
        $publicPhone = $this->phoneNumberFormatter->display($verification->phone, $verification->phone_country_code) ?: $verification->phone;

        $verification->forceFill([
            'delivery_requested_at' => now(),
            'delivery_started_at' => now(),
            'delivery_failed_at' => null,
            'delivery_error_code' => null,
        ])->save();

        $whatsAppLog = $this->whatsAppManager->sendRegistrationOtp(
            $publicPhone,
            $otp,
            array_filter([
                'event' => 'registration_otp',
                'request_id' => $this->requestIdForVerification($verification),
            ])
        );

        if ($whatsAppLog->status === 'sent') {
            $this->updateOtpState($verification, $otp, 'sent_whatsapp', 'whatsapp', $publicPhone);

            return ['whatsapp', $publicPhone];
        }

        try {
            $this->platformSettings->applyRuntimeConfig();
            Mail::to($verification->email)->send(new RegistrationOtpMail(
                $this->platformSettings->publicBranding(),
                $otp,
                $verification->name,
            ));

            $this->updateOtpState($verification, $otp, 'sent_email', 'email', $verification->email);

            return ['email', $verification->email];
        } catch (\Throwable) {
            $verification->forceFill([
                'delivery_status' => 'failed',
                'delivery_failed_at' => now(),
                'delivery_error_code' => 'whatsapp_and_email_failed',
            ])->save();

            throw ValidationException::withMessages([
                'otp' => 'OTP could not be delivered right now. Please try again.',
            ]);
        }
    }

    protected function updateOtpState(
        RegistrationVerification $verification,
        string $otp,
        string $deliveryStatus,
        string $channel,
        string $destination,
    ): void {
        $sentAt = now();

        $verification->forceFill([
            'otp_hash' => Hash::make($otp),
            'otp_expires_at' => $sentAt->copy()->addMinutes(self::OTP_EXPIRY_MINUTES),
            'otp_last_sent_at' => $sentAt,
            'resend_available_at' => $sentAt->copy()->addSeconds(self::RESEND_COOLDOWN_SECONDS),
            'send_count' => (int) $verification->send_count + 1,
            'delivery_status' => $deliveryStatus,
            'delivery_channel' => $channel,
            'delivery_destination' => $destination,
            'delivered_at' => $sentAt,
            'delivery_failed_at' => null,
            'delivery_error_code' => null,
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
    ): void {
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
            ->where(function ($query) {
                $cutoff = now()->subSeconds(self::CONTACT_COOLDOWN_SECONDS);

                $query->where('otp_last_sent_at', '>=', $cutoff)
                    ->orWhere('delivery_requested_at', '>=', $cutoff);
            })
            ->latest('id')
            ->first();

        if ($recentPhoneVerification) {
            $seconds = max(
                1,
                now()->diffInSeconds(
                    $this->latestContactTimestamp($recentPhoneVerification)?->copy()->addSeconds(self::CONTACT_COOLDOWN_SECONDS),
                    false
                )
            );

            throw ValidationException::withMessages([
                'phone' => 'This WhatsApp number is on cooldown. Please wait '.$seconds.' seconds and try again.',
            ]);
        }

        $recentEmailVerification = RegistrationVerification::query()
            ->where('email', Str::lower(trim($email)))
            ->where('status', 'pending')
            ->when($current, fn ($query) => $query->whereKeyNot($current->id))
            ->where(function ($query) {
                $cutoff = now()->subSeconds(self::CONTACT_COOLDOWN_SECONDS);

                $query->where('otp_last_sent_at', '>=', $cutoff)
                    ->orWhere('delivery_requested_at', '>=', $cutoff);
            })
            ->latest('id')
            ->first();

        if ($recentEmailVerification) {
            $seconds = max(
                1,
                now()->diffInSeconds(
                    $this->latestContactTimestamp($recentEmailVerification)?->copy()->addSeconds(self::CONTACT_COOLDOWN_SECONDS),
                    false
                )
            );

            throw ValidationException::withMessages([
                'email' => 'This email is on cooldown. Please wait '.$seconds.' seconds and try again.',
            ]);
        }
    }

    protected function generateOtp(): string
    {
        return str_pad((string) random_int(0, 999999), self::OTP_LENGTH, '0', STR_PAD_LEFT);
    }

    protected function remainingWholeSeconds(CarbonInterface|\DateTimeInterface|null $target): int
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

    protected function transitionQueuedDelivery(
        int $verificationId,
        string $attemptToken,
        string $status,
        array $allowedStatuses,
    ): bool {
        return DB::transaction(function () use ($verificationId, $attemptToken, $status, $allowedStatuses) {
            $verification = RegistrationVerification::query()
                ->lockForUpdate()
                ->find($verificationId);

            if (! $verification
                || $verification->delivery_attempt_token !== $attemptToken
                || ! in_array($verification->delivery_status, $allowedStatuses, true)) {
                return false;
            }

            $verification->forceFill([
                'delivery_status' => $status,
                'delivery_error_code' => null,
                'delivery_failed_at' => null,
            ])->save();

            return true;
        });
    }

    protected function completeQueuedDelivery(
        int $verificationId,
        string $attemptToken,
        string $deliveryStatus,
        string $channel,
        string $destination,
    ): void {
        DB::transaction(function () use ($verificationId, $attemptToken, $deliveryStatus, $channel, $destination) {
            $verification = RegistrationVerification::query()
                ->lockForUpdate()
                ->find($verificationId);

            if (! $verification
                || $verification->delivery_attempt_token !== $attemptToken
                || ! in_array($verification->delivery_status, ['sending_whatsapp', 'sending_email'], true)) {
                return;
            }

            $sentAt = now();

            $verification->forceFill([
                'delivery_status' => $deliveryStatus,
                'delivery_channel' => $channel,
                'delivery_destination' => $destination,
                'delivered_at' => $sentAt,
                'delivery_failed_at' => null,
                'delivery_error_code' => null,
                'otp_last_sent_at' => $sentAt,
                'resend_available_at' => $sentAt->copy()->addSeconds(self::RESEND_COOLDOWN_SECONDS),
                'send_count' => (int) $verification->send_count + 1,
            ])->save();
        });
    }

    protected function markQueuedDeliveryFailed(int $verificationId, string $attemptToken, string $errorCode): void
    {
        DB::transaction(function () use ($verificationId, $attemptToken, $errorCode) {
            $verification = RegistrationVerification::query()
                ->lockForUpdate()
                ->find($verificationId);

            if (! $verification || $verification->delivery_attempt_token !== $attemptToken) {
                return;
            }

            $verification->forceFill([
                'delivery_status' => 'failed',
                'delivery_failed_at' => now(),
                'delivery_error_code' => $errorCode,
            ])->save();
        });
    }

    protected function latestContactTimestamp(RegistrationVerification $verification): ?CarbonInterface
    {
        $candidates = [
            $verification->otp_last_sent_at,
            $verification->delivery_requested_at,
        ];

        return collect($candidates)
            ->filter(fn ($value) => $value instanceof CarbonInterface)
            ->sortByDesc(fn (CarbonInterface $value) => $value->getTimestamp())
            ->first();
    }

    protected function setMetaValue(RegistrationVerification $verification, string $key, mixed $value): void
    {
        $meta = (array) ($verification->meta ?? []);
        $meta[$key] = $value;
        $verification->meta = $meta;
    }

    protected function findPendingVerificationByIdempotencyKey(
        string $idempotencyKey,
        string $normalizedEmail,
        string $normalizedPhone,
    ): ?RegistrationVerification {
        return RegistrationVerification::query()
            ->where('status', 'pending')
            ->where('meta->register_request_id', $idempotencyKey)
            ->where('email', $normalizedEmail)
            ->where('normalized_phone', $normalizedPhone)
            ->latest('id')
            ->first();
    }

    protected function requestIdForVerification(RegistrationVerification $verification): ?string
    {
        return data_get($verification->meta ?? [], 'last_request_id')
            ?: data_get($verification->meta ?? [], 'register_request_id')
            ?: $this->currentRequestId();
    }

    protected function currentRequestId(): ?string
    {
        $requestId = app()->bound('request')
            ? app('request')->attributes->get('request_id')
            : null;

        if ($requestId) {
            return (string) $requestId;
        }

        return app()->bound('vertex.request_id')
            ? (string) app('vertex.request_id')
            : null;
    }

    protected function maskEmail(string $email): string
    {
        $value = trim($email);

        if ($value === '' || ! str_contains($value, '@')) {
            return 'Destination unavailable';
        }

        [$left, $right] = explode('@', $value, 2);
        $visible = substr($left, 0, min(3, max(1, strlen($left))));

        return $visible.'***@'.$right;
    }

    protected function maskPhone(string $phone): string
    {
        $value = trim($phone);

        if ($value === '') {
            return 'Destination unavailable';
        }

        $prefix = str_starts_with($value, '+') ? '+' : '';
        $digits = preg_replace('/\D+/', '', $value);

        if (! $digits) {
            return 'Destination unavailable';
        }

        if (strlen($digits) <= 4) {
            return $prefix.str_repeat('*', strlen($digits));
        }

        return $prefix.substr($digits, 0, 2).str_repeat('*', max(4, strlen($digits) - 6)).substr($digits, -4);
    }
}
