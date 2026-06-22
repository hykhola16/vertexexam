<?php

namespace App\Services;

use App\Models\AdminBackupRestore;
use App\Models\AdminBackupRestoreStep;

class AdminBackupRestoreStepService
{
    public const DEFAULT_STEPS = [
        'validate_backup' => 'Validate backup package',
        'verify_checksum' => 'Verify package checksum',
        'extract_package' => 'Extract required restore files',
        'verify_sql_dump' => 'Verify SQL dump',
        'create_pre_restore_backup' => 'Create pre-restore backup',
        'test_target_connection' => 'Test target connection',
        'verify_target_database' => 'Verify target database',
        'enter_maintenance' => 'Enter maintenance mode',
        'acquire_restore_lock' => 'Acquire restore lock',
        'pause_workers' => 'Pause application writes',
        'import_database' => 'Import database',
        'verify_tables' => 'Verify restored tables',
        'verify_migrations' => 'Run and verify migrations',
        'run_smoke_checks' => 'Run smoke checks',
        'rebuild_cache' => 'Rebuild cache',
        'restart_workers' => 'Restart workers',
        'generate_cutover_report' => 'Generate cutover report',
        'release_lock' => 'Release restore lock',
        'leave_maintenance' => 'Leave maintenance mode',
    ];

    public function initialize(AdminBackupRestore $restore): void
    {
        if ($restore->steps()->exists()) {
            return;
        }

        foreach (self::DEFAULT_STEPS as $key => $label) {
            $restore->steps()->create([
                'step_key' => $key,
                'step_label' => $label,
                'status' => AdminBackupRestoreStep::STATUS_PENDING,
            ]);
        }
    }

    public function start(AdminBackupRestore $restore, string $key, ?array $details = null): AdminBackupRestoreStep
    {
        $step = $this->step($restore, $key);
        $step->forceFill([
            'status' => AdminBackupRestoreStep::STATUS_RUNNING,
            'started_at' => now(),
            'completed_at' => null,
            'message' => null,
            'details' => $details,
        ])->save();

        $restore->forceFill([
            'metadata' => array_merge((array) $restore->metadata, [
                'active_step' => $key,
                'active_step_started_at' => now()->toIso8601String(),
            ]),
        ])->save();

        return $step;
    }

    public function complete(AdminBackupRestore $restore, string $key, ?string $message = null, ?array $details = null): void
    {
        $this->finish($restore, $key, AdminBackupRestoreStep::STATUS_COMPLETED, $message, $details);
    }

    public function warning(AdminBackupRestore $restore, string $key, ?string $message = null, ?array $details = null): void
    {
        $this->finish($restore, $key, AdminBackupRestoreStep::STATUS_WARNING, $message, $details);
    }

    public function fail(AdminBackupRestore $restore, string $key, ?string $message = null, ?array $details = null): void
    {
        $this->finish($restore, $key, AdminBackupRestoreStep::STATUS_FAILED, $message, $details);
    }

    public function skip(AdminBackupRestore $restore, string $key, ?string $message = null, ?array $details = null): void
    {
        $this->finish($restore, $key, AdminBackupRestoreStep::STATUS_SKIPPED, $message, $details);
    }

    private function finish(AdminBackupRestore $restore, string $key, string $status, ?string $message, ?array $details): void
    {
        $step = $this->step($restore, $key);
        $startedAt = $step->started_at ?? now();
        $completedAt = now();

        $step->forceFill([
            'status' => $status,
            'started_at' => $startedAt,
            'completed_at' => $completedAt,
            'duration_ms' => max(0, $completedAt->diffInMilliseconds($startedAt)),
            'message' => $message,
            'details' => $details,
        ])->save();

        $restore->forceFill([
            'metadata' => array_merge((array) $restore->metadata, [
                'last_completed_step' => $key,
                'active_step' => null,
            ]),
        ])->save();
    }

    private function step(AdminBackupRestore $restore, string $key): AdminBackupRestoreStep
    {
        return $restore->steps()->firstOrCreate(
            ['step_key' => $key],
            [
                'step_label' => self::DEFAULT_STEPS[$key] ?? str($key)->headline()->toString(),
                'status' => AdminBackupRestoreStep::STATUS_PENDING,
            ]
        );
    }
}
