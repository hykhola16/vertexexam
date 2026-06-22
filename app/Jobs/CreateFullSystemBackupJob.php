<?php

namespace App\Jobs;

use App\Services\AdminBackupService;
use App\Services\RestoreWriteGuardService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CreateFullSystemBackupJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $backupId
    ) {
    }

    public function handle(AdminBackupService $backupService, RestoreWriteGuardService $writeGuardService): void
    {
        if ($writeGuardService->isWritePauseActive()) {
            return;
        }

        $backupService->executeQueuedBackup($this->backupId);
    }
}
