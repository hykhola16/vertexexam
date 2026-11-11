<?php

namespace Tests\Feature;

use App\Jobs\QueueHeartbeatJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class QueueFoundationTest extends TestCase
{
    public function test_heartbeat_job_runs_and_can_be_dispatched(): void
    {
        (new QueueHeartbeatJob)->handle();
        $this->assertNotNull(Cache::get('foundation:queue-heartbeat'));
        Queue::fake();
        QueueHeartbeatJob::dispatch();
        Queue::assertPushed(QueueHeartbeatJob::class);
    }
}
