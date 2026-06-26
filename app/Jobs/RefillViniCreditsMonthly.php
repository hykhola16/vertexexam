<?php

namespace App\Jobs;

use App\Models\AiCoinBalance;
use App\Models\Subscription;
use App\Models\WalletTransaction;
use App\Services\Payments\CoinWalletService;
use App\Services\PlatformSettingsService;
use App\Services\SubscriptionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class RefillViniCreditsMonthly implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(
        PlatformSettingsService $platformSettingsService,
        SubscriptionService $subscriptionService,
        CoinWalletService $coinWalletService,
    ): void
    {
        $credits = (int) $platformSettingsService->get('vini.premium_monthly_credits', config('vini.credits.premium_monthly', 50));
        $now = now();

        $subscriptionService->activePremiumUsersQuery()
            ->chunkById(500, function ($users) use ($credits, $now, $coinWalletService) {
                foreach ($users as $user) {
                    DB::transaction(function () use ($user, $credits, $now, $coinWalletService) {
                        $subscription = $this->activePremiumSubscriptionForUser($user, $now);

                        if (! $subscription) {
                            return;
                        }

                        AiCoinBalance::query()->firstOrCreate(
                            ['user_id' => $user->id],
                            ['balance' => 0, 'lifetime_credited' => 0, 'lifetime_debited' => 0]
                        );

                        if (! $coinWalletService->hasSubscriptionBonus($user)) {
                            $coinWalletService->creditSubscriptionBonusForReference(
                                $user,
                                $credits,
                                sprintf('Initial monthly AI refill for subscription %d.', $subscription->id),
                                Subscription::class,
                                $subscription->id
                            );
                        }

                        $anchorAt = $subscription->starts_at ?: $subscription->created_at ?: $now;
                        $completedCycles = intdiv(max(0, $anchorAt->diffInDays($now)), 30);

                        if ($completedCycles <= 0) {
                            return;
                        }

                        $creditedCycles = WalletTransaction::query()
                            ->where('user_id', $user->id)
                            ->where('type', 'vini_monthly_refill')
                            ->where('reference_type', Subscription::class)
                            ->where('reference_id', $subscription->id)
                            ->count();

                        for ($cycleIndex = $creditedCycles + 1; $cycleIndex <= $completedCycles; $cycleIndex++) {
                            $cycleKey = sprintf('subscription-%d-cycle-%d', $subscription->id, $cycleIndex);
                            $description = sprintf(
                                'Monthly Vini AI refill for subscription %d cycle %d.',
                                $subscription->id,
                                $cycleIndex
                            );

                            $coinWalletService->creditMonthlySubscriptionRefill(
                                $user,
                                $credits,
                                $cycleKey,
                                $description,
                                Subscription::class,
                                $subscription->id
                            );
                        }

                        DB::table('users')->where('id', $user->id)->update(['vini_credits' => 0]);
                        $coinWalletService->syncBalanceSnapshot($user);
                    });
                }
            });
    }

    protected function activePremiumSubscriptionForUser($user, \Carbon\CarbonInterface $now): ?Subscription
    {
        return Subscription::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->where(function ($query) use ($now) {
                $query->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', $now);
            })
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->first();
    }
}
