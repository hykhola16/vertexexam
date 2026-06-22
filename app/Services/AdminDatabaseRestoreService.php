<?php

namespace App\Services;

use App\Models\AdminBackup;
use App\Models\AdminBackupRestore;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

class AdminDatabaseRestoreService
{
    public function __construct(
        private readonly AdminBackupStorageService $storageService,
        private readonly AdminBackupRestoreTargetService $targetService,
        private readonly AdminDatabaseBackupService $databaseBackupService,
    ) {
    }

    public function prepareWorkspace(AdminBackup $backup, AdminBackupRestore $restore): array
    {
        $workspace = $this->storageService->restoreWorkspaceRoot($restore->public_id);
        File::ensureDirectoryExists($workspace);
        $packagePath = $this->storageService->absoluteLocalPath((string) $backup->storage_path);

        if (! File::exists($packagePath)) {
            throw new RuntimeException('Backup package file is missing for restore.');
        }

        $zip = new ZipArchive();
        if ($zip->open($packagePath) !== true) {
            throw new RuntimeException('Restore package ZIP could not be opened.');
        }

        $this->assertArchiveSafety($zip);

        $requiredEntries = [
            'vertexexam-backup/database/database.sql.gz' => 'database.sql.gz',
            'vertexexam-backup/manifests/backup-manifest.json' => 'backup-manifest.json',
            'vertexexam-backup/manifests/migrations.json' => 'migrations.json',
            'vertexexam-backup/manifests/modules.json' => 'modules.json',
            'vertexexam-backup/manifests/environment-requirements.json' => 'environment-requirements.json',
            'vertexexam-backup/manifests/application.json' => 'application.json',
            'vertexexam-backup/checksums/sha256.json' => 'sha256.json',
        ];

        $extracted = [];
        foreach ($requiredEntries as $entry => $filename) {
            $stream = $zip->getStream($entry);
            if (! is_resource($stream)) {
                $zip->close();
                throw new RuntimeException('Required archive entry missing: '.$entry);
            }

            $target = $workspace.DIRECTORY_SEPARATOR.$filename;
            $handle = fopen($target, 'wb');
            if ($handle === false) {
                fclose($stream);
                $zip->close();
                throw new RuntimeException('Unable to write restore workspace file: '.$filename);
            }

            try {
                stream_copy_to_stream($stream, $handle);
            } finally {
                fclose($stream);
                fclose($handle);
            }

            $extracted[$filename] = $target;
        }

        $zip->close();
        $sqlPath = $workspace.DIRECTORY_SEPARATOR.'database.sql';
        $this->gunzip($extracted['database.sql.gz'], $sqlPath);
        $this->assertSqlSafety($sqlPath);

        return [
            'workspace' => $workspace,
            'package_path' => $packagePath,
            'sql_gz_path' => $extracted['database.sql.gz'],
            'sql_path' => $sqlPath,
            'manifest_path' => $extracted['backup-manifest.json'],
            'checksums_path' => $extracted['sha256.json'],
        ];
    }

    public function importSqlToConnection(AdminBackupRestore $restore, string $sqlPath, string $connectionName): array
    {
        $mysqlPath = $this->databaseBackupService->mysqlClientPath();
        if (! $mysqlPath) {
            throw new RuntimeException('mysql client was not found for database import.');
        }

        $target = $this->targetService->inspect($connectionName);
        $defaultsFile = $this->createDefaultsFile($connectionName);
        $stderrPath = $this->storageService->restoreWorkspaceRoot($restore->public_id).DIRECTORY_SEPARATOR.'mysql-import-error.log';
        $stderrHandle = fopen($stderrPath, 'wb');
        $sqlHandle = fopen($sqlPath, 'rb');

        if ($stderrHandle === false || $sqlHandle === false) {
            throw new RuntimeException('Unable to initialize restore import streams.');
        }

        $process = new Process([
            $mysqlPath,
            '--defaults-extra-file='.$defaultsFile,
            '--default-character-set=utf8mb4',
            $target['database'],
        ]);
        $process->setTimeout((int) config('backup.restore.timeout', 7200));
        $process->setInput($sqlHandle);

        $startedAt = microtime(true);
        try {
            $process->run(function (string $type, string $buffer) use ($stderrHandle): void {
                if ($type === Process::ERR) {
                    fwrite($stderrHandle, $buffer);
                }
            });
        } finally {
            fclose($stderrHandle);
            fclose($sqlHandle);
            File::delete($defaultsFile);
        }

        $durationMs = (int) ((microtime(true) - $startedAt) * 1000);
        $stderr = File::exists($stderrPath) ? $this->sanitizeError((string) File::get($stderrPath)) : '';

        if (! $process->isSuccessful()) {
            throw new RuntimeException('Database import failed: '.($stderr ?: $process->getExitCodeText()));
        }

        return [
            'exit_code' => $process->getExitCode(),
            'duration_ms' => $durationMs,
            'bytes_processed' => File::size($sqlPath),
            'stderr' => $stderr,
        ];
    }

    public function cleanupWorkspace(string $workspace, bool $keep = false): void
    {
        if ($keep) {
            return;
        }

        File::deleteDirectory($workspace);
    }

    private function assertArchiveSafety(ZipArchive $zip): void
    {
        $maxFiles = (int) config('backup.restore.max_zip_files', 64);
        $maxUncompressedBytes = (int) config('backup.restore.max_uncompressed_bytes', 2147483648);
        $maxSingleFileBytes = (int) config('backup.restore.max_single_file_bytes', 2147483648);
        $maxCompressionRatio = (float) config('backup.restore.max_compression_ratio', 100);

        if ($zip->numFiles > $maxFiles) {
            throw new RuntimeException('Restore package contains too many files.');
        }

        $totalUncompressed = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = (string) ($stat['name'] ?? '');
            $size = (int) ($stat['size'] ?? 0);
            $compSize = max(1, (int) ($stat['comp_size'] ?? 1));
            $mode = (int) (($stat['external_attributes'] ?? 0) >> 16);

            if (str_contains($name, '../') || str_starts_with($name, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $name) === 1) {
                throw new RuntimeException('Restore archive contains unsafe path entries.');
            }

            if (($mode & 0120000) === 0120000) {
                throw new RuntimeException('Restore archive contains a symbolic link entry.');
            }

            if ($size > $maxSingleFileBytes) {
                throw new RuntimeException('Restore archive contains an oversized file.');
            }

            if (($size / $compSize) > $maxCompressionRatio) {
                throw new RuntimeException('Restore archive exceeds compression ratio safety limits.');
            }

            $totalUncompressed += $size;
        }

        if ($totalUncompressed > $maxUncompressedBytes) {
            throw new RuntimeException('Restore archive exceeds uncompressed size safety limit.');
        }
    }

    private function gunzip(string $sourcePath, string $targetPath): void
    {
        $input = gzopen($sourcePath, 'rb');
        $output = fopen($targetPath, 'wb');

        if ($input === false || $output === false) {
            throw new RuntimeException('Unable to initialize SQL gzip extraction.');
        }

        try {
            while (! gzeof($input)) {
                $chunk = gzread($input, 1048576);
                if ($chunk === false) {
                    throw new RuntimeException('Failed while reading compressed SQL dump.');
                }
                fwrite($output, $chunk);
            }
        } finally {
            gzclose($input);
            fclose($output);
        }
    }

    private function assertSqlSafety(string $sqlPath): void
    {
        $handle = fopen($sqlPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to read extracted SQL file.');
        }

        $sample = '';
        try {
            for ($i = 0; $i < 20 && ! feof($handle); $i++) {
                $line = fgets($handle);
                if ($line === false) {
                    break;
                }
                $sample .= $line;
            }
        } finally {
            fclose($handle);
        }

        if (preg_match('/<\\?php|#!\\/|powershell|cmd\\.exe/i', $sample) === 1) {
            throw new RuntimeException('Extracted SQL sample contains non-SQL executable markers.');
        }
    }

    private function createDefaultsFile(string $connectionName): string
    {
        $connection = (array) config("database.connections.{$connectionName}", []);
        $tmpPath = tempnam(sys_get_temp_dir(), 'mysql-restore-');
        if ($tmpPath === false) {
            throw new RuntimeException('Unable to create temporary MySQL defaults file.');
        }

        File::put($tmpPath, implode(PHP_EOL, [
            '[client]',
            'host='.(string) ($connection['host'] ?? ''),
            'port='.(string) ($connection['port'] ?? ''),
            'user='.(string) ($connection['username'] ?? ''),
            'password='.(string) ($connection['password'] ?? ''),
        ]));
        @chmod($tmpPath, 0600);

        return $tmpPath;
    }

    private function sanitizeError(string $error): string
    {
        $sanitized = preg_replace('/password=.*$/im', 'password=[redacted]', $error) ?? $error;
        $sanitized = preg_replace('/(Access denied for user .*?using password: )YES/i', '$1[redacted]', $sanitized) ?? $sanitized;

        return trim($sanitized);
    }
}
