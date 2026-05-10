<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SubscriptionService
{
    public function activePremiumUsersQuery(): Builder
    {
        return User::query()->where(function (Builder $query) {
            $query->where('premium_ends_at', '>=', now())
                ->orWhereExists(function ($subscription) {
                    $subscription->select(DB::raw(1))
                        ->from('subscriptions')
                        ->whereColumn('subscriptions.user_id', 'users.id')
                        ->where('subscriptions.status', 'active')
                        ->where(function ($inner) {
                            $inner->where('subscriptions.plan_type', 'premium')
                                ->orWhereExists(function ($pricingPlan) {
                                    $pricingPlan->select(DB::raw(1))
                                        ->from('pricing_plans')
                                        ->whereColumn('pricing_plans.id', 'subscriptions.pricing_plan_id')
                                        ->where('pricing_plans.plan_type', 'premium');
                                });
                        })
                        ->where(function ($inner) {
                            $inner->where('subscriptions.ends_at', '>=', now())
                                ->orWhereNull('subscriptions.ends_at');
                        });
                });
        });
    }

    public function hasActivePremium(User $user): bool
    {
        return $this->activePremiumUsersQuery()
            ->whereKey($user->id)
            ->exists();
    }
}
