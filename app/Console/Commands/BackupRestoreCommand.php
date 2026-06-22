<?php

namespace App\Console\Commands;

use App\Models\AdminBackup;
use App\Models\User;
use App\Services\AdminBackupRestoreService;
use Illuminate\Console\Command;
use RuntimeException;

class BackupRestoreCommand extends Command
{
    protected $signature = 'backups:restore
        {backup : Backup public ID}
        {--mode=new_database : Restore mode}
        {--connection= : Allowlisted restore target connection for new_database mode}
        {--confirm-current-database-replacement : Required for destructive current database replacement}
        {--approve-only : Create and approve the restore request without queueing execution}';

    protected $description = 'Create and queue a guarded restore request from the CLI.';

    public function handle(AdminBackupRestoreService $restoreService): int
    {
        $backup = AdminBackup::query()->where('public_id', (string) $this->argument('backup'))->first();

        if (! $backup) {
            $this->error('Backup not found.');

            return self::FAILURE;
        }

        $operator = User::query()
            ->where('role', 'admin')
            ->where('is_super_admin', true)
            ->orderBy('id')
            ->first();

        if (! $operator) {
            $this->error('No super admin user is available to own this restore request.');

            return self::FAILURE;
        }

        $mode = (string) $this->option('mode');
        if ($mode === 'replace_current' && ! $this->option('confirm-current-database-replacement')) {
            $this->error('Destructive current database replacement requires --confirm-current-database-replacement.');

            return self::FAILURE;
        }

        try {
            $restore = $restoreService->requestRestore($backup, $operator, [
                'restore_mode' => $mode,
                'target_connection_name' => $this->option('connection') ?: null,
                'typed_confirmation' => 'RESTORE FULL SYSTEM',
                'danger_confirmation' => $mode === 'replace_current' ? 'REPLACE CURRENT DATABASE' : null,
                'understand_restore_scope' => true,
                'understand_no_auto_env_switch' => true,
            ]);

            $restore = $restoreService->approve($restore, $operator);

            if (! $this->option('approve-only')) {
                $restore = $restoreService->queueExecution($restore, $operator);
            }
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Restore %s created for backup %s with status %s.',
            $restore->public_id,
            $backup->public_id,
            $restore->status
        ));

        return self::SUCCESS;
    }
}
