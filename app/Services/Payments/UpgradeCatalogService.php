<?php

namespace App\Services\Payments;

use App\Models\AiCoinPack;
use App\Models\PricingPlan;
use Illuminate\Support\Collection;

class UpgradeCatalogService
{
    public function subscriptionPlans(): Collection
    {
        $featuredPlanOrder = [
            'premium-30-day-pack',
            'premium-90-day-pack',
            'premium-1-year-pack',
        ];

        return PricingPlan::query()
            ->where('is_active', true)
            ->where('plan_type', 'premium')
            ->whereIn('slug', $featuredPlanOrder)
            ->orderByRaw("CASE slug WHEN 'premium-30-day-pack' THEN 0 WHEN 'premium-90-day-pack' THEN 1 WHEN 'premium-1-year-pack' THEN 2 ELSE 3 END")
            ->get()
            ->keyBy('slug');
    }

    public function coinPacks(): Collection
    {
        return AiCoinPack::query()
            ->where('is_active', true)
            ->whereIn('slug', ['play-ai-30', 'play-ai-100'])
            ->orderByRaw("CASE slug WHEN 'play-ai-30' THEN 0 WHEN 'play-ai-100' THEN 1 ELSE 2 END")
            ->get();
    }
}
