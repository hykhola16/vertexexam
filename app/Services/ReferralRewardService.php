<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\PaymentOrder;
use App\Models\PricingPlan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\PlanType;
use Illuminate\Support\Facades\DB;

class ReferralRewardService
{
    public const SIGNUP_REWARD_COINS = 2;

    public const HALF_YEARLY_PREMIUM_REWARD_DAYS = 15;

    public const YEARLY_PREMIUM_REWARD_DAYS = 30;

    public const LEGACY_PREMIUM_REWARD_DAYS = 7;

    public function markPremiumConversion(int $referredUserId, ?int $paymentOrderId = null, ?int $pricingPlanId = null): void
    {
        $callback = function () use ($referredUserId, $paymentOrderId, $pricingPlanId): void {
            $referral = Referral::query()
                ->lockForUpdate()
                ->where('referred_user_id', $referredUserId)
                ->whereNull('premium_converted_at')
                ->first();

            if (! $referral) {
                return;
            }

            $meta = (array) ($referral->meta ?? []);

            if ($paymentOrderId) {
                $meta['cashfree_payment_order_id'] = $paymentOrderId;
            }

            $plan = $this->resolvePricingPlan($paymentOrderId, $pricingPlanId);
            $rewardDays = $this->resolvePremiumRewardDays($plan);

            if ($plan) {
                $meta['pricing_plan_id'] = $plan->id;
                $meta['pricing_plan_slug'] = $plan->slug;
                $meta['premium_reward_days'] = $rewardDays;
            }

            if (! $referral->rewards()->where('reward_type', 'premium_days')->exists()) {
                $this->grantPremiumDaysToReferrer($referral, $rewardDays, $paymentOrderId, $plan);
            }

            $referral->forceFill([
                'status' => 'premium_converted',
                'premium_converted_at' => now(),
                'meta' => $meta,
            ])->save();
        };

        if (DB::transactionLevel() > 0) {
            $callback();

            return;
        }

        DB::transaction($callback);
    }

    protected function grantPremiumDaysToReferrer(Referral $referral, int $rewardDays, ?int $paymentOrderId, ?PricingPlan $plan): void
    {
        $referrer = User::query()->lockForUpdate()->find($referral->referrer_id);

        if (! $referrer) {
            return;
        }

        $startsAt = $referrer->premium_ends_at && $referrer->premium_ends_at->isFuture()
            ? $referrer->premium_ends_at->copy()
            : now();
        $endsAt = $startsAt->copy()->addDays($rewardDays);

        $referrer->forceFill([
            'plan_type' => PlanType::PREMIUM,
            'premium_ends_at' => $endsAt,
        ])->save();

        Subscription::query()->create([
            'user_id' => $referrer->id,
            'pricing_plan_id' => null,
            'status' => 'active',
            'plan_type' => PlanType::PREMIUM,
            'billing_cycle' => 'custom',
            'exam_ids' => $referrer->selected_exam_id ? [(int) $referrer->selected_exam_id] : [],
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'amount_paid' => 0,
            'meta' => [
                'source' => 'referral_premium_reward',
                'referral_id' => $referral->id,
                'referred_user_id' => $referral->referred_user_id,
                'duration_days' => $rewardDays,
                'payment_order_id' => $paymentOrderId,
                'pricing_plan_id' => $plan?->id,
                'pricing_plan_slug' => $plan?->slug,
            ],
        ]);

        ReferralReward::query()->create([
            'referral_id' => $referral->id,
            'reward_type' => 'premium_days',
            'value' => $rewardDays,
            'granted_at' => now(),
            'meta' => [
                'source' => 'referral_premium_reward',
                'referrer_id' => $referrer->id,
                'referred_user_id' => $referral->referred_user_id,
                'payment_order_id' => $paymentOrderId,
                'pricing_plan_id' => $plan?->id,
                'pricing_plan_slug' => $plan?->slug,
            ],
        ]);
    }

    protected function resolvePricingPlan(?int $paymentOrderId, ?int $pricingPlanId): ?PricingPlan
    {
        if ($pricingPlanId) {
            return PricingPlan::query()->find($pricingPlanId);
        }

        if (! $paymentOrderId) {
            return null;
        }

        return PaymentOrder::query()
            ->with('pricingPlan')
            ->find($paymentOrderId)
            ?->pricingPlan;
    }

    protected function resolvePremiumRewardDays(?PricingPlan $plan): int
    {
        if (! $plan) {
            return self::LEGACY_PREMIUM_REWARD_DAYS;
        }

        if ((int) $plan->duration_days === 180 || $plan->slug === 'premium-half-yearly-pack') {
            return self::HALF_YEARLY_PREMIUM_REWARD_DAYS;
        }

        if ((int) $plan->duration_days >= 365 || $plan->billing_cycle === 'yearly' || $plan->slug === 'premium-1-year-pack') {
            return self::YEARLY_PREMIUM_REWARD_DAYS;
        }

        return self::LEGACY_PREMIUM_REWARD_DAYS;
    }
}
