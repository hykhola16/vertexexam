<?php

namespace Tests\Feature;

use App\Jobs\ProcessExternalTransactionReportJob;
use App\Models\AlternativeBillingIntent;
use App\Models\CashfreePaymentAttempt;
use App\Models\ExternalTransactionReport;
use App\Models\PaymentOrder;
use App\Models\PaymentTransaction;
use App\Models\PlayPurchase;
use App\Models\PricingPlan;
use App\Models\PurchaseTransaction;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminOrderWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_orders_page_lists_website_and_android_orders_together(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        $plan = PricingPlan::query()->create([
            'name' => 'Vertex Premium Monthly',
            'slug' => 'vertex-premium-monthly',
            'plan_type' => 'premium',
            'billing_cycle' => 'monthly',
            'price' => 129,
            'discount_price' => 129,
            'duration_days' => 30,
            'features' => ['Premium access'],
            'is_active' => true,
        ]);

        $order = PaymentOrder::query()->create([
            'user_id' => $student->id,
            'pricing_plan_id' => $plan->id,
            'gateway' => 'cashfree',
            'order_id' => 'WEB-ORDER-101',
            'cf_order_id' => 'CF-WEB-101',
            'purchase_type' => 'subscription',
            'status' => 'paid',
            'currency' => 'INR',
            'amount' => 129,
            'paid_amount' => 129,
            'paid_at' => now()->subMinutes(20),
        ]);

        PaymentTransaction::query()->create([
            'user_id' => $student->id,
            'payment_order_id' => $order->id,
            'pricing_plan_id' => $plan->id,
            'type' => 'subscription',
            'gateway' => 'cashfree',
            'amount' => 129,
            'currency' => 'INR',
            'payment_id' => 'PAY-WEB-101',
            'status' => 'paid',
            'paid_at' => now()->subMinutes(19),
        ]);

        PurchaseTransaction::query()->create([
            'user_id' => $student->id,
            'pricing_plan_id' => null,
            'purchase_type' => 'consumable',
            'source' => 'google_play',
            'package_name' => 'in.vertexexam.app',
            'product_id' => 'ai_coins_30_29',
            'purchase_token' => 'android-token-101',
            'order_id' => 'GPA.1234-5678-9012',
            'status' => 'granted',
            'purchase_state' => 'verified',
            'acknowledgement_state' => true,
            'consumed_state' => true,
            'auto_renewing' => false,
            'purchased_at' => now()->subMinutes(10),
            'last_verified_at' => now()->subMinutes(8),
        ]);

        PlayPurchase::query()->create([
            'user_id' => $student->id,
            'product_id' => 'ai_coins_30_29',
            'purchase_token' => 'android-token-101',
            'purchase_type' => 'consumable',
            'amount' => 29,
            'coins_added' => 30,
            'status' => 'granted',
            'acknowledged_at' => now()->subMinutes(9),
            'consumed_at' => now()->subMinutes(7),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Order ledger')
            ->assertSee($student->email)
            ->assertSee('WEB-ORDER-101')
            ->assertSee('PAY-WEB-101')
            ->assertSee('GPA.1234-5678-9012')
            ->assertSee('Vertex Premium Monthly')
            ->assertSee('30 AI Coins')
            ->assertSee('Android')
            ->assertSee('Website');
    }

    public function test_admin_orders_page_filters_by_source_and_status(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        PaymentOrder::query()->create([
            'user_id' => $student->id,
            'gateway' => 'cashfree',
            'order_id' => 'WEB-FAILED-202',
            'purchase_type' => 'subscription',
            'status' => 'failed',
            'currency' => 'INR',
            'amount' => 129,
        ]);

        PurchaseTransaction::query()->create([
            'user_id' => $student->id,
            'purchase_type' => 'subscription',
            'source' => 'google_play',
            'package_name' => 'in.vertexexam.app',
            'product_id' => 'premium_monthly_129',
            'purchase_token' => 'android-sub-202',
            'order_id' => 'GPA.2020-3030-4040',
            'status' => 'active',
            'purchase_state' => 'active',
            'acknowledgement_state' => true,
            'consumed_state' => false,
            'auto_renewing' => true,
            'purchased_at' => now()->subMinutes(4),
            'last_verified_at' => now()->subMinutes(2),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.orders.index', [
            'source' => 'android',
            'status' => 'completed',
        ]));

        $response
            ->assertOk()
            ->assertSee('GPA.2020-3030-4040')
            ->assertDontSee('WEB-FAILED-202');
    }

    public function test_admin_orders_page_still_loads_when_play_purchases_table_is_missing(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        PurchaseTransaction::query()->create([
            'user_id' => $student->id,
            'purchase_type' => 'consumable',
            'source' => 'google_play',
            'package_name' => 'in.vertexexam.app',
            'product_id' => 'ai_coins_30_29',
            'purchase_token' => 'android-token-no-ledger',
            'order_id' => 'GPA.9090-8080-7070',
            'status' => 'granted',
            'purchase_state' => 'verified',
            'acknowledgement_state' => true,
            'consumed_state' => true,
            'auto_renewing' => false,
            'purchased_at' => now()->subMinutes(5),
            'last_verified_at' => now()->subMinutes(3),
        ]);

        $schema = Schema::getFacadeRoot();

        Schema::shouldReceive('hasTable')
            ->andReturnUsing(static function (string $table) use ($schema): bool {
                return $table === 'play_purchases'
                    ? false
                    : $schema->hasTable($table);
            });

        $this->actingAs($admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Order ledger')
            ->assertSee('GPA.9090-8080-7070');
    }

    public function test_admin_can_retry_pending_alternative_billing_google_report_from_order_workspace(): void
    {
        Queue::fake();
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'state' => 'KARNATAKA',
        ]);

        $plan = PricingPlan::query()->create([
            'name' => 'Vertex Premium Half Yearly',
            'slug' => 'vertex-premium-half-yearly',
            'plan_type' => 'premium',
            'billing_cycle' => 'custom',
            'price' => 899,
            'discount_price' => 699,
            'duration_days' => 180,
            'features' => ['Premium access'],
            'is_active' => true,
        ]);

        $order = PaymentOrder::query()->create([
            'user_id' => $student->id,
            'pricing_plan_id' => $plan->id,
            'gateway' => 'cashfree',
            'order_id' => 'AB-ORDER-301',
            'cf_order_id' => 'CF-AB-301',
            'purchase_type' => 'subscription',
            'checkout_context' => 'android_user_choice',
            'status' => 'paid',
            'currency' => 'INR',
            'amount' => 699,
            'paid_amount' => 699,
            'paid_at' => now()->subMinutes(25),
            'public_id' => 'PAY-AB301',
        ]);

        $intent = AlternativeBillingIntent::query()->create([
            'public_id' => 'ABI-AB301',
            'user_id' => $student->id,
            'payment_order_id' => $order->id,
            'package_name' => 'in.vertexexam.app',
            'product_id' => 'premium_half_yearly',
            'purchase_type' => 'subscription',
            'external_transaction_token' => 'ext-token-admin-retry',
            'external_transaction_token_hash' => hash('sha256', 'ext-token-admin-retry'),
            'external_transaction_id' => 'vtx_ab_retry_301',
            'program' => 'USER_CHOICE_BILLING',
            'country_code' => 'IN',
            'currency' => 'INR',
            'expected_amount' => 699,
            'expected_pre_tax_amount' => 592.37,
            'expected_tax_amount' => 106.63,
            'tax_rate' => 0.18,
            'subscription_type' => 'PREPAID',
            'status' => 'paid_unreported',
            'authorized_at' => now()->subMinutes(24),
        ]);

        $order->forceFill([
            'alternative_billing_intent_id' => $intent->id,
        ])->save();

        CashfreePaymentAttempt::query()->create([
            'payment_order_id' => $order->id,
            'alternative_billing_intent_id' => $intent->id,
            'order_id' => $order->order_id,
            'cf_payment_id' => 'cfpay_admin_retry_301',
            'payment_status' => 'SUCCESS',
            'payment_amount' => 699,
            'payment_currency' => 'INR',
            'payment_message' => 'Paid',
            'is_captured' => true,
            'payment_time' => now()->subMinutes(25),
            'verified_at' => now()->subMinutes(24),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('AB-ORDER-301')
            ->assertSee('Retry Google Report');

        $this->actingAs($admin)
            ->post(route('admin.orders.alternative-billing.retry', $order))
            ->assertRedirect();

        $report = ExternalTransactionReport::query()
            ->where('payment_order_id', $order->id)
            ->where('type', 'create')
            ->first();

        $this->assertNotNull($report);
        $this->assertSame('pending', $report->status);
        $this->assertNotNull($report->next_retry_at);
        $this->assertSame('report_queued', $intent->fresh()->status);

        Queue::assertPushed(ProcessExternalTransactionReportJob::class, 1);
    }
}
