<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class AdminBackupRestore extends Model
{
    use HasFactory;

    public const MODE_NEW_DATABASE = 'new_database';
    public const MODE_REPLACE_CURRENT = 'replace_current';

    public const STATUS_PENDING = 'pending';
    public const STATUS_VALIDATING = 'validating';
    public const STATUS_WAITING_FOR_PRE_BACKUP = 'waiting_for_pre_backup';
    public const STATUS_PRE_BACKUP_RUNNING = 'pre_backup_running';
    public const STATUS_READY = 'ready';
    public const STATUS_QUEUED = 'queued';
    public const STATUS_RESTORING = 'restoring';
    public const STATUS_IMPORTING = 'importing';
    public const STATUS_VALIDATING_RESTORED_DATABASE = 'validating_restored_database';
    public const STATUS_RUNNING_SMOKE_CHECKS = 'running_smoke_checks';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_COMPLETED_WITH_WARNINGS = 'completed_with_warnings';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_ROLLBACK_REQUIRED = 'rollback_required';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'dry_run_completed_at' => 'datetime',
            'dry_run_report' => 'array',
            'validation_report' => 'array',
            'smoke_test_report' => 'array',
            'cutover_report' => 'array',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $restore): void {
            if (! $restore->public_id) {
                $restore->public_id = 'RST-'.strtoupper(Str::random(10));
            }
        });
    }

    public function backup(): BelongsTo
    {
        return $this->belongsTo(AdminBackup::class, 'admin_backup_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function preRestoreBackup(): BelongsTo
    {
        return $this->belongsTo(AdminBackup::class, 'pre_restore_backup_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(AdminBackupRestoreStep::class, 'restore_id');
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
