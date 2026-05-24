<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerAuditLog;
use App\Models\PartnerCommission;
use App\Models\PartnerReferredUser;
use App\Models\PaymentTransaction;
use App\Models\PlayPurchase;
use App\Models\PurchaseTransaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PartnerCommissionService
{
    public function __construct(
        protected PlatformSettingsService $platformSettings,
    ) {
    }

    public function handleWebsitePremiumPurchase(User $user, PaymentTransaction $paymentTransaction, ?Carbon $planPeriodStart = null): ?PartnerCommission
    {
        return $this->handlePremiumConversion(
            user: $user,
            paymentReference: (string) ($paymentTransaction->payment_id ?: ('payment-order-'.$paymentTransaction->payment_order_id)),
            grossAmount: (float) $paymentTransaction->amount,
            planPeriodStart: $planPeriodStart,
            paymentTransactionId: $paymentTransaction->id,
            playPurchaseId: null,
        );
    }

    public function handleGooglePlayPremiumPurchase(User $user, PurchaseTransaction $purchaseTransaction, float $grossAmount, ?Carbon $planPeriodStart = null): ?PartnerCommission
    {
        $playPurchaseId = PlayPurchase::query()
            ->where('purchase_token', $purchaseTransaction->purchase_token)
            ->value('id');

        return $this->handlePremiumConversion(
            user: $user,
            paymentReference: (string) ($purchaseTransaction->order_id ?: $purchaseTransaction->purchase_token),
            grossAmount: $grossAmount,
            planPeriodStart: $planPeriodStart,
            paymentTransactionId: null,
            playPurchaseId: $playPurchaseId ? (int) $playPurchaseId : null,
        );
    }

    protected function handlePremiumConversion(
        User $user,
        string $paymentReference,
        float $grossAmount,
        ?Carbon $planPeriodStart,
        ?int $paymentTransactionId,
        ?int $playPurchaseId,
    ): ?PartnerCommission {
        $grossAmount = max(0, $grossAmount);
        $planPeriodStart = $planPeriodStart ?: now()->startOfDay();

        return DB::transaction(function () use ($user, $paymentReference, $grossAmount, $planPeriodStart, $paymentTransactionId, $playPurchaseId) {
            /** @var PartnerReferredUser|null $attribution */
            $attribution = PartnerReferredUser::query()
                ->with('partner')
                ->where('user_id', $user->id)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $attribution || ! $attribution->partner || $attribution->partner->status !== 'approved') {
                return null;
            }

            $eligible = (bool) $attribution->eligible_for_lifetime_commission;
            $withinWindow = $attribution->expires_at && $attribution->expires_at->isFuture();

            if (! $eligible && ! $withinWindow) {
                $attribution->forceFill([
                    'status' => 'expired_no_purchase',
                ])->save();

                return null;
            }

            if (! $eligible) {
                $attribution->forceFill([
                    'status' => 'premium',
                    'eligible_for_lifetime_commission' => true,
                    'premium_converted_at' => now(),
                    'first_payment_transaction_id' => $paymentTransactionId ?: $attribution->first_payment_transaction_id,
                    'first_play_purchase_id' => $playPurchaseId ?: $attribution->first_play_purchase_id,
                ])->save();
            }

            $existing = PartnerCommission::query()
                ->where('partner_id', $attribution->partner_id)
                ->where('payment_reference', $paymentReference)
                ->whereDate('plan_period_start', $planPeriodStart->toDateString())
                ->first();

            if ($existing) {
                return $existing;
            }

            $commissionPercentage = (float) $this->platformSettings->get('partner.default_commission_percentage', 0);
            $commissionAmount = round(($grossAmount * max(0, $commissionPercentage)) / 100, 2);

            $fraudStatus = (string) data_get($attribution->meta, 'fraud_status', 'clean');
            $initialStatus = in_array($fraudStatus, ['suspicious_hold', 'admin_review'], true) ? 'suspicious_hold' : 'pending';

            $commission = PartnerCommission::create([
                'partner_id' => $attribution->partner_id,
                'partner_referred_user_id' => $attribution->id,
                'user_id' => $user->id,
                'payment_transaction_id' => $paymentTransactionId,
                'play_purchase_id' => $playPurchaseId,
                'status' => $initialStatus,
                'plan_period_start' => $planPeriodStart->toDateString(),
                'payment_reference' => $paymentReference,
                'gross_amount' => $grossAmount,
                'commission_amount' => $commissionAmount,
                'meta' => [
                    'commission_percentage' => $commissionPercentage,
                    'fraud_status' => $fraudStatus,
                    'fraud_reasons' => data_get($attribution->meta, 'fraud_reasons', []),
                ],
            ]);

            if ($initialStatus === 'pending') {
                Partner::query()
                    ->whereKey($attribution->partner_id)
                    ->update([
                        'pending_balance' => DB::raw('pending_balance + '.$commissionAmount),
                    ]);
            }

            PartnerAuditLog::create([
                'partner_id' => $attribution->partner_id,
                'actor_type' => 'system',
                'action' => 'commission_created',
                'payload' => [
                    'user_id' => $user->id,
                    'payment_reference' => $paymentReference,
                    'gross_amount' => $grossAmount,
                    'commission_amount' => $commissionAmount,
                    'status' => $initialStatus,
                    'fraud_status' => $fraudStatus,
                ],
            ]);

            return $commission;
        });
    }
}
