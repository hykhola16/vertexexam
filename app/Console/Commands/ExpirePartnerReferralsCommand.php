<?php

namespace App\Console\Commands;

use App\Models\PartnerAuditLog;
use App\Models\PartnerReferredUser;
use App\Services\RestoreWriteGuardService;
use Illuminate\Console\Command;

class ExpirePartnerReferralsCommand extends Command
{
    protected $signature = 'partner:expire-referrals {--chunk=100 : Records per chunk}';

    protected $description = 'Expire partner-attributed trial referrals that did not convert within 30 days.';

    public function handle(RestoreWriteGuardService $writeGuardService): int
    {
        if ($writeGuardService->isWritePauseActive()) {
            $this->warn('Partner referral expiry skipped because a destructive restore write pause is active.');

            return self::SUCCESS;
        }

        $chunkSize = max(10, (int) $this->option('chunk'));
        $expiredCount = 0;

        PartnerReferredUser::query()
            ->whereIn('status', ['trial', 'trial_pending'])
            ->where('eligible_for_lifetime_commission', false)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->orderBy('id')
            ->chunkById($chunkSize, function ($rows) use (&$expiredCount) {
                foreach ($rows as $row) {
                    $row->forceFill([
                        'status' => 'expired_no_purchase',
                    ])->save();

                    PartnerAuditLog::query()->create([
                        'partner_id' => $row->partner_id,
                        'actor_type' => 'system',
                        'action' => 'referred_user_expired',
                        'payload' => [
                            'partner_referred_user_id' => $row->id,
                            'user_id' => $row->user_id,
                            'expires_at' => optional($row->expires_at)->toIso8601String(),
                        ],
                    ]);

                    $expiredCount++;
                }
            });

        $this->info("Expired {$expiredCount} partner referrals.");

        return self::SUCCESS;
    }
}
