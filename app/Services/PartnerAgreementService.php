<?php

namespace App\Services;

use App\Mail\RegistrationOtpMail;
use App\Models\Partner;
use App\Models\PartnerAgreement;
use App\Models\PartnerAuditLog;
use App\Services\WhatsApp\PhoneNumberFormatter;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class PartnerAgreementService
{
    protected const OTP_EXPIRY_MINUTES = 10;
    protected const RESEND_COOLDOWN_SECONDS = 30;
    protected const MAX_VERIFY_ATTEMPTS = 5;

    public function __construct(
        protected PlatformSettingsService $platformSettings,
        protected PartnerAgreementDocumentService $agreementDocumentService,
        protected WhatsAppManager $whatsAppManager,
        protected PhoneNumberFormatter $phoneNumberFormatter,
    ) {
    }

    public function latestForPartner(Partner $partner): PartnerAgreement
    {
        $currentVersion = (int) $this->platformSettings->get('partner.current_agreement_version', 1);
        $agreement = PartnerAgreement::query()->firstOrCreate(
            [
                'partner_id' => $partner->id,
                'agreement_version' => $currentVersion,
            ],
            [
                'status' => 'pending',
            ]
        );

        if ((int) ($partner->agreement_version_signed ?? 0) !== $currentVersion && $partner->agreement_status !== 'pending') {
            $partner->forceFill([
                'agreement_status' => 'pending',
            ])->save();
        }

        return $agreement;
    }

    public function needsSignature(Partner $partner): bool
    {
        $agreement = $this->latestForPartner($partner);

        return $agreement->status !== 'signed'
            || (int) ($partner->agreement_version_signed ?? 0) !== (int) $agreement->agreement_version;
    }

    public function sendOtp(Partner $partner): PartnerAgreement
    {
        $agreement = $this->latestForPartner($partner);

        if ($agreement->otp_last_sent_at && now()->lt($agreement->otp_last_sent_at->copy()->addSeconds(self::RESEND_COOLDOWN_SECONDS))) {
            throw ValidationException::withMessages([
                'agreement' => 'Please wait before requesting another agreement OTP.',
            ]);
        }

        $otp = $this->generateOtp();
        $phone = $this->phoneNumberFormatter->display($partner->phone, $partner->phone_country_code) ?: $partner->phone;

        $whatsAppLog = $this->whatsAppManager->sendRegistrationOtp($phone, $otp, [
            'event' => 'partner_agreement_otp',
            'partner_id' => $partner->id,
            'agreement_version' => $agreement->agreement_version,
        ]);

        if ($whatsAppLog->status !== 'sent') {
            $this->platformSettings->applyRuntimeConfig();
            Mail::to($partner->email)->send(new RegistrationOtpMail(
                $this->platformSettings->publicBranding(),
                $otp,
                $partner->name,
            ));
        }

        $agreement->forceFill([
            'otp_hash' => Hash::make($otp),
            'otp_expires_at' => now()->addMinutes(self::OTP_EXPIRY_MINUTES),
            'otp_last_sent_at' => now(),
            'otp_send_count' => (int) $agreement->otp_send_count + 1,
            'otp_verify_attempt_count' => 0,
            'status' => 'pending',
        ])->save();

        PartnerAuditLog::create([
            'partner_id' => $partner->id,
            'actor_type' => 'partner',
            'action' => 'agreement_otp_sent',
            'payload' => [
                'agreement_version' => $agreement->agreement_version,
                'channel' => $whatsAppLog->status === 'sent' ? 'whatsapp' : 'email',
            ],
        ]);

        return $agreement->fresh();
    }

    public function verifyOtp(Partner $partner, string $otp, string $ipAddress = '', string $userAgent = ''): PartnerAgreement
    {
        $agreement = $this->latestForPartner($partner);

        if (! $agreement->otp_hash || ! $agreement->otp_expires_at || $agreement->otp_expires_at->isPast()) {
            throw ValidationException::withMessages([
                'otp' => 'Agreement OTP expired. Request a new OTP and try again.',
            ]);
        }

        if ((int) $agreement->otp_verify_attempt_count >= self::MAX_VERIFY_ATTEMPTS) {
            throw ValidationException::withMessages([
                'otp' => 'Too many incorrect OTP attempts. Request a new OTP.',
            ]);
        }

        if (! Hash::check($otp, (string) $agreement->otp_hash)) {
            $agreement->increment('otp_verify_attempt_count');

            throw ValidationException::withMessages([
                'otp' => 'Incorrect agreement OTP.',
            ]);
        }

        $agreement->forceFill([
            'status' => 'signed',
            'signed_at' => now(),
            'ip_address' => $ipAddress ?: null,
            'user_agent' => $userAgent ?: null,
            'otp_hash' => null,
            'otp_expires_at' => null,
        ])->save();

        $document = $this->agreementDocumentService->generateFor($partner, $agreement);
        $agreement->forceFill([
            'pdf_path' => $document['path'],
            'pdf_hash' => $document['hash'],
            'canonical_html_hash' => $document['canonical_html_hash'] ?? null,
        ])->save();

        $partner->forceFill([
            'agreement_status' => 'signed',
            'agreement_signed_at' => now(),
            'agreement_version_signed' => $agreement->agreement_version,
            'status' => $partner->status === 'agreement_pending' ? 'pending_admin_review' : $partner->status,
        ])->save();

        PartnerAuditLog::create([
            'partner_id' => $partner->id,
            'actor_type' => 'partner',
            'action' => 'agreement_signed',
            'ip_address' => $ipAddress ?: null,
            'user_agent' => $userAgent ?: null,
            'payload' => [
                'agreement_version' => $agreement->agreement_version,
                'application_submitted_for_review' => $partner->status === 'pending_admin_review',
            ],
        ]);

        return $agreement->fresh();
    }

    public function syncAllPartnersToCurrentVersion(int $currentVersion): void
    {
        Partner::query()
            ->orderBy('id')
            ->chunkById(100, function ($partners) use ($currentVersion) {
                foreach ($partners as $partner) {
                    $agreement = PartnerAgreement::query()->firstOrCreate(
                        [
                            'partner_id' => $partner->id,
                            'agreement_version' => $currentVersion,
                        ],
                        [
                            'status' => 'pending',
                        ]
                    );

                    if ((int) ($partner->agreement_version_signed ?? 0) !== $currentVersion) {
                        $partner->forceFill([
                            'agreement_status' => 'pending',
                        ])->save();

                        PartnerAuditLog::query()->create([
                            'partner_id' => $partner->id,
                            'actor_type' => 'system',
                            'action' => 'agreement_version_rollforward',
                            'payload' => [
                                'agreement_version' => $agreement->agreement_version,
                            ],
                        ]);
                    }
                }
            });
    }

    protected function generateOtp(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}
