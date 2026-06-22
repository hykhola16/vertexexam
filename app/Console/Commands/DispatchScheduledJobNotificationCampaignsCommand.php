<?php

namespace App\Console\Commands;

use App\Models\JobNotificationCampaign;
use App\Models\User;
use App\Services\Jobs\JobNotificationCampaignService;
use App\Services\RestoreWriteGuardService;
use App\Support\Jobs\JobAlertOptions;
use Illuminate\Console\Command;

class DispatchScheduledJobNotificationCampaignsCommand extends Command
{
    protected $signature = 'jobs:alerts-dispatch-scheduled {--chunk=100 : Campaigns per batch}';

    protected $description = 'Dispatch due scheduled jobs notification campaigns.';

    public function handle(JobNotificationCampaignService $campaignService, RestoreWriteGuardService $writeGuardService): int
    {
        if ($writeGuardService->isWritePauseActive()) {
            $this->warn('Scheduled jobs alert campaign dispatch skipped because a destructive restore write pause is active.');

            return self::SUCCESS;
        }

        JobNotificationCampaign::query()
            ->where('status', JobAlertOptions::CAMPAIGN_SCHEDULED)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->orderBy('id')
            ->chunkById((int) $this->option('chunk'), function ($campaigns) use ($campaignService): void {
                foreach ($campaigns as $campaign) {
                    $admin = $campaign->creator ?: User::query()->where('role', 'admin')->orderBy('id')->first();

                    if (! $admin) {
                        continue;
                    }

                    $campaignService->sendNow($campaign, $admin);
                }
            });

        $this->info('Due scheduled jobs alert campaigns dispatched.');

        return self::SUCCESS;
    }
}
