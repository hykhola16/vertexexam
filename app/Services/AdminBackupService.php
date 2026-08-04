<?php

namespace App\Services;

use App\Jobs\CreateFullSystemBackupJob;
use App\Models\AdminBackup;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class AdminBackupService
{
    public function __construct(
        private readonly AdminDatabaseBackupService $databaseBackupService,
        private readonly AdminBackupPackageService $packageService,
        private readonly AdminBackupStorageService $storageService,
        private readonly AdminBackupValidationService $validationService,
    ) {}

    public function queueFullSystemBackup(User $user, array $options = []): AdminBackup
    {
        $backup = AdminBackup::query()->create([
            'backup_type' => 'full_system',
            'label' => $options['label'] ?? ('Full System Backup '.now()->format('d M Y H:i')),
            'status' => AdminBackup::STATUS_PENDING,
            'storage_disk' => $options['storage_disk'] ?? config('backup.remote_disk'),
            'source_environment' => app()->environment(),
            'app_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'database_driver' => config('database.default'),
            'database_name_masked' => $this->maskDatabaseName((string) config('database.connections.'.config('database.default').'.database')),
            'migration_count' => Schema::hasTable('migrations')
                ? (int) DB::table('migrations')->count()
                : 0,
            'created_by' => $user->id,
            'retention_until' => now()->addDays(30),
            'metadata' => [
                'include_media_copy' => (bool) ($options['include_media_copy'] ?? false),
                'trigger' => $options['trigger'] ?? 'manual',
            ],
        ]);

        CreateFullSystemBackupJob::dispatch($backup->id)->onQueue((string) config('backup.queue', 'backups'));

        return $backup;
    }

    public function runImmediateFullSystemBackup(?User $user, array $options = []): AdminBackup
    {
        $owner = $user ?: User::query()->where('role', 'admin')->orderByDesc('is_super_admin')->orderBy('id')->first();

        if (! $owner) {
            throw new RuntimeException('No admin user is available to own the immediate backup record.');
        }

        $backup = AdminBackup::query()->create([
            'backup_type' => 'full_system',
            'label' => $options['label'] ?? ('Immediate Full Backup '.now()->format('d M Y H:i')),
            'status' => AdminBackup::STATUS_PENDING,
            'storage_disk' => $options['storage_disk'] ?? config('backup.remote_disk'),
            'source_environment' => app()->environment(),
            'app_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'database_driver' => config('database.default'),
            'database_name_masked' => $this->maskDatabaseName((string) config('database.connections.'.config('database.default').'.database')),
            'migration_count' => Schema::hasTable('migrations')
                ? (int) DB::table('migrations')->count()
                : 0,
            'created_by' => $owner->id,
            'retention_until' => now()->addDays(30),
            'metadata' => [
                'include_media_copy' => (bool) ($options['include_media_copy'] ?? false),
                'trigger' => $options['trigger'] ?? 'manual-immediate',
            ],
        ]);

        $this->executeQueuedBackup($backup->id);

        return $backup->fresh();
    }

    public function executeQueuedBackup(int $backupId): void
    {
        $backup = AdminBackup::query()->find($backupId);

        if (! $backup || $backup->status !== AdminBackup::STATUS_PENDING) {
            return;
        }

        $workspace = $this->storageService->packagesRoot().DIRECTORY_SEPARATOR.'work-'.Str::lower($backup->public_id);
        File::ensureDirectoryExists($workspace);

        $backup->forceFill([
            'status' => AdminBackup::STATUS_PROCESSING,
            'started_at' => now(),
            'failed_at' => null,
            'failure_message' => null,
        ])->save();

        try {
            $dump = $this->databaseBackupService->createCompressedDump($workspace.DIRECTORY_SEPARATOR.'database-work');
            $package = $this->packageService->buildPackage($backup, $dump, (array) $backup->metadata);
            [$remote, $remoteUploadWarning] = $this->attemptRemoteUpload($backup, $package['package_path']);

            $metadata = array_merge((array) $backup->metadata, (array) $package['metadata'], [
                'remote_upload' => $remote,
            ]);

            if ($remoteUploadWarning !== null) {
                $metadata['remote_upload_warning'] = $remoteUploadWarning;
            }

            $backup->forceFill([
                'status' => $remote ? AdminBackup::STATUS_UPLOADED : AdminBackup::STATUS_COMPLETED,
                'storage_path' => $this->storageService->relativeLocalPath($package['package_path']),
                'database_filename' => $dump['filename'],
                'package_filename' => $package['package_filename'],
                'size_bytes' => $package['package_size_bytes'],
                'checksum_sha256' => $package['package_checksum_sha256'],
                'completed_at' => now(),
                'manifest' => $package['manifest'],
                'metadata' => $metadata,
            ])->save();

            $this->validate($backup->fresh());
        } catch (\Throwable $exception) {
            $backup->forceFill([
                'status' => AdminBackup::STATUS_FAILED,
                'failed_at' => now(),
                'failure_message' => $exception->getMessage(),
            ])->save();

            throw $exception;
        } finally {
            File::deleteDirectory($workspace);
        }
    }

    public function handleUpload(User $user, UploadedFile $file, array $options = []): AdminBackup
    {
        $backup = AdminBackup::query()->create([
            'backup_type' => 'uploaded_zip',
            'label' => $options['label'] ?? ('Uploaded Backup '.now()->format('d M Y H:i')),
            'status' => AdminBackup::STATUS_UPLOADED,
            'storage_disk' => 'local',
            'source_environment' => app()->environment(),
            'app_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'database_driver' => config('database.default'),
            'database_name_masked' => $this->maskDatabaseName((string) config('database.connections.'.config('database.default').'.database')),
            'created_by' => $user->id,
            'started_at' => now(),
            'completed_at' => now(),
            'metadata' => [
                'upload_source' => 'browser',
                'expected_checksum' => $options['expected_checksum'] ?? null,
            ],
        ]);

        $stored = $this->storageService->storeUploadToQuarantine($file, $backup->public_id);

        $backup->forceFill([
            'storage_path' => $stored['relative_path'],
            'package_filename' => $stored['filename'],
            'size_bytes' => $stored['size_bytes'],
            'checksum_sha256' => $stored['checksum_sha256'],
        ])->save();

        if (! empty($options['expected_checksum']) && ! hash_equals(strtolower((string) $options['expected_checksum']), strtolower($stored['checksum_sha256']))) {
            $backup->forceFill([
                'status' => AdminBackup::STATUS_INVALID,
                'failure_message' => 'Uploaded package checksum does not match the expected checksum.',
            ])->save();

            return $backup;
        }

        return $this->finalizeImportedPackage($backup);
    }

    public function importExistingBackup(User $user, string $disk, string $objectKey, ?string $expectedChecksum = null): AdminBackup
    {
        $backup = AdminBackup::query()->create([
            'backup_type' => 'imported_remote_zip',
            'label' => 'Imported Backup '.basename($objectKey),
            'status' => AdminBackup::STATUS_UPLOADED,
            'storage_disk' => $disk,
            'source_environment' => app()->environment(),
            'app_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'database_driver' => config('database.default'),
            'database_name_masked' => $this->maskDatabaseName((string) config('database.connections.'.config('database.default').'.database')),
            'created_by' => $user->id,
            'started_at' => now(),
            'completed_at' => now(),
            'metadata' => [
                'upload_source' => 'remote_disk',
                'remote_object_key' => $objectKey,
                'expected_checksum' => $expectedChecksum,
            ],
        ]);

        $stored = $this->storageService->importFromDiskToQuarantine($disk, $objectKey, $backup->public_id);

        $backup->forceFill([
            'storage_path' => $stored['relative_path'],
            'package_filename' => $stored['filename'],
            'size_bytes' => $stored['size_bytes'],
            'checksum_sha256' => $stored['checksum_sha256'],
        ])->save();

        if ($expectedChecksum && ! hash_equals(strtolower($expectedChecksum), strtolower($stored['checksum_sha256']))) {
            $backup->forceFill([
                'status' => AdminBackup::STATUS_INVALID,
                'failure_message' => 'Imported package checksum does not match the expected checksum.',
            ])->save();

            return $backup;
        }

        return $this->finalizeImportedPackage($backup);
    }

    public function validate(AdminBackup $backup): array
    {
        $backup->forceFill(['status' => AdminBackup::STATUS_VALIDATING])->save();
        $report = $this->validationService->validatePackage($backup);
        $status = match ($report['status']) {
            'Compatible', 'Compatible After Migrations' => AdminBackup::STATUS_VALIDATED,
            'Needs Review' => AdminBackup::STATUS_UPLOADED,
            default => AdminBackup::STATUS_INVALID,
        };

        $backup->forceFill([
            'status' => $status,
            'metadata' => array_merge((array) $backup->metadata, [
                'validation_report' => $report,
            ]),
        ])->save();

        return $report;
    }

    public function dryRun(AdminBackup $backup): array
    {
        $report = $this->validationService->dryRunRestore($backup);
        $reportsRoot = rtrim((string) config('backup.restore_reports_directory'), DIRECTORY_SEPARATOR);
        File::ensureDirectoryExists($reportsRoot);

        $reportPath = $reportsRoot.DIRECTORY_SEPARATOR.strtolower($backup->public_id).'-dry-run-'.now()->format('Ymd-His').'.json';
        File::put($reportPath, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $backup->forceFill([
            'metadata' => array_merge((array) $backup->metadata, [
                'dry_run_report' => $report,
                'dry_run_report_path' => $reportPath,
            ]),
        ])->save();

        return $report;
    }

    private function finalizeImportedPackage(AdminBackup $backup): AdminBackup
    {
        $report = $this->validationService->validatePackage($backup);

        if (in_array($report['status'], ['Compatible', 'Compatible After Migrations', 'Needs Review'], true)) {
            $sourcePath = $this->storageService->absoluteLocalPath((string) $backup->storage_path);
            $validated = $this->storageService->moveToValidated($sourcePath, $backup->public_id);

            $backup->forceFill([
                'status' => $report['status'] === 'Compatible' ? AdminBackup::STATUS_VALIDATED : AdminBackup::STATUS_UPLOADED,
                'storage_path' => $validated['relative_path'],
                'package_filename' => $validated['filename'],
                'size_bytes' => $validated['size_bytes'],
                'checksum_sha256' => $validated['checksum_sha256'],
                'metadata' => array_merge((array) $backup->metadata, [
                    'validation_report' => $report,
                ]),
            ])->save();

            return $backup;
        }

        $backup->forceFill([
            'status' => AdminBackup::STATUS_INVALID,
            'failure_message' => 'Backup validation failed. Restore pipeline was not unlocked.',
            'metadata' => array_merge((array) $backup->metadata, [
                'validation_report' => $report,
            ]),
        ])->save();

        return $backup;
    }

    private function maskDatabaseName(string $database): string
    {
        if ($database === '') {
            return 'not-configured';
        }

        $length = strlen($database);

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return substr($database, 0, 2).str_repeat('*', max(1, $length - 4)).substr($database, -2);
    }

    private function attemptRemoteUpload(AdminBackup $backup, string $packagePath): array
    {
        try {
            return [$this->storageService->uploadToRemoteDisk($packagePath, $backup->storage_disk), null];
        } catch (\Throwable $exception) {
            Log::warning('Backup remote upload failed. Continuing with local backup package only.', [
                'backup_id' => $backup->id,
                'backup_public_id' => $backup->public_id,
                'storage_disk' => $backup->storage_disk,
                'exception' => $exception,
            ]);

            return [
                null,
                [
                    'status' => 'failed',
                    'disk' => $backup->storage_disk,
                    'message' => $exception->getMessage(),
                    'failed_at' => now()->toIso8601String(),
                ],
            ];
        }
    }
}
