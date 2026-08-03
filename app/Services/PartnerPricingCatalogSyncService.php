<?php

namespace App\Services;

use App\Models\PricingPlan;

class PartnerPricingCatalogSyncService
{
    public function __construct(
        protected PlatformSettingsService $platformSettings,
    ) {
    }

    public function syncActiveCatalog(): array
    {
        $settings = $this->platformSettings->section('partner');

        $activePlans = PricingPlan::query()
            ->where('plan_type', 'premium')
            ->where('is_active', true)
            ->whereIn('slug', [
                'premium-half-yearly-pack',
                'premium-1-year-pack',
            ])
            ->get()
            ->keyBy('slug');

        $settings = $this->syncPlanSettings(
            $settings,
            $activePlans->get('premium-half-yearly-pack'),
            mrpKey: 'half_yearly_mrp',
            standardKey: 'half_yearly_standard_price',
            referralKey: 'half_yearly_referral_price',
        );

        $settings = $this->syncPlanSettings(
            $settings,
            $activePlans->get('premium-1-year-pack'),
            mrpKey: 'yearly_mrp',
            standardKey: 'yearly_standard_price',
            referralKey: 'yearly_referral_price',
        );

        return $this->platformSettings->save('partner', $settings);
    }

    protected function syncPlanSettings(
        array $settings,
        ?PricingPlan $plan,
        string $mrpKey,
        string $standardKey,
        string $referralKey,
    ): array {
        if (! $plan) {
            return $settings;
        }

        $mrpAmount = (int) ($plan->price ?? 0);
        $standardAmount = (int) ($plan->discount_price ?? $plan->price ?? 0);
        $existingReferralAmount = (int) ($settings[$referralKey] ?? $standardAmount);

        $settings[$mrpKey] = $mrpAmount;
        $settings[$standardKey] = $standardAmount;
        $settings[$referralKey] = min($existingReferralAmount, $standardAmount);

        return $settings;
    }
}
