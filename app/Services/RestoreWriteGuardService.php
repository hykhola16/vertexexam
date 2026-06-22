<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class RestoreWriteGuardService
{
    public function isWritePauseActive(): bool
    {
        return (bool) Cache::store($this->store())->get($this->key(), false);
    }

    public function activate(array $payload = []): void
    {
        Cache::store($this->store())->put($this->key(), [
            'active' => true,
            'payload' => $payload,
            'activated_at' => now()->toIso8601String(),
        ], now()->addSeconds((int) config('backup.restore.lock_seconds', 10800)));
    }

    public function release(): void
    {
        Cache::store($this->store())->forget($this->key());
    }

    public function payload(): array
    {
        $value = Cache::store($this->store())->get($this->key());

        return is_array($value) ? $value : [];
    }

    private function key(): string
    {
        return (string) config('backup.restore.write_pause_key', 'admin-backup-restore-write-pause');
    }

    private function store(): string
    {
        return (string) config('backup.restore.lock_store', config('cache.default', 'file'));
    }
}
