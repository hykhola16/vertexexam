<?php

namespace App\Jobs;

use App\Models\Doubt;
use App\Services\CommunityService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ModeratePostJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 180, 600];

    public function __construct(
        public int $doubtId
    ) {
    }

    public function handle(CommunityService $communityService): void
    {
        $doubt = Doubt::query()->find($this->doubtId);
        if (! $doubt) {
            return;
        }

        $communityService->reModerateDoubt($doubt);
    }

    public function failed(\Throwable $throwable): void
    {
        Log::error('community_moderation_post_job_failed', [
            'doubt_id' => $this->doubtId,
            'message' => $throwable->getMessage(),
        ]);
    }
}
