<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\Subscription;
use App\Models\User;
use App\Support\PlanType;
use Illuminate\Support\Facades\DB;

class ReferralRewardService
{
    public const SIGNUP_REWARD_COINS = 2;

    public const PREMIUM_REWARD_DAYS = 7;

    public function markPremiumConversion(int $referredUserId, ?int $paymentOrderId = null): void
    {
        $callback = function () use ($referredUserId, $paymentOrderId): void {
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

            if (! $referral->rewards()->where('reward_type', 'premium_days')->exists()) {
                $this->grantPremiumDaysToReferrer($referral, $paymentOrderId);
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

    protected function grantPremiumDaysToReferrer(Referral $referral, ?int $paymentOrderId): void
    {
        $referrer = User::query()->lockForUpdate()->find($referral->referrer_id);

        if (! $referrer) {
            return;
        }

        $startsAt = $referrer->premium_ends_at && $referrer->premium_ends_at->isFuture()
            ? $referrer->premium_ends_at->copy()
            : now();
        $endsAt = $startsAt->copy()->addDays(self::PREMIUM_REWARD_DAYS);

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
                'duration_days' => self::PREMIUM_REWARD_DAYS,
                'payment_order_id' => $paymentOrderId,
            ],
        ]);

        ReferralReward::query()->create([
            'referral_id' => $referral->id,
            'reward_type' => 'premium_days',
            'value' => self::PREMIUM_REWARD_DAYS,
            'granted_at' => now(),
            'meta' => [
                'source' => 'referral_premium_reward',
                'referrer_id' => $referrer->id,
                'referred_user_id' => $referral->referred_user_id,
                'payment_order_id' => $paymentOrderId,
            ],
        ]);
    }
}
