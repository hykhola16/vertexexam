<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerAuditLog;
use App\Models\PartnerReferralClick;
use App\Models\User;
use App\Services\WhatsApp\PhoneNumberFormatter;

class PartnerFraudService
{
    public function __construct(
        protected PhoneNumberFormatter $phoneNumberFormatter,
    ) {
    }

    public function evaluateClick(Partner $partner, string $ipAddress = '', string $userAgent = ''): array
    {
        $score = 0;
        $reasons = [];
        $blockCookie = false;

        if ($partner->status === 'suspended' || $partner->fraud_status === 'blocked') {
            $score += 100;
            $reasons[] = 'partner_blocked_or_suspended';
            $blockCookie = true;
        }

        if ($this->looksLikeBot($userAgent)) {
            $score += 100;
            $reasons[] = 'bot_user_agent';
            $blockCookie = true;
        }

        if ($ipAddress !== '' && $userAgent !== '') {
            $samePatternCount = PartnerReferralClick::query()
                ->where('partner_id', $partner->id)
                ->where('ip_address', $ipAddress)
                ->where('user_agent', $userAgent)
                ->whereDate('clicked_at', today())
                ->count();

            if ($samePatternCount >= 50) {
                $score += 50;
                $reasons[] = 'high_repeat_click_pattern';
            }
        }

        return [
            'score' => $score,
            'reasons' => $reasons,
            'is_suspicious' => $score >= 40 || ! empty($reasons),
            'block_cookie' => $blockCookie,
        ];
    }

    public function findLikelySourceClick(Partner $partner, ?string $ipAddress = null): ?PartnerReferralClick
    {
        return PartnerReferralClick::query()
            ->where('partner_id', $partner->id)
            ->when(filled($ipAddress), fn ($query) => $query->where('ip_address', $ipAddress))
            ->latest('clicked_at')
            ->latest('id')
            ->first();
    }

    public function evaluateAttribution(
        Partner $partner,
        User $user,
        ?PartnerReferralClick $sourceClick = null,
        array $context = [],
    ): array {
        $score = 0;
        $reasons = [];
        $decision = 'clean';
        $partnerFraudStatus = 'clean';
        $ipAddress = trim((string) ($context['ip_address'] ?? ''));
        $userAgent = trim((string) ($context['user_agent'] ?? ''));

        if ($this->sameEmail($partner, $user)) {
            $score += 100;
            $reasons[] = 'self_referral_email_match';
            $decision = 'blocked';
            $partnerFraudStatus = 'admin_review';
        }

        if ($this->samePhone($partner, $user)) {
            $score += 100;
            $reasons[] = 'self_referral_phone_match';
            $decision = 'blocked';
            $partnerFraudStatus = 'admin_review';
        }

        if ($sourceClick?->is_suspicious) {
            $score += max(20, (int) $sourceClick->fraud_score);
            $reasons[] = 'suspicious_click_source';
        }

        if ($ipAddress !== '' && $sourceClick && $sourceClick->ip_address === $ipAddress) {
            $score += 15;
            $reasons[] = 'registration_ip_matches_referral_click';
        }

        if ($userAgent !== '' && $sourceClick && trim((string) $sourceClick->user_agent) !== '' && trim((string) $sourceClick->user_agent) === $userAgent) {
            $score += 10;
            $reasons[] = 'registration_agent_matches_referral_click';
        }

        if ($ipAddress !== '') {
            $recentSameIpRegistrations = $partner->referredUsers()
                ->where('created_at', '>=', now()->subDay())
                ->where('meta->registered_ip', $ipAddress)
                ->count();

            if ($recentSameIpRegistrations >= 3) {
                $score += 25;
                $reasons[] = 'repeated_registration_ip';
            }
        }

        if ($decision !== 'blocked' && $score >= 40) {
            $decision = 'suspicious_hold';
            $partnerFraudStatus = 'suspicious_hold';
        }

        return [
            'decision' => $decision,
            'partner_fraud_status' => $partnerFraudStatus,
            'score' => $score,
            'reasons' => array_values(array_unique($reasons)),
            'source_click_id' => $sourceClick?->id,
        ];
    }

    public function applyPartnerFraudState(Partner $partner, string $targetStatus, array $summary, string $action = 'fraud_signal_detected'): void
    {
        $targetStatus = trim($targetStatus);
        if ($targetStatus === '' || $targetStatus === 'clean') {
            return;
        }

        $priority = [
            'clean' => 0,
            'suspicious_hold' => 1,
            'admin_review' => 2,
            'blocked' => 3,
        ];

        $currentStatus = (string) $partner->fraud_status;
        $nextStatus = ($priority[$targetStatus] ?? 0) > ($priority[$currentStatus] ?? 0)
            ? $targetStatus
            : $currentStatus;

        $meta = (array) ($partner->meta ?? []);
        $meta['fraud_summary'] = [
            'status' => $targetStatus,
            'score' => (int) ($summary['score'] ?? 0),
            'reasons' => array_values(array_unique((array) ($summary['reasons'] ?? []))),
            'last_reason' => $summary['reasons'][0] ?? null,
            'last_source_click_id' => $summary['source_click_id'] ?? null,
            'updated_at' => now()->toIso8601String(),
        ];

        $partner->forceFill([
            'fraud_status' => $nextStatus,
            'meta' => $meta,
        ])->save();

        PartnerAuditLog::query()->create([
            'partner_id' => $partner->id,
            'actor_type' => 'system',
            'action' => $action,
            'payload' => [
                'target_status' => $targetStatus,
                'effective_status' => $nextStatus,
                'summary' => $meta['fraud_summary'],
            ],
        ]);
    }

    protected function sameEmail(Partner $partner, User $user): bool
    {
        return trim(strtolower((string) $partner->email)) !== ''
            && trim(strtolower((string) $partner->email)) === trim(strtolower((string) $user->email));
    }

    protected function samePhone(Partner $partner, User $user): bool
    {
        $partnerPhone = $this->phoneNumberFormatter->normalize((string) $partner->phone, (string) $partner->phone_country_code);
        $userPhone = $this->phoneNumberFormatter->normalize((string) $user->phone, (string) ($user->phone_country_code ?: $partner->phone_country_code));

        return $partnerPhone !== null && $userPhone !== null && $partnerPhone === $userPhone;
    }

    protected function looksLikeBot(string $userAgent): bool
    {
        $value = strtolower(trim($userAgent));
        if ($value === '') {
            return false;
        }

        foreach (['bot', 'crawler', 'spider', 'headless', 'curl', 'wget', 'postman', 'insomnia'] as $needle) {
            if (str_contains($value, $needle)) {
                return true;
            }
        }

        return false;
    }
}
