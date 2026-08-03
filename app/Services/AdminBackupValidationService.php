<?php

namespace App\Services;

use App\Models\AdminBackup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use ZipArchive;

class AdminBackupValidationService
{
    public function validatePackage(AdminBackup $backup): array
    {
        $packagePath = $this->resolvePackagePath($backup);

        if (! File::exists($packagePath)) {
            return $this->result('Invalid', [
                $this->fail('Package file', 'Backup package file was not found on local storage.'),
            ]);
        }

        $zip = new ZipArchive();
        $opened = $zip->open($packagePath);

        if ($opened !== true) {
            return $this->result('Corrupted', [
                $this->fail('Package structure', 'ZIP package could not be opened.'),
            ]);
        }

        $checks = [];
        $requiredEntries = [
            'vertexexam-backup/database/database.sql.gz',
            'vertexexam-backup/manifests/backup-manifest.json',
            'vertexexam-backup/manifests/migrations.json',
            'vertexexam-backup/manifests/modules.json',
            'vertexexam-backup/manifests/environment-requirements.json',
            'vertexexam-backup/manifests/storage-manifest.json',
            'vertexexam-backup/manifests/application.json',
            'vertexexam-backup/checksums/sha256.json',
        ];

        $entryNames = [];
        $uncompressedSize = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);
            $name = (string) ($stat['name'] ?? '');
            $entryNames[] = $name;
            $uncompressedSize += (int) ($stat['size'] ?? 0);
        }

        $hasTraversal = collect($entryNames)->contains(fn (string $name) => str_contains($name, '../') || str_starts_with($name, '/'));
        $checks[] = $hasTraversal
            ? $this->fail('Path traversal', 'Package contains invalid entry paths.')
            : $this->pass('Path traversal', 'No path traversal markers were detected.');

        $checks[] = $uncompressedSize > 2147483648
            ? $this->warn('ZIP bomb protection', 'Uncompressed package size is very large and needs review.')
            : $this->pass('ZIP bomb protection', 'Uncompressed package size is within current safety threshold.');

        foreach ($requiredEntries as $entry) {
            $checks[] = in_array($entry, $entryNames, true)
                ? $this->pass('Required entry', $entry.' present')
                : $this->fail('Required entry', $entry.' missing');
        }

        $manifest = $this->decodeJsonEntry($zip, 'vertexexam-backup/manifests/backup-manifest.json');
        $application = $this->decodeJsonEntry($zip, 'vertexexam-backup/manifests/application.json');
        $requirements = $this->decodeJsonEntry($zip, 'vertexexam-backup/manifests/environment-requirements.json');
        $checksums = $this->decodeJsonEntry($zip, 'vertexexam-backup/checksums/sha256.json');

        $checks[] = is_array($manifest)
            ? $this->pass('Manifest version', 'Backup manifest is readable.')
            : $this->fail('Manifest version', 'Backup manifest is unreadable.');

        $checks[] = $zip->locateName('vertexexam-backup/database/database.sql.gz') !== false
            ? $this->pass('Database dump present', 'Compressed SQL dump is present.')
            : $this->fail('Database dump present', 'Compressed SQL dump is missing.');

        $checks[] = is_array($checksums)
            ? $this->checksumCheck($zip, $checksums)
            : $this->fail('Checksum', 'Checksum manifest is unreadable.');

        $packageMigrationCount = (int) data_get($manifest, 'migration_count', 0);
        $currentMigrationCount = Schema::hasTable('migrations') ? (int) DB::table('migrations')->count() : 0;
        $checks[] = $packageMigrationCount <= $currentMigrationCount
            ? $this->pass('Migration compatibility', sprintf('Package migrations %d vs current %d.', $packageMigrationCount, $currentMigrationCount))
            : $this->warn('Migration compatibility', sprintf('Package migrations %d exceed current %d.', $packageMigrationCount, $currentMigrationCount));

        $phpVersion = (string) data_get($requirements, 'php_version', '');
        $checks[] = $phpVersion === '' || version_compare(PHP_VERSION, $phpVersion, '>=')
            ? $this->pass('PHP compatibility', 'Current PHP version is compatible with the package manifest.')
            : $this->warn('PHP compatibility', sprintf('Package expects PHP %s while current runtime is %s.', $phpVersion, PHP_VERSION));

        $laravelVersion = (string) data_get($application, 'laravel_version', '');
        $checks[] = $laravelVersion === '' || $laravelVersion === app()->version()
            ? $this->pass('Laravel compatibility', 'Application version matches current runtime.')
            : $this->warn('Laravel compatibility', sprintf('Package version %s differs from current %s.', $laravelVersion, app()->version()));

        $checks[] = data_get($application, 'database_driver') === config('database.default')
            ? $this->pass('Database driver', 'Package database driver matches current application driver.')
            : $this->warn('Database driver', 'Package database driver differs from current application driver.');

        $checks[] = $this->requiredKeysCheck((array) data_get($requirements, 'required_keys', []));

        $zip->close();

        $hasFailures = collect($checks)->contains(fn (array $check) => $check['status'] === 'fail');
        $hasWarnings = collect($checks)->contains(fn (array $check) => $check['status'] === 'warn');

        $status = $hasFailures ? 'Invalid' : ($hasWarnings ? 'Needs Review' : 'Compatible');

        return $this->result($status, $checks, [
            'package_size_bytes' => File::size($packagePath),
            'package_path' => $backup->storage_path,
            'manifest_version' => data_get($manifest, 'manifest_version'),
            'package_migration_count' => $packageMigrationCount,
            'current_migration_count' => $currentMigrationCount,
        ]);
    }

    public function dryRunRestore(AdminBackup $backup): array
    {
        $validation = $this->validatePackage($backup);
        $packagePath = $this->resolvePackagePath($backup);
        $checks = [
            $validation['status'] === 'Invalid' || $validation['status'] === 'Corrupted'
                ? $this->fail('Validation gate', 'Package must pass validation before dry-run restore can continue.')
                : $this->pass('Validation gate', 'Package passed structural validation gate.'),
        ];

        $checks[] = $this->databaseConnectionCheck();
        $checks[] = $this->diskSpaceCheck($packagePath);
        $checks[] = $this->requiredTablesCheck($packagePath);
        $checks[] = $this->requiredKeysCheck(config('backup.required_keys', []));
        $checks[] = $this->sqlReadabilityCheck($packagePath);
        $checks[] = $this->s3ReadinessCheck();

        $hasFailures = collect($checks)->contains(fn (array $check) => $check['status'] === 'fail');
        $hasWarnings = collect($checks)->contains(fn (array $check) => $check['status'] === 'warn');
        $status = $hasFailures ? 'blocked' : ($hasWarnings ? 'needs_review' : 'ready');

        return [
            'status' => $status,
            'checked_at' => now()->toIso8601String(),
            'checks' => $checks,
            'impact' => [
                'package_path' => $backup->storage_path,
                'package_size_bytes' => File::exists($packagePath) ? File::size($packagePath) : null,
                'current_environment' => app()->environment(),
                'database' => config('database.default'),
                'restore_strategy' => 'Dry-run only. No production data modifications were executed.',
            ],
        ];
    }

    private function checksumCheck(ZipArchive $zip, array $checksums): array
    {
        foreach ($checksums as $relative => $expectedChecksum) {
            $zipPath = 'vertexexam-backup/'.$relative;
            $contents = $zip->getFromName($zipPath);

            if ($contents === false) {
                return $this->fail('Checksum', $zipPath.' could not be read for checksum verification.');
            }

            if (hash('sha256', $contents) !== $expectedChecksum) {
                return $this->fail('Checksum', $zipPath.' checksum does not match the manifest.');
            }
        }

        return $this->pass('Checksum', 'All manifest checksums matched the package contents.');
    }

    private function requiredTablesCheck(string $packagePath): array
    {
        $tables = [];
        $lines = $this->sampleSqlLines($packagePath, 1200);

        foreach ($lines as $line) {
            if (preg_match('/CREATE TABLE `([^`]+)`/i', $line, $matches) === 1) {
                $tables[] = $matches[1];
            }
        }

        $missing = collect(config('backup.required_tables', []))
            ->reject(fn (string $table) => in_array($table, $tables, true))
            ->values()
            ->all();

        return empty($missing)
            ? $this->pass('Required tables', 'Core platform tables were detected inside the SQL dump sample.')
            : $this->warn('Required tables', 'Some required tables were not detected in the SQL dump sample: '.implode(', ', $missing));
    }

    private function sqlReadabilityCheck(string $packagePath): array
    {
        $lines = $this->sampleSqlLines($packagePath, 20);

        return empty($lines)
            ? $this->fail('SQL readability', 'SQL dump could not be read from the compressed archive.')
            : $this->pass('SQL readability', 'SQL dump is readable for dry-run inspection.');
    }

    public function sampleSqlLines(string $packagePath, int $maxLines): array
    {
        $zip = new ZipArchive();

        if ($zip->open($packagePath) !== true) {
            throw new RuntimeException('Unable to open package during SQL dry-run inspection.');
        }

        $stream = $zip->getStream('vertexexam-backup/database/database.sql.gz');

        if (! is_resource($stream)) {
            $zip->close();
            return [];
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'backup-sql-');

        if ($tmpPath === false) {
            fclose($stream);
            $zip->close();
            throw new RuntimeException('Unable to create temporary file for SQL inspection.');
        }

        $tmpHandle = fopen($tmpPath, 'wb');

        if ($tmpHandle === false) {
            fclose($stream);
            $zip->close();
            throw new RuntimeException('Unable to write temporary SQL inspection file.');
        }

        try {
            stream_copy_to_stream($stream, $tmpHandle);
        } finally {
            fclose($stream);
            fclose($tmpHandle);
            $zip->close();
        }

        $lines = [];
        $gz = gzopen($tmpPath, 'rb');
        if ($gz === false) {
            File::delete($tmpPath);
            return [];
        }

        try {
            while (! gzeof($gz) && count($lines) < $maxLines) {
                $line = gzgets($gz);
                if ($line === false) {
                    break;
                }
                $lines[] = trim($line);
            }
        } finally {
            gzclose($gz);
            File::delete($tmpPath);
        }

        return $lines;
    }

    private function databaseConnectionCheck(): array
    {
        try {
            DB::connection()->getPdo();

            return $this->pass('Database connection', 'Primary database connection is available for restore planning.');
        } catch (\Throwable $exception) {
            return $this->fail('Database connection', 'Database connection failed: '.$exception->getMessage());
        }
    }

    private function diskSpaceCheck(string $packagePath): array
    {
        $freeBytes = @disk_free_space(storage_path());
        $packageSize = File::exists($packagePath) ? (int) File::size($packagePath) : 0;

        if ($freeBytes === false) {
            return $this->warn('Disk space', 'Disk free-space check could not be completed.');
        }

        return $freeBytes > ($packageSize * 3)
            ? $this->pass('Disk space', 'Local disk appears to have enough free space for a staged restore workflow.')
            : $this->warn('Disk space', 'Available disk space may be tight for staged restore work.');
    }

    private function s3ReadinessCheck(): array
    {
        $configured = filled(config('filesystems.disks.s3.bucket')) && filled(config('filesystems.disks.s3.region'));

        return $configured
            ? $this->pass('S3 access', 'S3 disk is configured for manifest-based media recovery.')
            : $this->warn('S3 access', 'S3 disk is not fully configured, so media recovery must be reviewed manually.');
    }

    private function requiredKeysCheck(array $keys): array
    {
        $configuredMappings = (array) config('backup.required_keys', []);
        $normalizedKeys = array_is_list($keys)
            ? collect($keys)->mapWithKeys(fn (string $key) => [$key => $configuredMappings[$key] ?? null])->all()
            : $keys;

        $missing = collect($normalizedKeys)
            ->filter(function (mixed $path, string $key): bool {
                $value = $this->resolveRequiredConfigValue($key, $path);

                return blank($value);
            })
            ->keys()
            ->values()
            ->all();

        return empty($missing)
            ? $this->pass('Required environment keys', 'Required environment variable names are present.')
            : $this->warn('Required environment keys', 'Missing required environment values for: '.implode(', ', $missing));
    }

    private function resolveRequiredConfigValue(string $key, mixed $path): mixed
    {
        $configuredMappings = (array) config('backup.required_keys', []);
        $resolvedPath = is_string($path) && trim($path) !== ''
            ? $path
            : ($configuredMappings[$key] ?? null);

        if (! is_string($resolvedPath) || trim($resolvedPath) === '') {
            return null;
        }

        $defaultConnection = (string) config('database.default');
        $resolvedPath = str_replace('{default}', $defaultConnection, $resolvedPath);

        return config($resolvedPath);
    }

    private function decodeJsonEntry(ZipArchive $zip, string $name): ?array
    {
        $contents = $zip->getFromName($name);

        if ($contents === false) {
            return null;
        }

        $decoded = json_decode($contents, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function resolvePackagePath(AdminBackup $backup): string
    {
        $path = (string) $backup->storage_path;

        if (preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1 || str_starts_with($path, DIRECTORY_SEPARATOR)) {
            return $path;
        }

        return storage_path('app'.DIRECTORY_SEPARATOR.ltrim($path, DIRECTORY_SEPARATOR));
    }

    private function pass(string $label, string $message): array
    {
        return ['label' => $label, 'status' => 'pass', 'message' => $message];
    }

    private function warn(string $label, string $message): array
    {
        return ['label' => $label, 'status' => 'warn', 'message' => $message];
    }

    private function fail(string $label, string $message): array
    {
        return ['label' => $label, 'status' => 'fail', 'message' => $message];
    }

    private function result(string $status, array $checks, array $meta = []): array
    {
        return [
            'status' => $status,
            'checked_at' => now()->toIso8601String(),
            'checks' => $checks,
            'meta' => $meta,
        ];
    }
}
