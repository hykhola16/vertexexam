<?php

namespace App\Providers;

use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\User;
use App\Services\PlatformSettingsService;
use App\Services\TaxonomyCoverageGapService;
use App\Services\TaxonomyMentorPracticeService;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PlatformSettingsService::class);
        $this->app->scoped(TaxonomyCoverageGapService::class);
        $this->app->scoped(TaxonomyMentorPracticeService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $platformSettings = app(PlatformSettingsService::class);
        $platformSettings->applyRuntimeConfig();
        View::share('platformBranding', $platformSettings->publicBranding());

        User::creating(function (User $user): void {
            if (! $user->referral_code) {
                $user->referral_code = strtoupper(Str::random(8));
            }

            if (! $user->trial_started_at) {
                $user->trial_started_at = now();
                $user->trial_ends_at = now()->addDays(2);
                $user->plan_type = $user->plan_type ?: 'trial';
            }
        });

        User::created(function (User $user): void {
            if (! $user->referred_by_code) {
                return;
            }

            $referrer = User::query()->where('referral_code', $user->referred_by_code)->first();
            if (! $referrer) {
                return;
            }

            $referral = Referral::create([
                'referrer_id' => $referrer->id,
                'referred_user_id' => $user->id,
                'referral_code' => $user->referred_by_code,
                'status' => 'signed_up',
                'signed_up_at' => now(),
            ]);

            $referrer->walletTransactions()->create([
                'type' => 'referral_signup',
                'coins' => 2,
                'direction' => 'credit',
                'reference_type' => 'referral',
                'reference_id' => $referral->id,
                'description' => 'Referral signup reward',
            ]);

            ReferralReward::create([
                'referral_id' => $referral->id,
                'reward_type' => 'ai_coins',
                'value' => 2,
                'granted_at' => now(),
            ]);
        });
    }
}
