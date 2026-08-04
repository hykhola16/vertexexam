<?php

namespace App\Jobs;

use App\Services\Payments\GooglePlayRtdnService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessGooglePlayRtdnJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public int $timeout = 120;

    public int $uniqueFor = 1800;

    public function __construct(
        public readonly int $messageId,
    ) {
        $this->onQueue('billing');
    }

    public function uniqueId(): string
    {
        return sprintf('google-play-rtdn:%d', $this->messageId);
    }

    public function handle(GooglePlayRtdnService $service): void
    {
        $result = $service->processQueuedMessage($this->messageId);

        if (($result['outcome'] ?? null) === 'retry' && isset($result['delay_seconds'])) {
            $this->release((int) $result['delay_seconds']);
        }
    }
}
