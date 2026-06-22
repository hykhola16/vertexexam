<?php

namespace App\Console\Commands;

use App\Models\AdminBackup;
use App\Services\AdminBackupRestoreService;
use Illuminate\Console\Command;

class BackupRestoreReadinessCommand extends Command
{
    protected $signature = 'backups:restore-readiness
        {backup : Backup public ID}
        {--mode=new_database : Restore mode}
        {--connection= : Allowlisted restore target connection for new_database mode}';

    protected $description = 'Run guarded restore readiness checks for a validated backup.';

    public function handle(AdminBackupRestoreService $restoreService): int
    {
        $backup = AdminBackup::query()->where('public_id', (string) $this->argument('backup'))->first();

        if (! $backup) {
            $this->error('Backup not found.');

            return self::FAILURE;
        }

        $report = $restoreService->readiness($backup, [
            'restore_mode' => (string) $this->option('mode'),
            'target_connection_name' => $this->option('connection') ?: null,
        ]);

        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $report['status'] === 'blocked' ? self::FAILURE : self::SUCCESS;
    }
}
