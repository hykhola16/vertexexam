<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerAuditLog;
use App\Models\PartnerReferralClick;
use App\Models\PartnerReferredUser;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

class PartnerAttributionService
{
    public const COOKIE_NAME = 'partner_ref';
    public const COOKIE_MINUTES = 43200;

    public function __construct(
        protected PartnerFraudService $partnerFraudService,
    ) {
    }

    public function captureReferral(Request $request, Partner $partner): void
    {
        if (! $this->isRegistrationEligiblePartner($partner)) {
            return;
        }

        $clickRisk = $this->partnerFraudService->evaluateClick(
            $partner,
            (string) $request->ip(),
            (string) $request->userAgent(),
        );

        $click = PartnerReferralClick::create([
            'partner_id' => $partner->id,
            'referral_code' => $partner->referral_code,
            'landing_page' => (string) $request->fullUrl(),
            'utm_source' => $request->string('utm_source')->toString() ?: null,
            'utm_medium' => $request->string('utm_medium')->toString() ?: null,
            'utm_campaign' => $request->string('utm_campaign')->toString() ?: null,
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'fraud_score' => (int) $clickRisk['score'],
            'is_suspicious' => (bool) $clickRisk['is_suspicious'],
            'clicked_at' => now(),
        ]);

        if (! empty($clickRisk['reasons'])) {
            $this->partnerFraudService->applyPartnerFraudState(
                $partner,
                ($clickRisk['block_cookie'] ?? false) ? 'admin_review' : 'suspicious_hold',
                [
                    'score' => $clickRisk['score'],
                    'reasons' => $clickRisk['reasons'],
                    'source_click_id' => $click->id,
                ],
                'referral_click_flagged',
            );
        }

        if ($clickRisk['block_cookie'] ?? false) {
            return;
        }

        Cookie::queue(cookie(
            self::COOKIE_NAME,
            $partner->referral_code,
            self::COOKIE_MINUTES,
            '/',
            null,
            false,
            false,
            false,
            'Lax'
        ));
    }

    public function currentPartnerCode(Request $request): ?string
    {
        $value = strtoupper(trim((string) $request->cookie(self::COOKIE_NAME, '')));

        return $value !== '' ? $value : null;
    }

    public function currentPartner(Request $request): ?Partner
    {
        $code = $this->currentPartnerCode($request);
        if (! $code) {
            return null;
        }

        return $this->findRegistrationEligiblePartnerByCode($code);
    }

    public function attachRegisteredUser(User $user, ?string $partnerCode, array $context = []): ?PartnerReferredUser
    {
        $code = strtoupper(trim((string) $partnerCode));
        if ($code === '') {
            return null;
        }

        $partner = $this->findRegistrationEligiblePartnerByCode($code);

        if (! $partner) {
            return null;
        }

        $sourceClick = $this->partnerFraudService->findLikelySourceClick(
            $partner,
            filled($context['ip_address'] ?? null) ? (string) $context['ip_address'] : null,
        );
        $fraudDecision = $this->partnerFraudService->evaluateAttribution($partner, $user, $sourceClick, $context);

        if ($fraudDecision['decision'] === 'blocked') {
            $this->partnerFraudService->applyPartnerFraudState(
                $partner,
                (string) ($fraudDecision['partner_fraud_status'] ?? 'admin_review'),
                $fraudDecision,
                'self_referral_blocked',
            );

            PartnerAuditLog::create([
                'partner_id' => $partner->id,
                'actor_type' => 'system',
                'action' => 'student_attribution_blocked',
                'ip_address' => $context['ip_address'] ?? null,
                'user_agent' => $context['user_agent'] ?? null,
                'payload' => [
                    'user_id' => $user->id,
                    'referral_code' => $partner->referral_code,
                    'fraud_status' => $fraudDecision['decision'],
                    'fraud_score' => $fraudDecision['score'],
                    'fraud_reasons' => $fraudDecision['reasons'],
                ],
            ]);

            return null;
        }

        $row = PartnerReferredUser::query()->firstOrCreate(
            [
                'partner_id' => $partner->id,
                'user_id' => $user->id,
            ],
            [
                'referral_code' => $partner->referral_code,
                'status' => 'trial',
                'eligible_for_lifetime_commission' => false,
                'attributed_at' => now(),
                'expires_at' => now()->addDays(30),
                'meta' => [
                    'display_name' => $user->name,
                    'masked_email' => $this->maskEmail((string) $user->email),
                    'masked_mobile' => $this->maskPhone((string) $user->phone),
                    'registered_ip' => $context['ip_address'] ?? null,
                    'registered_user_agent' => $context['user_agent'] ?? null,
                    'fraud_status' => $fraudDecision['decision'],
                    'fraud_score' => $fraudDecision['score'],
                    'fraud_reasons' => $fraudDecision['reasons'],
                    'source_click_id' => $fraudDecision['source_click_id'] ?? null,
                ],
            ]
        );

        $meta = (array) ($row->meta ?? []);
        $meta['display_name'] = $user->name;
        $meta['masked_email'] = $this->maskEmail((string) $user->email);
        $meta['masked_mobile'] = $this->maskPhone((string) $user->phone);
        $meta['registered_ip'] = $context['ip_address'] ?? ($meta['registered_ip'] ?? null);
        $meta['registered_user_agent'] = $context['user_agent'] ?? ($meta['registered_user_agent'] ?? null);
        $meta['fraud_status'] = $fraudDecision['decision'];
        $meta['fraud_score'] = $fraudDecision['score'];
        $meta['fraud_reasons'] = $fraudDecision['reasons'];
        $meta['source_click_id'] = $fraudDecision['source_click_id'] ?? null;
        $row->forceFill(['meta' => $meta])->save();

        if ($fraudDecision['decision'] === 'suspicious_hold') {
            $this->partnerFraudService->applyPartnerFraudState(
                $partner,
                (string) ($fraudDecision['partner_fraud_status'] ?? 'suspicious_hold'),
                $fraudDecision,
                'student_attribution_flagged',
            );
        }

        PartnerAuditLog::create([
            'partner_id' => $partner->id,
            'actor_type' => 'system',
            'action' => 'student_attributed',
            'ip_address' => $context['ip_address'] ?? null,
            'user_agent' => $context['user_agent'] ?? null,
            'payload' => [
                'user_id' => $user->id,
                'referral_code' => $partner->referral_code,
                'fraud_status' => $fraudDecision['decision'],
                'fraud_score' => $fraudDecision['score'],
                'fraud_reasons' => $fraudDecision['reasons'],
            ],
        ]);

        return $row;
    }

    protected function maskEmail(string $email): string
    {
        $value = trim($email);
        if ($value === '' || ! str_contains($value, '@')) {
            return 'Not available';
        }

        [$left, $right] = explode('@', $value, 2);
        $visible = substr($left, 0, min(3, strlen($left)));

        return $visible.'***@'.$right;
    }

    protected function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (! $digits) {
            return 'Not available';
        }

        return substr($digits, 0, min(3, strlen($digits))).'***'.substr($digits, -3);
    }

    protected function findRegistrationEligiblePartnerByCode(string $code): ?Partner
    {
        return Partner::query()
            ->where('referral_code', $code)
            ->whereIn('status', ['agreement_pending', 'pending_admin_review', 'approved'])
            ->first();
    }

    protected function isRegistrationEligiblePartner(Partner $partner): bool
    {
        return in_array($partner->status, ['agreement_pending', 'pending_admin_review', 'approved'], true);
    }
}
