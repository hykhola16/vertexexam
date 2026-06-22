<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class AdminBackup extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_VALIDATING = 'validating';
    public const STATUS_VALIDATED = 'validated';
    public const STATUS_INVALID = 'invalid';
    public const STATUS_UPLOADED = 'uploaded';
    public const STATUS_RESTORING = 'restoring';
    public const STATUS_RESTORED = 'restored';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
            'retention_until' => 'datetime',
            'manifest' => 'array',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $backup): void {
            if (! $backup->public_id) {
                $backup->public_id = 'BKP-'.strtoupper(Str::random(10));
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function restores(): HasMany
    {
        return $this->hasMany(AdminBackupRestore::class, 'admin_backup_id');
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
