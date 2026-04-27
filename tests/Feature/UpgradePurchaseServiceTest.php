<?php

namespace Tests\Feature;

use App\Models\AiCoinBalance;
use App\Models\AiCoinPack;
use App\Models\PaymentOrder;
use App\Models\PricingPlan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Payments\UpgradePurchaseService;
use App\Support\PlanType;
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
}
