<?php

namespace App\Jobs;

use App\Models\Subscription;
use App\Models\User;
use App\Services\PlatformSettingsService;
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

    public function handle(PlatformSettingsService $platformSettingsService): void
    {
        $credits = (int) $platformSettingsService->get('vini.premium_monthly_credits', config('vini.credits.premium_monthly', 50));

        User::query()
            ->where(function ($query) {
                $query->where('premium_ends_at', '>=', now())
                    ->orWhereExists(function ($subscription) {
                        $subscription->select(DB::raw(1))
                            ->from('subscriptions')
                            ->whereColumn('subscriptions.user_id', 'users.id')
                            ->where('subscriptions.status', 'active')
                            ->where(function ($inner) {
                                $inner->where('subscriptions.ends_at', '>=', now())
                                    ->orWhereNull('subscriptions.ends_at');
                            });
                    });
            })
            ->chunkById(500, function ($users) use ($credits) {
                foreach ($users as $user) {
                    DB::table('users')->where('id', $user->id)->update(['vini_credits' => $credits]);
                }
            });
    }
}
