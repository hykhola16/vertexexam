<?php

namespace App\Services\Payments;

use App\Models\PricingPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class UpgradeCatalogService
{
    public function subscriptionPlans(): Collection
    {
        return $this->premiumPlansQuery()
            ->orderByRaw("CASE slug WHEN 'premium-half-yearly-pack' THEN 0 WHEN 'premium-1-year-pack' THEN 1 ELSE 2 END")
            ->orderByRaw('CASE WHEN duration_days IS NULL OR duration_days = 0 THEN 1 ELSE 0 END')
            ->orderBy('duration_days')
            ->orderBy('id')
            ->get()
            ->keyBy('slug');
    }

    public function featuredPlanSlug(Collection $plans): ?string
    {
        return $plans
            ->sortByDesc(fn (PricingPlan $plan) => (int) ($plan->duration_days ?? 0))
            ->first()?->slug;
    }

    public function periodLabel(PricingPlan $plan): string
    {
        $durationDays = (int) ($plan->duration_days ?? 0);

        if ($durationDays === 30) {
            return '/month';
        }

        if ($durationDays === 180) {
            return '/6 months';
        }

        if ($durationDays === 365) {
            return '/year';
        }

        if ($durationDays > 0 && $durationDays % 30 === 0) {
            $months = (int) ($durationDays / 30);

            return sprintf('/%d month%s', $months, $months === 1 ? '' : 's');
        }

        if ($durationDays > 0) {
            return sprintf('/%d days', $durationDays);
        }

        return '/plan';
    }

    public function googlePlayProductsByPlanSlug(): array
    {
        return collect((array) config('google_play.products', []))
            ->filter(fn (array $product) => ($product['type'] ?? null) === 'subscription')
            ->reject(fn (array $product) => (bool) ($product['deprecated'] ?? false))
            ->filter(fn (array $product) => filled((string) ($product['pricing_plan_slug'] ?? '')))
            ->map(function (array $product, string $productId) {
                $product['product_id'] = $productId;

                return $product;
            })
            ->groupBy(fn (array $product) => (string) $product['pricing_plan_slug'])
            ->map(fn (Collection $products) => $products
                ->sortByDesc(fn (array $product) => (int) ($product['duration_days'] ?? 0))
                ->first())
            ->all();
    }

    public function coinPacks(): Collection
    {
        return collect();
    }

    protected function premiumPlansQuery(): Builder
    {
        return PricingPlan::query()
            ->where('is_active', true)
            ->where('plan_type', 'premium');
    }
}
