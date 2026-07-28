<?php

namespace App\Services\Payments;

use App\Models\AiCoinPack;
use App\Models\PaymentOrder;
use App\Models\PaymentTransaction;
use App\Models\PricingPlan;
use App\Models\Subscription;
use App\Services\ExamCatalogBridgeService;
use App\Services\PartnerClawbackService;
use App\Services\PartnerCommissionService;
use App\Services\PlanService;
use App\Services\ReferralRewardService;
use App\Services\PlatformSettingsService;
use App\Support\PlanType;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UpgradePurchaseService
{
    protected const WEBSITE_PLAN_BONUS_COINS = [
    ];

    public function __construct(
        protected CoinWalletService $coinWalletService,
        protected ReferralRewardService $referralRewardService,
        protected ExamCatalogBridgeService $examCatalogBridge,
        protected PartnerClawbackService $partnerClawbackService,
        protected PartnerCommissionService $partnerCommissionService,
        protected PlatformSettingsService $platformSettingsService,
        protected PlanService $planService,
    ) {
    }

    public function createOrderForPlan($user, PricingPlan $plan, array $context = []): PaymentOrder
    {
        $effectiveAmount = (float) ($context['effective_amount'] ?? ($plan->discount_price ?? $plan->price));
        $meta = array_filter(array_merge([
            'purchase_name' => $plan->name,
            'purchase_category' => 'subscription',
            'return_url' => $context['return_url'] ?? null,
            'checkout_entry' => $context['checkout_context'] ?? 'website',
            'billing_cycle' => $plan->billing_cycle,
        ], Arr::except($context, ['return_url', 'checkout_context', 'effective_amount'])), fn ($value) => $value !== null && $value !== '');

        return $this->createPendingOrder($user->id, [
            'pricing_plan_id' => $plan->id,
            'purchase_type' => 'subscription',
            'gateway' => 'cashfree',
            'order_id' => $this->generateOrderId($context['checkout_context'] ?? 'website'),
            'status' => 'created',
            'currency' => 'INR',
            'amount' => $effectiveAmount,
            'expires_at' => now()->addMinutes(30),
            'meta' => $meta,
            'checkout_context' => $context['checkout_context'] ?? 'website',
        ]);
    }

    public function createOrderForCoinPack($user, AiCoinPack $pack, array $context = []): PaymentOrder
    {
        return $this->createPendingOrder($user->id, [
            'ai_coin_pack_id' => $pack->id,
            'purchase_type' => 'coins',
            'gateway' => 'cashfree',
            'order_id' => $this->generateOrderId($context['checkout_context'] ?? 'website'),
            'status' => 'created',
            'currency' => 'INR',
            'amount' => (float) $pack->price,
            'expires_at' => now()->addMinutes(30),
            'meta' => [
                'purchase_name' => $pack->name,
                'purchase_category' => 'coins',
                'coins' => $pack->coins,
                'bonus_coins' => $pack->bonus_coins,
                'return_url' => $context['return_url'] ?? null,
                'checkout_entry' => $context['checkout_context'] ?? 'website',
            ],
            'checkout_context' => $context['checkout_context'] ?? 'website',
        ]);
    }

    public function reusablePendingOrder(int $userId, string $purchaseType, int $targetId): ?PaymentOrder
    {
        $targetColumn = $purchaseType === 'coins' ? 'ai_coin_pack_id' : 'pricing_plan_id';

        return PaymentOrder::query()
            ->where('user_id', $userId)
            ->where('purchase_type', $purchaseType)
            ->where($targetColumn, $targetId)
            ->whereIn('status', ['created', 'checkout_ready', 'pending'])
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();
    }

    public function syncFromOrderFetch(PaymentOrder $paymentOrder, array $gatewayOrder, array $query = []): PaymentOrder
    {
        $paymentOrder->forceFill([
            'cf_order_id' => data_get($gatewayOrder, 'cf_order_id', $paymentOrder->cf_order_id),
            'payment_session_id' => data_get($gatewayOrder, 'payment_session_id', $paymentOrder->payment_session_id),
            'gateway_response' => $gatewayOrder,
            'return_payload' => [
                'query' => $query,
                'order' => $gatewayOrder,
            ],
        ])->save();

        $status = strtoupper((string) data_get($gatewayOrder, 'order_status', 'ACTIVE'));

        return match ($status) {
            'PAID' => $this->activateSuccessfulOrder($paymentOrder, [
                'source' => 'return',
                'paid_amount' => (float) data_get($gatewayOrder, 'order_amount', $paymentOrder->amount),
                'payment_reference' => (string) ($query['cf_payment_id'] ?? $query['payment_id'] ?? ''),
                'payment_message' => (string) ($query['txStatus'] ?? 'Paid via Cashfree'),
                'paid_at' => now(),
            ]),
            'REFUNDED' => $this->markStatus($paymentOrder, 'cancelled'),
            'EXPIRED' => $this->markStatus($paymentOrder, 'expired'),
            'TERMINATED', 'TERMINATION_REQUESTED' => $this->markStatus($paymentOrder, 'cancelled'),
            default => $this->markStatus($paymentOrder, 'pending'),
        };
    }

    public function syncFromWebhook(PaymentOrder $paymentOrder, array $payload): PaymentOrder
    {
        $paymentStatus = strtoupper((string) data_get($payload, 'data.payment.payment_status', ''));
        $paymentTime = data_get($payload, 'data.payment.payment_time');

        $paymentOrder->forceFill([
            'webhook_payload' => $payload,
            'payment_reference' => data_get($payload, 'data.payment.cf_payment_id', $paymentOrder->payment_reference),
            'payment_message' => data_get($payload, 'data.payment.payment_message', $paymentOrder->payment_message),
            'paid_amount' => (float) data_get($payload, 'data.payment.payment_amount', $paymentOrder->paid_amount ?: $paymentOrder->amount),
        ])->save();

        return match ($paymentStatus) {
            'SUCCESS' => $this->activateSuccessfulOrder($paymentOrder, [
                'source' => 'webhook',
                'paid_amount' => (float) data_get($payload, 'data.payment.payment_amount', $paymentOrder->amount),
                'payment_reference' => (string) data_get($payload, 'data.payment.cf_payment_id', ''),
                'payment_message' => (string) data_get($payload, 'data.payment.payment_message', 'Paid via Cashfree'),
                'paid_at' => $paymentTime ? Carbon::parse($paymentTime) : now(),
            ]),
            'REFUNDED' => $this->markStatus($paymentOrder, 'cancelled'),
            'FAILED' => $this->markStatus($paymentOrder, 'payment_failed'),
            'USER_DROPPED' => $this->markStatus($paymentOrder, 'user_dropped'),
            default => $this->markStatus($paymentOrder, 'pending'),
        };
    }

    public function activateSuccessfulOrder(PaymentOrder $paymentOrder, array $paymentMeta): PaymentOrder
    {
        return $this->activateSuccessfulOrderWithHook($paymentOrder, $paymentMeta);
    }

    public function activateSuccessfulOrderWithHook(
        PaymentOrder $paymentOrder,
        array $paymentMeta,
        ?callable $hook = null,
    ): PaymentOrder {
        return DB::transaction(function () use ($paymentOrder, $paymentMeta, $hook) {
            $lockedOrder = PaymentOrder::query()
                ->with(['user', 'pricingPlan', 'aiCoinPack'])
                ->lockForUpdate()
                ->findOrFail($paymentOrder->id);

            $alreadyPaid = $lockedOrder->status === 'paid';

            $lockedOrder->forceFill([
                'status' => 'paid',
                'paid_amount' => $paymentMeta['paid_amount'] ?? $lockedOrder->paid_amount ?? $lockedOrder->amount,
                'payment_reference' => $paymentMeta['payment_reference'] ?: $lockedOrder->payment_reference,
                'payment_message' => $paymentMeta['payment_message'] ?: $lockedOrder->payment_message,
                'paid_at' => $paymentMeta['paid_at'] ?? $lockedOrder->paid_at ?? now(),
            ])->save();

            $this->syncTransactionRecord($lockedOrder, 'success', [
                'source' => $paymentMeta['source'] ?? 'unknown',
            ]);

            if (! $alreadyPaid) {
                if ($lockedOrder->purchase_type === 'coins') {
                    $this->activateCoinAccess($lockedOrder);
                } else {
                    $this->activateSubscriptionAccess($lockedOrder, $paymentMeta);
                }
            }

            if ($hook) {
                $hook($lockedOrder, $alreadyPaid);
            }

            return $lockedOrder->fresh(['user', 'pricingPlan', 'aiCoinPack', 'paymentTransaction']);
        });
    }

    public function markStatus(PaymentOrder $paymentOrder, string $status): PaymentOrder
    {
        $paymentOrder = $paymentOrder->fresh(['user', 'pricingPlan', 'aiCoinPack', 'paymentTransaction']) ?: $paymentOrder;
        $wasPaid = $paymentOrder->status === 'paid';

        $paymentOrder->forceFill([
            'status' => $status,
        ])->save();

        $transactionStatus = match ($status) {
            'paid' => 'success',
            'refunded' => 'refunded',
            'partially_refunded' => 'partially_refunded',
            'payment_failed', 'cancelled', 'user_dropped', 'expired' => 'failed',
            default => 'pending',
        };

        $this->syncTransactionRecord($paymentOrder, $transactionStatus);

        if ($wasPaid && in_array($status, ['payment_failed', 'cancelled', 'expired'], true)) {
            $this->partnerClawbackService->reverseWebsiteOrder(
                $paymentOrder,
                'cashfree_status_'.$status,
                ['payment_order_status' => $status]
            );
        }

        return $paymentOrder->fresh(['user', 'pricingPlan', 'aiCoinPack', 'paymentTransaction']);
    }

    public function refundOrder(PaymentOrder $paymentOrder, array $refundMeta): PaymentOrder
    {
        return DB::transaction(function () use ($paymentOrder, $refundMeta) {
            $lockedOrder = PaymentOrder::query()
                ->with(['user', 'pricingPlan', 'aiCoinPack', 'paymentTransaction'])
                ->lockForUpdate()
                ->findOrFail($paymentOrder->id);

            $fullRefund = (bool) ($refundMeta['full_refund'] ?? false);
            $refundStatus = $fullRefund ? 'refunded' : 'partially_refunded';
            $refundTime = $refundMeta['refund_time'] ?? now();

            if ($lockedOrder->status === $refundStatus) {
                return $lockedOrder->fresh(['user', 'pricingPlan', 'aiCoinPack', 'paymentTransaction']);
            }

            $lockedOrder->forceFill([
                'status' => $refundStatus,
                'payment_message' => $fullRefund ? 'Refunded via Cashfree' : 'Partially refunded via Cashfree',
            ])->save();

            $this->syncTransactionRecord($lockedOrder, $refundStatus, [
                'refund_amount' => $refundMeta['refund_amount'] ?? null,
                'refund_reference' => $refundMeta['refund_reference'] ?? null,
                'cashfree_refund_id' => $refundMeta['cashfree_refund_id'] ?? null,
                'refund_time' => $refundTime instanceof Carbon ? $refundTime->toIso8601String() : (string) $refundTime,
            ]);

            if ($fullRefund) {
                if ($lockedOrder->purchase_type === 'subscription') {
                    $this->revokeSubscriptionAccess($lockedOrder, $refundTime instanceof Carbon ? $refundTime : Carbon::parse((string) $refundTime));
                    $this->coinWalletService->reverseOrderCredits(
                        $lockedOrder->user,
                        $lockedOrder,
                        ['subscription_bonus'],
                        'Subscription refund reversal.'
                    );
                } elseif ($lockedOrder->purchase_type === 'coins') {
                    $this->coinWalletService->reverseOrderCredits(
                        $lockedOrder->user,
                        $lockedOrder,
                        ['coin_purchase'],
                        'Coin purchase refund reversal.'
                    );
                }

                $this->partnerClawbackService->reverseWebsiteOrder(
                    $lockedOrder,
                    'cashfree_refund',
                    [
                        'refund_amount' => $refundMeta['refund_amount'] ?? null,
                        'refund_reference' => $refundMeta['refund_reference'] ?? null,
                        'cashfree_refund_id' => $refundMeta['cashfree_refund_id'] ?? null,
                    ]
                );
            }

            return $lockedOrder->fresh(['user', 'pricingPlan', 'aiCoinPack', 'paymentTransaction']);
        });
    }

    protected function createPendingOrder(int $userId, array $attributes): PaymentOrder
    {
        $paymentOrder = PaymentOrder::query()->create(array_merge([
            'user_id' => $userId,
            'public_id' => $this->generatePublicId(),
        ], $attributes));

        $this->syncTransactionRecord($paymentOrder, 'created');

        return $paymentOrder;
    }

    protected function activateSubscriptionAccess(PaymentOrder $paymentOrder, array $paymentMeta): void
    {
        $user = $paymentOrder->user;
        $plan = $paymentOrder->pricingPlan;

        if (! $user || ! $plan) {
            return;
        }

        if (Subscription::query()->where('meta->payment_order_id', $paymentOrder->id)->exists()) {
            return;
        }

        $startsAt = $user->premium_ends_at && $user->premium_ends_at->isFuture()
            ? $user->premium_ends_at->copy()
            : now();
        $endsAt = $startsAt->copy()->addDays(max(1, (int) $plan->duration_days));
        $examIds = $this->resolveExamIds($user, $plan);

        $user->forceFill([
            'plan_type' => PlanType::PREMIUM,
            'premium_ends_at' => $endsAt,
            'selected_exam_id' => $user->selected_exam_id ?: $this->examCatalogBridge->prepareStoredSelectedExamId($examIds[0] ?? null, 'users'),
        ])->save();

        Subscription::query()->create([
            'user_id' => $user->id,
            'pricing_plan_id' => $plan->id,
            'status' => 'active',
            'plan_type' => PlanType::PREMIUM,
            'billing_cycle' => $plan->billing_cycle,
            'exam_ids' => $examIds,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'amount_paid' => (int) round((float) ($paymentMeta['paid_amount'] ?? $paymentOrder->amount)),
            'meta' => [
                'source' => $this->subscriptionSourceForOrder($paymentOrder),
                'purchase_type' => 'subscription',
                'payment_order_id' => $paymentOrder->id,
                'order_id' => $paymentOrder->order_id,
                'cf_order_id' => $paymentOrder->cf_order_id,
                'cf_payment_id' => $paymentMeta['payment_reference'] ?? null,
                'alternative_billing_intent_id' => $paymentOrder->alternative_billing_intent_id,
            ],
        ]);

        $bonusCoins = $this->bonusCoinsForPlan($plan);
        if ($bonusCoins > 0) {
            $this->coinWalletService->creditSubscriptionBonus(
                $user,
                $bonusCoins,
                $paymentOrder,
                sprintf('%s purchase credited with %d AI coins.', $plan->name, $bonusCoins)
            );
        }

        $this->referralRewardService->markPremiumConversion($user->id, $paymentOrder->id);

        $this->creditMonthlyActivationCoins($user, $plan, $paymentOrder);

        $paymentTransaction = PaymentTransaction::query()
            ->where('payment_order_id', $paymentOrder->id)
            ->first();

        if ($paymentTransaction) {
            $this->partnerCommissionService->handleWebsitePremiumPurchase(
                $user,
                $paymentTransaction,
                $startsAt
            );
        }
    }

    protected function activateCoinAccess(PaymentOrder $paymentOrder): void
    {
        $user = $paymentOrder->user;
        $pack = $paymentOrder->aiCoinPack;

        if (! $user || ! $pack) {
            return;
        }

        $this->coinWalletService->creditPurchase($user, $pack, $paymentOrder);
    }

    protected function syncTransactionRecord(PaymentOrder $paymentOrder, string $status, array $extraMeta = []): void
    {
        $meta = array_filter(array_merge(
            (array) ($paymentOrder->meta ?? []),
            [
                'checkout_entry' => $paymentOrder->checkout_context,
                'alternative_billing_intent_id' => $paymentOrder->alternative_billing_intent_id,
            ],
            $extraMeta
        ), fn ($value) => $value !== null && $value !== '');

        PaymentTransaction::query()->updateOrCreate(
            ['payment_order_id' => $paymentOrder->id],
            [
                'user_id' => $paymentOrder->user_id,
                'pricing_plan_id' => $paymentOrder->pricing_plan_id,
                'ai_coin_pack_id' => $paymentOrder->ai_coin_pack_id,
                'type' => $paymentOrder->purchase_type,
                'gateway' => $paymentOrder->gateway,
                'amount' => $paymentOrder->paid_amount ?: $paymentOrder->amount,
                'currency' => $paymentOrder->currency,
                'payment_id' => $paymentOrder->payment_reference,
                'status' => $status,
                'paid_at' => $paymentOrder->paid_at,
                'meta' => $meta,
            ]
        );
    }

    protected function generateOrderId(?string $checkoutContext = null): string
    {
        $normalized = strtolower(trim((string) $checkoutContext));
        $prefix = str_contains($normalized, 'android') ? 'VTXAPP_' : 'VTXWEB_';

        return $prefix.Str::upper(Str::random(18));
    }

    protected function generatePublicId(): string
    {
        return 'PAY-'.Str::upper(Str::random(10));
    }

    protected function subscriptionSourceForOrder(PaymentOrder $paymentOrder): string
    {
        if ($paymentOrder->alternative_billing_intent_id || $paymentOrder->checkout_context === 'android_user_choice') {
            return 'cashfree_user_choice';
        }

        return 'cashfree';
    }

    protected function resolveExamIds($user, PricingPlan $plan): array
    {
        if ($plan->is_combo && is_array($plan->covered_exam_ids) && ! empty($plan->covered_exam_ids)) {
            return array_values(array_map('intval', $plan->covered_exam_ids));
        }

        if ($plan->exam_id) {
            return [(int) $plan->exam_id];
        }

        return $user->selected_exam_id ? [(int) $user->selected_exam_id] : [];
    }

    protected function bonusCoinsForPlan(PricingPlan $plan): int
    {
        return max(0, (int) (self::WEBSITE_PLAN_BONUS_COINS[$plan->slug] ?? 0));
    }

    protected function creditMonthlyActivationCoins($user, PricingPlan $plan, PaymentOrder $paymentOrder): void
    {
        $coins = (int) $this->platformSettingsService->get(
            'vini.premium_monthly_credits',
            config('vini.credits.premium_monthly', 50)
        );

        if ($coins <= 0 || $this->coinWalletService->hasSubscriptionBonus($user)) {
            return;
        }

        $this->coinWalletService->creditSubscriptionBonus(
            $user,
            $coins,
            $paymentOrder,
            sprintf(
                'Initial monthly AI coins credited for %s premium activation.',
                $plan->name
            )
        );
    }

    protected function revokeSubscriptionAccess(PaymentOrder $paymentOrder, Carbon $refundTime): void
    {
        $user = $paymentOrder->user;

        if (! $user) {
            return;
        }

        Subscription::query()
            ->where('meta->payment_order_id', $paymentOrder->id)
            ->lockForUpdate()
            ->get()
            ->each(function (Subscription $subscription) use ($refundTime): void {
                $subscription->forceFill([
                    'status' => 'refunded',
                    'ends_at' => $refundTime,
                    'meta' => array_merge((array) ($subscription->meta ?? []), [
                        'refund_processed_at' => $refundTime->toIso8601String(),
                    ]),
                ])->save();
            });

        $latestPremiumEndsAt = Subscription::query()
            ->where('user_id', $user->id)
            ->whereNotIn('status', ['refunded', 'reversed', 'expired', 'cancelled'])
            ->whereNotNull('ends_at')
            ->max('ends_at');

        $user->forceFill([
            'premium_ends_at' => $latestPremiumEndsAt ? Carbon::parse((string) $latestPremiumEndsAt) : null,
        ])->save();

        $this->planService->syncUserPlan($user->fresh());
    }
}
