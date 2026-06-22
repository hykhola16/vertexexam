<?php

namespace App\Console\Commands;

use App\Models\JobNotificationCampaign;
use App\Services\Jobs\JobNotificationCampaignMetricsService;
use App\Services\RestoreWriteGuardService;
use Illuminate\Console\Command;

class ReconcileJobNotificationCampaignsCommand extends Command
{
    protected $signature = 'jobs:notifications:reconcile {--campaign=}';

    protected $description = 'Reconcile campaign counters and completion states for jobs notifications.';

    public function handle(JobNotificationCampaignMetricsService $campaignMetricsService, RestoreWriteGuardService $writeGuardService): int
    {
        if ($writeGuardService->isWritePauseActive()) {
            $this->warn('Jobs notification campaign reconciliation skipped because a destructive restore write pause is active.');

            return self::SUCCESS;
        }

        if ($publicId = $this->option('campaign')) {
            $campaign = JobNotificationCampaign::query()->where('public_id', (string) $publicId)->first();

            if (! $campaign) {
                $this->error('Campaign not found.');

                return self::FAILURE;
            }

            $campaignMetricsService->reconcileCampaign($campaign);
            $this->info('Campaign reconciled: '.$campaign->public_id);

            return self::SUCCESS;
        }

        $campaignMetricsService->reconcileAllActiveCampaigns();
        $this->info('Active campaigns reconciled.');

        return self::SUCCESS;
    }
}
