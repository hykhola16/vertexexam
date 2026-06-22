<?php

namespace App\Console\Commands;

use App\Models\PurchaseTransaction;
use App\Services\Payments\GooglePlayBillingService;
use App\Services\RestoreWriteGuardService;
use Illuminate\Console\Command;

class SyncPartnerPlayBillingRefundsCommand extends Command
{
    protected $signature = 'partner:sync-play-billing-refunds {--chunk=100 : Transactions per chunk}';

    protected $description = 'Refresh Google Play partner-linked subscription transactions and apply safe commission clawbacks on refund signals.';

    public function handle(
        GooglePlayBillingService $googlePlayBillingService,
        RestoreWriteGuardService $writeGuardService,
    ): int
    {
        if ($writeGuardService->isWritePauseActive()) {
            $this->warn('Partner Play Billing refund sync skipped because a destructive restore write pause is active.');

            return self::SUCCESS;
        }

        $chunkSize = max(10, (int) $this->option('chunk'));
        $checked = 0;

        PurchaseTransaction::query()
            ->with('user')
            ->where('source', 'google_play')
            ->where('purchase_type', 'subscription')
            ->whereNotNull('purchase_token')
            ->orderBy('id')
            ->chunkById($chunkSize, function ($transactions) use (&$checked, $googlePlayBillingService) {
                foreach ($transactions as $transaction) {
                    if (! $transaction->user || ! $transaction->product_id) {
                        continue;
                    }

                    try {
                        $googlePlayBillingService->verifyPurchase($transaction->user, [
                            'product_id' => $transaction->product_id,
                            'purchase_token' => $transaction->purchase_token,
                            'order_id' => $transaction->order_id,
                            'package_name' => $transaction->package_name ?: config('google_play.package_name'),
                            'purchase_type' => 'subscription',
                        ]);
                    } catch (\Throwable $error) {
                        report($error);
                    }

                    $checked++;
                }
            });

        $this->info("Checked {$checked} Google Play subscription transactions.");

        return self::SUCCESS;
    }
}
