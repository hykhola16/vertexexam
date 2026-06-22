<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminBackupRestoreTargetService
{
    public function allowedConnections(): array
    {
        return array_values(array_filter((array) config('backup.restore.allowed_connections', [])));
    }

    public function inspect(string $connectionName): array
    {
        if (! in_array($connectionName, $this->allowedConnections(), true)) {
            throw new RuntimeException('Selected restore connection is not allowlisted.');
        }

        $connection = (array) config("database.connections.{$connectionName}", []);

        if (empty($connection)) {
            throw new RuntimeException('Selected restore connection is not configured.');
        }

        $host = (string) ($connection['host'] ?? '');
        $port = (string) ($connection['port'] ?? '');
        $database = (string) ($connection['database'] ?? '');
        $driver = (string) ($connection['driver'] ?? '');

        return [
            'connection_name' => $connectionName,
            'driver' => $driver,
            'host' => $host,
            'host_masked' => $this->maskHost($host),
            'port' => $port,
            'database' => $database,
            'database_masked' => $this->maskDatabase($database),
            'username_configured' => filled($connection['username'] ?? null),
            'password_configured' => filled($connection['password'] ?? null),
            'fingerprint' => sha1(json_encode([
                'host' => $host,
                'port' => $port,
                'database' => $database,
                'driver' => $driver,
            ])),
        ];
    }

    public function currentIdentity(): array
    {
        $default = (string) config('database.default');
        $connection = (array) config("database.connections.{$default}", []);

        return [
            'connection_name' => $default,
            'driver' => (string) ($connection['driver'] ?? ''),
            'host' => (string) ($connection['host'] ?? ''),
            'port' => (string) ($connection['port'] ?? ''),
            'database' => (string) ($connection['database'] ?? ''),
            'host_masked' => $this->maskHost((string) ($connection['host'] ?? '')),
            'database_masked' => $this->maskDatabase((string) ($connection['database'] ?? '')),
            'fingerprint' => sha1(json_encode([
                'host' => (string) ($connection['host'] ?? ''),
                'port' => (string) ($connection['port'] ?? ''),
                'database' => (string) ($connection['database'] ?? ''),
                'driver' => (string) ($connection['driver'] ?? ''),
            ])),
        ];
    }

    public function testConnection(string $connectionName): array
    {
        $identity = $this->inspect($connectionName);
        $connection = DB::connection($connectionName);
        $pdo = $connection->getPdo();
        $connection->select('select 1');

        return [
            ...$identity,
            'connected' => $pdo !== null,
            'table_count' => $this->safeTableCount($connectionName),
            'character_set' => $this->readVariable($connectionName, 'character_set_database'),
            'read_only' => (bool) ((int) ($this->readVariable($connectionName, 'read_only') ?? 0)),
        ];
    }

    public function isCurrentProductionTarget(string $connectionName): bool
    {
        $target = $this->inspect($connectionName);
        $current = $this->currentIdentity();

        return $target['fingerprint'] === $current['fingerprint'];
    }

    public function safeTableCount(string $connectionName): ?int
    {
        try {
            $rows = DB::connection($connectionName)->select('SHOW TABLES');

            return count($rows);
        } catch (\Throwable) {
            return null;
        }
    }

    private function readVariable(string $connectionName, string $name): ?string
    {
        try {
            $row = collect(DB::connection($connectionName)->select('SHOW VARIABLES LIKE ?', [$name]))->first();
            if (! $row) {
                return null;
            }

            return (string) ($row->Value ?? $row->value ?? null);
        } catch (\Throwable) {
            return null;
        }
    }

    private function maskHost(string $host): string
    {
        if ($host === '') {
            return 'not-configured';
        }

        $segments = explode('.', $host);
        $first = array_shift($segments);
        $maskedFirst = $first !== null ? substr($first, 0, 2).str_repeat('*', max(1, strlen($first) - 2)) : '***';

        return implode('.', array_filter([$maskedFirst, ...$segments]));
    }

    private function maskDatabase(string $database): string
    {
        if ($database === '') {
            return 'not-configured';
        }

        return strlen($database) <= 4
            ? str_repeat('*', strlen($database))
            : substr($database, 0, 4).'_****';
    }
}
