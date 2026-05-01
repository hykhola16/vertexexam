<?php

namespace App\Jobs;

use App\Models\Doubt;
use App\Models\DoubtReply;
use App\Services\CommunityService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ModerateImageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 180, 600];

    public function __construct(
        public string $targetType,
        public int $targetId
    ) {
    }

    public function handle(CommunityService $communityService): void
    {
        if ($this->targetType === 'doubt') {
            $doubt = Doubt::query()->find($this->targetId);
            if ($doubt) {
                $communityService->reModerateDoubt($doubt);
            }

            return;
        }

        $reply = DoubtReply::query()->find($this->targetId);
        if ($reply) {
            $communityService->reModerateReply($reply);
        }
    }

    public function failed(\Throwable $throwable): void
    {
        Log::error('community_moderation_image_job_failed', [
            'target_type' => $this->targetType,
            'target_id' => $this->targetId,
            'message' => $throwable->getMessage(),
        ]);
    }
}
