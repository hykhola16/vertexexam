<?php

namespace Tests\Feature;

require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/aliases.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/Client.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/Service.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/Model.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/Collection.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient-services/autoload.php';

use App\Models\PlayPurchase;
use App\Models\AiCoinBalance;
use App\Models\PricingPlan;
use App\Models\PurchaseTransaction;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Payments\GooglePlayPublisherService;
use App\Support\PlanType;
use Carbon\Carbon;
use Google\Service\AndroidPublisher\AutoRenewingPlan;
use Google\Service\AndroidPublisher\PrepaidPlan;
use Google\Service\AndroidPublisher\SubscriptionPurchaseLineItem;
use Google\Service\AndroidPublisher\SubscriptionPurchaseV2;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class GooglePlayBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_half_yearly_prepaid_verification_acknowledges_and_activates_exact_google_expiry(): void
    {
        $user = $this->makeStudent();
        $plan = $this->createPremiumPlan('premium-half-yearly-pack', 'Half Yearly Plan', 'custom', 899, 699, 180);
        $expiry = now()->addDays(180)->startOfSecond();

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')
            ->once()
            ->with('in.vertexexam.app', 'premium_half_yearly', 'sub-token-half-prepaid')
            ->andReturn($this->makeV2SubscriptionPurchase(
                productId: 'premium_half_yearly',
                orderId: 'GPA.1000-2000-3000-40000',
                expiresAtIso: $expiry->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
                acknowledged: false,
                prepaid: true,
            ));
        $publisher->shouldReceive('acknowledgeSubscription')
            ->once()
            ->with('in.vertexexam.app', 'premium_half_yearly', 'sub-token-half-prepaid');
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/mobile/google-play/verify', [
            'product_id' => 'premium_half_yearly',
            'purchase_token' => 'sub-token-half-prepaid',
            'purchase_type' => 'subscription',
            'transaction_id' => 'client-order-half',
            'package_name' => 'in.vertexexam.app',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('result.purchase_type', 'subscription')
            ->assertJsonPath('result.plan_type', 'half_yearly')
            ->assertJsonPath('result.premium_active', true)
            ->assertJsonPath('result.acknowledged', true)
            ->assertJsonPath('result.status', 'active')
            ->assertJsonPath('result.premium_ends_at', $expiry->toIso8601String());

        $user->refresh();

        $this->assertSame(PlanType::PREMIUM, $user->plan_type);
        $this->assertTrue($user->premium_ends_at?->equalTo($expiry));
        $this->assertDatabaseHas('purchase_transactions', [
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'product_id' => 'premium_half_yearly',
            'plan_type' => 'half_yearly',
            'purchase_token' => 'sub-token-half-prepaid',
            'status' => 'active',
            'subscription_state' => SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
            'acknowledgement_state' => 1,
            'is_test_purchase' => 0,
        ]);
        $this->assertDatabaseHas('play_purchases', [
            'user_id' => $user->id,
            'product_id' => 'premium_half_yearly',
            'purchase_token' => 'sub-token-half-prepaid',
            'purchase_type' => 'subscription',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $user->id,
            'type' => 'subscription_bonus',
            'coins' => 50,
            'direction' => 'credit',
            'reference_type' => PurchaseTransaction::class,
            'reference_id' => PurchaseTransaction::query()->where('purchase_token', 'sub-token-half-prepaid')->value('id'),
        ]);
        $this->assertSame(50, (int) AiCoinBalance::query()->where('user_id', $user->id)->value('balance'));
        $this->assertSame(0, WalletTransaction::query()->where('user_id', $user->id)->where('type', 'vini_monthly_refill')->count());

        $transaction = PurchaseTransaction::query()->where('purchase_token', 'sub-token-half-prepaid')->firstOrFail();
        $this->assertSame(hash('sha256', 'sub-token-half-prepaid'), $transaction->purchase_token_hash);
    }

    public function test_yearly_auto_renewing_verification_skips_ack_when_already_acknowledged(): void
    {
        $user = $this->makeStudent();
        $plan = $this->createPremiumPlan('premium-1-year-pack', 'Yearly Plan', 'yearly', 1499, 1249, 365);
        $expiry = now()->addDays(365)->startOfSecond();

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')
            ->once()
            ->with('in.vertexexam.app', 'premium_yearly', 'sub-token-yearly-auto')
            ->andReturn($this->makeV2SubscriptionPurchase(
                productId: 'premium_yearly',
                orderId: 'GPA.2000-3000-4000-50000',
                expiresAtIso: $expiry->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
                acknowledged: true,
                autoRenewing: true,
            ));
        $publisher->shouldNotReceive('acknowledgeSubscription');
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/mobile/google-play/verify', [
            'product_id' => 'premium_yearly',
            'purchase_token' => 'sub-token-yearly-auto',
            'purchase_type' => 'subscription',
            'package_name' => 'in.vertexexam.app',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('result.plan_type', 'yearly')
            ->assertJsonPath('result.acknowledged', true)
            ->assertJsonPath('result.status', 'active')
            ->assertJsonPath('result.premium_ends_at', $expiry->toIso8601String());

        $this->assertDatabaseHas('purchase_transactions', [
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'product_id' => 'premium_yearly',
            'plan_type' => 'yearly',
            'purchase_token' => 'sub-token-yearly-auto',
            'auto_renewing' => 1,
            'acknowledgement_state' => 1,
        ]);
    }

    public function test_expired_subscription_does_not_activate_premium_and_is_recorded(): void
    {
        $user = $this->makeStudent();
        $this->createPremiumPlan('premium-half-yearly-pack', 'Half Yearly Plan', 'custom', 899, 699, 180);
        $expiry = now()->subDay()->startOfSecond();

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')
            ->once()
            ->andReturn($this->makeV2SubscriptionPurchase(
                productId: 'premium_half_yearly',
                orderId: 'GPA.3000-4000-5000-60000',
                expiresAtIso: $expiry->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_EXPIRED,
                acknowledged: true,
                prepaid: true,
            ));
        $publisher->shouldNotReceive('acknowledgeSubscription');
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/google-play/verify', [
            'product_id' => 'premium_half_yearly',
            'purchase_token' => 'sub-token-expired',
            'purchase_type' => 'subscription',
            'package_name' => 'in.vertexexam.app',
        ])
            ->assertOk()
            ->assertJsonPath('result.status', 'expired')
            ->assertJsonPath('result.premium_active', false)
            ->assertJsonPath('result.acknowledged', true);

        $user->refresh();

        $this->assertSame(PlanType::FREE, $user->plan_type);
        $this->assertNull($user->premium_ends_at);
        $this->assertDatabaseHas('purchase_transactions', [
            'user_id' => $user->id,
            'product_id' => 'premium_half_yearly',
            'purchase_token' => 'sub-token-expired',
            'status' => 'expired',
        ]);
    }

    public function test_duplicate_restore_with_same_token_is_idempotent(): void
    {
        $user = $this->makeStudent();
        $this->createPremiumPlan('premium-half-yearly-pack', 'Half Yearly Plan', 'custom', 899, 699, 180);
        $expiry = now()->addDays(180)->startOfSecond();

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')
            ->twice()
            ->with('in.vertexexam.app', 'premium_half_yearly', 'sub-token-duplicate')
            ->andReturn($this->makeV2SubscriptionPurchase(
                productId: 'premium_half_yearly',
                orderId: 'GPA.4000-5000-6000-70000',
                expiresAtIso: $expiry->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
                acknowledged: true,
                prepaid: true,
            ));
        $publisher->shouldNotReceive('acknowledgeSubscription');
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/google-play/verify', [
            'product_id' => 'premium_half_yearly',
            'purchase_token' => 'sub-token-duplicate',
            'purchase_type' => 'subscription',
            'package_name' => 'in.vertexexam.app',
        ])->assertOk();

        $this->postJson('/api/mobile/google-play/verify', [
            'product_id' => 'premium_half_yearly',
            'purchase_token' => 'sub-token-duplicate',
            'purchase_type' => 'subscription',
            'package_name' => 'in.vertexexam.app',
        ])
            ->assertOk()
            ->assertJsonPath('result.already_processed', true)
            ->assertJsonPath('result.restored', true)
            ->assertJsonPath('result.premium_ends_at', $expiry->toIso8601String());

        $this->assertSame(1, PurchaseTransaction::query()->where('purchase_token', 'sub-token-duplicate')->count());
        $this->assertSame(1, PlayPurchase::query()->where('purchase_token', 'sub-token-duplicate')->count());
    }

    public function test_newer_verified_top_up_updates_entitlement_but_older_restore_does_not_reduce_it(): void
    {
        $user = $this->makeStudent();
        $this->createPremiumPlan('premium-half-yearly-pack', 'Half Yearly Plan', 'custom', 899, 699, 180);
        $olderExpiry = now()->addDays(180)->startOfSecond();
        $newerExpiry = now()->addDays(240)->startOfSecond();

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')
            ->once()
            ->with('in.vertexexam.app', 'premium_half_yearly', 'sub-token-old')
            ->andReturn($this->makeV2SubscriptionPurchase(
                productId: 'premium_half_yearly',
                orderId: 'GPA.5000-6000-7000-80000',
                expiresAtIso: $olderExpiry->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
                acknowledged: true,
                prepaid: true,
            ));
        $publisher->shouldReceive('verifySubscription')
            ->once()
            ->with('in.vertexexam.app', 'premium_half_yearly', 'sub-token-new')
            ->andReturn($this->makeV2SubscriptionPurchase(
                productId: 'premium_half_yearly',
                orderId: 'GPA.5000-6000-7000-80001',
                expiresAtIso: $newerExpiry->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
                acknowledged: true,
                prepaid: true,
                linkedPurchaseToken: 'sub-token-old',
            ));
        $publisher->shouldReceive('verifySubscription')
            ->once()
            ->with('in.vertexexam.app', 'premium_half_yearly', 'sub-token-old')
            ->andReturn($this->makeV2SubscriptionPurchase(
                productId: 'premium_half_yearly',
                orderId: 'GPA.5000-6000-7000-80000',
                expiresAtIso: $olderExpiry->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
                acknowledged: true,
                prepaid: true,
            ));
        $publisher->shouldNotReceive('acknowledgeSubscription');
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        Sanctum::actingAs($user);

        foreach (['sub-token-old', 'sub-token-new', 'sub-token-old'] as $token) {
            $this->postJson('/api/mobile/google-play/verify', [
                'product_id' => 'premium_half_yearly',
                'purchase_token' => $token,
                'purchase_type' => 'subscription',
                'package_name' => 'in.vertexexam.app',
            ])->assertOk();
        }

        $user->refresh();

        $this->assertTrue($user->premium_ends_at?->equalTo($newerExpiry));
        $this->assertSame(2, PurchaseTransaction::query()->where('product_id', 'premium_half_yearly')->count());
        $this->assertDatabaseHas('purchase_transactions', [
            'purchase_token' => 'sub-token-new',
            'linked_purchase_token_hash' => hash('sha256', 'sub-token-old'),
        ]);
    }

    public function test_pending_subscription_is_recorded_without_granting_premium(): void
    {
        $user = $this->makeStudent();
        $this->createPremiumPlan('premium-yearly-pack-pending', 'Yearly Plan Pending', 'yearly', 1499, 1249, 365, productSlug: 'premium-1-year-pack');
        $expiry = now()->addDays(365)->startOfSecond();

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')
            ->once()
            ->andReturn($this->makeV2SubscriptionPurchase(
                productId: 'premium_yearly',
                orderId: 'GPA.6000-7000-8000-90000',
                expiresAtIso: $expiry->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_PENDING,
                acknowledged: false,
                autoRenewing: true,
            ));
        $publisher->shouldNotReceive('acknowledgeSubscription');
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/google-play/verify', [
            'product_id' => 'premium_yearly',
            'purchase_token' => 'sub-token-pending',
            'purchase_type' => 'subscription',
            'package_name' => 'in.vertexexam.app',
        ])
            ->assertOk()
            ->assertJsonPath('result.status', 'pending')
            ->assertJsonPath('result.premium_active', false)
            ->assertJsonPath('result.acknowledged', false);

        $user->refresh();

        $this->assertSame(PlanType::FREE, $user->plan_type);
        $this->assertNull($user->premium_ends_at);
        $this->assertDatabaseHas('purchase_transactions', [
            'purchase_token' => 'sub-token-pending',
            'status' => 'pending',
            'acknowledgement_state' => 0,
        ]);
    }

    public function test_google_response_without_matching_line_item_is_rejected(): void
    {
        $user = $this->makeStudent();
        $this->createPremiumPlan('premium-half-yearly-pack', 'Half Yearly Plan', 'custom', 899, 699, 180);
        $expiry = now()->addDays(365)->startOfSecond();

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')
            ->once()
            ->andReturn($this->makeV2SubscriptionPurchase(
                productId: 'premium_yearly',
                orderId: 'GPA.7000-8000-9000-10000',
                expiresAtIso: $expiry->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
                acknowledged: true,
                autoRenewing: true,
            ));
        $publisher->shouldNotReceive('acknowledgeSubscription');
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/google-play/verify', [
            'product_id' => 'premium_half_yearly',
            'purchase_token' => 'sub-token-mismatch',
            'purchase_type' => 'subscription',
            'package_name' => 'in.vertexexam.app',
        ])
            ->assertStatus(422)
            ->assertJsonPath('category', 'product_mismatch');
    }

    public function test_google_subscription_invalid_argument_returns_safe_error(): void
    {
        $user = $this->makeStudent();
        $this->createPremiumPlan('premium-half-yearly-pack', 'Half Yearly Plan', 'custom', 899, 699, 180);

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')
            ->once()
            ->andThrow(new GoogleServiceException(
                'subscription invalid',
                400,
                null,
                [['reason' => 'subscriptionInvalidArgument']]
            ));
        $publisher->shouldNotReceive('acknowledgeSubscription');
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/google-play/verify', [
            'product_id' => 'premium_half_yearly',
            'purchase_token' => 'sub-token-invalid',
            'purchase_type' => 'subscription',
            'package_name' => 'in.vertexexam.app',
        ])
            ->assertStatus(422)
            ->assertJsonPath('category', 'subscription_invalid')
            ->assertJsonPath('message', 'We could not verify this Google Play purchase yet. Please try Restore Purchases again shortly.');
    }

    public function test_verify_endpoint_accepts_camel_case_mobile_aliases(): void
    {
        $user = $this->makeStudent();
        $this->createPremiumPlan('premium-1-year-pack', 'Yearly Plan', 'yearly', 1499, 1249, 365);
        $expiry = now()->addDays(365)->startOfSecond();

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')
            ->once()
            ->with('in.vertexexam.app', 'premium_yearly', 'sub-token-camel')
            ->andReturn($this->makeV2SubscriptionPurchase(
                productId: 'premium_yearly',
                orderId: 'GPA.8000-9000-1000-11000',
                expiresAtIso: $expiry->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
                acknowledged: true,
                autoRenewing: true,
            ));
        $publisher->shouldNotReceive('acknowledgeSubscription');
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/google-play/verify', [
            'productId' => 'premium_yearly',
            'purchaseToken' => 'sub-token-camel',
            'purchaseType' => 'subscription',
            'transactionId' => 'client-order-camel',
            'packageName' => 'in.vertexexam.app',
        ])
            ->assertOk()
            ->assertJsonPath('result.plan_type', 'yearly')
            ->assertJsonPath('result.premium_ends_at', $expiry->toIso8601String());
    }

    protected function makeStudent(): User
    {
        return User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
            'premium_ends_at' => null,
        ]);
    }

    protected function createPremiumPlan(
        string $slug,
        string $name,
        string $billingCycle,
        int $price,
        int $discountPrice,
        int $durationDays,
        ?string $productSlug = null,
    ): PricingPlan {
        return PricingPlan::query()->updateOrCreate(
            ['slug' => $productSlug ?: $slug],
            [
                'name' => $name,
                'plan_type' => PlanType::PREMIUM,
                'billing_cycle' => $billingCycle,
                'price' => $price,
                'discount_price' => $discountPrice,
                'duration_days' => $durationDays,
                'features' => ['Premium access'],
                'is_active' => true,
            ]
        );
    }

    protected function makeV2SubscriptionPurchase(
        string $productId,
        string $orderId,
        string $expiresAtIso,
        string $state,
        bool $acknowledged,
        bool $prepaid = false,
        bool $autoRenewing = false,
        ?string $linkedPurchaseToken = null,
    ): SubscriptionPurchaseV2 {
        $lineItem = new SubscriptionPurchaseLineItem();
        $lineItem->setProductId($productId);
        $lineItem->setExpiryTime($expiresAtIso);
        $lineItem->setLatestSuccessfulOrderId($orderId);

        if ($prepaid) {
            $lineItem->setPrepaidPlan(new PrepaidPlan());
        }

        if ($autoRenewing) {
            $lineItem->setAutoRenewingPlan(new AutoRenewingPlan());
        }

        $purchase = new SubscriptionPurchaseV2();
        $purchase->setLatestOrderId($orderId);
        $purchase->setLineItems([$lineItem]);
        $purchase->setStartTime(now()->subDay()->startOfSecond()->toIso8601String());
        $purchase->setSubscriptionState($state);
        $purchase->setAcknowledgementState(
            $acknowledged
                ? SubscriptionPurchaseV2::ACKNOWLEDGEMENT_STATE_ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED
                : SubscriptionPurchaseV2::ACKNOWLEDGEMENT_STATE_ACKNOWLEDGEMENT_STATE_PENDING
        );

        if ($linkedPurchaseToken) {
            $purchase->setLinkedPurchaseToken($linkedPurchaseToken);
        }

        return $purchase;
    }
}
