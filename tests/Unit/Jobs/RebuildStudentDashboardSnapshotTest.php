<?php

namespace Tests\Unit\Jobs;

use App\Jobs\RebuildStudentDashboardSnapshot;
use Tests\TestCase;

class RebuildStudentDashboardSnapshotTest extends TestCase
{
    public function test_snapshot_job_defaults_to_default_queue_lane(): void
    {
        config(['student_dashboard.snapshot_queue' => 'default']);

        $job = new RebuildStudentDashboardSnapshot(1);

        $this->assertSame('default', $job->queue);
    }

    public function test_snapshot_job_can_be_routed_to_custom_queue_lane(): void
    {
        config(['student_dashboard.snapshot_queue' => 'analytics']);

        $job = new RebuildStudentDashboardSnapshot(1);

        $this->assertSame('analytics', $job->queue);
    }

    public function test_snapshot_job_exposes_retry_and_lock_defaults(): void
    {
        $job = new RebuildStudentDashboardSnapshot(1);

        $this->assertSame(3, $job->tries);
        $this->assertSame(120, $job->timeout);
        $this->assertSame(300, $job->uniqueFor);
        $this->assertSame([15, 60, 180], $job->backoff());
    }
}
