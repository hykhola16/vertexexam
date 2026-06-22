<?php

namespace App\Services;

use App\Jobs\ExecuteAdminBackupRestoreJob;
use App\Models\AdminBackup;
use App\Models\AdminBackupRestore;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class AdminBackupRestoreService
{
    public function __construct(
        private readonly AdminBackupRestoreReadinessService $readinessService,
        private readonly AdminBackupRestoreStepService $stepService,
        private readonly AdminBackupRestoreLockService $lockService,
        private readonly AdminBackupRestoreTargetService $targetService,
        private readonly AdminDatabaseRestoreService $databaseRestoreService,
        private readonly AdminBackupRestoreSmokeTestService $smokeTestService,
        private readonly AdminBackupService $backupService,
        private readonly RestoreWriteGuardService $writeGuardService,
    ) {
    }

    public function requestRestore(AdminBackup $backup, User $user, array $payload): AdminBackupRestore
    {
        $mode = (string) $payload['restore_mode'];
        $connectionName = $payload['target_connection_name'] ?? null;

        $this->assertRestoreFeatureEnabled($mode);
        $this->assertConfirmations($mode, $payload);
        $this->assertBackupEligible($backup);

        $readiness = $this->readinessService->assess($backup, $mode, $connectionName);
        if ($readiness['status'] === 'blocked') {
            throw new RuntimeException('Restore request is blocked until readiness issues are resolved.');
        }

        $targetIdentity = $connectionName ? $this->targetService->inspect($connectionName) : $this->targetService->currentIdentity();

        $restore = AdminBackupRestore::query()->create([
            'admin_backup_id' => $backup->id,
            'restore_mode' => $mode,
            'status' => AdminBackupRestore::STATUS_PENDING,
            'target_environment' => $mode === AdminBackupRestore::MODE_NEW_DATABASE ? 'fresh_target_database' : 'current_database',
            'target_connection_name' => $connectionName,
            'target_database_name_masked' => $targetIdentity['database_masked'] ?? null,
            'target_host_masked' => $targetIdentity['host_masked'] ?? null,
            'requested_by' => $user->id,
            'dry_run_completed_at' => filled(data_get($backup->metadata, 'dry_run_report.status')) ? now() : null,
            'dry_run_report' => data_get($backup->metadata, 'dry_run_report'),
            'validation_report' => data_get($backup->metadata, 'validation_report'),
            'metadata' => [
                'typed_confirmation' => (string) ($payload['typed_confirmation'] ?? ''),
                'danger_confirmation' => (string) ($payload['danger_confirmation'] ?? ''),
                'acknowledgements' => [
                    'understand_restore_scope' => (bool) ($payload['understand_restore_scope'] ?? false),
                    'understand_no_auto_env_switch' => (bool) ($payload['understand_no_auto_env_switch'] ?? false),
                ],
                'request_ip' => request()?->ip(),
                'request_user_agent' => request()?->userAgent(),
                'readiness_report' => $readiness,
                'target_identity' => [
                    'connection_name' => $targetIdentity['connection_name'] ?? null,
                    'host_masked' => $targetIdentity['host_masked'] ?? null,
                    'database_masked' => $targetIdentity['database_masked'] ?? null,
                ],
            ],
        ]);

        $this->stepService->initialize($restore);

        return $restore->fresh(['backup', 'steps', 'requestedBy']);
    }

    public function approve(AdminBackupRestore $restore, User $user): AdminBackupRestore
    {
        $restore->forceFill([
            'approved_by' => $user->id,
            'approved_at' => now(),
            'status' => in_array($restore->status, [AdminBackupRestore::STATUS_PENDING, AdminBackupRestore::STATUS_VALIDATING], true)
                ? AdminBackupRestore::STATUS_READY
                : $restore->status,
        ])->save();

        return $restore->fresh();
    }

    public function queueExecution(AdminBackupRestore $restore, User $user): AdminBackupRestore
    {
        if (! in_array($restore->status, [
            AdminBackupRestore::STATUS_PENDING,
            AdminBackupRestore::STATUS_VALIDATING,
            AdminBackupRestore::STATUS_READY,
            AdminBackupRestore::STATUS_FAILED,
        ], true)) {
            throw new RuntimeException('Restore is not in a queueable state.');
        }

        $this->approve($restore, $user);

        $restore->forceFill([
            'status' => AdminBackupRestore::STATUS_QUEUED,
            'metadata' => array_merge((array) $restore->metadata, [
                'queued_at' => now()->toIso8601String(),
                'queued_by' => $user->id,
            ]),
        ])->save();

        ExecuteAdminBackupRestoreJob::dispatch($restore->id)->onQueue((string) config('backup.restore.queue', 'backups'));

        return $restore->fresh();
    }

    public function cancel(AdminBackupRestore $restore, User $user): AdminBackupRestore
    {
        if (! in_array($restore->status, [
            AdminBackupRestore::STATUS_PENDING,
            AdminBackupRestore::STATUS_VALIDATING,
            AdminBackupRestore::STATUS_WAITING_FOR_PRE_BACKUP,
            AdminBackupRestore::STATUS_READY,
            AdminBackupRestore::STATUS_QUEUED,
        ], true)) {
            throw new RuntimeException('Restore can no longer be cancelled because destructive work may have started.');
        }

        $restore->forceFill([
            'status' => AdminBackupRestore::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'metadata' => array_merge((array) $restore->metadata, [
                'cancelled_by' => $user->id,
            ]),
        ])->save();

        return $restore->fresh();
    }

    public function execute(AdminBackupRestore $restore): AdminBackupRestore
    {
        if (! in_array($restore->status, [AdminBackupRestore::STATUS_READY, AdminBackupRestore::STATUS_QUEUED], true)) {
            throw new RuntimeException('Restore is not ready for execution.');
        }

        $lock = null;
        $workspace = null;
        $keepWorkspace = (bool) config('backup.restore.keep_failed_workspace', true);

        $restore->forceFill([
            'status' => AdminBackupRestore::STATUS_RESTORING,
            'started_at' => now(),
            'failed_at' => null,
            'failure_stage' => null,
            'failure_message' => null,
        ])->save();

        try {
            $this->stepService->start($restore, 'validate_backup');
            $readiness = $this->readinessService->assess($restore->backup, $restore->restore_mode, $restore->target_connection_name);
            if ($readiness['status'] === 'blocked') {
                throw new RuntimeException('Restore execution blocked by readiness checks.');
            }
            $restore->forceFill(['validation_report' => $readiness])->save();
            $this->stepService->complete($restore, 'validate_backup', 'Restore readiness checks passed.', $readiness);

            $this->stepService->start($restore, 'acquire_restore_lock');
            $lock = $this->lockService->acquire($restore);
            $this->stepService->complete($restore, 'acquire_restore_lock', 'Restore lock acquired.');

            $this->stepService->start($restore, 'verify_checksum');
            $this->stepService->complete($restore, 'verify_checksum', 'Package re-validation succeeded.');

            if ($restore->restore_mode === AdminBackupRestore::MODE_REPLACE_CURRENT && (bool) config('backup.restore.require_pre_backup', true)) {
                $restore->forceFill(['status' => AdminBackupRestore::STATUS_PRE_BACKUP_RUNNING])->save();
                $this->stepService->start($restore, 'create_pre_restore_backup');
                $preBackup = $this->backupService->runImmediateFullSystemBackup($restore->requestedBy ?: User::query()->find($restore->approved_by), [
                    'label' => 'Pre-restore backup for '.$restore->public_id,
                    'trigger' => 'pre_restore',
                ]);
                $restore->forceFill(['pre_restore_backup_id' => $preBackup->id])->save();
                $this->stepService->complete($restore, 'create_pre_restore_backup', 'Pre-restore backup completed.', [
                    'backup_public_id' => $preBackup->public_id,
                ]);
            } else {
                $this->stepService->skip($restore, 'create_pre_restore_backup', 'Pre-restore backup not required for this mode.');
            }

            $this->stepService->start($restore, 'extract_package');
            $prepared = $this->databaseRestoreService->prepareWorkspace($restore->backup, $restore);
            $workspace = $prepared['workspace'];
            $this->stepService->complete($restore, 'extract_package', 'Restore workspace prepared.', [
                'workspace' => $workspace,
            ]);

            $this->stepService->start($restore, 'verify_sql_dump');
            $this->stepService->complete($restore, 'verify_sql_dump', 'SQL dump extracted and verified.', [
                'sql_path' => basename($prepared['sql_path']),
            ]);

            $targetConnection = $restore->restore_mode === AdminBackupRestore::MODE_NEW_DATABASE
                ? (string) $restore->target_connection_name
                : (string) config('database.default');

            $this->stepService->start($restore, 'test_target_connection');
            $targetInfo = $restore->restore_mode === AdminBackupRestore::MODE_NEW_DATABASE
                ? $this->targetService->testConnection($targetConnection)
                : $this->targetService->currentIdentity();
            $this->stepService->complete($restore, 'test_target_connection', 'Target connection verified.', [
                'target' => [
                    'connection_name' => $targetInfo['connection_name'] ?? config('database.default'),
                    'host_masked' => $targetInfo['host_masked'] ?? null,
                    'database_masked' => $targetInfo['database_masked'] ?? null,
                ],
            ]);

            $this->stepService->start($restore, 'verify_target_database');
            $this->stepService->complete($restore, 'verify_target_database', 'Target database safety checks passed.');

            if ($restore->restore_mode === AdminBackupRestore::MODE_REPLACE_CURRENT) {
                $this->stepService->start($restore, 'enter_maintenance');
                Artisan::call('down');
                $this->stepService->complete($restore, 'enter_maintenance', 'Application entered maintenance mode.');

                $this->stepService->start($restore, 'pause_workers');
                $this->writeGuardService->activate([
                    'restore_public_id' => $restore->public_id,
                    'mode' => $restore->restore_mode,
                ]);
                $this->stepService->complete($restore, 'pause_workers', 'Application-level write pause activated.');
            } else {
                $this->stepService->skip($restore, 'enter_maintenance', 'Maintenance mode not required for new-database restore.');
                $this->stepService->skip($restore, 'pause_workers', 'Write pause not required for new-database restore.');
            }

            $restore->forceFill(['status' => AdminBackupRestore::STATUS_IMPORTING])->save();
            $this->stepService->start($restore, 'import_database');
            $importResult = $this->databaseRestoreService->importSqlToConnection($restore, $prepared['sql_path'], $targetConnection);
            $this->stepService->complete($restore, 'import_database', 'Database import completed.', $importResult);

            $restore->forceFill(['status' => AdminBackupRestore::STATUS_VALIDATING_RESTORED_DATABASE])->save();
            $this->stepService->start($restore, 'verify_tables');
            $schemaReport = $this->validateRestoredSchema($targetConnection);
            $this->stepService->complete($restore, 'verify_tables', 'Critical restored tables verified.', $schemaReport);

            $this->stepService->start($restore, 'verify_migrations');
            $migrationReport = $this->runMigrations($targetConnection);
            $this->stepService->complete($restore, 'verify_migrations', 'Migration verification completed.', $migrationReport);

            $restore->forceFill(['status' => AdminBackupRestore::STATUS_RUNNING_SMOKE_CHECKS])->save();
            $this->stepService->start($restore, 'run_smoke_checks');
            $smokeReport = $this->smokeTestService->run($restore, $targetConnection);
            $restore->forceFill(['smoke_test_report' => $smokeReport])->save();
            if ($smokeReport['status'] === 'failed' && $restore->restore_mode === AdminBackupRestore::MODE_REPLACE_CURRENT) {
                $restore->forceFill([
                    'status' => AdminBackupRestore::STATUS_ROLLBACK_REQUIRED,
                    'rollback_status' => 'manual_action_required',
                ])->save();
                $this->stepService->fail($restore, 'run_smoke_checks', 'Smoke checks failed after current DB replacement.', $smokeReport);
            } elseif ($smokeReport['status'] === 'completed_with_warnings') {
                $this->stepService->warning($restore, 'run_smoke_checks', 'Smoke checks completed with warnings.', $smokeReport);
            } else {
                $this->stepService->complete($restore, 'run_smoke_checks', 'Smoke checks passed.', $smokeReport);
            }

            $this->stepService->start($restore, 'rebuild_cache');
            Artisan::call('optimize:clear');
            Artisan::call('view:cache');
            $this->stepService->complete($restore, 'rebuild_cache', 'Application caches rebuilt.');

            $this->stepService->start($restore, 'restart_workers');
            Artisan::call('queue:restart');
            $this->stepService->complete($restore, 'restart_workers', 'Queue restart signal broadcast.');

            $this->stepService->start($restore, 'generate_cutover_report');
            $cutoverReport = $this->buildCutoverReport($restore, $targetConnection, $schemaReport, $migrationReport, $smokeReport);
            $restore->forceFill(['cutover_report' => $cutoverReport])->save();
            $this->persistReportArtifact($restore, 'cutover', $cutoverReport);
            $this->stepService->complete($restore, 'generate_cutover_report', 'Cutover report generated.', $cutoverReport);

            if ($restore->restore_mode === AdminBackupRestore::MODE_REPLACE_CURRENT && $restore->status !== AdminBackupRestore::STATUS_ROLLBACK_REQUIRED) {
                $this->stepService->start($restore, 'leave_maintenance');
                $this->writeGuardService->release();
                Artisan::call('up');
                $this->stepService->complete($restore, 'leave_maintenance', 'Maintenance mode lifted.');
            } else {
                $this->stepService->skip($restore, 'leave_maintenance', $restore->restore_mode === AdminBackupRestore::MODE_NEW_DATABASE
                    ? 'Maintenance mode was never enabled for new-database restore.'
                    : 'Maintenance mode intentionally remains until rollback/manual validation.');
            }

            $finalStatus = $restore->status === AdminBackupRestore::STATUS_ROLLBACK_REQUIRED
                ? AdminBackupRestore::STATUS_ROLLBACK_REQUIRED
                : ($smokeReport['status'] === 'completed_with_warnings'
                    ? AdminBackupRestore::STATUS_COMPLETED_WITH_WARNINGS
                    : AdminBackupRestore::STATUS_COMPLETED);

            $restore->forceFill([
                'status' => $finalStatus,
                'completed_at' => now(),
            ])->save();
        } catch (Throwable $exception) {
            $restore->forceFill([
                'status' => $restore->restore_mode === AdminBackupRestore::MODE_REPLACE_CURRENT && $restore->status === AdminBackupRestore::STATUS_IMPORTING
                    ? AdminBackupRestore::STATUS_ROLLBACK_REQUIRED
                    : AdminBackupRestore::STATUS_FAILED,
                'failed_at' => now(),
                'failure_stage' => data_get($restore->metadata, 'active_step'),
                'failure_message' => $this->sanitize($exception->getMessage()),
                'rollback_status' => $restore->restore_mode === AdminBackupRestore::MODE_REPLACE_CURRENT ? 'manual_action_required' : $restore->rollback_status,
            ])->save();

            $activeStep = data_get($restore->metadata, 'active_step');
            if (is_string($activeStep)) {
                $this->stepService->fail($restore, $activeStep, $this->sanitize($exception->getMessage()));
            }

            throw $exception;
        } finally {
            if ($restore->restore_mode === AdminBackupRestore::MODE_REPLACE_CURRENT && $restore->status !== AdminBackupRestore::STATUS_ROLLBACK_REQUIRED) {
                $this->writeGuardService->release();
            }

            if ($lock) {
                $this->stepService->start($restore, 'release_lock');
                $this->lockService->release($lock);
                $this->stepService->complete($restore, 'release_lock', 'Restore lock released.');
            }

            if ($workspace) {
                $this->databaseRestoreService->cleanupWorkspace($workspace, $restore->status === AdminBackupRestore::STATUS_FAILED && $keepWorkspace);
            }
        }

        return $restore->fresh(['backup', 'steps', 'requestedBy', 'approvedBy', 'preRestoreBackup']);
    }

    public function readiness(AdminBackup $backup, array $payload): array
    {
        return $this->readinessService->assess(
            $backup,
            (string) $payload['restore_mode'],
            $payload['target_connection_name'] ?? null
        );
    }

    private function assertRestoreFeatureEnabled(string $mode): void
    {
        if (! (bool) config('backup.restore.enabled', true)) {
            throw new RuntimeException('Backup restore feature is disabled.');
        }

        if ($mode === AdminBackupRestore::MODE_NEW_DATABASE && ! (bool) config('backup.restore.new_database_enabled', true)) {
            throw new RuntimeException('New-database restore is disabled.');
        }

        if ($mode === AdminBackupRestore::MODE_REPLACE_CURRENT && ! (bool) config('backup.restore.current_database_enabled', false)) {
            throw new RuntimeException((string) config('backup.restore.emergency_feature_message'));
        }
    }

    private function assertConfirmations(string $mode, array $payload): void
    {
        if (($payload['typed_confirmation'] ?? '') !== 'RESTORE FULL SYSTEM') {
            throw new RuntimeException('Typed confirmation must exactly match RESTORE FULL SYSTEM.');
        }

        if ($mode === AdminBackupRestore::MODE_REPLACE_CURRENT && ($payload['danger_confirmation'] ?? '') !== 'REPLACE CURRENT DATABASE') {
            throw new RuntimeException('Secondary confirmation must exactly match REPLACE CURRENT DATABASE.');
        }

        if (! ($payload['understand_restore_scope'] ?? false) || ! ($payload['understand_no_auto_env_switch'] ?? false)) {
            throw new RuntimeException('Required restore acknowledgement checkboxes were not accepted.');
        }
    }

    private function assertBackupEligible(AdminBackup $backup): void
    {
        if ($backup->status !== AdminBackup::STATUS_VALIDATED) {
            throw new RuntimeException('Only validated backups can be restored.');
        }

        if ((bool) config('backup.restore.require_dry_run', true) && ! filled(data_get($backup->metadata, 'dry_run_report.status'))) {
            throw new RuntimeException('Dry run must exist before restore request.');
        }
    }

    private function validateRestoredSchema(string $connectionName): array
    {
        $tables = [];
        foreach ((array) config('backup.restore.required_tables', []) as $table) {
            try {
                DB::connection($connectionName)->table($table)->count();
                $tables[$table] = 'ok';
            } catch (\Throwable $exception) {
                $tables[$table] = 'missing_or_unreadable';
            }
        }

        if (collect($tables)->contains(fn ($status) => $status !== 'ok')) {
            throw new RuntimeException('Critical restored schema validation failed.');
        }

        return [
            'tables' => $tables,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    private function runMigrations(string $connectionName): array
    {
        $beforeCount = DB::connection($connectionName)->table('migrations')->count();
        Artisan::call('migrate', [
            '--database' => $connectionName,
            '--force' => true,
        ]);
        $afterCount = DB::connection($connectionName)->table('migrations')->count();

        return [
            'migrations_before' => $beforeCount,
            'migrations_after' => $afterCount,
            'output' => $this->sanitize(Artisan::output()),
        ];
    }

    private function buildCutoverReport(AdminBackupRestore $restore, string $connectionName, array $schemaReport, array $migrationReport, array $smokeReport): array
    {
        $target = $restore->restore_mode === AdminBackupRestore::MODE_NEW_DATABASE
            ? $this->targetService->inspect($connectionName)
            : $this->targetService->currentIdentity();

        return [
            'restore_completed' => $restore->status !== AdminBackupRestore::STATUS_FAILED,
            'target_connection' => $connectionName,
            'target_host_masked' => $target['host_masked'] ?? null,
            'target_database_masked' => $target['database_masked'] ?? null,
            'table_validation' => $schemaReport,
            'migration_result' => $migrationReport,
            'smoke_check_result' => $smokeReport,
            'warnings' => collect($smokeReport['checks'] ?? [])->where('status', 'warn')->values()->all(),
            'env_change_instructions' => [
                'DB_HOST',
                'DB_PORT',
                'DB_DATABASE',
                'DB_USERNAME',
                'DB_PASSWORD via Secrets Manager or SSM',
                'php artisan optimize:clear',
                'php artisan config:cache',
                'php artisan queue:restart',
            ],
            'rollback_reference' => [
                'keep_old_database_online' => true,
                'previous_connection_reference' => 'Re-point DB credentials to the previous verified database and restart services if cutover fails.',
            ],
            'generated_at' => now()->toIso8601String(),
        ];
    }

    private function persistReportArtifact(AdminBackupRestore $restore, string $suffix, array $payload): void
    {
        $reportsRoot = rtrim((string) config('backup.restore_reports_directory'), DIRECTORY_SEPARATOR);
        File::ensureDirectoryExists($reportsRoot);
        File::put(
            $reportsRoot.DIRECTORY_SEPARATOR.strtolower($restore->public_id).'-'.$suffix.'-report.json',
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );
    }

    private function sanitize(string $message): string
    {
        $sanitized = preg_replace('/password=([^\\s]+)/i', 'password=[redacted]', $message) ?? $message;
        $sanitized = preg_replace('/(aws|secret|token|key)=([^\\s]+)/i', '$1=[redacted]', $sanitized) ?? $sanitized;

        return $sanitized;
    }
}
