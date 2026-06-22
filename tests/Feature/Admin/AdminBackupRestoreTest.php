<?php

namespace Tests\Feature\Admin;

use App\Jobs\ExecuteAdminBackupRestoreJob;
use App\Models\AdminBackup;
use App\Models\AdminBackupRestore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use ZipArchive;

class AdminBackupRestoreTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/backups'));
        File::deleteDirectory(storage_path('app/restores'));

        parent::tearDown();
    }

    public function test_guest_cannot_view_restore_center(): void
    {
        $response = $this->get(route('admin.backups.restores.index'));

        $response->assertRedirect(route('admin.login'));
    }

    public function test_non_super_admin_cannot_view_restore_center(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => false,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.backups.restores.index'));

        $response->assertForbidden();
    }

    public function test_super_admin_can_view_restore_center(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.backups.restores.index'));

        $response->assertOk();
        $response->assertSee('Restore Center');
    }

    public function test_super_admin_can_create_restore_request_for_new_database_mode(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $this->configureAccessibleRestoreTarget();
        $backup = $this->makeValidatedBackup($admin);

        $response = $this->actingAs($admin)->post(route('admin.backups.restores.store', $backup), [
            'restore_mode' => AdminBackupRestore::MODE_NEW_DATABASE,
            'target_connection_name' => 'restore_target',
            'typed_confirmation' => 'RESTORE FULL SYSTEM',
            'understand_restore_scope' => '1',
            'understand_no_auto_env_switch' => '1',
        ]);

        $restore = AdminBackupRestore::query()->first();

        $response->assertRedirect(route('admin.backups.restores.show', $restore));
        $this->assertNotNull($restore);
        $this->assertSame(AdminBackupRestore::STATUS_PENDING, $restore->status);
        $this->assertSame(AdminBackupRestore::MODE_NEW_DATABASE, $restore->restore_mode);
        $this->assertNotEmpty($restore->steps()->count());
    }

    public function test_wrong_confirmation_is_rejected_for_restore_request(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $this->configureAccessibleRestoreTarget();
        $backup = $this->makeValidatedBackup($admin);

        $response = $this->from(route('admin.backups.restores.create', $backup))
            ->actingAs($admin)
            ->post(route('admin.backups.restores.store', $backup), [
                'restore_mode' => AdminBackupRestore::MODE_NEW_DATABASE,
                'target_connection_name' => 'restore_target',
                'typed_confirmation' => 'WRONG',
                'understand_restore_scope' => '1',
                'understand_no_auto_env_switch' => '1',
            ]);

        $response->assertRedirect(route('admin.backups.restores.create', $backup));
        $response->assertSessionHasErrors('restore_request');
        $this->assertDatabaseCount('admin_backup_restores', 0);
    }

    public function test_arbitrary_connection_is_rejected(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $this->configureAccessibleRestoreTarget();
        $backup = $this->makeValidatedBackup($admin);

        $response = $this->from(route('admin.backups.restores.create', $backup))
            ->actingAs($admin)
            ->post(route('admin.backups.restores.store', $backup), [
                'restore_mode' => AdminBackupRestore::MODE_NEW_DATABASE,
                'target_connection_name' => 'mysql',
                'typed_confirmation' => 'RESTORE FULL SYSTEM',
                'understand_restore_scope' => '1',
                'understand_no_auto_env_switch' => '1',
            ]);

        $response->assertRedirect(route('admin.backups.restores.create', $backup));
        $response->assertSessionHasErrors('target_connection_name');
    }

    public function test_super_admin_can_queue_restore_execution(): void
    {
        Queue::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $backup = $this->makeValidatedBackup($admin);
        $restore = AdminBackupRestore::query()->create([
            'admin_backup_id' => $backup->id,
            'restore_mode' => AdminBackupRestore::MODE_NEW_DATABASE,
            'status' => AdminBackupRestore::STATUS_READY,
            'target_environment' => 'fresh_target_database',
            'target_connection_name' => 'restore_target',
            'target_host_masked' => 're******.local',
            'target_database_name_masked' => 'vert_****',
            'requested_by' => $admin->id,
            'approved_by' => $admin->id,
            'approved_at' => now(),
            'dry_run_completed_at' => now(),
            'dry_run_report' => data_get($backup->metadata, 'dry_run_report'),
            'validation_report' => data_get($backup->metadata, 'validation_report'),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.backups.restores.execute', $restore));

        $response->assertRedirect(route('admin.backups.restores.show', $restore));
        Queue::assertPushed(ExecuteAdminBackupRestoreJob::class, function (ExecuteAdminBackupRestoreJob $job) use ($restore) {
            return $job->restoreId === $restore->id && $job->queue === config('backup.restore.queue', 'backups');
        });
    }

    public function test_emergency_restore_request_is_blocked_when_feature_flag_disabled(): void
    {
        Config::set('backup.restore.current_database_enabled', false);

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $backup = $this->makeValidatedBackup($admin);

        $response = $this->from(route('admin.backups.restores.create', $backup))
            ->actingAs($admin)
            ->post(route('admin.backups.restores.store', $backup), [
                'restore_mode' => AdminBackupRestore::MODE_REPLACE_CURRENT,
                'typed_confirmation' => 'RESTORE FULL SYSTEM',
                'danger_confirmation' => 'REPLACE CURRENT DATABASE',
                'understand_restore_scope' => '1',
                'understand_no_auto_env_switch' => '1',
            ]);

        $response->assertRedirect(route('admin.backups.restores.create', $backup));
        $response->assertSessionHasErrors('restore_request');
    }

    private function makeValidatedBackup(User $admin): AdminBackup
    {
        $packagePath = $this->makeBackupPackage();
        File::ensureDirectoryExists(storage_path('app/backups/validated'));
        $targetPath = storage_path('app/backups/validated/'.$admin->id.'-restore-test.zip');
        File::copy($packagePath, $targetPath);

        return AdminBackup::query()->create([
            'backup_type' => 'uploaded_zip',
            'label' => 'Validated package',
            'status' => AdminBackup::STATUS_VALIDATED,
            'storage_disk' => 'local',
            'storage_path' => str_replace('\\', '/', str_replace(storage_path('app').DIRECTORY_SEPARATOR, '', $targetPath)),
            'package_filename' => basename($targetPath),
            'size_bytes' => File::size($targetPath),
            'checksum_sha256' => hash_file('sha256', $targetPath),
            'created_by' => $admin->id,
            'metadata' => [
                'validation_report' => ['status' => 'Compatible'],
                'dry_run_report' => ['status' => 'ready', 'checks' => []],
            ],
        ]);
    }

    private function configureAccessibleRestoreTarget(): void
    {
        $restoreDatabase = storage_path('framework/testing/restore-target.sqlite');
        File::ensureDirectoryExists(dirname($restoreDatabase));
        if (! File::exists($restoreDatabase)) {
            File::put($restoreDatabase, '');
        }

        Config::set('backup.restore.allowed_connections', ['restore_target']);
        Config::set('database.connections.restore_target', [
            'driver' => 'sqlite',
            'database' => $restoreDatabase,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
    }

    private function makeBackupPackage(): string
    {
        $workspace = storage_path('framework/testing/admin-backup-restore-package-'.uniqid());
        File::ensureDirectoryExists($workspace.DIRECTORY_SEPARATOR.'vertexexam-backup/database');
        File::ensureDirectoryExists($workspace.DIRECTORY_SEPARATOR.'vertexexam-backup/manifests');
        File::ensureDirectoryExists($workspace.DIRECTORY_SEPARATOR.'vertexexam-backup/checksums');

        $sql = "-- Vertex backup\nCREATE TABLE `users` (`id` bigint unsigned not null);\nCREATE TABLE `migrations` (`id` bigint unsigned not null);\nCREATE TABLE `system_settings` (`id` bigint unsigned not null);\nCREATE TABLE `payment_orders` (`id` bigint unsigned not null);\nCREATE TABLE `partners` (`id` bigint unsigned not null);\nCREATE TABLE `job_recruitments` (`id` bigint unsigned not null);\nCREATE TABLE `taxonomy_exams` (`id` bigint unsigned not null);\nCREATE TABLE `job_notification_devices` (`id` bigint unsigned not null);\nCREATE TABLE `admin_backups` (`id` bigint unsigned not null);\n";
        $sqlGzPath = $workspace.DIRECTORY_SEPARATOR.'vertexexam-backup/database/database.sql.gz';
        $gz = gzopen($sqlGzPath, 'wb9');
        gzwrite($gz, $sql);
        gzclose($gz);

        $backupManifest = [
            'manifest_version' => config('backup.manifest_version'),
            'public_id' => 'BKP-TEST1234',
            'backup_type' => 'full_system',
            'migration_count' => 1,
            'database_driver' => 'mysql',
            'required_env_keys' => config('backup.required_env_keys'),
        ];
        $migrations = ['count' => 1, 'migrations' => [['migration' => '2026_06_20_120000_create_admin_backups_table', 'batch' => 1]]];
        $modules = [['module' => 'main_admin', 'tables' => [['name' => 'users', 'present' => true]]]];
        $requirements = [
            'manifest_version' => config('backup.manifest_version'),
            'required_keys' => config('backup.required_env_keys'),
            'php_version' => PHP_VERSION,
            'database_driver' => 'mysql',
        ];
        $storageManifest = ['driver' => 'local', 'disk' => 'local', 'collection_status' => 'collected', 'objects' => []];
        $application = ['laravel_version' => app()->version(), 'database_driver' => 'mysql'];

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
