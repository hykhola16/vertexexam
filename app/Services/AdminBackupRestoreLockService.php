<?php

namespace App\Services;

use App\Models\AdminBackupRestore;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

class AdminBackupRestoreLockService
{
    public function readiness(): array
    {
        $store = (string) config('backup.restore.lock_store', config('cache.default', 'file'));
        $supportedDrivers = ['redis', 'database', 'memcached', 'file', 'array'];
        $driver = (string) config("cache.stores.{$store}.driver", $store);
        $supported = in_array($driver, $supportedDrivers, true);

        return [
            'store' => $store,
            'driver' => $driver,
            'supported' => $supported,
            'shared_safe' => in_array($driver, ['redis', 'database', 'memcached'], true),
        ];
    }

    public function acquire(AdminBackupRestore $restore): Lock
    {
        $lock = Cache::store($this->store())->lock(
            (string) config('backup.restore.lock_key', 'admin-backup-restore-global-lock'),
            (int) config('backup.restore.lock_seconds', 10800)
        );

        if (! $lock->get()) {
            throw new RuntimeException('Another restore lock is already active.');
        }

        $restore->forceFill([
            'metadata' => array_merge((array) $restore->metadata, [
                'lock_owner_token' => (string) Str::uuid(),
                'lock_store' => $this->store(),
                'lock_acquired_at' => now()->toIso8601String(),
            ]),
        ])->save();

        return $lock;
    }

    public function restoreRunning(): bool
    {
        return \App\Models\AdminBackupRestore::query()
            ->whereIn('status', [
                \App\Models\AdminBackupRestore::STATUS_QUEUED,
                \App\Models\AdminBackupRestore::STATUS_RESTORING,
                \App\Models\AdminBackupRestore::STATUS_IMPORTING,
                \App\Models\AdminBackupRestore::STATUS_VALIDATING_RESTORED_DATABASE,
                \App\Models\AdminBackupRestore::STATUS_RUNNING_SMOKE_CHECKS,
            ])->exists();
    }

    public function release(?Lock $lock): void
    {
        rescue(fn () => $lock?->release(), report: false);
    }

    private function store(): string
    {
        return (string) config('backup.restore.lock_store', config('cache.default', 'file'));
    }
}
