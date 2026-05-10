<?php

namespace App\Services\Vini;

use App\Exceptions\InsufficientViniCreditsException;
use App\Models\AiCoinBalance;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Payments\CoinWalletService;
use Illuminate\Support\Facades\DB;

class ViniCreditService
{
    public function __construct(
        protected CoinWalletService $coinWalletService,
    ) {
    }

    public function hasEnough(User $user, int $cost = 1): bool
    {
        $this->migrateLegacyCreditsToWallet($user);

        return $this->getBalance($user) >= $cost;
    }

    public function deduct(User $user, int $cost = 1): void
    {
        if ($cost <= 0) {
            return;
        }

        $this->migrateLegacyCreditsToWallet($user);

        DB::transaction(function () use ($user, $cost) {
            $this->ensureSnapshot($user);

            $updated = DB::table('ai_coin_balances')
                ->where('user_id', $user->id)
                ->where('balance', '>=', $cost)
                ->update([
                    'balance' => DB::raw('balance - '.(int) $cost),
                    'lifetime_debited' => DB::raw('lifetime_debited + '.(int) $cost),
                    'updated_at' => now(),
                ]);

            if ($updated === 0) {
                throw new InsufficientViniCreditsException('Insufficient AI coins.');
            }

            WalletTransaction::query()->create([
                'user_id' => $user->id,
                'type' => 'vini_usage',
                'coins' => $cost,
                'direction' => 'debit',
                'reference_type' => null,
                'reference_id' => null,
                'description' => sprintf('Vini AI used %d AI coin%s.', $cost, $cost === 1 ? '' : 's'),
            ]);
        });

        $user->refresh();
    }

    public function refund(User $user, int $amount = 1): void
    {
        if ($amount <= 0) {
            return;
        }

        $this->migrateLegacyCreditsToWallet($user);

        DB::transaction(function () use ($user, $amount) {
            $this->ensureSnapshot($user);

            WalletTransaction::query()->create([
                'user_id' => $user->id,
                'type' => 'vini_refund',
                'coins' => $amount,
                'direction' => 'credit',
                'reference_type' => null,
                'reference_id' => null,
                'description' => sprintf('Vini AI refunded %d AI coin%s.', $amount, $amount === 1 ? '' : 's'),
            ]);

            DB::table('ai_coin_balances')
                ->where('user_id', $user->id)
                ->update([
                    'balance' => DB::raw('balance + '.(int) $amount),
                    'lifetime_credited' => DB::raw('lifetime_credited + '.(int) $amount),
                    'updated_at' => now(),
                ]);
        });

        $user->refresh();
    }

    public function getBalance(User $user): int
    {
        $this->migrateLegacyCreditsToWallet($user);

        return $this->coinWalletService->balanceFor($user);
    }

    protected function migrateLegacyCreditsToWallet(User $user): void
    {
        $legacyCredits = (int) DB::table('users')->where('id', $user->id)->value('vini_credits');
        if ($legacyCredits <= 0) {
            return;
        }

        DB::transaction(function () use ($user, $legacyCredits) {
            $freshLegacyCredits = (int) DB::table('users')->where('id', $user->id)->value('vini_credits');
            if ($freshLegacyCredits <= 0) {
                return;
            }

            $this->ensureSnapshot($user);

            WalletTransaction::query()->create([
                'user_id' => $user->id,
                'type' => 'vini_legacy_migration',
                'coins' => $freshLegacyCredits,
                'direction' => 'credit',
                'reference_type' => null,
                'reference_id' => null,
                'description' => sprintf('Migrated %d legacy Vini credit%s into AI coin wallet.', $freshLegacyCredits, $freshLegacyCredits === 1 ? '' : 's'),
            ]);

            DB::table('ai_coin_balances')
                ->where('user_id', $user->id)
                ->update([
                    'balance' => DB::raw('balance + '.(int) $freshLegacyCredits),
                    'lifetime_credited' => DB::raw('lifetime_credited + '.(int) $freshLegacyCredits),
                    'updated_at' => now(),
                ]);

            DB::table('users')->where('id', $user->id)->update(['vini_credits' => 0]);
        });
    }

    protected function ensureSnapshot(User $user): void
    {
        AiCoinBalance::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['balance' => 0, 'lifetime_credited' => 0, 'lifetime_debited' => 0]
        );
    }
}
