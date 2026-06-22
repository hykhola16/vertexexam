<?php

namespace App\Services;

use App\Models\AdminBackup;
use App\Models\AdminBackupRestore;
use Illuminate\Support\Facades\File;
use ZipArchive;

class AdminBackupRestoreReadinessService
{
    public function __construct(
        private readonly AdminBackupValidationService $backupValidationService,
        private readonly AdminBackupRestoreTargetService $targetService,
        private readonly AdminBackupRestoreLockService $lockService,
        private readonly AdminDatabaseBackupService $databaseBackupService,
        private readonly AdminBackupStorageService $storageService,
    ) {
    }

    public function assess(AdminBackup $backup, string $mode, ?string $connectionName = null): array
    {
        $checks = [];
        $checks[] = $this->check('backup_validated', 'Validated backup status', $backup->status === AdminBackup::STATUS_VALIDATED ? 'pass' : 'fail', $backup->status === AdminBackup::STATUS_VALIDATED ? 'Backup status is validated.' : 'Backup must be validated before restore can be requested.', 'high', true);

        $packagePath = $this->resolvePackagePath($backup);
        $checks[] = $this->check('package_exists', 'Backup package exists', File::exists($packagePath) ? 'pass' : 'fail', File::exists($packagePath) ? 'Backup package file exists.' : 'Backup package file is missing.', 'high', true);

        $validation = $this->backupValidationService->validatePackage($backup);
        $checks[] = $this->check(
            'package_validation',
            'Re-validation before restore',
            in_array($validation['status'], ['Compatible', 'Compatible After Migrations'], true) ? 'pass' : ($validation['status'] === 'Needs Review' ? 'warn' : 'fail'),
            'Validation result: '.$validation['status'],
            $validation['status'] === 'Needs Review' ? 'medium' : 'high',
            ! in_array($validation['status'], ['Compatible', 'Compatible After Migrations', 'Needs Review'], true)
        );

        $checks[] = $this->check(
            'dry_run_exists',
            'Dry-run report exists',
            filled(data_get($backup->metadata, 'dry_run_report.status')) ? 'pass' : 'fail',
            filled(data_get($backup->metadata, 'dry_run_report.status')) ? 'Dry-run report exists on the backup record.' : 'Dry-run report is required before restore.',
            'high',
            (bool) config('backup.restore.require_dry_run', true)
        );

        $checks[] = $this->check(
            'sql_readable',
            'SQL gzip readability',
            $this->sqlReadable($packagePath) ? 'pass' : 'fail',
            $this->sqlReadable($packagePath) ? 'SQL dump gzip is readable.' : 'SQL dump gzip could not be read.',
            'high',
            true
        );

        $checks[] = $this->check(
            'required_tables',
            'Required tables visible in SQL sample',
            empty($this->missingRequiredTables($packagePath)) ? 'pass' : 'warn',
            empty($this->missingRequiredTables($packagePath))
                ? 'Required core tables were found in SQL sample.'
                : 'Some required tables were not detected in SQL sample: '.implode(', ', $this->missingRequiredTables($packagePath)),
            empty($this->missingRequiredTables($packagePath)) ? 'low' : 'medium',
            false
        );

        $workspace = $this->storageService->restoreWorkspaceRoot('readiness-preview');
        $checks[] = $this->check(
            'workspace_writable',
            'Restore workspace writable',
            $this->workspaceWritable($workspace) ? 'pass' : 'fail',
            $this->workspaceWritable($workspace) ? 'Restore workspace is writable.' : 'Restore workspace is not writable.',
            'high',
            true
        );

        $lockReadiness = $this->lockService->readiness();
        $lockStatus = $lockReadiness['supported'] ? ($mode === AdminBackupRestore::MODE_REPLACE_CURRENT && ! $lockReadiness['shared_safe'] ? 'fail' : ($lockReadiness['shared_safe'] ? 'pass' : 'warn')) : 'fail';
        $checks[] = $this->check(
            'restore_lock',
            'Distributed restore lock',
            $lockStatus,
            $lockReadiness['shared_safe']
                ? 'Shared lock store is configured.'
                : 'Shared lock store is not configured. New-database mode can proceed with warning, but destructive restore must stay blocked.',
            $lockStatus === 'fail' ? 'high' : 'medium',
            $mode === AdminBackupRestore::MODE_REPLACE_CURRENT
        );

        $checks[] = $this->check(
            'no_other_restore',
            'No other restore is running',
            $this->lockService->restoreRunning() ? 'fail' : 'pass',
            $this->lockService->restoreRunning() ? 'Another restore is already running.' : 'No concurrent restore is active.',
            'high',
            true
        );

        $checks[] = $this->check(
            'mysql_tool',
            'MySQL restore client available',
            $this->databaseBackupService->mysqlClientPath() ? 'pass' : 'fail',
            $this->databaseBackupService->mysqlClientPath() ? 'mysql client is available.' : 'mysql client was not detected on this server.',
            'high',
            true
        );

        if ($mode === AdminBackupRestore::MODE_NEW_DATABASE) {
            $checks = [...$checks, ...$this->targetChecks($connectionName)];
        } else {
            $checks[] = $this->check(
                'current_restore_feature_flag',
                'Emergency current database replacement feature flag',
                config('backup.restore.current_database_enabled', false) ? 'warn' : 'fail',
                config('backup.restore.current_database_enabled', false)
                    ? 'Current database replacement is enabled and remains dangerous.'
                    : (string) config('backup.restore.emergency_feature_message'),
                'high',
                true
            );
        }

        $hasBlockingFailure = collect($checks)->contains(fn (array $check) => ($check['blocking'] ?? false) && ($check['status'] === 'fail'));
        $hasWarnings = collect($checks)->contains(fn (array $check) => $check['status'] === 'warn');

        return [
            'status' => $hasBlockingFailure ? 'blocked' : ($hasWarnings ? 'ready_with_warnings' : 'ready'),
            'checked_at' => now()->toIso8601String(),
            'mode' => $mode,
            'target_connection_name' => $connectionName,
            'checks' => $checks,
            'validation_snapshot' => $validation,
        ];
    }

    private function targetChecks(?string $connectionName): array
    {
        if (! $connectionName) {
            return [
                $this->check('target_connection', 'Target connection selected', 'fail', 'A target restore connection must be selected.', 'high', true),
            ];
        }

        try {
            $target = $this->targetService->testConnection($connectionName);
        } catch (\Throwable $exception) {
            return [
                $this->check('target_connection', 'Target connection test', 'fail', 'Target connection failed: '.$this->sanitizeMessage($exception->getMessage()), 'high', true),
            ];
        }

        $pattern = (string) config('backup.restore.allowed_database_pattern', '(restore|staging|tmp|migration|dr)');
        $tableCount = $target['table_count'];

        return [
            $this->check('target_connection', 'Target connection test', 'pass', 'Target database connection succeeded.', 'low', true),
            $this->check(
                'target_not_current_db',
                'Target is not current production database',
                $this->targetService->isCurrentProductionTarget($connectionName) ? 'fail' : 'pass',
                $this->targetService->isCurrentProductionTarget($connectionName) ? 'Target matches the current production connection fingerprint.' : 'Target does not match the current production connection.',
                'high',
                true
            ),
            $this->check(
                'target_database_pattern',
                'Target database name pattern',
                preg_match('/'.$pattern.'/i', (string) $target['database']) === 1 ? 'pass' : 'warn',
                preg_match('/'.$pattern.'/i', (string) $target['database']) === 1
                    ? 'Target database name matches the allowed restore pattern.'
                    : 'Target database name does not match the recommended restore naming pattern.',
                'medium',
                false
            ),
            $this->check(
                'target_database_state',
                'Target database state',
                $tableCount === null ? 'warn' : (($tableCount === 0 || (bool) config('backup.restore.allow_non_empty_target', false)) ? 'pass' : 'fail'),
                $tableCount === null
                    ? 'Target database table count could not be determined.'
                    : ($tableCount === 0
                        ? 'Target database appears empty.'
                        : ((bool) config('backup.restore.allow_non_empty_target', false)
                            ? 'Target database is non-empty but allowlisted for replacement.'
                            : 'Target database is not empty and replacement is not allowlisted.')),
                $tableCount === 0 ? 'low' : 'high',
                $tableCount !== 0 && ! (bool) config('backup.restore.allow_non_empty_target', false)
            ),
            $this->check(
                'target_read_only',
                'Target database is writable',
                $target['read_only'] ? 'fail' : 'pass',
                $target['read_only'] ? 'Target connection is read-only.' : 'Target connection appears writable.',
                'high',
                true
            ),
        ];
    }

    private function sqlReadable(string $packagePath): bool
    {
        try {
            $zip = new ZipArchive();
            if ($zip->open($packagePath) !== true) {
                return false;
            }
            $stream = $zip->getStream('vertexexam-backup/database/database.sql.gz');
            if (! is_resource($stream)) {
                $zip->close();
                return false;
            }
            $tmpPath = tempnam(sys_get_temp_dir(), 'restore-readiness-');
            if ($tmpPath === false) {
                fclose($stream);
                $zip->close();
                return false;
            }
            $target = fopen($tmpPath, 'wb');
            if ($target === false) {
                fclose($stream);
                $zip->close();
                return false;
            }
            stream_copy_to_stream($stream, $target);
            fclose($stream);
            fclose($target);
            $zip->close();
            $gz = gzopen($tmpPath, 'rb');
            if ($gz === false) {
                File::delete($tmpPath);
                return false;
            }
            $line = gzgets($gz);
            gzclose($gz);
            File::delete($tmpPath);

            return $line !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    private function missingRequiredTables(string $packagePath): array
    {
        try {
            $lines = $this->backupValidationService->sampleSqlLines($packagePath, 1200);
        } catch (\Throwable) {
            return config('backup.restore.required_tables', []);
        }

        $tables = [];
        foreach ($lines as $line) {
            if (preg_match('/CREATE TABLE `([^`]+)`/i', $line, $matches) === 1) {
                $tables[] = $matches[1];
            }
        }

        return collect(config('backup.restore.required_tables', []))
            ->reject(fn (string $table) => in_array($table, $tables, true))
            ->values()
            ->all();
    }

    private function workspaceWritable(string $workspace): bool
    {
        try {
            File::ensureDirectoryExists($workspace);
            $probe = $workspace.DIRECTORY_SEPARATOR.'write-test.txt';
            File::put($probe, 'ok');
            File::delete($probe);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function resolvePackagePath(AdminBackup $backup): string
    {
        return $this->storageService->absoluteLocalPath((string) $backup->storage_path);
    }

    private function sanitizeMessage(string $message): string
    {
        return preg_replace('/(password|pwd|secret)=([^\\s]+)/i', '$1=[redacted]', $message) ?: 'Restore readiness error';
    }

    private function check(string $key, string $label, string $status, string $message, string $severity, bool $blocking): array
    {
        return compact('key', 'label', 'status', 'message', 'severity', 'blocking');
    }
}
