<?php

namespace App\Jobs;

use App\Models\DoubtReply;
use App\Services\CommunityService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ModerateCommentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [60, 180, 600];

    public function __construct(
        public int $replyId
    ) {
    }

    public function handle(CommunityService $communityService): void
    {
        $reply = DoubtReply::query()->find($this->replyId);
        if (! $reply) {
            return;
        }

        $communityService->reModerateReply($reply);
    }

    public function failed(\Throwable $throwable): void
    {
        Log::error('community_moderation_reply_job_failed', [
            'reply_id' => $this->replyId,
            'message' => $throwable->getMessage(),
        ]);
    }
}
