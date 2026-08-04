<?php

namespace App\Jobs;

use App\Services\StudentDashboardSnapshotService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RebuildStudentDashboardSnapshot implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public int $uniqueFor = 300;

    public function __construct(
        public int $userId,
        public ?int $examId = null,
    ) {
        $this->onQueue((string) config('student_dashboard.snapshot_queue', 'default'));
    }

    public function uniqueId(): string
    {
        return sprintf('student-dashboard-snapshot:%d:%s', $this->userId, $this->examId ?? 'default');
    }

    public function handle(StudentDashboardSnapshotService $snapshotService): void
    {
        $snapshotService->rebuildByIds($this->userId, $this->examId);
    }

    public function backoff(): array
    {
        return [15, 60, 180];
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
