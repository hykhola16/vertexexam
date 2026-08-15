<?php

namespace Tests\Feature;

use App\Jobs\ProcessExternalTransactionReportJob;
use App\Models\AlternativeBillingIntent;
use App\Models\CashfreePaymentAttempt;
use App\Models\ExternalTransactionReport;
use App\Models\PaymentOrder;
use App\Models\PricingPlan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\AlternativeBillingService;
use App\Services\Payments\GooglePlayExternalTransactionsService;
use App\Services\Payments\GooglePlayPublisherService;
use App\Support\PlanType;
use Google\Service\AndroidPublisher\ExternalTransaction;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class AlternativeBillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('alternative_billing.enabled', true);
        config()->set('alternative_billing.countries', ['IN']);
        config()->set('alternative_billing.tax.default_rate', 0.18);
        config()->set('services.cashfree.enabled', true);
        config()->set('services.cashfree.app_id', 'cashfree-app-id');
        config()->set('services.cashfree.secret_key', 'cashfree-secret');
        config()->set('services.cashfree.webhook_secret', 'cashfree-webhook-secret');
        config()->set('services.cashfree.environment', 'sandbox');
        config()->set('services.cashfree.notify_url', 'https://vertex.example/payments/cashfree/webhook');
        config()->set('services.cashfree.mobile_return_url', 'vertexexam://cashfree-return');

        $this->withoutMiddleware(VerifyCsrfToken::class);

        PricingPlan::query()->updateOrCreate(
            ['slug' => 'premium-half-yearly-pack'],
            [
                'name' => 'Premium Half Yearly',
                'plan_type' => PlanType::PREMIUM,
                'billing_cycle' => 'custom',
                'price' => 899,
                'discount_price' => 399,
                'duration_days' => 180,
                'features' => ['Premium access'],
                'is_active' => true,
            ]
        );
    }

    public function test_alternative_billing_intent_requires_authentication(): void
    {
        $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-auth',
        ])->assertUnauthorized();
    }

    public function test_student_bootstrap_exposes_server_configured_alternative_billing_flags(): void
    {
        $user = $this->makeStudent();
        Sanctum::actingAs($user);

        $this->getJson('/api/student/bootstrap')
            ->assertOk()
            ->assertJsonPath('platform.billing.alternative_billing.server_configured', true)
            ->assertJsonPath('platform.billing.alternative_billing.enabled', true)
            ->assertJsonPath('platform.billing.alternative_billing.requested_program', 'BILLING_CHOICE')
            ->assertJsonPath('platform.billing.alternative_billing.package_name', 'in.vertexexam.app');
    }

    public function test_alternative_billing_intent_creates_cashfree_order_and_encrypts_token(): void
    {
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => 'cf_order_1001',
                'payment_session_id' => 'payment_session_1001',
            ], 200),
        ]);

        $user = $this->makeStudent();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-create-1',
            'base_plan_id' => 'half-yearly-auto',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('result.intent.product_id', 'premium_half_yearly')
            ->assertJsonPath('result.order.payment_session_id', 'payment_session_1001');

        $intent = AlternativeBillingIntent::query()->firstOrFail();
        $order = PaymentOrder::query()->firstOrFail();

        $this->assertNotSame('ext-token-create-1', $intent->getRawOriginal('external_transaction_token'));
        $this->assertSame(hash('sha256', 'ext-token-create-1'), $intent->external_transaction_token_hash);
        $this->assertSame($order->id, $intent->payment_order_id);
        $this->assertSame($intent->id, $order->alternative_billing_intent_id);
        $this->assertSame('android_user_choice', $order->checkout_context);
        $this->assertSame('PREPAID', $intent->subscription_type);
        $this->assertSame(399.0, (float) $order->amount);
        $this->assertSame(399.0, (float) $intent->expected_amount);
        $this->assertSame('cashfree_order_created', $intent->status);
    }

    public function test_alternative_billing_intent_does_not_require_profile_state(): void
    {
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => 'cf_order_1001b',
                'payment_session_id' => 'payment_session_1001b',
            ], 200),
        ]);

        $user = $this->makeStudent();
        $user->forceFill(['state' => null])->save();
        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-create-without-state',
            'base_plan_id' => 'half-yearly-auto',
        ])
            ->assertOk()
            ->assertJsonPath('result.intent.country_code', 'IN')
            ->assertJsonPath('result.intent.currency', 'INR');
    }

    public function test_duplicate_external_transaction_token_is_rejected(): void
    {
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => 'cf_order_1002',
                'payment_session_id' => 'payment_session_1002',
            ], 200),
        ]);

        $user = $this->makeStudent();
        Sanctum::actingAs($user);

        $payload = [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-duplicate',
            'base_plan_id' => 'half-yearly-auto',
        ];

        $this->postJson('/api/mobile/alternative-billing/intents', $payload)->assertOk();

        $this->postJson('/api/mobile/alternative-billing/intents', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['external_transaction_token']);
    }

    public function test_configured_base_plan_id_must_match_allowed_product_configuration(): void
    {
        config()->set('google_play.products.premium_half_yearly.allowed_base_plan_ids', ['half-yearly-auto']);
        config()->set('google_play.products.premium_half_yearly.allowed_offer_ids', ['launch-offer']);

        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => 'cf_order_1002b',
                'payment_session_id' => 'payment_session_1002b',
            ], 200),
        ]);

        $user = $this->makeStudent();
        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-invalid-plan',
            'base_plan_id' => 'wrong-plan',
            'offer_id' => 'launch-offer',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['base_plan_id']);

        $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-invalid-offer',
            'base_plan_id' => 'half-yearly-auto',
            'offer_id' => 'wrong-offer',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['offer_id']);
    }

    public function test_verified_success_webhook_activates_entitlement_once_and_queues_google_report(): void
    {
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => 'cf_order_1003',
                'payment_session_id' => 'payment_session_1003',
            ], 200),
            'https://sandbox.cashfree.com/pg/orders/*/payments' => Http::response([
                [
                    'cf_payment_id' => 'cfpay_success_1003',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 399,
                    'payment_currency' => 'INR',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                    'is_captured' => true,
                ],
            ], 200),
        ]);

        Queue::fake();

        $user = $this->makeStudent();
        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-success-1',
            'base_plan_id' => 'half-yearly-auto',
        ])->assertOk();

        $order = PaymentOrder::query()->firstOrFail();

        $payload = [
            'data' => [
                'order' => ['order_id' => $order->order_id],
                'payment' => [
                    'order_id' => $order->order_id,
                    'cf_payment_id' => 'cfpay_success_1003',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 399,
                    'payment_currency' => 'INR',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                    'is_captured' => true,
                ],
            ],
        ];

        $this->postJson('/payments/cashfree/webhook', $payload, $this->cashfreeWebhookHeaders($payload))
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $order->refresh();
        $user->refresh();

        $this->assertSame('paid', $order->status);
        $this->assertSame(PlanType::PREMIUM, $user->plan_type);
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'pricing_plan_id' => $order->pricing_plan_id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('cashfree_payment_attempts', [
            'payment_order_id' => $order->id,
            'cf_payment_id' => 'cfpay_success_1003',
            'payment_status' => 'SUCCESS',
        ]);
        $this->assertDatabaseHas('external_transaction_reports', [
            'payment_order_id' => $order->id,
            'type' => 'create',
            'status' => 'pending',
        ]);

        Queue::assertPushed(ProcessExternalTransactionReportJob::class, 1);

        $this->postJson('/payments/cashfree/webhook', $payload, $this->cashfreeWebhookHeaders($payload))
            ->assertOk();

        $this->assertSame(1, Subscription::query()->where('user_id', $user->id)->count());
        $this->assertSame(1, CashfreePaymentAttempt::query()->where('cf_payment_id', 'cfpay_success_1003')->count());
        $this->assertSame(1, ExternalTransactionReport::query()->where('payment_order_id', $order->id)->where('type', 'create')->count());
    }

    public function test_cashfree_webhook_rejects_stale_signed_requests(): void
    {
        $user = $this->makeStudent();
        $order = PaymentOrder::query()->create([
            'user_id' => $user->id,
            'pricing_plan_id' => PricingPlan::query()->firstOrFail()->id,
            'gateway' => 'cashfree',
            'order_id' => 'VTXAPP_STALE_WEBHOOK_001',
            'purchase_type' => 'subscription',
            'checkout_context' => 'android_user_choice',
            'status' => 'checkout_ready',
            'currency' => 'INR',
            'amount' => 399,
            'expires_at' => now()->addMinutes(30),
            'public_id' => 'PAY-STALE001',
        ]);

        $payload = [
            'data' => [
                'order' => ['order_id' => $order->order_id],
                'payment' => [
                    'order_id' => $order->order_id,
                    'cf_payment_id' => 'cfpay_stale_1006',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 399,
                    'payment_currency' => 'INR',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                    'is_captured' => true,
                ],
            ],
        ];

        $this->postJson('/payments/cashfree/webhook', $payload, $this->cashfreeWebhookHeaders($payload, now()->subMinutes(10)->timestamp))
            ->assertStatus(400)
            ->assertJsonPath('status', 'invalid_signature');
    }

    public function test_failed_attempt_does_not_block_later_success_and_google_report_can_be_marked_reported(): void
    {
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => 'cf_order_1004',
                'payment_session_id' => 'payment_session_1004',
            ], 200),
            'https://sandbox.cashfree.com/pg/orders/*/payments' => Http::response([
                [
                    'cf_payment_id' => 'cfpay_success_1004',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 399,
                    'payment_currency' => 'INR',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                    'is_captured' => true,
                ],
            ], 200),
        ]);

        Queue::fake();

        $user = $this->makeStudent();
        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-success-2',
            'base_plan_id' => 'half-yearly-auto',
        ])->assertOk();

        $order = PaymentOrder::query()->firstOrFail();

        $failedPayload = [
            'data' => [
                'order' => ['order_id' => $order->order_id],
                'payment' => [
                    'order_id' => $order->order_id,
                    'cf_payment_id' => 'cfpay_failed_1004',
                    'payment_status' => 'FAILED',
                    'payment_amount' => 399,
                    'payment_currency' => 'INR',
                    'payment_message' => 'Failed',
                    'payment_time' => now()->toIso8601String(),
                ],
            ],
        ];

        $this->postJson('/payments/cashfree/webhook', $failedPayload, $this->cashfreeWebhookHeaders($failedPayload))
            ->assertOk();

        $this->assertDatabaseMissing('subscriptions', [
            'user_id' => $user->id,
            'pricing_plan_id' => $order->pricing_plan_id,
        ]);

        $successPayload = [
            'data' => [
                'order' => ['order_id' => $order->order_id],
                'payment' => [
                    'order_id' => $order->order_id,
                    'cf_payment_id' => 'cfpay_success_1004',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 399,
                    'payment_currency' => 'INR',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                    'is_captured' => true,
                ],
            ],
        ];

        $this->postJson('/payments/cashfree/webhook', $successPayload, $this->cashfreeWebhookHeaders($successPayload))
            ->assertOk();

        $report = ExternalTransactionReport::query()->where('payment_order_id', $order->id)->where('type', 'create')->firstOrFail();

        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('createExternalTransaction')
            ->once()
            ->andReturn(new ExternalTransaction);
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        app(GooglePlayExternalTransactionsService::class)->processReport($report);

        $report->refresh();
        $order->refresh();

        $this->assertSame('reported', $report->status);
        $this->assertNotNull($report->reported_at);
        $this->assertSame('reported', $order->alternativeBillingIntent->fresh()->status);
        $this->assertSame(2, CashfreePaymentAttempt::query()->where('payment_order_id', $order->id)->count());
    }

    public function test_google_report_normalizes_indian_state_before_reporting(): void
    {
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => 'cf_order_1004b',
                'payment_session_id' => 'payment_session_1004b',
            ], 200),
            'https://sandbox.cashfree.com/pg/orders/*/payments' => Http::response([
                [
                    'cf_payment_id' => 'cfpay_success_1004b',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 399,
                    'payment_currency' => 'INR',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                    'is_captured' => true,
                ],
            ], 200),
        ]);

        Queue::fake();

        $user = $this->makeStudent();
        $user->forceFill(['state' => 'UP'])->save();
        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-success-2b',
            'base_plan_id' => 'half-yearly-auto',
        ])->assertOk();

        $order = PaymentOrder::query()->firstOrFail();
        $successPayload = [
            'data' => [
                'order' => ['order_id' => $order->order_id],
                'payment' => [
                    'order_id' => $order->order_id,
                    'cf_payment_id' => 'cfpay_success_1004b',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 399,
                    'payment_currency' => 'INR',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                    'is_captured' => true,
                ],
            ],
        ];

        $this->postJson('/payments/cashfree/webhook', $successPayload, $this->cashfreeWebhookHeaders($successPayload))
            ->assertOk();

        $report = ExternalTransactionReport::query()
            ->where('payment_order_id', $order->id)
            ->where('type', 'create')
            ->firstOrFail();

        $capturedAdministrativeArea = null;
        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('createExternalTransaction')
            ->once()
            ->withArgs(function (string $packageName, string $externalTransactionId, ExternalTransaction $request) use (&$capturedAdministrativeArea): bool {
                $capturedAdministrativeArea = $request->getUserTaxAddress()?->getAdministrativeArea();

                return $packageName === 'in.vertexexam.app'
                    && $externalTransactionId !== '';
            })
            ->andReturn(new ExternalTransaction);
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        app(GooglePlayExternalTransactionsService::class)->processReport($report);

        $report->refresh();

        $this->assertSame('UTTAR PRADESH', $capturedAdministrativeArea);
        $this->assertSame('reported', $report->status);
    }

    public function test_google_report_succeeds_without_student_state(): void
    {
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => 'cf_order_1004d',
                'payment_session_id' => 'payment_session_1004d',
            ], 200),
            'https://sandbox.cashfree.com/pg/orders/*/payments' => Http::response([
                [
                    'cf_payment_id' => 'cfpay_success_1004d',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 399,
                    'payment_currency' => 'INR',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                    'is_captured' => true,
                ],
            ], 200),
        ]);

        Queue::fake();

        $user = $this->makeStudent();
        $user->forceFill(['state' => null])->save();
        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-success-2d',
            'base_plan_id' => 'half-yearly-auto',
        ])->assertOk();

        $order = PaymentOrder::query()->firstOrFail();
        $successPayload = [
            'data' => [
                'order' => ['order_id' => $order->order_id],
                'payment' => [
                    'order_id' => $order->order_id,
                    'cf_payment_id' => 'cfpay_success_1004d',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 399,
                    'payment_currency' => 'INR',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                    'is_captured' => true,
                ],
            ],
        ];

        $this->postJson('/payments/cashfree/webhook', $successPayload, $this->cashfreeWebhookHeaders($successPayload))
            ->assertOk();

        $report = ExternalTransactionReport::query()
            ->where('payment_order_id', $order->id)
            ->where('type', 'create')
            ->firstOrFail();

        $capturedAdministrativeArea = '__unset__';
        $publisher = Mockery::mock(GooglePlayPublisherService::class);
        $publisher->shouldReceive('createExternalTransaction')
            ->once()
            ->withArgs(function (string $packageName, string $externalTransactionId, ExternalTransaction $request) use (&$capturedAdministrativeArea): bool {
                $capturedAdministrativeArea = $request->getUserTaxAddress()?->getAdministrativeArea();

                return $packageName === 'in.vertexexam.app'
                    && $externalTransactionId !== ''
                    && $request->getUserTaxAddress()?->getRegionCode() === 'IN';
            })
            ->andReturn(new ExternalTransaction);
        $this->app->instance(GooglePlayPublisherService::class, $publisher);

        app(GooglePlayExternalTransactionsService::class)->processReport($report);

        $report->refresh();

        $this->assertNull($capturedAdministrativeArea);
        $this->assertSame('reported', $report->status);
    }

    public function test_dispatch_due_reports_recovers_stale_processing_reports_before_requeueing(): void
    {
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => 'cf_order_1004c',
                'payment_session_id' => 'payment_session_1004c',
            ], 200),
            'https://sandbox.cashfree.com/pg/orders/*/payments' => Http::response([
                [
                    'cf_payment_id' => 'cfpay_success_1004c',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 399,
                    'payment_currency' => 'INR',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                    'is_captured' => true,
                ],
            ], 200),
        ]);

        Queue::fake();

        $user = $this->makeStudent();
        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-success-2c',
            'base_plan_id' => 'half-yearly-auto',
        ])->assertOk();

        $order = PaymentOrder::query()->firstOrFail();
        $successPayload = [
            'data' => [
                'order' => ['order_id' => $order->order_id],
                'payment' => [
                    'order_id' => $order->order_id,
                    'cf_payment_id' => 'cfpay_success_1004c',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 399,
                    'payment_currency' => 'INR',
                    'payment_message' => 'Paid',
                    'payment_time' => now()->toIso8601String(),
                    'is_captured' => true,
                ],
            ],
        ];

        $this->postJson('/payments/cashfree/webhook', $successPayload, $this->cashfreeWebhookHeaders($successPayload))
            ->assertOk();

        $report = ExternalTransactionReport::query()
            ->where('payment_order_id', $order->id)
            ->where('type', 'create')
            ->firstOrFail();

        $report->forceFill([
            'status' => 'processing',
            'updated_at' => now()->subMinutes(45),
        ])->save();

        Queue::fake();

        $processed = app(AlternativeBillingService::class)->dispatchDueReports();

        $report->refresh();
        $intent = $order->alternativeBillingIntent->fresh();

        $this->assertSame(1, $processed);
        $this->assertSame('pending', $report->status);
        $this->assertSame('stale_processing_recovered', $report->error_code);
        $this->assertNotNull($report->next_retry_at);
        $this->assertSame('report_queued', $intent?->status);
        Queue::assertPushed(ProcessExternalTransactionReportJob::class, 1);
    }

    public function test_order_status_endpoint_is_scoped_to_the_authenticated_student(): void
    {
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'cf_order_id' => 'cf_order_1005',
                'payment_session_id' => 'payment_session_1005',
            ], 200),
        ]);

        $owner = $this->makeStudent();
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-status-owner',
            'base_plan_id' => 'half-yearly-auto',
        ])->assertOk();

        $publicId = (string) $response->json('result.order.public_id');

        $this->getJson('/api/mobile/alternative-billing/orders/'.$publicId.'/status')
            ->assertOk()
            ->assertJsonPath('result.order.public_id', $publicId);

        Sanctum::actingAs($this->makeStudent());

        $this->getJson('/api/mobile/alternative-billing/orders/'.$publicId.'/status')
            ->assertNotFound();
    }

    public function test_subscription_alternative_billing_rejects_missing_base_plan_id(): void
    {
        $user = $this->makeStudent();
        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-missing-base-plan',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['base_plan_id']);
    }

    public function test_subscription_alternative_billing_rejects_offer_when_product_allows_no_offers(): void
    {
        $user = $this->makeStudent();
        Sanctum::actingAs($user);

        $this->postJson('/api/mobile/alternative-billing/intents', [
            'product_id' => 'premium_half_yearly',
            'package_name' => 'in.vertexexam.app',
            'external_transaction_token' => 'ext-token-unexpected-offer',
            'base_plan_id' => 'half-yearly-auto',
            'offer_id' => 'unexpected-offer',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['offer_id']);
    }
    public function test_external_transaction_report_job_uses_unique_lock_key(): void
    {
        $job = new ProcessExternalTransactionReportJob(42);

        $this->assertSame('external-report-42', $job->uniqueId());
        $this->assertSame(1800, $job->uniqueFor);
    }

    protected function makeStudent(): User
    {
        static $sequence = 0;
        $sequence++;

        return User::factory()->create([
            'status' => 'active',
            'plan_type' => PlanType::FREE,
            'state' => 'KARNATAKA',
            'phone_country_code' => '+91',
            'phone' => '987654'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
        ]);
    }

    protected function cashfreeWebhookHeaders(array $payload, ?int $timestamp = null): array
    {
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $timestamp = $timestamp ?? now()->timestamp;
        $signature = base64_encode(hash_hmac(
            'sha256',
            $timestamp.$raw,
            (string) config('services.cashfree.webhook_secret'),
            true
        ));

        return [
            'x-webhook-timestamp' => (string) $timestamp,
            'x-webhook-signature' => $signature,
            'Content-Type' => 'application/json',
        ];
    }
}
