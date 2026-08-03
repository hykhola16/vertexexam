<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

class AdminDatabaseBackupService
{
    public function mysqldumpPath(): ?string
    {
        return $this->detectMysqldumpPath();
    }

    public function mysqlClientPath(): ?string
    {
        return $this->detectMysqlClientPath();
    }

    public function createCompressedDump(string $workingDirectory): array
    {
        $connectionName = Config::get('database.default');
        $connection = Config::get("database.connections.{$connectionName}");
        $driver = data_get($connection, 'driver');

        if ($driver !== 'mysql') {
            throw new RuntimeException(sprintf('Database driver [%s] is not currently supported for full backup export.', $driver));
        }

        $mysqldumpPath = $this->detectMysqldumpPath();

        if (! $mysqldumpPath) {
            throw new RuntimeException('mysqldump executable was not found on this server.');
        }

        File::ensureDirectoryExists($workingDirectory);

        $sqlPath = $workingDirectory.DIRECTORY_SEPARATOR.'database.sql';
        $sqlGzPath = $workingDirectory.DIRECTORY_SEPARATOR.'database.sql.gz';
        $stderrPath = $workingDirectory.DIRECTORY_SEPARATOR.'database-dump-error.log';

        $process = new Process([
            $mysqldumpPath,
            '--host='.(string) data_get($connection, 'host', '127.0.0.1'),
            '--port='.(string) data_get($connection, 'port', 3306),
            '--user='.(string) data_get($connection, 'username', 'root'),
            '--skip-lock-tables',
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--set-gtid-purged=OFF',
            '--no-tablespaces',
            '--default-character-set=utf8mb4',
            (string) data_get($connection, 'database'),
        ]);

        $process->setTimeout((int) config('backup.dump_timeout_seconds', 1800));
        $process->setEnv([
            'MYSQL_PWD' => (string) data_get($connection, 'password', ''),
        ]);

        $sqlHandle = fopen($sqlPath, 'wb');
        $stderrHandle = fopen($stderrPath, 'wb');

        if ($sqlHandle === false || $stderrHandle === false) {
            throw new RuntimeException('Unable to open local files for backup dump generation.');
        }

        try {
            $process->run(function (string $type, string $buffer) use ($sqlHandle, $stderrHandle): void {
                if ($type === Process::ERR) {
                    fwrite($stderrHandle, $buffer);

                    return;
                }

                fwrite($sqlHandle, $buffer);
            });
        } finally {
            fclose($sqlHandle);
            fclose($stderrHandle);
        }

        if (! $process->isSuccessful()) {
            $stderr = File::exists($stderrPath) ? trim((string) File::get($stderrPath)) : $process->getErrorOutput();
            throw new RuntimeException('Database dump failed: '.($stderr ?: $process->getExitCodeText()));
        }

        if (! File::exists($sqlPath) || File::size($sqlPath) <= 0) {
            throw new RuntimeException('Database dump file was created but is empty.');
        }

        $this->gzipFile($sqlPath, $sqlGzPath);
        File::delete($sqlPath);

        return [
            'sql_gz_path' => $sqlGzPath,
            'filename' => basename($sqlGzPath),
            'size_bytes' => File::size($sqlGzPath),
            'checksum_sha256' => hash_file('sha256', $sqlGzPath),
            'mysqldump_path' => $mysqldumpPath,
        ];
    }

    private function gzipFile(string $sourcePath, string $targetPath): void
    {
        $input = fopen($sourcePath, 'rb');
        $output = gzopen($targetPath, 'wb9');

        if ($input === false || $output === false) {
            throw new RuntimeException('Failed to initialize gzip compression for database dump.');
        }

        try {
            while (! feof($input)) {
                $chunk = fread($input, 1048576);

                if ($chunk === false) {
                    throw new RuntimeException('Failed while reading database dump for compression.');
                }

                gzwrite($output, $chunk);
            }
        } finally {
            fclose($input);
            gzclose($output);
        }
    }

    private function detectMysqldumpPath(): ?string
    {
        $candidates = [
            config('backup.mysqldump_binary'),
            'C:\\xampp\\mysql\\bin\\mysqldump.exe',
            'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysqldump.exe',
            '/usr/bin/mysqldump',
            '/usr/local/bin/mysqldump',
        ];

        foreach ($candidates as $candidate) {
            if ($candidate && File::exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function detectMysqlClientPath(): ?string
    {
        $candidates = [
            config('backup.mysql_binary'),
            'C:\\xampp\\mysql\\bin\\mysql.exe',
            'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysql.exe',
            '/usr/bin/mysql',
            '/usr/local/bin/mysql',
        ];

        foreach ($candidates as $candidate) {
            if ($candidate && File::exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
