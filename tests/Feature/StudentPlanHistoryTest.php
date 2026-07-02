<?php

namespace Tests\Feature;

use App\Models\PaymentOrder;
use App\Models\PaymentTransaction;
use App\Models\PurchaseTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentPlanHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_history_requires_authentication(): void
    {
        $this->getJson('/api/student/plan-history')
            ->assertUnauthorized();
    }

    public function test_plan_history_returns_only_authenticated_users_transactions(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $order = PaymentOrder::query()->create([
            'user_id' => $user->id,
            'gateway' => 'cashfree',
            'order_id' => 'VTXCF_USER_001',
            'cf_order_id' => 'CF_ORDER_001',
            'purchase_type' => 'subscription',
            'checkout_context' => 'website',
            'status' => 'paid',
            'currency' => 'INR',
            'amount' => 599,
            'paid_amount' => 599,
            'payment_reference' => 'CF_99887766',
            'paid_at' => now()->subDays(5),
            'meta' => ['checkout_entry' => 'website'],
        ]);

        PaymentTransaction::query()->create([
            'user_id' => $user->id,
            'payment_order_id' => $order->id,
            'type' => 'subscription',
            'gateway' => 'cashfree',
            'amount' => 599,
            'currency' => 'INR',
            'payment_id' => 'CF_99887766',
            'status' => 'success',
            'paid_at' => now()->subDays(5),
            'meta' => ['checkout_entry' => 'website'],
        ]);

        $otherOrder = PaymentOrder::query()->create([
            'user_id' => $otherUser->id,
            'gateway' => 'cashfree',
            'order_id' => 'VTXCF_OTHER_001',
            'cf_order_id' => 'CF_ORDER_002',
            'purchase_type' => 'subscription',
            'checkout_context' => 'website',
            'status' => 'paid',
            'currency' => 'INR',
            'amount' => 699,
            'paid_amount' => 699,
            'payment_reference' => 'CF_11223344',
            'paid_at' => now()->subDays(4),
            'meta' => ['checkout_entry' => 'website'],
        ]);

        PaymentTransaction::query()->create([
            'user_id' => $otherUser->id,
            'payment_order_id' => $otherOrder->id,
            'type' => 'subscription',
            'gateway' => 'cashfree',
            'amount' => 699,
            'currency' => 'INR',
            'payment_id' => 'CF_11223344',
            'status' => 'success',
            'paid_at' => now()->subDays(4),
            'meta' => ['checkout_entry' => 'website'],
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/student/plan-history?months=12&per_page=50');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('website', $response->json('data.0.channel'));
        $this->assertSame('cashfree', $response->json('data.0.provider'));
        $this->assertStringNotContainsString('CF_11223344', json_encode($response->json(), JSON_THROW_ON_ERROR));
    }

    public function test_plan_history_masks_sensitive_fields_and_detects_android_cashfree_channel(): void
    {
        $user = User::factory()->create();

        $androidWebsiteOrder = PaymentOrder::query()->create([
            'user_id' => $user->id,
            'gateway' => 'cashfree',
            'order_id' => 'VTXCF_ANDROID_001',
            'cf_order_id' => 'CF_ORDER_ANDROID_001',
            'purchase_type' => 'subscription',
            'checkout_context' => 'android',
            'status' => 'paid',
            'currency' => 'INR',
            'amount' => 1249,
            'paid_amount' => 1249,
            'payment_reference' => 'CF_12345678',
            'paid_at' => now()->subDays(3),
            'meta' => ['checkout_entry' => 'android'],
        ]);

        PaymentTransaction::query()->create([
            'user_id' => $user->id,
            'payment_order_id' => $androidWebsiteOrder->id,
            'type' => 'subscription',
            'gateway' => 'cashfree',
            'amount' => 1249,
            'currency' => 'INR',
            'payment_id' => 'CF_12345678',
            'status' => 'success',
            'paid_at' => now()->subDays(3),
            'meta' => ['checkout_entry' => 'android'],
        ]);

        PurchaseTransaction::query()->create([
            'user_id' => $user->id,
            'purchase_type' => 'subscription',
            'source' => 'google_play',
            'package_name' => 'in.vertexexam.app',
            'product_id' => 'premium_yearly',
            'purchase_token' => 'super-secret-purchase-token',
            'purchase_token_hash' => hash('sha256', 'super-secret-purchase-token'),
            'order_id' => 'GPA.3344-5566-7788-9900',
            'status' => 'active',
            'purchased_at' => now()->subDays(2),
            'expiry_at' => now()->addMonths(10),
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/student/plan-history?months=12&per_page=50');

        $response->assertOk();

        $items = collect($response->json('data'));
        $androidCashfree = $items->firstWhere('provider', 'cashfree');
        $googlePlay = $items->firstWhere('provider', 'google_play');

        $this->assertNotNull($androidCashfree);
        $this->assertSame('android', $androidCashfree['channel']);
        $this->assertSame('CF_****5678', $androidCashfree['order_reference']);

        $this->assertNotNull($googlePlay);
        $this->assertSame('android', $googlePlay['channel']);
        $this->assertSame('GPA.****9900', $googlePlay['order_reference']);
        $this->assertArrayHasKey('formatted_amount', $googlePlay);

        $json = json_encode($response->json(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('super-secret-purchase-token', $json);
    }
}
