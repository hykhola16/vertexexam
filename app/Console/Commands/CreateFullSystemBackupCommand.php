<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AdminBackupService;
use App\Services\RestoreWriteGuardService;
use Illuminate\Console\Command;

class CreateFullSystemBackupCommand extends Command
{
    protected $signature = 'backups:create-full-system
        {--label= : Optional backup label}
        {--disk= : Optional remote disk override}
        {--include-media-copy : Request media copy mode}
        {--scheduled : Mark the backup as scheduler-created}';

    protected $description = 'Queue a full system backup package for the whole VertexExam project.';

    public function handle(AdminBackupService $backupService, RestoreWriteGuardService $writeGuardService): int
    {
        if ($writeGuardService->isWritePauseActive()) {
            $this->warn('Backup queueing skipped because a destructive restore write pause is active.');

            return self::SUCCESS;
        }

        $systemUser = User::query()
            ->where('role', 'admin')
            ->orderByDesc('is_super_admin')
            ->orderBy('id')
            ->first();

        if (! $systemUser) {
            $this->error('No admin user exists to own the backup record.');

            return self::FAILURE;
        }

        $backup = $backupService->queueFullSystemBackup($systemUser, [
            'label' => $this->option('label') ?: ('Scheduled Full Backup '.now()->format('d M Y H:i')),
            'storage_disk' => $this->option('disk'),
            'include_media_copy' => (bool) $this->option('include-media-copy'),
            'trigger' => $this->option('scheduled') ? 'scheduler' : 'artisan',
        ]);

        $this->info(sprintf('Backup %s queued successfully.', $backup->public_id));

        return self::SUCCESS;
    }
}
