<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Payments\CoinWalletService;
use App\Services\Vini\ViniCreditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ViniCreditConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_vini_coins_stay_consistent_after_deduct_and_refund(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => 'free',
            'vini_credits' => 0,
        ]);
        WalletTransaction::query()->create([
            'user_id' => $user->id,
            'type' => 'coin_purchase',
            'coins' => 12,
            'direction' => 'credit',
            'reference_type' => null,
            'reference_id' => null,
            'description' => 'Seeded AI coins for test.',
        ]);
        app(CoinWalletService::class)->syncBalanceSnapshot($user);

        $creditService = app(ViniCreditService::class);

        $this->assertTrue($creditService->hasEnough($user, 7));

        $creditService->deduct($user, 7);

        $this->assertSame(5, $creditService->getBalance($user->fresh()));

        $creditService->refund($user, 7);

        $this->assertSame(12, $creditService->getBalance($user->fresh()));
    }
}
