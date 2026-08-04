<?php

namespace Tests\Feature;

require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/aliases.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/Client.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/Service.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/Model.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient/src/Collection.php';
require_once dirname(__DIR__, 2).'/vendor/google/apiclient-services/autoload.php';

use App\Models\PricingPlan;
use App\Models\PurchaseTransaction;
use App\Models\User;
use App\Services\Payments\GooglePlayPublisherService;
use App\Support\PlanType;
use Google\Service\AndroidPublisher\AutoRenewingPlan;
use Google\Service\AndroidPublisher\SubscriptionPurchaseLineItem;
use Google\Service\AndroidPublisher\SubscriptionPurchaseV2;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class GooglePlayRtdnWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_rtdn_webhook_refreshes_existing_google_play_subscription_expiry(): void
    {
        config()->set('google_play.rtdn.auth_token', 'rtdn-secret');

        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::PREMIUM,
            'premium_ends_at' => now()->addDays(30)->startOfSecond(),
        ]);

        $plan = PricingPlan::query()->updateOrCreate(
            ['slug' => 'premium-1-year-pack'],
            [
                'name' => 'Yearly Plan',
                'plan_type' => PlanType::PREMIUM,
                'billing_cycle' => 'yearly',
                'price' => 599,
                'discount_price' => 599,
                'duration_days' => 365,
                'features' => ['Premium access'],
                'is_active' => true,
            ]
        );

        $oldExpiry = now()->addDays(30)->startOfSecond();
        $newExpiry = now()->addDays(365)->startOfSecond();

        PurchaseTransaction::query()->create([
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'purchase_type' => 'subscription',
            'source' => 'google_play',
            'package_name' => 'in.vertexexam.app',
            'product_id' => 'premium_yearly',
            'plan_type' => 'yearly',
            'purchase_token' => 'rtdn-renew-token',
            'purchase_token_hash' => hash('sha256', 'rtdn-renew-token'),
            'order_id' => 'GPA.1111-2222-3333-44444',
            'status' => 'active',
            'purchase_state' => 'active',
            'subscription_state' => SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
            'acknowledgement_state' => true,
            'acknowledgement_status' => 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED',
            'auto_renewing' => true,
            'purchased_at' => now()->subDay(),
            'expiry_at' => $oldExpiry,
            'last_verified_at' => now()->subDay(),
            'meta' => [],
        ]);

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('packageName')->andReturn('in.vertexexam.app');
        $publisher->shouldReceive('verifySubscription')
            ->once()
            ->with('in.vertexexam.app', 'premium_yearly', 'rtdn-renew-token')
            ->andReturn($this->makeV2SubscriptionPurchase(
                productId: 'premium_yearly',
                orderId: 'GPA.1111-2222-3333-55555',
                expiresAtIso: $newExpiry->toIso8601String(),
                state: SubscriptionPurchaseV2::SUBSCRIPTION_STATE_SUBSCRIPTION_STATE_ACTIVE,
                acknowledged: true,
            ));
        $publisher->shouldNotReceive('acknowledgeSubscription');
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        $payload = $this->makePubSubPayload([
            'packageName' => 'in.vertexexam.app',
            'eventTimeMillis' => (string) now()->getTimestampMs(),
            'subscriptionNotification' => [
                'version' => '1.0',
                'notificationType' => 2,
                'purchaseToken' => 'rtdn-renew-token',
                'subscriptionId' => 'premium_yearly',
            ],
        ]);

        $this->postJson('/api/webhooks/google-play/rtdn', $payload, [
            'Authorization' => 'Bearer rtdn-secret',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'processed')
            ->assertJsonPath('processed', true)
            ->assertJsonPath('notification_type', 'SUBSCRIPTION_RENEWED');

        $user->refresh();

        $this->assertTrue($user->premium_ends_at?->equalTo($newExpiry));
        $this->assertDatabaseHas('purchase_transactions', [
            'purchase_token' => 'rtdn-renew-token',
            'order_id' => 'GPA.1111-2222-3333-55555',
        ]);
    }

    public function test_rtdn_webhook_accepts_unknown_tokens_without_failing(): void
    {
        config()->set('google_play.rtdn.auth_token', 'rtdn-secret');

        $payload = $this->makePubSubPayload([
            'packageName' => 'in.vertexexam.app',
            'eventTimeMillis' => (string) now()->getTimestampMs(),
            'subscriptionNotification' => [
                'version' => '1.0',
                'notificationType' => 4,
                'purchaseToken' => 'missing-token',
                'subscriptionId' => 'premium_monthly_129',
            ],
        ]);

        $this->postJson('/api/webhooks/google-play/rtdn', $payload, [
            'Authorization' => 'Bearer rtdn-secret',
        ])
            ->assertAccepted()
            ->assertJsonPath('status', 'processed')
            ->assertJsonPath('processed', false)
            ->assertJsonPath('reason', 'purchase_not_linked');
    }

    public function test_monthly_google_play_product_uses_prepaid_external_reporting_mode(): void
    {
        $this->assertSame('PREPAID', config('google_play.products.premium_monthly_129.external_subscription_type'));
        $this->assertSame(99, config('google_play.products.premium_monthly_129.price'));
        $this->assertSame(399, config('google_play.products.premium_half_yearly.price'));
        $this->assertSame(599, config('google_play.products.premium_yearly.price'));
    }

    protected function makePubSubPayload(array $payload): array
    {
        return [
            'message' => [
                'messageId' => 'pubsub-message-1',
                'data' => base64_encode(json_encode($payload, JSON_THROW_ON_ERROR)),
            ],
            'subscription' => 'projects/test-project/subscriptions/google-play-rtdn',
        ];
    }

    protected function makeV2SubscriptionPurchase(
        string $productId,
        string $orderId,
        string $expiresAtIso,
        string $state,
        bool $acknowledged,
    ): SubscriptionPurchaseV2 {
        $lineItem = new SubscriptionPurchaseLineItem();
        $lineItem->setProductId($productId);
        $lineItem->setExpiryTime($expiresAtIso);
        $lineItem->setLatestSuccessfulOrderId($orderId);
        $lineItem->setAutoRenewingPlan(new AutoRenewingPlan());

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

        return $purchase;
    }
}
