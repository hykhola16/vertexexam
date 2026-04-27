<?php

namespace App\Services\Payments;

use App\Models\AiCoinPack;
use App\Models\PricingPlan;
use Illuminate\Support\Collection;

class UpgradeCatalogService
{
    public function subscriptionPlans(): Collection
    {
        return PricingPlan::query()
            ->where('is_active', true)
            ->where('plan_type', 'premium')
            ->whereIn('billing_cycle', ['monthly', 'yearly'])
            ->orderByRaw("CASE WHEN billing_cycle = 'monthly' THEN 0 WHEN billing_cycle = 'yearly' THEN 1 ELSE 2 END")
            ->orderByRaw('COALESCE(discount_price, price) asc')
            ->get()
            ->keyBy('billing_cycle');
    }

    public function coinPacks(): Collection
    {
        return AiCoinPack::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('price')
            ->get();
    }
}
