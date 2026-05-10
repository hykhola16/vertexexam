<?php

namespace App\Jobs;

use App\Models\AiCoinBalance;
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
        $cycleKey = now()->format('Y-m');

        $subscriptionService->activePremiumUsersQuery()
            ->chunkById(500, function ($users) use ($credits, $cycleKey, $coinWalletService) {
                foreach ($users as $user) {
                    DB::transaction(function () use ($user, $credits, $cycleKey, $coinWalletService) {
                        AiCoinBalance::query()->firstOrCreate(
                            ['user_id' => $user->id],
                            ['balance' => 0, 'lifetime_credited' => 0, 'lifetime_debited' => 0]
                        );

                        $description = sprintf('Monthly Vini AI refill for %s.', $cycleKey);
                        $alreadyCredited = WalletTransaction::query()
                            ->where('user_id', $user->id)
                            ->where('type', 'vini_monthly_refill')
                            ->where('description', $description)
                            ->exists();

                        if (! $alreadyCredited) {
                            WalletTransaction::query()->create([
                                'user_id' => $user->id,
                                'type' => 'vini_monthly_refill',
                                'coins' => $credits,
                                'direction' => 'credit',
                                'reference_type' => null,
                                'reference_id' => null,
                                'description' => $description,
                            ]);
                        }

                        DB::table('users')->where('id', $user->id)->update(['vini_credits' => 0]);
                        $coinWalletService->syncBalanceSnapshot($user);
                    });
                }
            });
    }
}
