<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerAuditLog;
use App\Models\PartnerCommission;
use App\Models\PartnerPayout;
use App\Models\PaymentOrder;
use App\Models\PaymentTransaction;
use App\Models\PurchaseTransaction;
use Illuminate\Support\Facades\DB;

class PartnerClawbackService
{
    public function reverseWebsiteOrder(PaymentOrder $paymentOrder, string $reason, array $context = []): int
    {
        $paymentTransaction = PaymentTransaction::query()
            ->where('payment_order_id', $paymentOrder->id)
            ->first();

        if (! $paymentTransaction) {
            return 0;
        }

        $commissions = PartnerCommission::query()
            ->where('payment_transaction_id', $paymentTransaction->id)
            ->whereNotIn('status', ['rejected', 'clawback', 'reversed'])
            ->get();

        $count = 0;
        foreach ($commissions as $commission) {
            $this->reverseCommission($commission, $reason, array_merge($context, [
                'source' => 'website',
                'payment_order_id' => $paymentOrder->id,
                'payment_transaction_id' => $paymentTransaction->id,
            ]));
            $count++;
        }

        return $count;
    }

    public function reverseGooglePlaySubscription(PurchaseTransaction $purchaseTransaction, string $reason, array $context = []): int
    {
        $paymentReference = $purchaseTransaction->order_id ?: $purchaseTransaction->purchase_token;
        $commissions = PartnerCommission::query()
            ->where('payment_reference', $paymentReference)
            ->whereNotIn('status', ['rejected', 'clawback', 'reversed'])
            ->get();

        $count = 0;
        foreach ($commissions as $commission) {
            $this->reverseCommission($commission, $reason, array_merge($context, [
                'source' => 'google_play',
                'purchase_transaction_id' => $purchaseTransaction->id,
                'product_id' => $purchaseTransaction->product_id,
                'purchase_token' => $purchaseTransaction->purchase_token,
            ]));
            $count++;
        }

        return $count;
    }

    public function reverseCommission(PartnerCommission $commission, string $reason, array $context = []): PartnerCommission
    {
        return DB::transaction(function () use ($commission, $reason, $context) {
            $lockedCommission = PartnerCommission::query()->lockForUpdate()->findOrFail($commission->id);

            if (in_array($lockedCommission->status, ['rejected', 'clawback', 'reversed'], true)) {
                return $lockedCommission;
            }

            $lockedPartner = Partner::query()->lockForUpdate()->findOrFail($lockedCommission->partner_id);
            $previousStatus = $lockedCommission->status;
            $linkedPayout = $lockedCommission->partner_payout_id
                ? PartnerPayout::query()->lockForUpdate()->find($lockedCommission->partner_payout_id)
                : null;
            $amount = round((float) $lockedCommission->commission_amount, 2);

            if (in_array($lockedCommission->status, ['pending', 'suspicious_hold'], true)) {
                $lockedPartner->forceFill([
                    'pending_balance' => round(max(0, (float) $lockedPartner->pending_balance - $amount), 2),
                ])->save();

                $newStatus = 'rejected';
            } elseif ($lockedCommission->status === 'approved') {
                if ($linkedPayout && in_array($linkedPayout->status, ['requested', 'processing'], true)) {
                    $this->reduceOpenPayout($linkedPayout, $lockedCommission, $amount);
                } else {
                    $available = (float) $lockedPartner->available_balance;

                    if ($available >= $amount) {
                        $lockedPartner->forceFill([
                            'available_balance' => round($available - $amount, 2),
                        ])->save();
                    } else {
                        $lockedPartner->forceFill([
                            'available_balance' => 0,
                            'negative_balance' => round((float) $lockedPartner->negative_balance + ($amount - $available), 2),
                        ])->save();
                    }
                }

                $newStatus = 'clawback';
            } else {
                $lockedPartner->forceFill([
                    'negative_balance' => round((float) $lockedPartner->negative_balance + $amount, 2),
                ])->save();

                $newStatus = 'reversed';
            }

            $meta = (array) ($lockedCommission->meta ?? []);
            $meta['reversal_reason'] = $reason;
            $meta['reversal_context'] = $context;

            $lockedCommission->forceFill([
                'status' => $newStatus,
                'reversed_at' => now(),
                'partner_payout_id' => $linkedPayout && in_array($linkedPayout->status, ['requested', 'processing'], true)
                    ? null
                    : $lockedCommission->partner_payout_id,
                'meta' => $meta,
            ])->save();

            PartnerAuditLog::query()->create([
                'partner_id' => $lockedPartner->id,
                'actor_type' => 'system',
                'action' => 'commission_reversed',
                'payload' => [
                    'partner_commission_id' => $lockedCommission->id,
                    'from_status' => $previousStatus,
                    'to_status' => $newStatus,
                    'reason' => $reason,
                    'context' => $context,
                ],
            ]);

            return $lockedCommission->fresh();
        });
    }

    protected function reduceOpenPayout(PartnerPayout $payout, PartnerCommission $commission, float $amount): void
    {
        $grossAmount = round(max(0, (float) $payout->gross_amount - $amount), 2);
        $tdsPercentage = (float) $payout->tds_percentage;
        $tdsAmount = round(($grossAmount * $tdsPercentage) / 100, 2);
        $netAmount = round($grossAmount - $tdsAmount, 2);

        $payout->forceFill([
            'gross_amount' => $grossAmount,
            'tds_amount' => $tdsAmount,
            'net_amount' => $netAmount,
            'status' => $grossAmount > 0 ? $payout->status : 'rejected',
            'processed_at' => $grossAmount > 0 ? $payout->processed_at : now(),
        ])->save();
    }
}
