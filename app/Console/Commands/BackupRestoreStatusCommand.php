<?php

namespace App\Console\Commands;

use App\Models\AdminBackupRestore;
use Illuminate\Console\Command;

class BackupRestoreStatusCommand extends Command
{
    protected $signature = 'backups:restore-status {restore : Restore public ID}';

    protected $description = 'Show the current status, failure info, and step timeline for a restore request.';

    public function handle(): int
    {
        $restore = AdminBackupRestore::query()
            ->with(['backup', 'steps'])
            ->where('public_id', (string) $this->argument('restore'))
            ->first();

        if (! $restore) {
            $this->error('Restore not found.');

            return self::FAILURE;
        }

        $payload = [
            'restore' => [
                'public_id' => $restore->public_id,
                'backup_public_id' => $restore->backup?->public_id,
                'status' => $restore->status,
                'restore_mode' => $restore->restore_mode,
                'target_connection_name' => $restore->target_connection_name,
                'target_host_masked' => $restore->target_host_masked,
                'target_database_name_masked' => $restore->target_database_name_masked,
                'started_at' => optional($restore->started_at)?->toIso8601String(),
                'completed_at' => optional($restore->completed_at)?->toIso8601String(),
                'failed_at' => optional($restore->failed_at)?->toIso8601String(),
                'failure_stage' => $restore->failure_stage,
                'failure_message' => $restore->failure_message,
                'rollback_status' => $restore->rollback_status,
            ],
            'steps' => $restore->steps->map(fn ($step) => [
                'step_key' => $step->step_key,
                'step_label' => $step->step_label,
                'status' => $step->status,
                'started_at' => optional($step->started_at)?->toIso8601String(),
                'completed_at' => optional($step->completed_at)?->toIso8601String(),
                'duration_ms' => $step->duration_ms,
                'message' => $step->message,
            ])->values()->all(),
        ];

        $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
