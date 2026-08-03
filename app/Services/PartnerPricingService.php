<?php

namespace App\Services;

use App\Models\PartnerReferredUser;
use App\Models\PricingPlan;
use App\Models\User;

class PartnerPricingService
{
    public function __construct(
        protected PlatformSettingsService $platformSettings,
    ) {
    }

    public function pricingStateForUser(?User $user): array
    {
        if (! $user) {
            return $this->baseState();
        }

        $partnerReferral = PartnerReferredUser::query()
            ->with('partner')
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        if ($partnerReferral && $partnerReferral->partner && $partnerReferral->partner->status === 'approved') {
            $active = $partnerReferral->eligible_for_lifetime_commission
                || ($partnerReferral->expires_at && $partnerReferral->expires_at->isFuture());

            if ($active && $partnerReferral->status !== 'expired_no_purchase') {
                return [
                    'active' => true,
                    'source' => 'partner_referral',
                    'state' => $partnerReferral->eligible_for_lifetime_commission ? 'lifetime' : 'trial_window',
                    'label' => 'Partner Referral',
                    'referral_code' => $partnerReferral->referral_code,
                    'partner_id' => $partnerReferral->partner_id,
                    'expires_at' => optional($partnerReferral->expires_at)->toDateString(),
                    'partner_referred_user_id' => $partnerReferral->id,
                ];
            }
        }

        if (filled($user->referred_by_code)) {
            return [
                'active' => true,
                'source' => 'student_referral',
                'state' => 'student_referral',
                'label' => 'Student Referral',
                'referral_code' => $user->referred_by_code,
                'partner_id' => null,
                'expires_at' => null,
                'partner_referred_user_id' => null,
            ];
        }

        return $this->baseState();
    }

    public function websitePriceForPlan(PricingPlan $plan, array $pricingState): array
    {
        $catalogMrpAmount = (float) ($plan->price ?? 0);
        $catalogSaleAmount = (float) ($plan->discount_price ?? $plan->price ?? 0);
        $settings = $this->platformSettings->section('partner');
        $rule = 'catalog_price';
        $label = 'Catalog premium price';
        $referenceAmount = $catalogMrpAmount;
        $standardAmount = $catalogSaleAmount;
        $referralAmount = $catalogSaleAmount;
        $finalAmount = $catalogSaleAmount;

        $planPricing = $this->partnerReferralPricingConfig($plan, $settings);
        if ($planPricing) {
            $referralAmount = $this->normalizedReferralAmount(
                (float) $planPricing['referral'],
                $catalogSaleAmount,
                $catalogMrpAmount
            );

            if (($pricingState['source'] ?? 'default_discount') === 'partner_referral') {
                $finalAmount = $referralAmount;
                $rule = 'partner_referral';
                $label = 'Partner referral price';
            } elseif (($pricingState['source'] ?? 'default_discount') === 'student_referral') {
                $finalAmount = $referralAmount;
                $rule = 'student_referral';
                $label = 'Student referral price';
            }
        }

        return [
            'base_amount' => round($referenceAmount, 2),
            'catalog_amount' => round($catalogSaleAmount, 2),
            'standard_amount' => round($standardAmount, 2),
            'referral_amount' => round($referralAmount, 2),
            'final_amount' => round($finalAmount, 2),
            'rule' => $rule,
            'label' => $label,
            'savings_amount' => max(0, round($referenceAmount - $finalAmount, 2)),
            'referral_code' => $pricingState['referral_code'] ?? null,
            'partner_id' => $pricingState['partner_id'] ?? null,
            'state' => $pricingState['state'] ?? 'none',
            'source' => $pricingState['source'] ?? 'default_discount',
        ];
    }

    protected function partnerReferralPricingConfig(PricingPlan $plan, array $settings): ?array
    {
        return match ($plan->slug) {
            'premium-half-yearly-pack' => [
                'referral' => (float) ($settings['half_yearly_referral_price'] ?? ($plan->discount_price ?? $plan->price ?? 0)),
            ],
            'premium-1-year-pack' => [
                'referral' => (float) ($settings['yearly_referral_price'] ?? ($plan->discount_price ?? $plan->price ?? 0)),
            ],
            default => null,
        };
    }

    protected function baseState(): array
    {
        return [
            'active' => false,
            'source' => 'default_discount',
            'state' => 'none',
            'label' => 'Default Website Discount',
            'referral_code' => null,
            'partner_id' => null,
            'expires_at' => null,
            'partner_referred_user_id' => null,
        ];
    }

    protected function normalizedReferralAmount(float $candidateAmount, float $catalogSaleAmount, float $catalogMrpAmount): float
    {
        $fallbackAmount = $catalogSaleAmount > 0 ? $catalogSaleAmount : $catalogMrpAmount;

        if ($candidateAmount <= 0) {
            return max(0, $fallbackAmount);
        }

        if ($fallbackAmount <= 0) {
            return max(0, $candidateAmount);
        }

        return min($candidateAmount, $fallbackAmount);
    }
}
