<?php

namespace App\Jobs;

use App\Services\AdminBackupRestoreService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExecuteAdminBackupRestoreJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout;
    public bool $failOnTimeout = true;

    public function __construct(
        public int $restoreId
    ) {
        $this->timeout = (int) config('backup.restore.timeout', 7200);
    }

    public function handle(AdminBackupRestoreService $restoreService): void
    {
        $restore = \App\Models\AdminBackupRestore::query()->with(['backup', 'requestedBy', 'steps'])->find($this->restoreId);

        if (! $restore || $restore->status === \App\Models\AdminBackupRestore::STATUS_CANCELLED) {
            return;
        }

        $restoreService->execute($restore);
    }
}
