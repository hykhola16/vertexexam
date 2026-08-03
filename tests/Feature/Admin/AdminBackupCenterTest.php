<?php

namespace Tests\Feature\Admin;

use App\Jobs\CreateFullSystemBackupJob;
use App\Models\AdminBackup;
use App\Models\User;
use App\Services\AdminBackupPackageService;
use App\Services\AdminBackupService;
use App\Services\AdminBackupStorageService;
use App\Services\AdminBackupValidationService;
use App\Services\AdminDatabaseBackupService;
use Illuminate\Http\UploadedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;
use ZipArchive;

class AdminBackupCenterTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/backups'));
        File::deleteDirectory(storage_path('app/restores'));

        parent::tearDown();
    }

    public function test_admin_can_open_centralized_backup_center(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.backups.index'));

        $response->assertOk();
        $response->assertSee('Full Backup & Restore');
        $response->assertSee('One backup engine for the full VertexExam project');
        $response->assertSee('Create Full System Backup');
    }

    public function test_student_cannot_access_backup_center(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
        ]);

        $response = $this->actingAs($student)->get(route('admin.backups.index'));

        $response->assertForbidden();
    }

    public function test_admin_can_queue_full_backup_from_backup_center(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.backups.store'), [
            'label' => 'AWS migration readiness package',
            'storage_disk' => 'local',
            'include_media_copy' => '1',
        ]);

        $response->assertRedirect(route('admin.backups.index', ['section' => 'create']));

        $backup = AdminBackup::query()->first();

        $this->assertNotNull($backup);
        $this->assertSame('full_system', $backup->backup_type);
        $this->assertSame('pending', $backup->status);
        Queue::assertPushed(CreateFullSystemBackupJob::class);
    }

    public function test_admin_can_upload_and_validate_backup_package(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $packagePath = $this->makeBackupPackage();

        $upload = new UploadedFile(
            $packagePath,
            'vertexexam-backup.zip',
            'application/zip',
            null,
            true
        );

        $response = $this->actingAs($admin)->post(route('admin.backups.upload.store'), [
            'label' => 'Imported staging package',
            'package' => $upload,
        ]);

        $response->assertRedirect(route('admin.backups.upload'));

        $backup = AdminBackup::query()->first();

        $this->assertNotNull($backup);
        $this->assertContains($backup->status, ['validated', 'uploaded']);
        $this->assertNotEmpty(data_get($backup->metadata, 'validation_report.status'));
    }

    public function test_admin_can_run_dry_run_restore_for_validated_backup(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $packagePath = $this->makeBackupPackage();
        File::ensureDirectoryExists(storage_path('app/backups/validated'));
        $targetPath = storage_path('app/backups/validated/manual-test.zip');
        File::copy($packagePath, $targetPath);

        $backup = AdminBackup::query()->create([
            'backup_type' => 'uploaded_zip',
            'label' => 'Validated package',
            'status' => 'validated',
            'storage_disk' => 'local',
            'storage_path' => 'backups/validated/manual-test.zip',
            'package_filename' => 'manual-test.zip',
            'size_bytes' => File::size($targetPath),
            'checksum_sha256' => hash_file('sha256', $targetPath),
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.backups.dry-run', $backup));

        $response->assertRedirect(route('admin.backups.index', ['section' => 'restore']));

        $backup->refresh();

        $this->assertNotEmpty(data_get($backup->metadata, 'dry_run_report.status'));
    }

    public function test_immediate_backup_falls_back_to_local_package_when_remote_upload_fails(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $workspace = storage_path('framework/testing/admin-backup-immediate-'.uniqid());
        File::ensureDirectoryExists($workspace);
        $packagePath = $this->makeBackupPackage();
        $packageFilename = basename($packagePath);

        $databaseBackup = Mockery::mock(AdminDatabaseBackupService::class);
        $databaseBackup->shouldReceive('createCompressedDump')
            ->once()
            ->andReturn([
                'path' => $workspace.DIRECTORY_SEPARATOR.'database.sql.gz',
                'filename' => 'database.sql.gz',
            ]);

        $packageService = Mockery::mock(AdminBackupPackageService::class);
        $packageService->shouldReceive('buildPackage')
            ->once()
            ->andReturn([
                'package_path' => $packagePath,
                'package_filename' => $packageFilename,
                'package_size_bytes' => File::size($packagePath),
                'package_checksum_sha256' => hash_file('sha256', $packagePath),
                'manifest' => ['manifest_version' => '1.0.0'],
                'metadata' => ['package_source' => 'test'],
            ]);

        $storageService = Mockery::mock(AdminBackupStorageService::class);
        $storageService->shouldReceive('packagesRoot')
            ->once()
            ->andReturn($workspace);
        $storageService->shouldReceive('uploadToRemoteDisk')
            ->once()
            ->andThrow(new \RuntimeException('Class "League\Flysystem\AwsS3V3\PortableVisibilityConverter" not found'));
        $storageService->shouldReceive('relativeLocalPath')
            ->once()
            ->with($packagePath)
            ->andReturn('backups/packages/'.$packageFilename);

        $validationService = Mockery::mock(AdminBackupValidationService::class);
        $validationService->shouldReceive('validatePackage')
            ->once()
            ->andReturn([
                'status' => 'Compatible',
            ]);

        $this->app->instance(AdminDatabaseBackupService::class, $databaseBackup);
        $this->app->instance(AdminBackupPackageService::class, $packageService);
        $this->app->instance(AdminBackupStorageService::class, $storageService);
        $this->app->instance(AdminBackupValidationService::class, $validationService);

        $service = $this->app->make(AdminBackupService::class);

        $backup = $service->runImmediateFullSystemBackup($admin, [
            'label' => 'Immediate backup remote fallback test',
            'storage_disk' => 's3',
        ]);

        $backup->refresh();

        $this->assertSame('validated', $backup->status);
        $this->assertSame('backups/packages/'.$packageFilename, $backup->storage_path);
        $this->assertNull($backup->failure_message);
        $this->assertSame('failed', data_get($backup->metadata, 'remote_upload_warning.status'));
        $this->assertSame('s3', data_get($backup->metadata, 'remote_upload_warning.disk'));
        $this->assertStringContainsString('PortableVisibilityConverter', (string) data_get($backup->metadata, 'remote_upload_warning.message'));
    }

    private function makeBackupPackage(): string
    {
        $workspace = storage_path('framework/testing/admin-backup-package-'.uniqid());
        File::ensureDirectoryExists($workspace.DIRECTORY_SEPARATOR.'vertexexam-backup/database');
        File::ensureDirectoryExists($workspace.DIRECTORY_SEPARATOR.'vertexexam-backup/manifests');
        File::ensureDirectoryExists($workspace.DIRECTORY_SEPARATOR.'vertexexam-backup/checksums');

        $sql = "-- Vertex backup\nCREATE TABLE `users` (`id` bigint unsigned not null);\nCREATE TABLE `migrations` (`id` bigint unsigned not null);\nCREATE TABLE `system_settings` (`id` bigint unsigned not null);\n";
        $sqlGzPath = $workspace.DIRECTORY_SEPARATOR.'vertexexam-backup/database/database.sql.gz';
        $gz = gzopen($sqlGzPath, 'wb9');
        gzwrite($gz, $sql);
        gzclose($gz);

        $backupManifest = [
            'manifest_version' => config('backup.manifest_version'),
            'public_id' => 'BKP-TEST1234',
            'backup_type' => 'full_system',
            'migration_count' => 1,
            'database_driver' => config('database.default'),
            'required_env_keys' => config('backup.required_env_keys'),
        ];
        $migrations = ['count' => 1, 'migrations' => [['migration' => '2026_06_20_120000_create_admin_backups_table', 'batch' => 1]]];
        $modules = [['module' => 'main_admin', 'tables' => [['name' => 'users', 'present' => true]]]];
        $requirements = [
            'manifest_version' => config('backup.manifest_version'),
            'required_keys' => config('backup.required_env_keys'),
            'php_version' => PHP_VERSION,
            'database_driver' => config('database.default'),
        ];
        $storageManifest = ['driver' => 'local', 'disk' => 'local', 'collection_status' => 'collected', 'objects' => []];
        $application = ['laravel_version' => app()->version(), 'database_driver' => config('database.default')];

        $manifestRoot = $workspace.DIRECTORY_SEPARATOR.'vertexexam-backup/manifests';
        File::put($manifestRoot.DIRECTORY_SEPARATOR.'backup-manifest.json', json_encode($backupManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        File::put($manifestRoot.DIRECTORY_SEPARATOR.'migrations.json', json_encode($migrations, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        File::put($manifestRoot.DIRECTORY_SEPARATOR.'modules.json', json_encode($modules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        File::put($manifestRoot.DIRECTORY_SEPARATOR.'environment-requirements.json', json_encode($requirements, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        File::put($manifestRoot.DIRECTORY_SEPARATOR.'storage-manifest.json', json_encode($storageManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        File::put($manifestRoot.DIRECTORY_SEPARATOR.'application.json', json_encode($application, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $checksums = [
            'database/database.sql.gz' => hash_file('sha256', $sqlGzPath),
            'manifests/backup-manifest.json' => hash_file('sha256', $manifestRoot.DIRECTORY_SEPARATOR.'backup-manifest.json'),
            'manifests/migrations.json' => hash_file('sha256', $manifestRoot.DIRECTORY_SEPARATOR.'migrations.json'),
            'manifests/modules.json' => hash_file('sha256', $manifestRoot.DIRECTORY_SEPARATOR.'modules.json'),
            'manifests/environment-requirements.json' => hash_file('sha256', $manifestRoot.DIRECTORY_SEPARATOR.'environment-requirements.json'),
            'manifests/storage-manifest.json' => hash_file('sha256', $manifestRoot.DIRECTORY_SEPARATOR.'storage-manifest.json'),
            'manifests/application.json' => hash_file('sha256', $manifestRoot.DIRECTORY_SEPARATOR.'application.json'),
        ];
        File::put(
            $workspace.DIRECTORY_SEPARATOR.'vertexexam-backup/checksums/sha256.json',
            json_encode($checksums, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );

        $zipPath = $workspace.DIRECTORY_SEPARATOR.'package.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach (File::allFiles($workspace.DIRECTORY_SEPARATOR.'vertexexam-backup') as $file) {
            $relative = str_replace($workspace.DIRECTORY_SEPARATOR, '', $file->getPathname());
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
            $zip->addFile($file->getPathname(), $relative);
        }

        $zip->close();

        return $zipPath;
    }
}
