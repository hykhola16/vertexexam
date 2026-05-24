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

        if ($partnerReferral && $partnerReferral->partner) {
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
        $baseAmount = (float) ($plan->discount_price ?? $plan->price ?? 0);
        $settings = $this->platformSettings->section('partner');
        $rule = 'catalog_price';
        $label = 'Featured plan price';
        $referenceAmount = $baseAmount;
        $finalAmount = $baseAmount;

        // The partner settings define the monthly website price contract.
        // We only override the monthly featured plan here and leave longer packs
        // on their existing catalog pricing until dedicated settings are added.
        if ($plan->slug === 'premium-30-day-pack') {
            $referenceAmount = (float) ($settings['website_normal_price'] ?? $baseAmount);

            if (($pricingState['source'] ?? 'default_discount') === 'partner_referral') {
                $finalAmount = (float) ($settings['website_partner_price'] ?? $referenceAmount);
                $rule = 'partner_referral';
                $label = 'Partner referral price';
            } elseif (($pricingState['source'] ?? 'default_discount') === 'student_referral') {
                $discount = (float) ($settings['student_referral_discount_percentage'] ?? 15);
                $finalAmount = $this->discountedAmount($referenceAmount, $discount);
                $rule = 'student_referral';
                $label = 'Student referral discount';
            } else {
                $discount = (float) ($settings['default_discount_percentage'] ?? 10);
                $finalAmount = $this->discountedAmount($referenceAmount, $discount);
                $rule = 'default_discount';
                $label = 'Default website discount';
            }
        }

        return [
            'base_amount' => round($referenceAmount, 2),
            'catalog_amount' => round($baseAmount, 2),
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

    protected function discountedAmount(float $amount, float $percentage): float
    {
        return round($amount * ((100 - max(0, min(100, $percentage))) / 100), 2);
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
}
