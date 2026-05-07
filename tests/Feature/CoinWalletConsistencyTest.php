<?php

namespace Tests\Feature;

use App\Models\AiCoinBalance;
use App\Models\AiCoinPack;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\Payments\CoinWalletService;
use App\Services\Vini\CreditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoinWalletConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_coin_snapshot_stays_aligned_with_ledger_after_credit_debit_and_refund(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'plan_type' => 'free',
        ]);

        $pack = AiCoinPack::query()->create([
            'name' => 'Consistency Pack',
            'slug' => 'consistency-pack',
            'coins' => 30,
            'bonus_coins' => 5,
            'price' => 29,
            'description' => 'Test pack',
            'features' => [],
            'is_active' => true,
            'is_featured' => false,
            'sort_order' => 99,
        ]);

        $order = PaymentOrder::query()->create([
            'user_id' => $user->id,
            'ai_coin_pack_id' => $pack->id,
            'gateway' => 'cashfree',
            'order_id' => 'CONSISTENCY-ORDER-1',
            'purchase_type' => 'coins',
            'checkout_context' => 'website',
            'status' => 'paid',
            'currency' => 'INR',
            'amount' => $pack->price,
            'paid_amount' => $pack->price,
            'expires_at' => now()->addMinutes(30),
            'meta' => ['purchase_name' => $pack->name],
        ]);

        $walletService = app(CoinWalletService::class);
        $creditService = app(CreditService::class);

        $walletService->creditPurchase($user, $pack, $order);

        $this->assertSame($pack->totalCoins(), $walletService->balanceFor($user));
        $this->assertDatabaseHas('ai_coin_balances', [
            'user_id' => $user->id,
            'balance' => $pack->totalCoins(),
            'lifetime_credited' => $pack->totalCoins(),
            'lifetime_debited' => 0,
        ]);

        $charge = $creditService->chargeLiveAi($user, 7);

        $this->assertSame($pack->totalCoins() - 7, $walletService->balanceFor($user));
        $this->assertDatabaseHas('ai_coin_balances', [
            'user_id' => $user->id,
            'balance' => $pack->totalCoins() - 7,
            'lifetime_credited' => $pack->totalCoins(),
            'lifetime_debited' => 7,
        ]);

        $creditService->refundLiveAi($user, 7, $charge, 'AI request failed');

        $snapshot = AiCoinBalance::query()->where('user_id', $user->id)->first();

        $this->assertNotNull($snapshot);
        $this->assertSame($pack->totalCoins(), $walletService->balanceFor($user));
        $this->assertSame($pack->totalCoins(), (int) $snapshot->balance);
        $this->assertSame($pack->totalCoins() + 7, (int) $snapshot->lifetime_credited);
        $this->assertSame(7, (int) $snapshot->lifetime_debited);
    }
}
