<?php

namespace App\Services\Payments;

use App\Models\PricingPlan;
use Illuminate\Support\Collection;

class UpgradeCatalogService
{
    public function subscriptionPlans(): Collection
    {
        $featuredPlanOrder = [
            'premium-half-yearly-pack',
            'premium-1-year-pack',
        ];

        return PricingPlan::query()
            ->where('is_active', true)
            ->where('plan_type', 'premium')
            ->whereIn('slug', $featuredPlanOrder)
            ->orderByRaw("CASE slug WHEN 'premium-half-yearly-pack' THEN 0 WHEN 'premium-1-year-pack' THEN 1 ELSE 2 END")
            ->get()
            ->keyBy('slug');
    }

    public function coinPacks(): Collection
    {
        return collect();
    }
}
