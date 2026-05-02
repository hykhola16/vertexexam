<?php

namespace App\Services\Vini;

use App\Exceptions\InsufficientViniCreditsException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ViniCreditService
{
    public function hasEnough(User $user, int $cost = 1): bool
    {
        return $this->getBalance($user) >= $cost;
    }

    public function deduct(User $user, int $cost = 1): void
    {
        if ($cost <= 0) {
            return;
        }

        $updated = DB::table('users')
            ->where('id', $user->id)
            ->where('vini_credits', '>=', $cost)
            ->decrement('vini_credits', $cost);

        if ($updated === 0) {
            throw new InsufficientViniCreditsException('Insufficient Vini credits.');
        }

        $user->refresh();
    }

    public function refund(User $user, int $amount = 1): void
    {
        if ($amount <= 0) {
            return;
        }

        DB::table('users')->where('id', $user->id)->increment('vini_credits', $amount);
        $user->refresh();
    }

    public function getBalance(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('vini_credits');
    }
}
