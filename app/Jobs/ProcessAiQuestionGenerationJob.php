<?php

namespace App\Jobs;

use App\Models\AiQuestionJob;
use App\Services\AiQuestionWorkflowService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessAiQuestionGenerationJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    /**
     * @var array<int, int>
     */
    public array $backoff = [60, 120, 300, 600];

    public function __construct(public int $aiQuestionJobId)
    {
    }

    public function handle(AiQuestionWorkflowService $workflowService): void
    {
        $job = AiQuestionJob::query()
            ->with(['exam', 'subjects.subject', 'subjects.categories.categoryTopic', 'subjects.categories.masterTopic'])
            ->find($this->aiQuestionJobId);

        if (! $job || ! $workflowService->hasPendingGeneration($job)) {
            return;
        }

        try {
            $workflowService->runNextBatch($job);
        } catch (Throwable $throwable) {
            if (str_contains($throwable->getMessage(), 'This AI Questions job is paused.')) {
                return;
            }

            if (str_contains($throwable->getMessage(), 'Cooldown is still active until')) {
                $delaySeconds = max($workflowService->nextGenerationDelaySeconds($job), 60);
                $this->release($delaySeconds);

                return;
            }

            throw $throwable;
        }

        $freshJob = $job->fresh(['exam', 'subjects.subject', 'subjects.categories.categoryTopic', 'subjects.categories.masterTopic']);

        if ($freshJob && $workflowService->hasPendingGeneration($freshJob)) {
            $delaySeconds = $workflowService->nextGenerationDelaySeconds($freshJob);

            self::dispatch($this->aiQuestionJobId)
                ->onQueue('ai-questions')
                ->delay(now()->addSeconds(max($delaySeconds, 0)));
        }
    }
}
