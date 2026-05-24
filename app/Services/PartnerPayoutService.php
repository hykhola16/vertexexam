<?php

namespace App\Services;

use App\Models\Partner;
use App\Models\PartnerAuditLog;
use App\Models\PartnerCommission;
use App\Models\PartnerPayout;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PartnerPayoutService
{
    public function __construct(
        protected PlatformSettingsService $platformSettings,
    ) {
    }

    public function requestWithdrawal(Partner $partner, float $requestedAmount, ?string $partnerNote = null): PartnerPayout
    {
        $requestedAmount = round(max(0, $requestedAmount), 2);
        $minimumWithdrawal = (float) $this->platformSettings->get('partner.minimum_withdrawal', 500);
        $defaultTds = (float) $this->platformSettings->get('partner.default_tds_percentage', 5);

        if ($partner->status !== 'approved') {
            throw ValidationException::withMessages([
                'amount' => 'Only approved partners can request payouts.',
            ]);
        }

        if ($partner->agreement_status !== 'signed') {
            throw ValidationException::withMessages([
                'amount' => 'Sign the latest partner agreement before requesting withdrawal.',
            ]);
        }

        if ($requestedAmount < $minimumWithdrawal) {
            throw ValidationException::withMessages([
                'amount' => 'Minimum withdrawal is ₹'.number_format($minimumWithdrawal, 0).'.',
            ]);
        }

        if ($requestedAmount > (float) $partner->available_balance) {
            throw ValidationException::withMessages([
                'amount' => 'Requested amount exceeds available balance.',
            ]);
        }

        return DB::transaction(function () use ($partner, $requestedAmount, $partnerNote, $defaultTds) {
            $lockedPartner = Partner::query()->lockForUpdate()->findOrFail($partner->id);

            $existingOpenPayout = PartnerPayout::query()
                ->where('partner_id', $lockedPartner->id)
                ->whereIn('status', ['requested', 'processing'])
                ->exists();

            if ($existingOpenPayout) {
                throw ValidationException::withMessages([
                    'amount' => 'One payout request is already in progress.',
                ]);
            }

            if ($requestedAmount > (float) $lockedPartner->available_balance) {
                throw ValidationException::withMessages([
                    'amount' => 'Available balance changed. Please try again.',
                ]);
            }

            $linkedCommissions = $this->collectApprovedCommissions($lockedPartner->id, $requestedAmount);
            $collectedAmount = round((float) $linkedCommissions->sum('commission_amount'), 2);

            if ($collectedAmount < $requestedAmount) {
                throw ValidationException::withMessages([
                    'amount' => 'Not enough approved commissions are available for this withdrawal.',
                ]);
            }

            if ($collectedAmount > $requestedAmount) {
                throw ValidationException::withMessages([
                    'amount' => 'Withdrawal amount must match an exact approved commission total. Current exact withdrawable balance is ₹'.number_format((float) $lockedPartner->available_balance, 2).'.',
                ]);
            }

            $tdsAmount = round(($requestedAmount * max(0, $defaultTds)) / 100, 2);
            $netAmount = round($requestedAmount - $tdsAmount, 2);

            $payout = PartnerPayout::query()->create([
                'partner_id' => $lockedPartner->id,
                'status' => 'requested',
                'gross_amount' => $requestedAmount,
                'tds_percentage' => $defaultTds,
                'tds_amount' => $tdsAmount,
                'net_amount' => $netAmount,
                'admin_notes' => $partnerNote,
                'requested_at' => now(),
            ]);

            if ($linkedCommissions->isNotEmpty()) {
                PartnerCommission::query()
                    ->whereIn('id', $linkedCommissions->pluck('id')->all())
                    ->update([
                        'partner_payout_id' => $payout->id,
                    ]);
            }

            $lockedPartner->forceFill([
                'available_balance' => round((float) $lockedPartner->available_balance - $requestedAmount, 2),
            ])->save();

            PartnerAuditLog::query()->create([
                'partner_id' => $lockedPartner->id,
                'actor_type' => 'partner',
                'action' => 'withdrawal_requested',
                'payload' => [
                    'partner_payout_id' => $payout->id,
                    'gross_amount' => $requestedAmount,
                    'tds_percentage' => $defaultTds,
                    'tds_amount' => $tdsAmount,
                    'net_amount' => $netAmount,
                ],
            ]);

            return $payout->fresh();
        });
    }

    public function updateCommissionStatus(
        PartnerCommission $commission,
        string $targetStatus,
        ?User $admin = null,
        ?string $adminNote = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): PartnerCommission {
        $targetStatus = strtolower(trim($targetStatus));

        if (! in_array($targetStatus, ['approved', 'rejected', 'suspicious_hold'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Unsupported commission status change.',
            ]);
        }

        return DB::transaction(function () use ($commission, $targetStatus, $admin, $adminNote, $ipAddress, $userAgent) {
            $lockedCommission = PartnerCommission::query()->lockForUpdate()->findOrFail($commission->id);
            $lockedPartner = Partner::query()->lockForUpdate()->findOrFail($lockedCommission->partner_id);
            $amount = (float) $lockedCommission->commission_amount;

            if ($lockedCommission->status === $targetStatus) {
                return $lockedCommission;
            }

            if (! in_array($lockedCommission->status, ['pending', 'suspicious_hold'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only pending or held commissions can be reviewed here.',
                ]);
            }

            if ($targetStatus === 'approved') {
                $lockedCommission->forceFill([
                    'status' => 'approved',
                    'approved_at' => now(),
                ])->save();

                $lockedPartner->forceFill([
                    'pending_balance' => round(max(0, (float) $lockedPartner->pending_balance - $amount), 2),
                    'available_balance' => round((float) $lockedPartner->available_balance + $amount, 2),
                ])->save();
            } elseif ($targetStatus === 'rejected') {
                $lockedCommission->forceFill([
                    'status' => 'rejected',
                    'approved_at' => null,
                ])->save();

                $lockedPartner->forceFill([
                    'pending_balance' => round(max(0, (float) $lockedPartner->pending_balance - $amount), 2),
                ])->save();
            } else {
                $lockedCommission->forceFill([
                    'status' => 'suspicious_hold',
                    'approved_at' => null,
                ])->save();
            }

            PartnerAuditLog::query()->create([
                'partner_id' => $lockedPartner->id,
                'admin_id' => $admin?->id,
                'actor_type' => $admin ? 'admin' : 'system',
                'action' => 'commission_status_updated',
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'payload' => [
                    'partner_commission_id' => $lockedCommission->id,
                    'status' => $targetStatus,
                    'admin_note' => $adminNote,
                ],
            ]);

            return $lockedCommission->fresh();
        });
    }

    public function processPayout(
        PartnerPayout $payout,
        string $targetStatus,
        float $tdsPercentage,
        ?string $transactionReference = null,
        ?string $adminNote = null,
        ?User $admin = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): PartnerPayout {
        $targetStatus = strtolower(trim($targetStatus));

        if (! in_array($targetStatus, ['paid', 'rejected'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Unsupported payout action.',
            ]);
        }

        return DB::transaction(function () use ($payout, $targetStatus, $tdsPercentage, $transactionReference, $adminNote, $admin, $ipAddress, $userAgent) {
            $lockedPayout = PartnerPayout::query()->lockForUpdate()->findOrFail($payout->id);
            $lockedPartner = Partner::query()->lockForUpdate()->findOrFail($lockedPayout->partner_id);

            if (! in_array($lockedPayout->status, ['requested', 'processing'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'This payout is no longer open for processing.',
                ]);
            }

            $grossAmount = (float) $lockedPayout->gross_amount;
            $tdsPercentage = max(0, min(100, round($tdsPercentage, 2)));
            $tdsAmount = round(($grossAmount * $tdsPercentage) / 100, 2);
            $netAmount = round($grossAmount - $tdsAmount, 2);

            if ($targetStatus === 'paid' && blank($transactionReference)) {
                throw ValidationException::withMessages([
                    'transaction_reference' => 'Transaction reference is required before marking payout as paid.',
                ]);
            }

            $linkedCommissionIds = PartnerCommission::query()
                ->where('partner_payout_id', $lockedPayout->id)
                ->pluck('id')
                ->all();

            if ($targetStatus === 'rejected') {
                PartnerCommission::query()
                    ->whereIn('id', $linkedCommissionIds)
                    ->update([
                        'partner_payout_id' => null,
                    ]);

                $lockedPartner->forceFill([
                    'available_balance' => round((float) $lockedPartner->available_balance + $grossAmount, 2),
                ])->save();
            } else {
                PartnerCommission::query()
                    ->whereIn('id', $linkedCommissionIds)
                    ->update([
                        'status' => 'paid',
                        'paid_at' => now(),
                    ]);

                $lockedPartner->forceFill([
                    'paid_balance' => round((float) $lockedPartner->paid_balance + $netAmount, 2),
                ])->save();
            }

            $lockedPayout->forceFill([
                'status' => $targetStatus,
                'tds_percentage' => $tdsPercentage,
                'tds_amount' => $tdsAmount,
                'net_amount' => $netAmount,
                'transaction_reference' => $targetStatus === 'paid' ? $transactionReference : $lockedPayout->transaction_reference,
                'admin_notes' => $adminNote,
                'processed_at' => now(),
            ])->save();

            PartnerAuditLog::query()->create([
                'partner_id' => $lockedPartner->id,
                'admin_id' => $admin?->id,
                'actor_type' => $admin ? 'admin' : 'system',
                'action' => 'payout_processed',
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'payload' => [
                    'partner_payout_id' => $lockedPayout->id,
                    'status' => $targetStatus,
                    'gross_amount' => $grossAmount,
                    'tds_percentage' => $tdsPercentage,
                    'tds_amount' => $tdsAmount,
                    'net_amount' => $netAmount,
                    'transaction_reference' => $transactionReference,
                    'admin_note' => $adminNote,
                ],
            ]);

            return $lockedPayout->fresh();
        });
    }

    protected function collectApprovedCommissions(int $partnerId, float $requestedAmount): Collection
    {
        $collected = collect();
        $running = 0.0;

        $candidates = PartnerCommission::query()
            ->where('partner_id', $partnerId)
            ->where('status', 'approved')
            ->whereNull('partner_payout_id')
            ->orderBy('approved_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($candidates as $commission) {
            if ($running >= $requestedAmount) {
                break;
            }

            $collected->push($commission);
            $running = round($running + (float) $commission->commission_amount, 2);
        }

        return $collected;
    }
}
