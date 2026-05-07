<?php

namespace App\Services\Vini;

use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Payments\CoinWalletService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CreditService
{
    public function __construct(
        protected CoinWalletService $coinWalletService,
    ) {
    }

    public function balance(User $user): int
    {
        return (int) WalletTransaction::query()
            ->where('user_id', $user->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'credit' THEN coins ELSE -coins END), 0) as balance")
            ->value('balance');
    }

    public function chargeLiveAi(User $user, int $cost, string $provider = 'ai'): WalletTransaction
    {
        return DB::transaction(function () use ($user, $cost, $provider) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $balance = $this->balance($user);

            if ($balance < $cost) {
                throw new RuntimeException('Insufficient AI credits.');
            }

            $transaction = WalletTransaction::query()->create([
                'user_id' => $user->id,
                'type' => 'vini_'.strtolower($provider),
                'coins' => $cost,
                'direction' => 'debit',
                'reference_type' => 'vini_chat',
                'reference_id' => null,
                'description' => 'Vini live AI answer charge ('.strtoupper($provider).')',
            ]);

            $this->coinWalletService->syncBalanceSnapshot($user);

            return $transaction;
        });
    }

    public function refundLiveAi(User $user, int $cost, WalletTransaction $charge, string $reason, string $provider = 'ai'): WalletTransaction
    {
        return DB::transaction(function () use ($user, $cost, $charge, $reason, $provider) {
            $refund = WalletTransaction::query()->create([
                'user_id' => $user->id,
                'type' => 'vini_'.strtolower($provider).'_refund',
                'coins' => $cost,
                'direction' => 'credit',
                'reference_type' => 'wallet_transaction',
                'reference_id' => $charge->id,
                'description' => $reason,
            ]);

            $this->coinWalletService->syncBalanceSnapshot($user);

            return $refund;
        });
    }

    public function chargeGemini(User $user, int $cost): WalletTransaction
    {
        return $this->chargeLiveAi($user, $cost, 'gemini');
    }

    public function refundGemini(User $user, int $cost, WalletTransaction $charge, string $reason): WalletTransaction
    {
        return $this->refundLiveAi($user, $cost, $charge, $reason, 'gemini');
    }
}
