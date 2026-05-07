<?php

namespace Tests\Feature;

use App\Models\AiCoinBalance;
use App\Models\AiCoinPack;
use App\Models\PaymentOrder;
use App\Models\PricingPlan;
use App\Models\Referral;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Payments\UpgradePurchaseService;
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
        $this->assertInstanceOf(Subscription::class, Subscription::query()->first());
    }

    public function test_featured_website_monthly_plan_grants_bonus_coins_once(): void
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

        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $user->id,
            'type' => 'subscription_bonus',
            'reference_type' => PaymentOrder::class,
            'reference_id' => $order->id,
            'coins' => 60,
        ]);
        $this->assertSame(1, WalletTransaction::query()->where('user_id', $user->id)->where('type', 'subscription_bonus')->count());
        $this->assertSame(60, (int) AiCoinBalance::query()->where('user_id', $user->id)->value('balance'));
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
            'name' => 'Premium Monthly',
            'slug' => 'premium-monthly-referral',
            'plan_type' => 'premium',
            'billing_cycle' => 'monthly',
            'price' => 99,
            'discount_price' => 99,
            'duration_days' => 30,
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
            'amount' => 99,
            'expires_at' => now()->addMinutes(30),
            'meta' => ['purchase_name' => $plan->name],
        ]);

        app(UpgradePurchaseService::class)->syncFromWebhook($order, [
            'data' => [
                'payment' => [
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 99,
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
        $this->assertTrue($referrer->premium_ends_at->between(now()->addDays(6), now()->addDays(8)));
        $this->assertNotNull($referral->premium_converted_at);
        $this->assertDatabaseHas('referral_rewards', [
            'referral_id' => $referral->id,
            'reward_type' => 'premium_days',
            'value' => 7,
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
            'slug' => 'premium-yearly-referral',
            'plan_type' => 'premium',
            'billing_cycle' => 'yearly',
            'price' => 999,
            'discount_price' => 999,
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
            'amount' => 999,
            'expires_at' => now()->addMinutes(30),
            'meta' => ['purchase_name' => $plan->name],
        ]);

        app(UpgradePurchaseService::class)->syncFromWebhook($order, [
            'data' => [
                'payment' => [
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 999,
                    'cf_payment_id' => 'cf_ref_456',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                ],
            ],
        ]);

        $referrer->refresh();

        $this->assertSame(
            $existingPremiumEndsAt->copy()->addDays(7)->toDateTimeString(),
            $referrer->premium_ends_at->toDateTimeString()
        );
        $this->assertSame(1, Referral::query()->whereKey($referral->id)->firstOrFail()->rewards()->where('reward_type', 'premium_days')->count());

        Carbon::setTestNow();
    }
}
