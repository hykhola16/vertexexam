<?php

namespace App\Providers;

use App\Models\Referral;
use App\Models\ReferralReward;
use App\Models\Partner;
use App\Models\User;
use App\Services\PlatformSettingsService;
use App\Services\ReferralRewardService;
use App\Services\TaxonomyCoverageGapService;
use App\Services\TaxonomyMentorPracticeService;
use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        $platformSettings = app(PlatformSettingsService::class);
        $platformSettings->applyRuntimeConfig();
        View::share('platformBranding', $platformSettings->publicBranding());

        $jobsAlertsJsonThrottleResponse = static function () {
            return response()->json([
                'success' => false,
                'message' => 'Too many jobs alert requests. Please wait a moment and try again.',
                'errors' => [
                    'throttle' => ['Too many jobs alert requests.'],
                ],
            ], 429);
        };

        RateLimiter::for('jobs-alerts-manage', function (Request $request) {
            return Limit::perMinute(30)
                ->by($request->ip());
        });

        RateLimiter::for('jobs-alerts-public-read', function (Request $request) use ($jobsAlertsJsonThrottleResponse) {
            return Limit::perMinute(30)
                ->by($request->ip())
                ->response($jobsAlertsJsonThrottleResponse);
        });

        RateLimiter::for('jobs-alerts-public-write', function (Request $request) use ($jobsAlertsJsonThrottleResponse) {
            return Limit::perMinute(20)
                ->by($request->ip())
                ->response($jobsAlertsJsonThrottleResponse);
        });

        RateLimiter::for('jobs-alerts-api-read', function (Request $request) use ($jobsAlertsJsonThrottleResponse) {
            return Limit::perMinute(30)
                ->by($request->ip())
                ->response($jobsAlertsJsonThrottleResponse);
        });

        RateLimiter::for('jobs-alerts-api-write', function (Request $request) use ($jobsAlertsJsonThrottleResponse) {
            return Limit::perMinute(30)
                ->by($request->ip())
                ->response($jobsAlertsJsonThrottleResponse);
        });

        RateLimiter::for('jobs-alerts-click', function (Request $request) {
            return Limit::perMinute(120)
                ->by($request->ip().'|'.($request->route('deliveryPublicId') ?? 'unknown'));
        });

        RateLimiter::for('vini-chat', function (Request $request) {
            return Limit::perMinute((int) config('vini.limits.requests_per_minute', 5))
                ->by(optional($request->user())->id ?: $request->ip())
                ->response(function () {
                    return response()->json([
                        'success' => false,
                        'message' => 'Thoda ruk jaiye 😊 Aap bahut fast questions poochh rahe hain. 1 minute baad dobara try karein.',
                        'type' => 'error',
                    ], 429);
                });
        });

        Broadcast::routes(['middleware' => ['auth:sanctum']]);

        foreach ([
            'viewBackupRestoreCenter',
            'createBackupRestore',
            'approveBackupRestore',
            'executeBackupRestore',
            'cancelBackupRestore',
            'viewBackupRestoreAudit',
        ] as $ability) {
            Gate::define($ability, static fn (User $user): bool => $user->isSuperAdmin());
        }

        User::creating(function (User $user): void {
            if (! $user->referral_code) {
                do {
                    $code = strtoupper(Str::random(8));
                } while (
                    User::query()->where('referral_code', $code)->exists()
                    || Partner::query()->where('referral_code', $code)->exists()
                );

                $user->referral_code = $code;
            }

            if (! $user->trial_started_at) {
                $user->trial_started_at = now();
                $user->trial_ends_at = now()->addDays(2);
                $user->plan_type = $user->plan_type ?: 'trial';
            }

            if ($user->vini_credits === null) {
                // Trial and free accounts should not start with AI coins.
                $user->vini_credits = 0;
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
                'coins' => ReferralRewardService::SIGNUP_REWARD_COINS,
                'direction' => 'credit',
                'reference_type' => 'referral',
                'reference_id' => $referral->id,
                'description' => 'Referral signup reward',
            ]);

            ReferralReward::create([
                'referral_id' => $referral->id,
                'reward_type' => 'ai_coins',
                'value' => ReferralRewardService::SIGNUP_REWARD_COINS,
                'granted_at' => now(),
            ]);
        });
    }
}
