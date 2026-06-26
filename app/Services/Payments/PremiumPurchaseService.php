<?php

namespace App\Services\Payments;

use App\Models\PaymentOrder;
use App\Models\Subscription;
use App\Services\ExamCatalogBridgeService;
use App\Services\ReferralRewardService;
use App\Services\PlatformSettingsService;
use App\Services\WhatsApp\WhatsAppManager;
use App\Support\PlanType;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PremiumPurchaseService
{
    public function __construct(
        protected WhatsAppManager $whatsAppManager,
        protected ReferralRewardService $referralRewardService,
        protected ExamCatalogBridgeService $examCatalogBridge,
        protected PlatformSettingsService $platformSettingsService,
        protected CoinWalletService $coinWalletService,
    ) {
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
            'FAILED' => $this->markStatus($paymentOrder, 'payment_failed'),
            'USER_DROPPED' => $this->markStatus($paymentOrder, 'user_dropped'),
            default => $this->markStatus($paymentOrder, 'pending'),
        };
    }

    protected function activateSuccessfulOrder(PaymentOrder $paymentOrder, array $paymentMeta): PaymentOrder
    {
        ['order' => $fresh, 'activated' => $activated] = DB::transaction(function () use ($paymentOrder, $paymentMeta) {
            $lockedOrder = PaymentOrder::query()
                ->with(['user', 'pricingPlan'])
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

            if (! $alreadyPaid) {
                $this->activatePremiumAccess($lockedOrder, $paymentMeta);
            }

            return [
                'order' => $lockedOrder->fresh(['user', 'pricingPlan']),
                'activated' => ! $alreadyPaid,
            ];
        });

        if (! $activated) {
            return $fresh;
        }

        try {
            $this->whatsAppManager->sendPaymentSuccess(
                $fresh->user,
                $fresh->pricingPlan?->name ?: 'Premium Plan',
                [
                    'gateway' => 'cashfree',
                    'order_id' => $fresh->order_id,
                    'cf_payment_id' => $fresh->payment_reference,
                ]
            );
        } catch (\Throwable) {
        }

        return $fresh;
    }

    protected function markStatus(PaymentOrder $paymentOrder, string $status): PaymentOrder
    {
        $paymentOrder->forceFill([
            'status' => $status,
        ])->save();

        return $paymentOrder->fresh(['user', 'pricingPlan']);
    }

    protected function activatePremiumAccess(PaymentOrder $paymentOrder, array $paymentMeta): void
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
            'exam_ids' => $examIds,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'amount_paid' => (int) round((float) ($paymentMeta['paid_amount'] ?? $paymentOrder->amount)),
            'meta' => [
                'source' => 'cashfree',
                'payment_order_id' => $paymentOrder->id,
                'order_id' => $paymentOrder->order_id,
                'cf_order_id' => $paymentOrder->cf_order_id,
                'cf_payment_id' => $paymentMeta['payment_reference'] ?? null,
            ],
        ]);

        $this->referralRewardService->markPremiumConversion($user->id, $paymentOrder->id);
        $this->creditMonthlyActivationCoins($user, $plan, $paymentOrder);
    }

    protected function resolveExamIds($user, $plan): array
    {
        if ($plan->is_combo && is_array($plan->covered_exam_ids) && ! empty($plan->covered_exam_ids)) {
            return array_values(array_map('intval', $plan->covered_exam_ids));
        }

        if ($plan->exam_id) {
            return [(int) $plan->exam_id];
        }

        return $user->selected_exam_id ? [(int) $user->selected_exam_id] : [];
    }

    protected function creditMonthlyActivationCoins($user, $plan, PaymentOrder $paymentOrder): void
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
}
