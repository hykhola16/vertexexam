<?php

namespace App\Services;

use App\Models\AdminBackup;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use JsonException;
use RuntimeException;
use ZipArchive;

class AdminBackupPackageService
{
    public function buildPackage(AdminBackup $backup, array $databaseDump, array $options = []): array
    {
        $backupRoot = rtrim((string) config('backup.local_root'), DIRECTORY_SEPARATOR);
        $packagesRoot = $backupRoot.DIRECTORY_SEPARATOR.config('backup.package_directory', 'packages');
        $workspaceRoot = $packagesRoot.DIRECTORY_SEPARATOR.$backup->public_id;
        $packageRoot = $workspaceRoot.DIRECTORY_SEPARATOR.'vertexexam-backup';
        $databaseRoot = $packageRoot.DIRECTORY_SEPARATOR.'database';
        $manifestRoot = $packageRoot.DIRECTORY_SEPARATOR.'manifests';
        $checksumRoot = $packageRoot.DIRECTORY_SEPARATOR.'checksums';

        File::ensureDirectoryExists($databaseRoot);
        File::ensureDirectoryExists($manifestRoot);
        File::ensureDirectoryExists($checksumRoot);

        $databaseTarget = $databaseRoot.DIRECTORY_SEPARATOR.$databaseDump['filename'];
        File::copy($databaseDump['sql_gz_path'], $databaseTarget);

        $storageManifest = $this->storageManifest();
        $migrationsManifest = $this->migrationsManifest();
        $modulesManifest = $this->modulesManifest();
        $environmentRequirements = $this->environmentRequirements();
        $applicationManifest = $this->applicationManifest($backup, $options);

        $manifestFiles = [
            'migrations.json' => $migrationsManifest,
            'modules.json' => $modulesManifest,
            'environment-requirements.json' => $environmentRequirements,
            'storage-manifest.json' => $storageManifest,
            'application.json' => $applicationManifest,
        ];

        foreach ($manifestFiles as $filename => $payload) {
            File::put($manifestRoot.DIRECTORY_SEPARATOR.$filename, $this->encodeJson($payload));
        }

        $checksums = [
            'database/database.sql.gz' => hash_file('sha256', $databaseTarget),
            'manifests/migrations.json' => hash_file('sha256', $manifestRoot.DIRECTORY_SEPARATOR.'migrations.json'),
            'manifests/modules.json' => hash_file('sha256', $manifestRoot.DIRECTORY_SEPARATOR.'modules.json'),
            'manifests/environment-requirements.json' => hash_file('sha256', $manifestRoot.DIRECTORY_SEPARATOR.'environment-requirements.json'),
            'manifests/storage-manifest.json' => hash_file('sha256', $manifestRoot.DIRECTORY_SEPARATOR.'storage-manifest.json'),
            'manifests/application.json' => hash_file('sha256', $manifestRoot.DIRECTORY_SEPARATOR.'application.json'),
        ];

        File::put($checksumRoot.DIRECTORY_SEPARATOR.'sha256.json', $this->encodeJson($checksums));

        $backupManifest = [
            'manifest_version' => config('backup.manifest_version', '1.0.0'),
            'public_id' => $backup->public_id,
            'backup_type' => $backup->backup_type,
            'label' => $backup->label,
            'status' => 'completed',
            'source_environment' => app()->environment(),
            'app_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'database_driver' => config('database.default'),
            'database_name_masked' => $backup->database_name_masked,
            'migration_count' => count($migrationsManifest['migrations']),
            'created_at' => now()->toIso8601String(),
            'required_env_keys' => config('backup.required_env_keys', array_keys((array) config('backup.required_keys', []))),
            'package_structure' => [
                'database/database.sql.gz',
                'manifests/backup-manifest.json',
                'manifests/migrations.json',
                'manifests/modules.json',
                'manifests/environment-requirements.json',
                'manifests/storage-manifest.json',
                'manifests/application.json',
                'checksums/sha256.json',
            ],
        ];

        File::put($manifestRoot.DIRECTORY_SEPARATOR.'backup-manifest.json', $this->encodeJson($backupManifest));
        $checksums['manifests/backup-manifest.json'] = hash_file('sha256', $manifestRoot.DIRECTORY_SEPARATOR.'backup-manifest.json');
        File::put($checksumRoot.DIRECTORY_SEPARATOR.'sha256.json', $this->encodeJson($checksums));

        $zipPath = $packagesRoot.DIRECTORY_SEPARATOR.sprintf(
            '%s-%s.zip',
            now()->format('Ymd-His'),
            strtolower($backup->public_id)
        );

        $this->zipDirectory($packageRoot, $zipPath);
        File::deleteDirectory($workspaceRoot);

        return [
            'package_path' => $zipPath,
            'package_filename' => basename($zipPath),
            'package_size_bytes' => File::size($zipPath),
            'package_checksum_sha256' => hash_file('sha256', $zipPath),
            'manifest' => $backupManifest,
            'metadata' => [
                'storage_manifest_summary' => [
                    'driver' => $storageManifest['driver'] ?? null,
                    'object_count' => count($storageManifest['objects'] ?? []),
                    'collection_status' => $storageManifest['collection_status'] ?? null,
                ],
                'database_dump' => $databaseDump,
            ],
        ];
    }

    private function migrationsManifest(): array
    {
        $migrations = Schema::hasTable('migrations')
            ? DB::table('migrations')->orderBy('id')->get(['migration', 'batch'])->map(fn ($row) => [
                'migration' => $row->migration,
                'batch' => $row->batch,
            ])->all()
            : [];

        return [
            'count' => count($migrations),
            'migrations' => $migrations,
        ];
    }

    private function modulesManifest(): array
    {
        $groups = [
            'main_admin' => ['users', 'subscriptions', 'payment_orders', 'system_settings', 'app_notifications'],
            'students' => ['users', 'registration_verifications', 'password_reset_verifications'],
            'exams' => ['taxonomy_exams', 'taxonomy_subjects', 'taxonomy_master_topics', 'taxonomy_category_topics'],
            'questions' => ['taxonomy_questions', 'question_import_batches'],
            'mocks' => ['taxonomy_mocks', 'taxonomy_mock_attempts'],
            'partners' => ['partners', 'partner_referred_users', 'partner_commissions', 'partner_payouts', 'partner_agreements'],
            'billing' => ['payment_orders', 'payment_transactions', 'play_purchases', 'google_play_billing_products'],
            'jobs_lifecycle' => ['job_recruitments', 'job_recruitment_updates', 'job_recruitment_dates', 'job_recruitment_results'],
            'jobs_notifications' => ['job_notification_devices', 'job_notification_preferences', 'job_notification_campaigns', 'job_notification_deliveries'],
            'jobs_analytics' => ['job_notification_campaign_metrics', 'job_notification_daily_metrics', 'job_notification_provider_metrics'],
            'taxonomy' => ['taxonomy_exams', 'taxonomy_questions', 'taxonomy_mocks'],
            'settings' => ['system_settings', 'footer_pages', 'plan_access_rules'],
        ];

        return collect($groups)->map(function (array $tables, string $module) {
            return [
                'module' => $module,
                'tables' => collect($tables)->map(fn (string $table) => [
                    'name' => $table,
                    'present' => Schema::hasTable($table),
                ])->all(),
            ];
        })->values()->all();
    }

    private function environmentRequirements(): array
    {
        return [
            'manifest_version' => config('backup.manifest_version', '1.0.0'),
            'required_keys' => config('backup.required_keys', []),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'database_driver' => config('database.default'),
            'required_extensions' => [
                'zip' => class_exists(ZipArchive::class),
                'zlib' => extension_loaded('zlib'),
                'openssl' => extension_loaded('openssl'),
            ],
        ];
    }

    private function applicationManifest(AdminBackup $backup, array $options): array
    {
        return [
            'application' => config('app.name'),
            'environment' => app()->environment(),
            'app_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'database_driver' => config('database.default'),
            'database_name_masked' => $backup->database_name_masked,
            'created_at' => now()->toIso8601String(),
            'options' => [
                'include_media_copy' => (bool) ($options['include_media_copy'] ?? false),
                'trigger' => $options['trigger'] ?? 'manual',
            ],
        ];
    }

    private function storageManifest(): array
    {
        $defaultDisk = config('filesystems.default');
        $diskConfig = config("filesystems.disks.{$defaultDisk}", []);
        $manifest = [
            'driver' => data_get($diskConfig, 'driver', $defaultDisk),
            'disk' => $defaultDisk,
            'bucket' => data_get($diskConfig, 'bucket'),
            'region' => data_get($diskConfig, 'region'),
            'collection_status' => 'manifest_only',
            'objects' => [],
            'notes' => [
                'Full media copy is intentionally not bundled by default.',
                'This manifest stores object metadata only where collection is possible.',
            ],
        ];

        try {
            $disk = Storage::disk($defaultDisk);
            $objects = collect($disk->allFiles())
                ->take(5000)
                ->map(function (string $path) use ($disk) {
                    return [
                        'path' => $path,
                        'size' => rescue(fn () => $disk->size($path), null, false),
                        'last_modified' => rescue(fn () => $disk->lastModified($path), null, false),
                        'etag' => null,
                    ];
                })
                ->values()
                ->all();

            $manifest['objects'] = $objects;
            $manifest['collection_status'] = 'collected';
            if (count($objects) === 5000) {
                $manifest['notes'][] = 'Object manifest was capped at 5000 entries for operational safety.';
            }
        } catch (\Throwable $exception) {
            $manifest['collection_status'] = 'partial';
            $manifest['notes'][] = 'Storage manifest collection error: '.$exception->getMessage();
        }

        return $manifest;
    }

    private function zipDirectory(string $sourceRoot, string $zipPath): void
    {
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create backup ZIP package.');
        }

        $sourceRoot = rtrim($sourceRoot, DIRECTORY_SEPARATOR);

        foreach (File::allFiles($sourceRoot) as $file) {
            $relative = str_replace($sourceRoot.DIRECTORY_SEPARATOR, '', $file->getPathname());
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
            $zip->addFile($file->getPathname(), 'vertexexam-backup/'.$relative);
        }

        $zip->close();
    }

    private function encodeJson(array $payload): string
    {
        try {
            return json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Failed to encode backup manifest JSON: '.$exception->getMessage(), previous: $exception);
        }
    }
}
