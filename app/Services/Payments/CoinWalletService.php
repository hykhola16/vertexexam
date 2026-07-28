<?php

namespace App\Services\Payments;

use App\Models\AiCoinBalance;
use App\Models\AiCoinPack;
use App\Models\PaymentOrder;
use App\Models\PurchaseTransaction;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

class CoinWalletService
{
    public function balanceFor(User $user): int
    {
        // Wallet transactions remain the source of truth so stale cache rows
        // never leak an incorrect balance to profile/dashboard surfaces.
        return $this->ledgerBalanceForUserId((int) $user->id);
    }

    public function creditPurchase(User $user, AiCoinPack $pack, PaymentOrder $paymentOrder): void
    {
        $coins = $pack->totalCoins();

        DB::transaction(function () use ($user, $pack, $paymentOrder, $coins) {
            $existingLedger = WalletTransaction::query()
                ->where('reference_type', PaymentOrder::class)
                ->where('reference_id', $paymentOrder->id)
                ->where('type', 'coin_purchase')
                ->exists();

            if ($existingLedger) {
                return;
            }

            WalletTransaction::query()->create([
                'user_id' => $user->id,
                'type' => 'coin_purchase',
                'coins' => $coins,
                'direction' => 'credit',
                'reference_type' => PaymentOrder::class,
                'reference_id' => $paymentOrder->id,
                'description' => sprintf('%s wallet credited with %d AI coins.', $pack->name, $coins),
            ]);

            $this->syncBalanceSnapshot($user);
        });
    }

    public function creditGooglePlayPurchase(User $user, AiCoinPack $pack, PurchaseTransaction $purchaseTransaction): WalletTransaction
    {
        $coins = $pack->totalCoins();

        return DB::transaction(function () use ($user, $pack, $purchaseTransaction, $coins) {
            $existingLedger = WalletTransaction::query()
                ->where('reference_type', PurchaseTransaction::class)
                ->where('reference_id', $purchaseTransaction->id)
                ->where('type', 'coin_purchase')
                ->first();

            if ($existingLedger) {
                return $existingLedger;
            }

            $ledger = WalletTransaction::query()->create([
                'user_id' => $user->id,
                'type' => 'coin_purchase',
                'coins' => $coins,
                'direction' => 'credit',
                'reference_type' => PurchaseTransaction::class,
                'reference_id' => $purchaseTransaction->id,
                'description' => sprintf('%s wallet credited with %d AI coins via Google Play.', $pack->name, $coins),
            ]);

            $this->syncBalanceSnapshot($user);

            return $ledger;
        });
    }

    public function creditSubscriptionBonus(User $user, int $coins, PaymentOrder $paymentOrder, string $description): void
    {
        $this->creditSubscriptionBonusForReference(
            $user,
            $coins,
            $description,
            PaymentOrder::class,
            $paymentOrder->id
        );
    }

    public function creditSubscriptionBonusForReference(
        User $user,
        int $coins,
        string $description,
        string $referenceType,
        int $referenceId
    ): void
    {
        $coins = max(0, $coins);

        if ($coins === 0) {
            return;
        }

        DB::transaction(function () use ($user, $coins, $description, $referenceType, $referenceId) {
            $existingLedger = WalletTransaction::query()
                ->where('type', 'subscription_bonus')
                ->where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->exists();

            if ($existingLedger) {
                return;
            }

            WalletTransaction::query()->create([
                'user_id' => $user->id,
                'type' => 'subscription_bonus',
                'coins' => $coins,
                'direction' => 'credit',
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description,
            ]);

            $this->syncBalanceSnapshot($user);
        });
    }

    public function hasSubscriptionBonus(User $user): bool
    {
        return WalletTransaction::query()
            ->where('user_id', $user->id)
            ->where('type', 'subscription_bonus')
            ->exists();
    }

    public function creditMonthlySubscriptionRefill(
        User $user,
        int $coins,
        string $cycleKey,
        string $description,
        ?string $referenceType = null,
        ?int $referenceId = null
    ): void
    {
        $coins = max(0, $coins);

        if ($coins === 0) {
            return;
        }

        DB::transaction(function () use ($user, $coins, $cycleKey, $description, $referenceType, $referenceId) {
            $existingLedger = WalletTransaction::query()
                ->where('user_id', $user->id)
                ->where('type', 'vini_monthly_refill')
                ->when(filled($referenceType), fn ($query) => $query->where('reference_type', $referenceType))
                ->when(filled($referenceId), fn ($query) => $query->where('reference_id', $referenceId))
                ->where('description', $description)
                ->exists();

            if ($existingLedger) {
                return;
            }

            WalletTransaction::query()->create([
                'user_id' => $user->id,
                'type' => 'vini_monthly_refill',
                'coins' => $coins,
                'direction' => 'credit',
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description,
            ]);

            $this->syncBalanceSnapshot($user);
        });
    }

    public function syncBalanceSnapshot(User|int $user): void
    {
        $userId = $user instanceof User ? (int) $user->id : (int) $user;

        $totals = WalletTransaction::query()
            ->where('user_id', $userId)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN direction = 'credit' THEN coins ELSE -coins END), 0) as balance,
                COALESCE(SUM(CASE WHEN direction = 'credit' THEN coins ELSE 0 END), 0) as lifetime_credited,
                COALESCE(SUM(CASE WHEN direction = 'debit' THEN coins ELSE 0 END), 0) as lifetime_debited
            ")
            ->first();

        AiCoinBalance::query()->updateOrCreate(
            ['user_id' => $userId],
            [
                'balance' => (int) ($totals->balance ?? 0),
                'lifetime_credited' => (int) ($totals->lifetime_credited ?? 0),
                'lifetime_debited' => (int) ($totals->lifetime_debited ?? 0),
            ]
        );
    }

    public function reverseOrderCredits(User $user, PaymentOrder $paymentOrder, array $types, string $description): int
    {
        return DB::transaction(function () use ($user, $paymentOrder, $types, $description) {
            $credits = WalletTransaction::query()
                ->where('user_id', $user->id)
                ->where('reference_type', PaymentOrder::class)
                ->where('reference_id', $paymentOrder->id)
                ->whereIn('type', $types)
                ->where('direction', 'credit')
                ->get();

            $reversed = 0;

            foreach ($credits as $credit) {
                $alreadyReversed = WalletTransaction::query()
                    ->where('reference_type', WalletTransaction::class)
                    ->where('reference_id', $credit->id)
                    ->where('direction', 'debit')
                    ->exists();

                if ($alreadyReversed) {
                    continue;
                }

                WalletTransaction::query()->create([
                    'user_id' => $user->id,
                    'type' => 'refund_reversal',
                    'coins' => (int) $credit->coins,
                    'direction' => 'debit',
                    'reference_type' => WalletTransaction::class,
                    'reference_id' => $credit->id,
                    'description' => $description,
                ]);

                $reversed++;
            }

            if ($reversed > 0) {
                $this->syncBalanceSnapshot($user);
            }

            return $reversed;
        });
    }

    protected function ledgerBalanceForUserId(int $userId): int
    {
        return (int) WalletTransaction::query()
            ->where('user_id', $userId)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'credit' THEN coins ELSE -coins END), 0) as balance")
            ->value('balance');
    }
}
