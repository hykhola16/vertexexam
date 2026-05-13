<?php

namespace Tests\Feature;

require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/aliases.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/Client.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/Service.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/Model.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/Collection.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient-services/autoload.php';

use App\Models\AiCoinBalance;
use App\Models\AiCoinPack;
use App\Models\PricingPlan;
use App\Models\PurchaseTransaction;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Payments\GooglePlayBillingService;
use App\Services\Payments\GooglePlayPublisherService;
use App\Support\PlanType;
use Carbon\Carbon;
use Google\Service\AndroidPublisher\ProductPurchase;
use Google\Service\AndroidPublisher\SubscriptionPurchase;
use Google\Service\AndroidPublisher\SubscriptionPurchaseLineItem;
use Google\Service\AndroidPublisher\SubscriptionPurchaseV2;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class GooglePlayBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_play_subscription_verification_unlocks_premium_after_server_confirmation(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
            'premium_ends_at' => null,
        ]);

        $plan = $this->resolveMappedPremiumPlan();

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')->once()->andReturn([
            'legacy' => $this->makeLegacySubscriptionPurchase(
                orderId: 'GPA.1111-2222-3333-44444..0',
                expiresAtIso: now()->addDays(30)->toIso8601String(),
                acknowledged: false,
                paymentState: 1,
                autoRenewing: true,
            ),
            'v2' => $this->makeV2SubscriptionPurchase(
                orderId: 'GPA.1111-2222-3333-44444..0',
                expiresAtIso: now()->addDays(30)->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
                acknowledged: false,
            ),
        ]);
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/mobile/google-play/verify', [
            'product_id' => 'premium_monthly_129',
            'purchase_token' => 'sub-token-1',
            'transaction_id' => 'GPA.1111-2222-3333-44444..0',
            'purchase_type' => 'subscription',
            'package_name' => 'in.vertexexam.app',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('result.purchase_type', 'subscription')
            ->assertJsonPath('result.premium_active', true)
            ->assertJsonPath('result.should_consume', false)
            ->assertJsonPath('result.acknowledged', false);

        $user->refresh();

        $this->assertSame(PlanType::PREMIUM, $user->plan_type);
        $this->assertNotNull($user->premium_ends_at);
        $this->assertDatabaseHas('purchase_transactions', [
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'product_id' => 'premium_monthly_129',
            'purchase_token' => 'sub-token-1',
            'status' => 'active',
            'acknowledgement_state' => 0,
        ]);
        $this->assertDatabaseHas('play_purchases', [
            'user_id' => $user->id,
            'product_id' => 'premium_monthly_129',
            'purchase_token' => 'sub-token-1',
            'purchase_type' => 'subscription',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'status' => 'active',
        ]);
        $this->assertSame(60, (int) AiCoinBalance::query()->where('user_id', $user->id)->value('balance'));
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $user->id,
            'type' => 'subscription_bonus',
            'coins' => 60,
            'direction' => 'credit',
        ]);
    }

    public function test_google_play_coin_purchase_is_idempotent_and_can_be_finalized_without_double_credit(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
        ]);

        $pack = AiCoinPack::query()->where('slug', 'play-ai-30')->firstOrFail();

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifyProduct')->twice()->andReturn(
            $this->makeProductPurchase(
                orderId: 'GPA.5555-6666-7777-88888',
                acknowledged: false,
                consumed: false,
                purchaseState: 0,
            ),
            $this->makeProductPurchase(
                orderId: 'GPA.5555-6666-7777-88888',
                acknowledged: true,
                consumed: true,
                purchaseState: 0,
            ),
        );
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        Sanctum::actingAs($user);

        $payload = [
            'product_id' => 'ai_coins_30_29',
            'purchase_token' => 'coin-token-1',
            'transaction_id' => 'GPA.5555-6666-7777-88888',
            'purchase_type' => 'consumable',
            'package_name' => 'in.vertexexam.app',
        ];

        $this->postJson('/api/mobile/google-play/verify', $payload)
            ->assertOk()
            ->assertJsonPath('result.purchase_type', 'consumable')
            ->assertJsonPath('result.coins_added', $pack->totalCoins())
            ->assertJsonPath('result.should_consume', true)
            ->assertJsonPath('result.consumed', false);

        $this->postJson('/api/mobile/google-play/finalize', [
            'product_id' => 'ai_coins_30_29',
            'purchase_token' => 'coin-token-1',
            'purchase_type' => 'consumable',
            'package_name' => 'in.vertexexam.app',
            'acknowledged' => true,
            'consumed' => true,
        ])->assertOk()
            ->assertJsonPath('result.consumed', true);

        $this->postJson('/api/mobile/google-play/verify', $payload)
            ->assertOk()
            ->assertJsonPath('result.purchase_type', 'consumable')
            ->assertJsonPath('result.coins_added', 0)
            ->assertJsonPath('result.already_processed', true)
            ->assertJsonPath('result.should_consume', false);

        $balance = AiCoinBalance::query()->where('user_id', $user->id)->first();

        $this->assertNotNull($balance);
        $this->assertSame($pack->totalCoins(), (int) $balance->balance);
        $this->assertSame(1, WalletTransaction::query()->where('user_id', $user->id)->where('type', 'coin_purchase')->count());
        $this->assertDatabaseHas('purchase_transactions', [
            'user_id' => $user->id,
            'product_id' => 'ai_coins_30_29',
            'purchase_token' => 'coin-token-1',
            'status' => 'granted',
            'consumed_state' => 1,
        ]);
        $this->assertDatabaseHas('play_purchases', [
            'user_id' => $user->id,
            'product_id' => 'ai_coins_30_29',
            'purchase_token' => 'coin-token-1',
            'purchase_type' => 'consumable',
            'coins_added' => $pack->totalCoins(),
            'status' => 'granted',
        ]);
        $this->assertDatabaseHas('ai_coin_transactions', [
            'user_id' => $user->id,
            'ai_coin_pack_id' => $pack->id,
            'purchase_token' => 'coin-token-1',
            'coins' => $pack->totalCoins(),
            'status' => 'granted',
        ]);
    }

    public function test_google_play_verification_uses_server_confirmed_values_even_if_client_payload_is_stale(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
            'premium_ends_at' => null,
        ]);

        $plan = $this->resolveMappedPremiumPlan();

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->twice()->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')->once()->with(
            'in.vertexexam.app',
            'premium_monthly_129',
            'sub-token-stale-payload',
        )->andReturn([
            'legacy' => $this->makeLegacySubscriptionPurchase(
                orderId: 'GPA.2222-3333-4444-55555..0',
                expiresAtIso: now()->addDays(30)->toIso8601String(),
                acknowledged: true,
                paymentState: 1,
                autoRenewing: true,
            ),
            'v2' => $this->makeV2SubscriptionPurchase(
                orderId: 'GPA.2222-3333-4444-55555..0',
                expiresAtIso: now()->addDays(30)->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
                acknowledged: true,
            ),
        ]);
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/google-play/verify', [
            'product_id' => 'premium_monthly_129',
            'purchase_token' => 'sub-token-stale-payload',
            'transaction_id' => 'client-side-old-order-id',
            'purchase_type' => 'subscription',
            'package_name' => 'com.stale.client.package',
        ])->assertStatus(422);

        $this->postJson('/api/mobile/google-play/verify', [
            'product_id' => 'premium_monthly_129',
            'purchase_token' => 'sub-token-stale-payload',
            'transaction_id' => 'client-side-old-order-id',
            'purchase_type' => 'subscription',
            'package_name' => 'in.vertexexam.app',
        ])
            ->assertOk()
            ->assertJsonPath('result.purchase_type', 'subscription')
            ->assertJsonPath('result.order_id', 'GPA.2222-3333-4444-55555..0')
            ->assertJsonPath('result.premium_active', true);

        $user->refresh();

        $this->assertSame(PlanType::PREMIUM, $user->plan_type);
        $this->assertDatabaseHas('purchase_transactions', [
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'product_id' => 'premium_monthly_129',
            'purchase_token' => 'sub-token-stale-payload',
            'order_id' => 'GPA.2222-3333-4444-55555..0',
            'status' => 'active',
        ]);

        $transaction = PurchaseTransaction::query()->where('purchase_token', 'sub-token-stale-payload')->firstOrFail();
        $this->assertSame('client-side-old-order-id', data_get($transaction->meta, 'client_order_id'));
        $this->assertTrue((bool) data_get($transaction->meta, 'client_order_id_mismatch'));
    }

    public function test_refresh_linked_purchases_preserves_premium_during_grace_period(): void
    {
        $plan = $this->resolveMappedPremiumPlan();

        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::PREMIUM,
            'premium_ends_at' => now()->addDays(5),
        ]);

        $transaction = PurchaseTransaction::query()->create([
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'purchase_type' => 'subscription',
            'source' => 'google_play',
            'package_name' => 'in.vertexexam.app',
            'product_id' => 'premium_monthly_129',
            'purchase_token' => 'sub-token-grace',
            'order_id' => 'GPA.9999-0000-1111-22222..2',
            'status' => 'active',
            'purchase_state' => 'active',
            'payment_state' => '1',
            'acknowledgement_state' => true,
            'consumed_state' => false,
            'auto_renewing' => true,
            'purchased_at' => now()->subDays(25),
            'expiry_at' => now()->addDays(5),
            'last_verified_at' => now()->subHour(),
        ]);

        Subscription::query()->create([
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'status' => 'active',
            'plan_type' => PlanType::PREMIUM,
            'billing_cycle' => 'monthly',
            'exam_ids' => [],
            'starts_at' => now()->subDays(25),
            'ends_at' => now()->addDays(5),
            'amount_paid' => 129,
            'meta' => [
                'source' => 'google_play',
                'google_play_purchase_transaction_id' => $transaction->id,
            ],
        ]);

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')->once()->with(
            'in.vertexexam.app',
            'premium_monthly_129',
            'sub-token-grace',
        )->andReturn([
            'legacy' => $this->makeLegacySubscriptionPurchase(
                orderId: 'GPA.9999-0000-1111-22222..2',
                expiresAtIso: now()->addDays(5)->toIso8601String(),
                acknowledged: true,
                paymentState: 1,
                autoRenewing: true,
            ),
            'v2' => $this->makeV2SubscriptionPurchase(
                orderId: 'GPA.9999-0000-1111-22222..3',
                expiresAtIso: now()->addDays(5)->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_IN_GRACE_PERIOD,
                acknowledged: true,
            ),
        ]);
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        app(GooglePlayBillingService::class)->refreshLinkedPurchases($user, true);

        $transaction->refresh();
        $subscription = Subscription::query()->where('user_id', $user->id)->latest('id')->first();
        $user->refresh();

        $this->assertSame('in_grace_period', $transaction->status);
        $this->assertSame('in_grace_period', $subscription?->status);
        $this->assertSame(PlanType::PREMIUM, $user->plan_type);
        $this->assertTrue((bool) $user->premium_ends_at?->isFuture());
        $this->assertSame(60, (int) AiCoinBalance::query()->where('user_id', $user->id)->value('balance'));
        $this->assertSame(1, WalletTransaction::query()->where('user_id', $user->id)->where('type', 'subscription_bonus')->count());
    }

    protected function makeLegacySubscriptionPurchase(
        string $orderId,
        string $expiresAtIso,
        bool $acknowledged,
        int $paymentState,
        bool $autoRenewing,
    ): SubscriptionPurchase {
        $purchase = new SubscriptionPurchase();
        $purchase->setOrderId($orderId);
        $purchase->setExpiryTimeMillis((string) Carbon::parse($expiresAtIso)->getTimestampMs());
        $purchase->setAcknowledgementState($acknowledged ? 1 : 0);
        $purchase->setPaymentState($paymentState);
        $purchase->setAutoRenewing($autoRenewing);
        $purchase->setStartTimeMillis((string) now()->subDay()->getTimestampMs());

        return $purchase;
    }

    protected function makeV2SubscriptionPurchase(
        string $orderId,
        string $expiresAtIso,
        string $state,
        bool $acknowledged,
    ): SubscriptionPurchaseV2 {
        $lineItem = new SubscriptionPurchaseLineItem();
        $lineItem->setExpiryTime($expiresAtIso);
        $lineItem->setLatestSuccessfulOrderId($orderId);

        $purchase = new SubscriptionPurchaseV2();
        $purchase->setLatestOrderId($orderId);
        $purchase->setLineItems([$lineItem]);
        $purchase->setStartTime(now()->subDay()->toIso8601String());
        $purchase->setSubscriptionState($state);
        $purchase->setAcknowledgementState(
            $acknowledged
                ? SubscriptionPurchaseV2::ACKNOWLEDGEMENT_STATE_ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED
                : SubscriptionPurchaseV2::ACKNOWLEDGEMENT_STATE_ACKNOWLEDGEMENT_STATE_PENDING
        );

        return $purchase;
    }

    protected function makeProductPurchase(
        string $orderId,
        bool $acknowledged,
        bool $consumed,
        int $purchaseState,
    ): ProductPurchase {
        $purchase = new ProductPurchase();
        $purchase->setOrderId($orderId);
        $purchase->setAcknowledgementState($acknowledged ? 1 : 0);
        $purchase->setConsumptionState($consumed ? 1 : 0);
        $purchase->setPurchaseState($purchaseState);
        $purchase->setPurchaseTimeMillis((string) now()->getTimestampMs());

        return $purchase;
    }

    protected function resolveMappedPremiumPlan(): PricingPlan
    {
        return PricingPlan::query()->firstOrCreate(
            ['slug' => 'premium-30-day-pack'],
            [
                'name' => 'VertexExam Premium Monthly',
                'plan_type' => PlanType::PREMIUM,
                'billing_cycle' => 'monthly',
                'price' => 129,
                'discount_price' => 129,
                'duration_days' => 30,
                'features' => ['AI Mentor'],
                'is_active' => true,
            ]
        );
    }
}
