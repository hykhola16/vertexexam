<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

final class QueueHeartbeatJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $tries = 3;
    public array $backoff = [5,20,60];
    public function __construct()
    {
        $this->onQueue('diagnostics');
    }
    public function handle(): void
    {
        Cache::put('foundation:queue-heartbeat', now()->toIso8601String(), (int) config('foundation.queue_heartbeat_ttl_seconds',300));
    }
}
