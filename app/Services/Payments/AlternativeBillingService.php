<?php

namespace App\Services\Payments;

use App\Jobs\ProcessExternalTransactionReportJob;
use App\Models\AlternativeBillingIntent;
use App\Models\CashfreePaymentAttempt;
use App\Models\ExternalTransactionReport;
use App\Models\PaymentOrder;
use App\Models\PricingPlan;
use App\Models\User;
use App\Services\PartnerPricingService;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AlternativeBillingService
{
    public function __construct(
        protected UpgradePurchaseService $purchaseService,
        protected CashfreeService $cashfreeService,
        protected AlternativeBillingTaxService $taxService,
        protected PartnerPricingService $partnerPricingService,
    ) {}

    public function createIntentAndOrder(User $user, array $payload): array
    {
        $this->assertFeatureAvailable($user, $payload);
        $countryCode = 'IN';
        $currency = 'INR';

        $productId = trim((string) $payload['product_id']);
        $productConfig = $this->productConfig($productId);
        $this->assertEligiblePlanSelection($productConfig, $payload);
        $plan = $this->resolvePricingPlan($productConfig);
        $token = trim((string) $payload['external_transaction_token']);
        $tokenHash = $this->hashToken($token);
        $pricingState = $this->partnerPricingService->pricingStateForUser($user);
        $pricing = $this->partnerPricingService->websitePriceForPlan($plan, $pricingState);
        $expectedAmount = (float) ($pricing['final_amount'] ?? ($plan->discount_price ?? $plan->price));

        if ($expectedAmount <= 0) {
            throw ValidationException::withMessages([
                'product_id' => 'The selected alternative billing product does not have a valid amount.',
            ]);
        }

        if (AlternativeBillingIntent::query()->where('external_transaction_token_hash', $tokenHash)->exists()) {
            throw ValidationException::withMessages([
                'external_transaction_token' => 'This Google alternative billing token was already used.',
            ]);
        }

        $tax = $this->taxService->breakdown($expectedAmount, null, $currency);

        $intent = AlternativeBillingIntent::query()->create([
            'user_id' => $user->id,
            'package_name' => $this->expectedPackageName(),
            'product_id' => $productId,
            'base_plan_id' => $this->nullableString($payload['base_plan_id'] ?? null),
            'offer_id' => $this->nullableString($payload['offer_id'] ?? null),
            'purchase_type' => (string) $productConfig['type'],
            'external_transaction_token' => $token,
            'external_transaction_token_hash' => $tokenHash,
            'external_transaction_id' => $this->generateExternalTransactionId(),
            'program' => (string) config('alternative_billing.program', 'BILLING_CHOICE'),
            'country_code' => $countryCode,
            'currency' => $currency,
            'expected_amount' => $tax['amount'],
            'expected_pre_tax_amount' => $tax['pre_tax_amount'],
            'expected_tax_amount' => $tax['tax_amount'],
            'tax_rate' => $tax['tax_rate'],
            'subscription_type' => strtoupper(trim((string) ($productConfig['external_subscription_type'] ?? 'PREPAID'))),
            'status' => 'initiated',
            'token_expires_at' => now()->addHours(24),
            'order_expires_at' => now()->addMinutes(30),
            'metadata' => array_filter([
                'pricing_plan_slug' => $plan->slug,
                'pricing_rule' => $pricing['rule'] ?? null,
                'pricing_label' => $pricing['label'] ?? null,
                'partner_referral_code' => $pricing['referral_code'] ?? null,
                'partner_id' => $pricing['partner_id'] ?? null,
                'platform' => 'android',
            ], fn ($value) => $value !== null && $value !== ''),
        ]);

        $context = [
            'checkout_context' => 'android_user_choice',
            'platform' => 'android',
            'return_url' => config('services.cashfree.mobile_return_url'),
            'effective_amount' => $expectedAmount,
            'pricing_rule' => $pricing['rule'] ?? 'catalog_price',
            'pricing_label' => $pricing['label'] ?? 'Alternative billing price',
            'pricing_source' => $pricing['source'] ?? 'default_discount',
            'pricing_base_amount' => $pricing['base_amount'] ?? ($plan->discount_price ?? $plan->price),
            'pricing_standard_amount' => $pricing['standard_amount'] ?? ($plan->discount_price ?? $plan->price),
            'pricing_referral_amount' => $pricing['referral_amount'] ?? ($plan->discount_price ?? $plan->price),
            'pricing_savings_amount' => $pricing['savings_amount'] ?? 0,
            'partner_referral_code' => $pricing['referral_code'] ?? null,
            'partner_id' => $pricing['partner_id'] ?? null,
            'partner_pricing_state' => $pricing['state'] ?? null,
            'google_play_product_id' => $productId,
            'google_play_base_plan_id' => $intent->base_plan_id,
            'google_play_offer_id' => $intent->offer_id,
            'alternative_billing_public_id' => $intent->public_id,
        ];

        $paymentOrder = $this->purchaseService->createOrderForPlan($user, $plan, $context);
        $paymentOrder->forceFill([
            'alternative_billing_intent_id' => $intent->id,
            'meta' => array_merge((array) ($paymentOrder->meta ?? []), [
                'alternative_billing_public_id' => $intent->public_id,
                'google_play_product_id' => $productId,
                'google_play_base_plan_id' => $intent->base_plan_id,
                'google_play_offer_id' => $intent->offer_id,
            ]),
        ])->save();

        $intent->forceFill([
            'payment_order_id' => $paymentOrder->id,
        ])->save();

        try {
            $gatewayOrder = $this->cashfreeService->createOrder(
                $paymentOrder->fresh(['pricingPlan', 'aiCoinPack']),
                $user,
                config('services.cashfree.mobile_return_url'),
                $this->notifyUrl(),
                [
                    'idempotency_key' => 'ab-'.$intent->public_id,
                    'tags' => [
                        'source' => 'android_user_choice',
                        'intent_public_id' => $intent->public_id,
                    ],
                ]
            );
        } catch (\Throwable $exception) {
            $intent->forceFill([
                'status' => 'failed',
                'last_error_code' => class_basename($exception),
                'last_error_message' => $exception->getMessage(),
            ])->save();

            throw $exception;
        }

        $paymentOrder->forceFill([
            'cf_order_id' => Arr::get($gatewayOrder, 'cf_order_id'),
            'payment_session_id' => Arr::get($gatewayOrder, 'payment_session_id'),
            'status' => 'checkout_ready',
            'gateway_response' => $gatewayOrder,
            'expires_at' => now()->addMinutes(30),
        ])->save();

        $this->purchaseService->markStatus($paymentOrder, 'checkout_ready');

        $intent->forceFill([
            'status' => 'cashfree_order_created',
            'order_expires_at' => $paymentOrder->expires_at,
            'metadata' => array_merge((array) ($intent->metadata ?? []), [
                'payment_order_public_id' => $paymentOrder->public_id,
                'cashfree_order_id' => $paymentOrder->order_id,
            ]),
        ])->save();

        return $this->intentResponse($intent->fresh(), $paymentOrder->fresh());
    }

    public function orderStatus(User $user, string $publicId): array
    {
        $paymentOrder = PaymentOrder::query()
            ->with([
                'alternativeBillingIntent.reports',
                'alternativeBillingIntent.paymentAttempts',
                'pricingPlan',
                'paymentTransaction',
            ])
            ->where('public_id', $publicId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        if (! $paymentOrder->alternative_billing_intent_id) {
            throw ValidationException::withMessages([
                'order' => 'This order is not an alternative billing order.',
            ]);
        }

        $intent = $paymentOrder->alternativeBillingIntent;
        $latestAttempt = $intent?->paymentAttempts?->sortByDesc('id')->first();
        $createReport = $intent?->reports?->where('type', 'create')->sortByDesc('id')->first();
        $refundReport = $intent?->reports?->whereIn('type', ['full_refund', 'partial_refund'])->sortByDesc('id')->first();

        return [
            'order' => [
                'public_id' => $paymentOrder->public_id,
                'status' => $paymentOrder->status,
                'amount' => round((float) $paymentOrder->amount, 2),
                'currency' => $paymentOrder->currency ?: 'INR',
                'paid_at' => optional($paymentOrder->paid_at)->toIso8601String(),
                'expires_at' => optional($paymentOrder->expires_at)->toIso8601String(),
                'payment_message' => $paymentOrder->payment_message,
            ],
            'intent' => [
                'public_id' => $intent?->public_id,
                'status' => $intent?->status,
                'product_id' => $intent?->product_id,
                'country_code' => $intent?->country_code,
                'reported_at' => optional($intent?->reported_at)->toIso8601String(),
                'refund_reported_at' => optional($intent?->refund_reported_at)->toIso8601String(),
                'last_error_code' => $intent?->last_error_code,
                'last_error_message' => $intent?->last_error_message,
            ],
            'payment_attempt' => $latestAttempt ? [
                'cf_payment_id' => $latestAttempt->cf_payment_id,
                'status' => $latestAttempt->payment_status,
                'amount' => round((float) ($latestAttempt->payment_amount ?? 0), 2),
                'currency' => $latestAttempt->payment_currency ?: 'INR',
                'payment_time' => optional($latestAttempt->payment_time)->toIso8601String(),
                'verified_at' => optional($latestAttempt->verified_at)->toIso8601String(),
            ] : null,
            'google_report' => $createReport ? [
                'status' => $createReport->status,
                'reported_at' => optional($createReport->reported_at)->toIso8601String(),
                'last_attempt_at' => optional($createReport->last_attempt_at)->toIso8601String(),
                'next_retry_at' => optional($createReport->next_retry_at)->toIso8601String(),
                'error_code' => $createReport->error_code,
                'error_message' => $createReport->error_message,
            ] : null,
            'refund_report' => $refundReport ? [
                'status' => $refundReport->status,
                'reported_at' => optional($refundReport->reported_at)->toIso8601String(),
                'last_attempt_at' => optional($refundReport->last_attempt_at)->toIso8601String(),
                'next_retry_at' => optional($refundReport->next_retry_at)->toIso8601String(),
                'error_code' => $refundReport->error_code,
                'error_message' => $refundReport->error_message,
            ] : null,
            'entitlement' => [
                'premium_active' => (bool) $user->fresh()->premium_ends_at?->isFuture(),
                'premium_ends_at' => optional($user->fresh()->premium_ends_at)->toIso8601String(),
            ],
        ];
    }

    public function isAlternativeBillingOrder(?PaymentOrder $paymentOrder): bool
    {
        if (! $paymentOrder) {
            return false;
        }

        return (int) $paymentOrder->alternative_billing_intent_id > 0
            || $paymentOrder->checkout_context === 'android_user_choice';
    }

    public function resolveWebhookOrderId(array $payload): string
    {
        return trim((string) (
            data_get($payload, 'data.order.order_id')
            ?: data_get($payload, 'data.payment.order_id')
            ?: data_get($payload, 'data.refund.order_id')
            ?: ''
        ));
    }

    public function handleWebhookPayload(PaymentOrder $paymentOrder, array $payload): void
    {
        if (filled(data_get($payload, 'data.refund.cf_refund_id'))) {
            $this->handleRefundWebhook($paymentOrder, $payload);

            return;
        }

        if (filled(data_get($payload, 'data.payment.cf_payment_id'))) {
            $this->handlePaymentWebhook($paymentOrder, $payload);
        }
    }

    public function dispatchDueReports(int $chunk = 100): int
    {
        $this->recoverStaleProcessingReports();
        $processed = 0;

        ExternalTransactionReport::query()
            ->whereIn('status', ['pending'])
            ->where(function ($query): void {
                $query->whereNull('next_retry_at')
                    ->orWhere('next_retry_at', '<=', now());
            })
            ->orderBy('id')
            ->chunkById($chunk, function ($reports) use (&$processed): void {
                foreach ($reports as $report) {
                    ProcessExternalTransactionReportJob::dispatch($report->id)
                        ->onConnection(config('alternative_billing.queue.connection'))
                        ->onQueue(config('alternative_billing.queue.name'));
                    $processed++;
                }
            });

        return $processed;
    }

    public function dispatchReportsForOrder(PaymentOrder $paymentOrder): int
    {
        $reportIds = DB::transaction(function () use ($paymentOrder): array {
            $lockedOrder = PaymentOrder::query()
                ->with([
                    'alternativeBillingIntent.reports',
                    'alternativeBillingIntent.paymentAttempts',
                ])
                ->lockForUpdate()
                ->findOrFail($paymentOrder->id);

            if (! $this->isAlternativeBillingOrder($lockedOrder) || ! $lockedOrder->alternativeBillingIntent) {
                throw ValidationException::withMessages([
                    'order' => 'This order does not belong to the Android alternative billing flow.',
                ]);
            }

            $intent = $lockedOrder->alternativeBillingIntent;
            $reportIds = [];

            $successfulAttempt = $intent->paymentAttempts
                ->where('payment_status', 'SUCCESS')
                ->sortByDesc(fn (CashfreePaymentAttempt $attempt) => $attempt->verified_at?->getTimestamp() ?? $attempt->id)
                ->first();

            $createReport = $intent->reports
                ->where('type', 'create')
                ->sortByDesc('id')
                ->first();

            if (
                in_array($lockedOrder->status, ['paid', 'refunded', 'partially_refunded'], true)
                && $successfulAttempt
                && ! $createReport
            ) {
                $createReport = ExternalTransactionReport::query()->create([
                    'alternative_billing_intent_id' => $intent->id,
                    'payment_order_id' => $lockedOrder->id,
                    'cashfree_payment_attempt_id' => $successfulAttempt->id,
                    'type' => 'create',
                    'status' => 'pending',
                    'idempotency_key' => 'create:'.$intent->external_transaction_id,
                    'external_transaction_id' => $intent->external_transaction_id,
                    'next_retry_at' => now(),
                ]);

                $reportIds[] = $createReport->id;
            }

            if ($createReport && ! $createReport->cashfree_payment_attempt_id && $successfulAttempt) {
                $createReport->forceFill([
                    'cashfree_payment_attempt_id' => $successfulAttempt->id,
                ])->save();
            }

            $reports = ExternalTransactionReport::query()
                ->where('alternative_billing_intent_id', $intent->id)
                ->where('status', '!=', 'reported')
                ->orderBy('id')
                ->get();

            foreach ($reports as $report) {
                $updates = [
                    'status' => 'pending',
                    'next_retry_at' => now(),
                    'failed_at' => null,
                ];

                if ($report->type === 'create' && ! $report->cashfree_payment_attempt_id && $successfulAttempt) {
                    $updates['cashfree_payment_attempt_id'] = $successfulAttempt->id;
                }

                $report->forceFill($updates)->save();
                $reportIds[] = $report->id;
            }

            if ($reportIds === []) {
                throw ValidationException::withMessages([
                    'order' => 'No pending or failed Google Play external transaction report was found for this order.',
                ]);
            }

            $intent->forceFill([
                'status' => $reports->contains(fn (ExternalTransactionReport $report) => $report->type !== 'create')
                    ? 'refund_report_pending'
                    : 'report_queued',
                'next_retry_at' => now(),
            ])->save();

            return array_values(array_unique($reportIds));
        });

        foreach ($reportIds as $reportId) {
            ProcessExternalTransactionReportJob::dispatch($reportId)
                ->onConnection(config('alternative_billing.queue.connection'))
                ->onQueue(config('alternative_billing.queue.name'));
        }

        return count($reportIds);
    }

    public function logDeadlineAlerts(): void
    {
        $alertHours = collect((array) config('alternative_billing.report_alert_hours', [1, 12, 20]))
            ->map(fn ($value) => (int) $value)
            ->filter(fn ($value) => $value >= 0)
            ->unique()
            ->sort()
            ->values();

        if ($alertHours->isEmpty()) {
            return;
        }

        $dueReports = ExternalTransactionReport::query()
            ->with('alternativeBillingIntent')
            ->where('type', 'create')
            ->whereIn('status', ['pending', 'failed'])
            ->get();

        foreach ($dueReports as $report) {
            $authorizedAt = $report->alternativeBillingIntent?->authorized_at;

            if (! $authorizedAt) {
                continue;
            }

            $ageHours = $authorizedAt->diffInHours(now());

            foreach ($alertHours as $threshold) {
                if ($ageHours >= $threshold && ! data_get($report->request_payload, 'alerts.'.$threshold)) {
                    Log::critical('alternative_billing.report_deadline_alert', [
                        'report_id' => $report->id,
                        'intent_id' => $report->alternative_billing_intent_id,
                        'external_transaction_id' => $report->external_transaction_id,
                        'age_hours' => $ageHours,
                        'threshold_hours' => $threshold,
                        'status' => $report->status,
                    ]);

                    $payload = (array) ($report->request_payload ?? []);
                    $payload['alerts'] = array_merge((array) ($payload['alerts'] ?? []), [
                        (string) $threshold => now()->toIso8601String(),
                    ]);
                    $report->forceFill(['request_payload' => $payload])->save();
                }
            }
        }
    }

    protected function handlePaymentWebhook(PaymentOrder $paymentOrder, array $payload): void
    {
        $paymentStatus = strtoupper(trim((string) data_get($payload, 'data.payment.payment_status')));
        $cfPaymentId = trim((string) data_get($payload, 'data.payment.cf_payment_id'));

        if ($cfPaymentId === '') {
            return;
        }

        $attempt = CashfreePaymentAttempt::query()->updateOrCreate(
            ['cf_payment_id' => $cfPaymentId],
            [
                'payment_order_id' => $paymentOrder->id,
                'alternative_billing_intent_id' => $paymentOrder->alternative_billing_intent_id,
                'order_id' => $paymentOrder->order_id,
                'payment_status' => $paymentStatus,
                'payment_amount' => (float) data_get($payload, 'data.payment.payment_amount'),
                'payment_currency' => strtoupper(trim((string) data_get($payload, 'data.payment.payment_currency', $paymentOrder->currency ?: 'INR'))),
                'payment_message' => (string) data_get($payload, 'data.payment.payment_message', ''),
                'is_captured' => (bool) data_get($payload, 'data.payment.is_captured', false),
                'payload_hash' => hash('sha256', json_encode($payload)),
                'payload' => $payload,
                'payment_time' => data_get($payload, 'data.payment.payment_time')
                    ? Carbon::parse((string) data_get($payload, 'data.payment.payment_time'))
                    : null,
            ]
        );

        if ($paymentStatus !== 'SUCCESS') {
            $paymentOrder->alternativeBillingIntent?->forceFill([
                'status' => 'pending',
            ])->save();

            return;
        }

        $verifiedPayment = $this->cashfreeService->resolveSuccessfulPayment(
            $paymentOrder->order_id,
            $cfPaymentId
        );

        if (! $verifiedPayment) {
            throw new RuntimeException('Cashfree successful payment could not be verified from the server.');
        }

        $verifiedAmount = round((float) data_get($verifiedPayment, 'payment_amount', 0), 2);
        $expectedAmount = round((float) $paymentOrder->amount, 2);
        $verifiedCurrency = strtoupper(trim((string) data_get($verifiedPayment, 'payment_currency', 'INR')));
        $expectedCurrency = strtoupper(trim((string) ($paymentOrder->currency ?: 'INR')));

        if ($verifiedAmount !== $expectedAmount || $verifiedCurrency !== $expectedCurrency) {
            $paymentOrder->alternativeBillingIntent?->forceFill([
                'status' => 'failed',
                'last_error_code' => 'cashfree_amount_mismatch',
                'last_error_message' => sprintf(
                    'Verified payment mismatch for order %s. Expected %s %0.2f, got %s %0.2f.',
                    $paymentOrder->order_id,
                    $expectedCurrency,
                    $expectedAmount,
                    $verifiedCurrency,
                    $verifiedAmount
                ),
            ])->save();

            Log::critical('alternative_billing.payment_mismatch', [
                'payment_order_id' => $paymentOrder->id,
                'cf_payment_id' => $cfPaymentId,
                'expected_amount' => $expectedAmount,
                'verified_amount' => $verifiedAmount,
                'expected_currency' => $expectedCurrency,
                'verified_currency' => $verifiedCurrency,
            ]);

            return;
        }

        $reportId = null;
        $order = $this->purchaseService->activateSuccessfulOrderWithHook($paymentOrder, [
            'source' => 'webhook',
            'paid_amount' => $verifiedAmount,
            'payment_reference' => $cfPaymentId,
            'payment_message' => (string) data_get($verifiedPayment, 'payment_message', 'Paid via Cashfree'),
            'paid_at' => data_get($verifiedPayment, 'payment_time')
                ? Carbon::parse((string) data_get($verifiedPayment, 'payment_time'))
                : now(),
        ], function (PaymentOrder $lockedOrder, bool $alreadyPaid) use ($attempt, &$reportId): void {
            $intent = AlternativeBillingIntent::query()
                ->lockForUpdate()
                ->findOrFail($lockedOrder->alternative_billing_intent_id);

            $attemptModel = CashfreePaymentAttempt::query()
                ->lockForUpdate()
                ->findOrFail($attempt->id);

            $intent->forceFill([
                'status' => $intent->reported_at ? 'reported' : 'paid_unreported',
                'authorized_at' => $lockedOrder->paid_at ?: now(),
                'last_error_code' => null,
                'last_error_message' => null,
            ])->save();

            $attemptModel->forceFill([
                'verified_at' => now(),
                'processed_at' => now(),
                'payment_amount' => $lockedOrder->paid_amount ?: $lockedOrder->amount,
                'payment_currency' => $lockedOrder->currency ?: 'INR',
            ])->save();

            if ($alreadyPaid) {
                $existingReport = ExternalTransactionReport::query()
                    ->where('alternative_billing_intent_id', $intent->id)
                    ->where('type', 'create')
                    ->latest('id')
                    ->first();

                $reportId = $existingReport?->id;

                return;
            }

            $report = ExternalTransactionReport::query()->firstOrCreate(
                [
                    'idempotency_key' => 'create:'.$intent->external_transaction_id,
                ],
                [
                    'alternative_billing_intent_id' => $intent->id,
                    'payment_order_id' => $lockedOrder->id,
                    'cashfree_payment_attempt_id' => $attemptModel->id,
                    'type' => 'create',
                    'status' => 'pending',
                    'external_transaction_id' => $intent->external_transaction_id,
                    'next_retry_at' => now(),
                ]
            );

            $reportId = $report->id;

            DB::afterCommit(function () use ($report): void {
                ProcessExternalTransactionReportJob::dispatch($report->id)
                    ->onConnection(config('alternative_billing.queue.connection'))
                    ->onQueue(config('alternative_billing.queue.name'));
            });
        });

        if ($reportId) {
            Log::info('alternative_billing.payment_verified', [
                'payment_order_id' => $order->id,
                'intent_id' => $order->alternative_billing_intent_id,
                'cf_payment_id' => $cfPaymentId,
                'report_id' => $reportId,
            ]);
        }
    }

    protected function handleRefundWebhook(PaymentOrder $paymentOrder, array $payload): void
    {
        $refundId = trim((string) data_get($payload, 'data.refund.cf_refund_id'));
        $refundStatus = strtoupper(trim((string) data_get($payload, 'data.refund.refund_status')));
        $cfPaymentId = trim((string) data_get($payload, 'data.refund.cf_payment_id'));

        if ($refundId === '' || $refundStatus !== 'SUCCESS') {
            return;
        }

        $attempt = CashfreePaymentAttempt::query()
            ->where('cf_payment_id', $cfPaymentId)
            ->where('payment_order_id', $paymentOrder->id)
            ->first();

        $refundAmount = round((float) data_get($payload, 'data.refund.refund_amount', 0), 2);
        $fullRefund = $refundAmount >= round((float) ($paymentOrder->paid_amount ?: $paymentOrder->amount), 2);

        $this->purchaseService->refundOrder($paymentOrder, [
            'refund_status' => $refundStatus,
            'refund_amount' => $refundAmount,
            'refund_reference' => trim((string) data_get($payload, 'data.refund.refund_id')),
            'cashfree_refund_id' => $refundId,
            'refund_time' => data_get($payload, 'data.refund.processed_at')
                ? Carbon::parse((string) data_get($payload, 'data.refund.processed_at'))
                : now(),
            'full_refund' => $fullRefund,
        ]);

        $report = ExternalTransactionReport::query()->firstOrCreate(
            [
                'idempotency_key' => 'refund:'.$refundId,
            ],
            [
                'alternative_billing_intent_id' => $paymentOrder->alternative_billing_intent_id,
                'payment_order_id' => $paymentOrder->id,
                'cashfree_payment_attempt_id' => $attempt?->id,
                'type' => $fullRefund ? 'full_refund' : 'partial_refund',
                'status' => 'pending',
                'external_transaction_id' => (string) optional($paymentOrder->alternativeBillingIntent)->external_transaction_id,
                'cashfree_refund_id' => $refundId,
                'cashfree_refund_reference' => trim((string) data_get($payload, 'data.refund.refund_id')),
                'refund_amount' => $refundAmount,
                'refund_currency' => strtoupper(trim((string) data_get($payload, 'data.refund.refund_currency', $paymentOrder->currency ?: 'INR'))),
                'refund_time' => data_get($payload, 'data.refund.processed_at')
                    ? Carbon::parse((string) data_get($payload, 'data.refund.processed_at'))
                    : now(),
                'next_retry_at' => now(),
            ]
        );

        $intent = $paymentOrder->alternativeBillingIntent;
        if ($intent) {
            $intent->forceFill([
                'status' => 'refund_report_pending',
            ])->save();
        }

        DB::afterCommit(function () use ($report): void {
            ProcessExternalTransactionReportJob::dispatch($report->id)
                ->onConnection(config('alternative_billing.queue.connection'))
                ->onQueue(config('alternative_billing.queue.name'));
        });
    }

    protected function intentResponse(AlternativeBillingIntent $intent, PaymentOrder $paymentOrder): array
    {
        return [
            'intent' => [
                'public_id' => $intent->public_id,
                'status' => $intent->status,
                'product_id' => $intent->product_id,
                'package_name' => $intent->package_name,
                'country_code' => $intent->country_code,
                'currency' => $intent->currency,
                'expected_amount' => round((float) $intent->expected_amount, 2),
                'expected_pre_tax_amount' => round((float) $intent->expected_pre_tax_amount, 2),
                'expected_tax_amount' => round((float) $intent->expected_tax_amount, 2),
                'order_expires_at' => optional($intent->order_expires_at)->toIso8601String(),
            ],
            'order' => [
                'public_id' => $paymentOrder->public_id,
                'order_id' => $paymentOrder->order_id,
                'status' => $paymentOrder->status,
                'amount' => round((float) $paymentOrder->amount, 2),
                'currency' => $paymentOrder->currency ?: 'INR',
                'payment_session_id' => $paymentOrder->payment_session_id,
                'checkout_mode' => $this->cashfreeService->checkoutMode(),
                'expires_at' => optional($paymentOrder->expires_at)->toIso8601String(),
            ],
        ];
    }

    protected function assertFeatureAvailable(User $user, array $payload): void
    {
        if (! config('alternative_billing.enabled')) {
            throw ValidationException::withMessages([
                'alternative_billing' => 'Alternative billing is not enabled for this environment.',
            ]);
        }

        if (! $this->cashfreeService->configured()) {
            throw ValidationException::withMessages([
                'alternative_billing' => 'Alternative billing is not fully configured yet.',
            ]);
        }

        if (trim((string) ($payload['package_name'] ?? '')) !== $this->expectedPackageName()) {
            throw ValidationException::withMessages([
                'package_name' => sprintf('Android package mismatch. Expected %s.', $this->expectedPackageName()),
            ]);
        }

        $token = trim((string) ($payload['external_transaction_token'] ?? ''));
        if ($token === '') {
            throw ValidationException::withMessages([
                'external_transaction_token' => 'Google alternative billing token is required.',
            ]);
        }

        $countryCode = 'IN';

        if ($countryCode !== 'IN' || ! in_array($countryCode, (array) config('alternative_billing.countries', ['IN']), true)) {
            throw ValidationException::withMessages([
                'country' => 'Alternative billing is not enabled for India.',
            ]);
        }
    }

    protected function recoverStaleProcessingReports(): int
    {
        $recovered = 0;
        $cutoff = now()->subMinutes((int) config('alternative_billing.processing_timeout_minutes', 20));

        ExternalTransactionReport::query()
            ->where('status', 'processing')
            ->where('updated_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($reports) use (&$recovered): void {
                foreach ($reports as $report) {
                    $wasRecovered = DB::transaction(function () use ($report): bool {
                        $lockedReport = ExternalTransactionReport::query()
                            ->with('alternativeBillingIntent')
                            ->lockForUpdate()
                            ->find($report->id);

                        if (! $lockedReport || $lockedReport->status !== 'processing') {
                            return false;
                        }

                        $lockedReport->forceFill([
                            'status' => 'pending',
                            'next_retry_at' => now(),
                            'error_code' => 'stale_processing_recovered',
                            'error_message' => 'Recovered by reconciliation after a worker interruption.',
                            'failed_at' => null,
                        ])->save();

                        $intentStatus = $lockedReport->type === 'create'
                            ? 'report_queued'
                            : 'refund_report_pending';

                        $lockedReport->alternativeBillingIntent?->forceFill([
                            'status' => $intentStatus,
                            'next_retry_at' => now(),
                            'last_error_code' => 'stale_processing_recovered',
                            'last_error_message' => 'Recovered by reconciliation after a worker interruption.',
                        ])->save();

                        return true;
                    });

                    if ($wasRecovered) {
                        $recovered++;
                    }
                }
            });

        return $recovered;
    }

    protected function productConfig(string $productId): array
    {
        $products = (array) config('google_play.products', []);
        $config = $products[$productId] ?? null;

        if (! is_array($config) || ($config['type'] ?? null) !== 'subscription' || ($config['deprecated'] ?? false)) {
            throw ValidationException::withMessages([
                'product_id' => 'This Google Play product is not eligible for alternative billing.',
            ]);
        }

        return $config;
    }

    protected function resolvePricingPlan(array $productConfig): PricingPlan
    {
        $plan = PricingPlan::query()
            ->where('slug', (string) ($productConfig['pricing_plan_slug'] ?? ''))
            ->where('is_active', true)
            ->first();

        if (! $plan) {
            throw ValidationException::withMessages([
                'product_id' => 'Mapped pricing plan was not found for this Google product.',
            ]);
        }

        return $plan;
    }

    protected function assertEligiblePlanSelection(array $productConfig, array $payload): void
    {
        if (($productConfig['type'] ?? null) !== 'subscription') {
            return;
        }

        $basePlanId = $this->nullableString($payload['base_plan_id'] ?? null);
        $offerId = $this->nullableString($payload['offer_id'] ?? null);

        $allowedBasePlans = array_values(array_filter(
            (array) ($productConfig['allowed_base_plan_ids'] ?? []),
            fn ($value) => trim((string) $value) !== ''
        ));

        $allowedOffers = array_values(array_filter(
            (array) ($productConfig['allowed_offer_ids'] ?? []),
            fn ($value) => trim((string) $value) !== ''
        ));

        /*
         * Alternative-billing subscriptions are fail-closed.
         *
         * Every subscription product must explicitly declare at least one
         * approved Google Play base plan. A missing base-plan ID from the
         * client is rejected instead of silently accepting the product.
         */
        if ($allowedBasePlans === []) {
            throw ValidationException::withMessages([
                'base_plan_id' => 'Alternative billing is not configured for this Google Play base plan.',
            ]);
        }

        if ($basePlanId === null || ! in_array($basePlanId, $allowedBasePlans, true)) {
            throw ValidationException::withMessages([
                'base_plan_id' => 'This Google Play base plan is not enabled for alternative billing.',
            ]);
        }

        /*
         * An empty allowed_offer_ids list means this product permits only its
         * normal base-plan purchase with no Google Play offer attached.
         */
        if ($offerId !== null && ! in_array($offerId, $allowedOffers, true)) {
            throw ValidationException::withMessages([
                'offer_id' => 'This Google Play offer is not enabled for alternative billing.',
            ]);
        }
    }

    protected function generateExternalTransactionId(): string
    {
        $prefix = trim((string) config('alternative_billing.transaction_id_prefix', 'vtx_ab'));
        $random = Str::lower(str_replace('-', '', (string) Str::uuid()));

        return Str::limit($prefix.'_'.$random, 63, '');
    }

    protected function hashToken(string $token): string
    {
        return hash('sha256', trim($token));
    }

    protected function expectedPackageName(): string
    {
        return trim((string) config('google_play.package_name', 'in.vertexexam.app'));
    }

    protected function notifyUrl(): string
    {
        $configured = trim((string) config('services.cashfree.notify_url'));

        return $configured !== '' ? $configured : route('billing.cashfree.webhook');
    }

    protected function nullableString(mixed $value): ?string
    {
        $resolved = trim((string) $value);

        return $resolved !== '' ? $resolved : null;
    }
}
