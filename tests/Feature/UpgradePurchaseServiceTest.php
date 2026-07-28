<?php

namespace Tests\Feature;

use App\Models\AiCoinBalance;
use App\Models\AiCoinPack;
use App\Models\PaymentOrder;
use App\Models\Partner;
use App\Models\PartnerCommission;
use App\Models\PartnerReferredUser;
use App\Models\PricingPlan;
use App\Models\Referral;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Jobs\RefillViniCreditsMonthly;
use App\Services\Payments\UpgradePurchaseService;
use App\Services\Payments\CoinWalletService;
use App\Services\PlatformSettingsService;
use App\Services\SubscriptionService;
use App\Support\PlanType;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpgradePurchaseServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_subscription_payment_activates_premium_access(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
        ]);

        $plan = PricingPlan::query()->create([
            'name' => 'Premium Monthly',
            'slug' => 'premium-monthly',
            'plan_type' => 'premium',
            'billing_cycle' => 'monthly',
            'price' => 99,
            'discount_price' => 99,
            'duration_days' => 30,
            'features' => ['AI Mentor'],
            'is_active' => true,
        ]);

        $order = PaymentOrder::query()->create([
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'gateway' => 'cashfree',
            'order_id' => 'TESTSUB123',
            'purchase_type' => 'subscription',
            'checkout_context' => 'website',
            'status' => 'checkout_ready',
            'currency' => 'INR',
            'amount' => 99,
            'expires_at' => now()->addMinutes(30),
            'meta' => ['purchase_name' => $plan->name],
        ]);

        app(UpgradePurchaseService::class)->syncFromWebhook($order, [
            'data' => [
                'payment' => [
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 99,
                    'cf_payment_id' => 'cf_sub_123',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                ],
            ],
        ]);

        $user->refresh();

        $this->assertSame(PlanType::PREMIUM, $user->plan_type);
        $this->assertNotNull($user->premium_ends_at);
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('payment_transactions', [
            'payment_order_id' => $order->id,
            'type' => 'subscription',
            'status' => 'success',
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $user->id,
            'type' => 'subscription_bonus',
            'coins' => 50,
            'direction' => 'credit',
            'reference_type' => PaymentOrder::class,
            'reference_id' => $order->id,
        ]);
        $this->assertSame(50, (int) AiCoinBalance::query()->where('user_id', $user->id)->value('balance'));
        $this->assertInstanceOf(Subscription::class, Subscription::query()->first());
    }

    public function test_order_ids_are_generated_with_different_prefixes_for_web_and_android_checkout(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
        ]);

        $plan = PricingPlan::query()->create([
            'name' => 'Premium Half Yearly Prefix Test',
            'slug' => 'premium-half-yearly-prefix-test',
            'plan_type' => 'premium',
            'billing_cycle' => 'custom',
            'price' => 699,
            'discount_price' => 699,
            'duration_days' => 180,
            'features' => ['AI Mentor'],
            'is_active' => true,
        ]);

        $service = app(UpgradePurchaseService::class);

        $webOrder = $service->createOrderForPlan($user, $plan, [
            'checkout_context' => 'website',
        ]);

        $appOrder = $service->createOrderForPlan($user, $plan, [
            'checkout_context' => 'android_user_choice',
        ]);

        $this->assertStringStartsWith('VTXWEB_', $webOrder->order_id);
        $this->assertStringStartsWith('VTXAPP_', $appOrder->order_id);
        $this->assertNotSame($webOrder->order_id, $appOrder->order_id);
    }

    public function test_premium_subscription_activation_does_not_grant_monthly_refill_immediately(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
        ]);

        $plan = PricingPlan::query()->firstOrCreate([
            'slug' => 'premium-half-yearly-pack-refill-test',
        ], [
            'name' => 'Premium Half Yearly',
            'slug' => 'premium-half-yearly-pack-refill-test',
            'plan_type' => 'premium',
            'billing_cycle' => 'custom',
            'price' => 699,
            'discount_price' => 699,
            'duration_days' => 180,
            'features' => ['AI Mentor'],
            'is_active' => true,
        ]);

        $order = PaymentOrder::query()->create([
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'gateway' => 'cashfree',
            'order_id' => 'TESTSUBMONTHLY123',
            'purchase_type' => 'subscription',
            'checkout_context' => 'website',
            'status' => 'checkout_ready',
            'currency' => 'INR',
            'amount' => 699,
            'expires_at' => now()->addMinutes(30),
            'meta' => ['purchase_name' => $plan->name],
        ]);

        $payload = [
            'data' => [
                'payment' => [
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 699,
                    'cf_payment_id' => 'cf_sub_monthly_123',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                ],
            ],
        ];

        app(UpgradePurchaseService::class)->syncFromWebhook($order, $payload);
        app(UpgradePurchaseService::class)->syncFromWebhook($order->fresh(), $payload);

        $this->assertSame(0, WalletTransaction::query()->where('user_id', $user->id)->where('type', 'vini_monthly_refill')->count());
        $this->assertSame(50, (int) AiCoinBalance::query()->where('user_id', $user->id)->value('balance'));
    }

    public function test_featured_website_monthly_plan_does_not_grant_monthly_refill_immediately(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
        ]);

        $plan = PricingPlan::query()->firstOrCreate(
            ['slug' => 'premium-30-day-pack'],
            [
                'name' => 'Monthly Plan',
                'plan_type' => 'premium',
                'billing_cycle' => 'monthly',
                'price' => 99,
                'discount_price' => null,
                'duration_days' => 30,
                'features' => ['30 days premium access', '60 AI coins included'],
                'is_active' => true,
            ]
        );

        $order = PaymentOrder::query()->create([
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'gateway' => 'cashfree',
            'order_id' => 'TESTSUBBONUS123',
            'purchase_type' => 'subscription',
            'checkout_context' => 'website',
            'status' => 'checkout_ready',
            'currency' => 'INR',
            'amount' => 99,
            'expires_at' => now()->addMinutes(30),
            'meta' => ['purchase_name' => $plan->name],
        ]);

        $payload = [
            'data' => [
                'payment' => [
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 99,
                    'cf_payment_id' => 'cf_sub_bonus_123',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                ],
            ],
        ];

        app(UpgradePurchaseService::class)->syncFromWebhook($order, $payload);
        app(UpgradePurchaseService::class)->syncFromWebhook($order->fresh(), $payload);

        $this->assertSame(0, WalletTransaction::query()->where('user_id', $user->id)->where('type', 'vini_monthly_refill')->count());
        $this->assertSame(50, (int) AiCoinBalance::query()->where('user_id', $user->id)->value('balance'));
    }

    public function test_monthly_refill_job_credits_active_premium_after_thirty_days(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::PREMIUM,
            'premium_ends_at' => now()->addDays(60),
        ]);

        $plan = PricingPlan::query()->create([
            'name' => 'Premium Monthly',
            'slug' => 'premium-monthly-anniversary-test',
            'plan_type' => 'premium',
            'billing_cycle' => 'monthly',
            'price' => 99,
            'discount_price' => 99,
            'duration_days' => 30,
            'features' => ['AI Mentor'],
            'is_active' => true,
        ]);

        Subscription::query()->create([
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'status' => 'active',
            'plan_type' => PlanType::PREMIUM,
            'billing_cycle' => 'monthly',
            'exam_ids' => [],
            'starts_at' => now()->subDays(31),
            'ends_at' => now()->addDays(29),
            'amount_paid' => 99,
            'meta' => ['source' => 'cashfree'],
        ]);

        app(RefillViniCreditsMonthly::class)->handle(
            app(PlatformSettingsService::class),
            app(SubscriptionService::class),
            app(CoinWalletService::class)
        );

        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $user->id,
            'type' => 'vini_monthly_refill',
            'coins' => 50,
            'direction' => 'credit',
            'reference_type' => Subscription::class,
            'reference_id' => Subscription::query()->where('user_id', $user->id)->value('id'),
        ]);
        $this->assertSame(1, WalletTransaction::query()->where('user_id', $user->id)->where('type', 'vini_monthly_refill')->count());
        $this->assertSame(100, (int) AiCoinBalance::query()->where('user_id', $user->id)->value('balance'));
    }

    public function test_successful_coin_payment_credits_wallet_balance(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
        ]);

        $pack = AiCoinPack::query()->where('slug', 'smart-coins')->firstOrFail();

        $order = PaymentOrder::query()->create([
            'user_id' => $user->id,
            'ai_coin_pack_id' => $pack->id,
            'gateway' => 'cashfree',
            'order_id' => 'TESTCOIN123',
            'purchase_type' => 'coins',
            'checkout_context' => 'website',
            'status' => 'checkout_ready',
            'currency' => 'INR',
            'amount' => $pack->price,
            'expires_at' => now()->addMinutes(30),
            'meta' => ['purchase_name' => $pack->name],
        ]);

        app(UpgradePurchaseService::class)->syncFromWebhook($order, [
            'data' => [
                'payment' => [
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => $pack->price,
                    'cf_payment_id' => 'cf_coin_123',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                ],
            ],
        ]);

        $balance = AiCoinBalance::query()->where('user_id', $user->id)->first();

        $this->assertNotNull($balance);
        $this->assertSame($pack->totalCoins(), (int) $balance->balance);
        $this->assertDatabaseHas('payment_transactions', [
            'payment_order_id' => $order->id,
            'type' => 'coins',
            'status' => 'success',
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $user->id,
            'type' => 'coin_purchase',
            'reference_type' => PaymentOrder::class,
            'reference_id' => $order->id,
        ]);
        $this->assertInstanceOf(WalletTransaction::class, WalletTransaction::query()->first());
    }

    public function test_referred_user_premium_purchase_grants_referrer_seven_bonus_days(): void
    {
        $referrer = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
            'premium_ends_at' => null,
        ]);

        $referredUser = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
            'referred_by_code' => $referrer->referral_code,
        ]);

        $referral = Referral::query()->where('referred_user_id', $referredUser->id)->firstOrFail();

        $plan = PricingPlan::query()->create([
            'name' => 'Premium Half Yearly',
            'slug' => 'premium-half-yearly-referral-test',
            'plan_type' => 'premium',
            'billing_cycle' => 'custom',
            'price' => 699,
            'discount_price' => 699,
            'duration_days' => 180,
            'features' => ['AI Mentor'],
            'is_active' => true,
        ]);

        $order = PaymentOrder::query()->create([
            'user_id' => $referredUser->id,
            'pricing_plan_id' => $plan->id,
            'gateway' => 'cashfree',
            'order_id' => 'TESTREF123',
            'purchase_type' => 'subscription',
            'checkout_context' => 'website',
            'status' => 'checkout_ready',
            'currency' => 'INR',
            'amount' => 699,
            'expires_at' => now()->addMinutes(30),
            'meta' => ['purchase_name' => $plan->name],
        ]);

        app(UpgradePurchaseService::class)->syncFromWebhook($order, [
            'data' => [
                'payment' => [
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 699,
                    'cf_payment_id' => 'cf_ref_123',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                ],
            ],
        ]);

        $referrer->refresh();
        $referral->refresh();

        $this->assertSame(PlanType::PREMIUM, $referrer->plan_type);
        $this->assertNotNull($referrer->premium_ends_at);
        $this->assertTrue($referrer->premium_ends_at->between(now()->addDays(14), now()->addDays(16)));
        $this->assertNotNull($referral->premium_converted_at);
        $this->assertDatabaseHas('referral_rewards', [
            'referral_id' => $referral->id,
            'reward_type' => 'premium_days',
            'value' => 15,
        ]);
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $referrer->id,
            'pricing_plan_id' => null,
            'billing_cycle' => 'custom',
            'status' => 'active',
            'amount_paid' => 0,
        ]);
    }

    public function test_referral_bonus_extends_existing_premium_instead_of_resetting_it(): void
    {
        Carbon::setTestNow(now());

        $existingPremiumEndsAt = now()->addDays(12)->startOfSecond();

        $referrer = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::PREMIUM,
            'premium_ends_at' => $existingPremiumEndsAt->copy(),
        ]);

        $referredUser = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
            'referred_by_code' => $referrer->referral_code,
        ]);

        $referral = Referral::query()->where('referred_user_id', $referredUser->id)->firstOrFail();

        $plan = PricingPlan::query()->create([
            'name' => 'Premium Yearly',
            'slug' => 'premium-yearly-referral-test',
            'plan_type' => 'premium',
            'billing_cycle' => 'yearly',
            'price' => 1249,
            'discount_price' => 1249,
            'duration_days' => 365,
            'features' => ['AI Mentor'],
            'is_active' => true,
        ]);

        $order = PaymentOrder::query()->create([
            'user_id' => $referredUser->id,
            'pricing_plan_id' => $plan->id,
            'gateway' => 'cashfree',
            'order_id' => 'TESTREF456',
            'purchase_type' => 'subscription',
            'checkout_context' => 'website',
            'status' => 'checkout_ready',
            'currency' => 'INR',
            'amount' => 1249,
            'expires_at' => now()->addMinutes(30),
            'meta' => ['purchase_name' => $plan->name],
        ]);

        app(UpgradePurchaseService::class)->syncFromWebhook($order, [
            'data' => [
                'payment' => [
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 1249,
                    'cf_payment_id' => 'cf_ref_456',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                ],
            ],
        ]);

        $referrer->refresh();

        $this->assertSame(
            $existingPremiumEndsAt->copy()->addDays(30)->toDateTimeString(),
            $referrer->premium_ends_at->toDateTimeString()
        );
        $this->assertSame(1, Referral::query()->whereKey($referral->id)->firstOrFail()->rewards()->where('reward_type', 'premium_days')->count());

        Carbon::setTestNow();
    }

    public function test_partner_commissions_use_fixed_half_yearly_and_yearly_amounts(): void
    {
        $partner = Partner::query()->create([
            'partner_uid' => 'VEX-PART-TEST001',
            'name' => 'Partner Test',
            'email' => 'partner.fixed@test.local',
            'phone_country_code' => '+91',
            'phone' => '9876543210',
            'normalized_phone' => '919876543210',
            'password' => 'secret123',
            'referral_code' => 'PARTNERFIX',
            'status' => 'approved',
            'fraud_status' => 'clean',
            'agreement_status' => 'signed',
            'kyc_status' => 'verified',
            'approved_at' => now(),
            'agreement_signed_at' => now(),
            'kyc_verified_at' => now(),
        ]);

        $halfYearlyUser = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
        ]);

        $yearlyUser = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
        ]);

        PartnerReferredUser::query()->create([
            'partner_id' => $partner->id,
            'user_id' => $halfYearlyUser->id,
            'referral_code' => $partner->referral_code,
            'status' => 'trial_pending',
            'eligible_for_lifetime_commission' => false,
            'attributed_at' => now(),
            'expires_at' => now()->addDays(30),
            'meta' => ['fraud_status' => 'clean'],
        ]);

        PartnerReferredUser::query()->create([
            'partner_id' => $partner->id,
            'user_id' => $yearlyUser->id,
            'referral_code' => $partner->referral_code,
            'status' => 'trial_pending',
            'eligible_for_lifetime_commission' => false,
            'attributed_at' => now(),
            'expires_at' => now()->addDays(30),
            'meta' => ['fraud_status' => 'clean'],
        ]);

        $halfYearlyPlan = PricingPlan::query()->create([
            'name' => 'Premium Half Yearly',
            'slug' => 'premium-half-yearly-partner-test',
            'plan_type' => 'premium',
            'billing_cycle' => 'custom',
            'price' => 699,
            'discount_price' => 699,
            'duration_days' => 180,
            'features' => ['AI Mentor'],
            'is_active' => true,
        ]);

        $yearlyPlan = PricingPlan::query()->create([
            'name' => 'Premium Yearly',
            'slug' => 'premium-yearly-partner-test',
            'plan_type' => 'premium',
            'billing_cycle' => 'yearly',
            'price' => 1249,
            'discount_price' => 1249,
            'duration_days' => 365,
            'features' => ['AI Mentor'],
            'is_active' => true,
        ]);

        $halfYearlyOrder = PaymentOrder::query()->create([
            'user_id' => $halfYearlyUser->id,
            'pricing_plan_id' => $halfYearlyPlan->id,
            'gateway' => 'cashfree',
            'order_id' => 'TESTPARTNERHALF123',
            'purchase_type' => 'subscription',
            'checkout_context' => 'website',
            'status' => 'checkout_ready',
            'currency' => 'INR',
            'amount' => 699,
            'expires_at' => now()->addMinutes(30),
            'meta' => ['purchase_name' => $halfYearlyPlan->name],
        ]);

        $yearlyOrder = PaymentOrder::query()->create([
            'user_id' => $yearlyUser->id,
            'pricing_plan_id' => $yearlyPlan->id,
            'gateway' => 'cashfree',
            'order_id' => 'TESTPARTNERYEAR123',
            'purchase_type' => 'subscription',
            'checkout_context' => 'website',
            'status' => 'checkout_ready',
            'currency' => 'INR',
            'amount' => 1249,
            'expires_at' => now()->addMinutes(30),
            'meta' => ['purchase_name' => $yearlyPlan->name],
        ]);

        app(UpgradePurchaseService::class)->syncFromWebhook($halfYearlyOrder, [
            'data' => [
                'payment' => [
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 699,
                    'cf_payment_id' => 'cf_partner_half_123',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                ],
            ],
        ]);

        app(UpgradePurchaseService::class)->syncFromWebhook($yearlyOrder, [
            'data' => [
                'payment' => [
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 1249,
                    'cf_payment_id' => 'cf_partner_year_123',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                ],
            ],
        ]);

        $partner->refresh();

        $this->assertDatabaseHas('partner_commissions', [
            'partner_id' => $partner->id,
            'user_id' => $halfYearlyUser->id,
            'commission_amount' => 65.00,
        ]);
        $this->assertDatabaseHas('partner_commissions', [
            'partner_id' => $partner->id,
            'user_id' => $yearlyUser->id,
            'commission_amount' => 150.00,
        ]);
        $this->assertSame('215.00', $partner->fresh()->pending_balance);
        $this->assertSame(2, PartnerCommission::query()->where('partner_id', $partner->id)->count());
    }
}
