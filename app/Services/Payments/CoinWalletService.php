<?php

namespace App\Services\Payments;

use App\Models\AiCoinBalance;
use App\Models\AiCoinPack;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

class CoinWalletService
{
    public function balanceFor(User $user): int
    {
        $balance = $user->relationLoaded('aiCoinBalance')
            ? $user->aiCoinBalance?->balance
            : $user->aiCoinBalance()->value('balance');

        if ($balance !== null) {
            return (int) $balance;
        }

        return (int) $user->walletTransactions()->sum('coins');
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

            $balance = AiCoinBalance::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['balance' => 0, 'lifetime_credited' => 0, 'lifetime_debited' => 0]
            );

            $balance->forceFill([
                'balance' => (int) $balance->balance + $coins,
                'lifetime_credited' => (int) $balance->lifetime_credited + $coins,
            ])->save();

            WalletTransaction::query()->create([
                'user_id' => $user->id,
                'type' => 'coin_purchase',
                'coins' => $coins,
                'direction' => 'credit',
                'reference_type' => PaymentOrder::class,
                'reference_id' => $paymentOrder->id,
                'description' => sprintf('%s wallet credited with %d AI coins.', $pack->name, $coins),
            ]);
        });
    }
}
