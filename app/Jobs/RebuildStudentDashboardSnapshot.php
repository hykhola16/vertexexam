<?php

namespace App\Jobs;

use App\Services\StudentDashboardSnapshotService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RebuildStudentDashboardSnapshot implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public function __construct(
        public int $userId,
        public ?int $examId = null,
    ) {
        $this->onQueue('analytics');
    }

    public function uniqueId(): string
    {
        return sprintf('student-dashboard-snapshot:%d:%s', $this->userId, $this->examId ?? 'default');
    }

    public function handle(StudentDashboardSnapshotService $snapshotService): void
    {
        $snapshotService->rebuildByIds($this->userId, $this->examId);
    }

    public function failed(\Throwable $exception): void
    {
        app(StudentDashboardSnapshotService::class)->markFailed(
            $this->userId,
            $this->examId,
            class_basename($exception)
        );
    }
}
