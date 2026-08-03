<?php

namespace App\Services;

use App\Models\AdminBackup;
use App\Models\AdminBackupRestore;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AdminBackupStatusService
{
    public function build(User $viewer): array
    {
        $backupRoot = storage_path('app/backups');
        $uploadedRoot = $backupRoot.DIRECTORY_SEPARATOR.'uploaded';
        $validatedRoot = $backupRoot.DIRECTORY_SEPARATOR.'validated';
        $quarantineRoot = $backupRoot.DIRECTORY_SEPARATOR.'quarantine';
        $preRestoreRoot = $backupRoot.DIRECTORY_SEPARATOR.'pre-restore';
        $restoreRoot = storage_path('app/restores');
        $history = $this->history($backupRoot, $uploadedRoot, $validatedRoot, $quarantineRoot, $preRestoreRoot);
        $records = $this->records();
        $latestRecord = collect($records)->first();
        $latestPackage = $latestRecord['latest_package'] ?? $history->first();
        $schedule = $this->scheduleSummary();
        $migration = $this->migrationSummary();

        return [
            'paths' => [
                'backup_root' => $backupRoot,
                'uploaded_root' => $uploadedRoot,
                'validated_root' => $validatedRoot,
                'quarantine_root' => $quarantineRoot,
                'pre_restore_root' => $preRestoreRoot,
                'restore_root' => $restoreRoot,
                'backup_root_exists' => File::isDirectory($backupRoot),
                'backup_root_writable' => $this->isWritableDirectory($backupRoot),
                'uploaded_root_exists' => File::isDirectory($uploadedRoot),
                'validated_root_exists' => File::isDirectory($validatedRoot),
                'quarantine_root_exists' => File::isDirectory($quarantineRoot),
                'restore_root_exists' => File::isDirectory($restoreRoot),
            ],
            'overview' => [
                'latest_package' => $latestPackage,
                'storage_used_bytes' => (int) (collect($records)->sum('size_bytes') ?: $history->sum('size_bytes')),
                'storage_used_label' => $this->formatBytes((int) (collect($records)->sum('size_bytes') ?: $history->sum('size_bytes'))),
                'package_count' => max((int) collect($records)->count(), (int) $history->count()),
                'failed_backups' => (int) AdminBackup::query()->where('status', AdminBackup::STATUS_FAILED)->count(),
                'restore_access' => $viewer->isSuperAdmin() ? 'Super Admin Enabled' : 'Read-only for admin',
                'database_backup_status' => $this->databaseToolStatus()['available'] ? 'Ready' : 'Missing tool',
                's3_backup_status' => $this->s3Status()['status'],
                'next_scheduled_backup' => $schedule['next_due_label'],
                'last_restore_test' => $this->lastDryRunLabel(),
            ],
            'records' => $records,
            'restore_history' => $this->restoreHistory(),
            'history' => $history->take(12)->values()->all(),
            'coverage' => $this->coverageRows(),
            'requirements' => [
                'database_dump' => $this->databaseToolStatus(),
                'database_restore' => $this->databaseRestoreToolStatus(),
                'zip' => [
                    'available' => class_exists(\ZipArchive::class),
                    'label' => class_exists(\ZipArchive::class) ? 'ZipArchive available' : 'ZipArchive missing',
                ],
                'gzip' => [
                    'available' => extension_loaded('zlib'),
                    'label' => extension_loaded('zlib') ? 'zlib available' : 'zlib missing',
                ],
                'openssl' => [
                    'available' => extension_loaded('openssl'),
                    'label' => extension_loaded('openssl') ? 'openssl available' : 'openssl missing',
                ],
            ],
            'schedule' => $schedule,
            'migration' => $migration,
            'settings' => [
                'storage_provider' => config('filesystems.default'),
                'queue_driver' => config('queue.default'),
                'session_driver' => config('session.driver'),
                'cache_driver' => config('cache.default'),
                'maintenance_driver' => config('app.maintenance.driver'),
                's3' => $this->s3Status(),
                'onesignal' => [
                    'configured' => filled(config('services.onesignal.app_id')) && filled(config('services.onesignal.rest_api_key')),
                    'label' => filled(config('services.onesignal.app_id')) && filled(config('services.onesignal.rest_api_key')) ? 'Configured' : 'Not configured',
                ],
                'web_push' => [
                    'configured' => filled(config('jobs_alerts.web_push.public_key')) && filled(config('jobs_alerts.web_push.private_key')),
                    'label' => filled(config('jobs_alerts.web_push.public_key')) && filled(config('jobs_alerts.web_push.private_key')) ? 'Configured' : 'Not configured',
                ],
            ],
            'required_env_keys' => [
                ...config('backup.required_env_keys', array_keys((array) config('backup.required_keys', []))),
            ],
            'restore_logs' => $this->restoreLogs($restoreRoot),
            'source_manifest' => [
                'environment' => app()->environment(),
                'application_version' => app()->version(),
                'php_version' => PHP_VERSION,
                'laravel_timezone' => config('app.timezone'),
                'database_driver' => config('database.default'),
            ],
            'supported_remote_disks' => collect(array_keys((array) config('filesystems.disks')))
                ->filter(fn (string $disk) => in_array($disk, ['s3', 'local', 'public'], true))
                ->values()
                ->all(),
            'restore_features' => [
                'enabled' => (bool) config('backup.restore.enabled', true),
                'new_database_enabled' => (bool) config('backup.restore.new_database_enabled', true),
                'current_database_enabled' => (bool) config('backup.restore.current_database_enabled', false),
                'require_pre_backup' => (bool) config('backup.restore.require_pre_backup', true),
                'require_dry_run' => (bool) config('backup.restore.require_dry_run', true),
                'allowed_connections' => array_values((array) config('backup.restore.allowed_connections', [])),
            ],
        ];
    }

    public function dashboardSnapshot(User $viewer): array
    {
        $data = $this->build($viewer);

        return [
            'latest_package_label' => data_get($data, 'overview.latest_package.name', 'No backups recorded'),
            'latest_package_at' => data_get($data, 'overview.latest_package.created_at_label', 'Not available'),
            'storage_used_label' => data_get($data, 'overview.storage_used_label', '0 B'),
            'database_backup_status' => data_get($data, 'overview.database_backup_status', 'Unknown'),
            'next_scheduled_backup' => data_get($data, 'overview.next_scheduled_backup', 'Not configured'),
            'route' => route('admin.backups.index'),
            'restore_access' => data_get($data, 'overview.restore_access', 'Read-only'),
            'package_count' => data_get($data, 'overview.package_count', 0),
        ];
    }

    private function history(string ...$roots): Collection
    {
        return collect($roots)
            ->filter(fn (string $root) => File::isDirectory($root))
            ->flatMap(function (string $root) {
                return collect(File::allFiles($root))
                    ->filter(function (\SplFileInfo $file) {
                        return in_array(strtolower($file->getExtension()), ['zip', 'gz', 'sql'], true);
                    })
                    ->map(function (\SplFileInfo $file) use ($root) {
                        $source = str_contains($root, 'uploaded')
                            ? 'Uploaded'
                            : (str_contains($root, 'pre-restore') ? 'Pre-restore' : 'Local');

                        return [
                            'name' => $file->getFilename(),
                            'relative_path' => ltrim(str_replace(storage_path('app'), '', $file->getPathname()), DIRECTORY_SEPARATOR),
                            'source' => $source,
                            'extension' => strtolower($file->getExtension()),
                            'size_bytes' => (int) $file->getSize(),
                            'size_label' => $this->formatBytes((int) $file->getSize()),
                            'created_at' => $file->getMTime(),
                            'created_at_label' => now()->setTimestamp($file->getMTime())->format('d M Y, h:i A'),
                        ];
                    });
            })
            ->unique('relative_path')
            ->sortByDesc('created_at')
            ->values();
    }

    private function records(): array
    {
        if (! Schema::hasTable('admin_backups')) {
            return [];
        }

        return AdminBackup::query()
            ->with('creator')
            ->latest('created_at')
            ->take(16)
            ->get()
            ->map(function (AdminBackup $backup) {
                return [
                    'public_id' => $backup->public_id,
                    'label' => $backup->label,
                    'backup_type' => $backup->backup_type,
                    'status' => $backup->status,
                    'storage_disk' => $backup->storage_disk,
                    'storage_path' => $backup->storage_path,
                    'database_filename' => $backup->database_filename,
                    'package_filename' => $backup->package_filename,
                    'size_bytes' => (int) ($backup->size_bytes ?? 0),
                    'size_label' => $this->formatBytes((int) ($backup->size_bytes ?? 0)),
                    'checksum_sha256' => $backup->checksum_sha256,
                    'failure_message' => $backup->failure_message,
                    'created_at_label' => optional($backup->created_at)?->format('d M Y, h:i A') ?? 'Not available',
                    'completed_at_label' => optional($backup->completed_at)?->format('d M Y, h:i A') ?? 'Pending',
                    'creator_name' => $backup->creator?->name ?? 'System',
                    'validation_report' => data_get($backup->metadata, 'validation_report'),
                    'dry_run_report' => data_get($backup->metadata, 'dry_run_report'),
                    'latest_package' => [
                        'name' => $backup->package_filename ?: $backup->label ?: $backup->public_id,
                        'created_at_label' => optional($backup->completed_at ?? $backup->created_at)?->format('d M Y, h:i A') ?? 'Not available',
                    ],
                ];
            })
            ->all();
    }

    private function coverageRows(): array
    {
        $groups = [
            [
                'label' => 'Main Admin',
                'description' => 'Users, settings, orders, notifications, and moderation data.',
                'tables' => ['users', 'subscriptions', 'payment_orders', 'system_settings', 'app_notifications', 'doubts', 'doubt_replies'],
            ],
            [
                'label' => 'Partner Module',
                'description' => 'Partner records, referrals, commissions, payouts, and agreements.',
                'tables' => ['partners', 'partner_referred_users', 'partner_commissions', 'partner_payouts', 'partner_agreements', 'partner_audit_logs'],
            ],
            [
                'label' => 'Jobs Module',
                'description' => 'Recruitment lifecycle, answer keys, alerts, campaigns, deliveries, and analytics.',
                'tables' => ['job_recruitments', 'job_recruitment_updates', 'job_recruitment_dates', 'job_recruitment_admit_cards', 'job_recruitment_answer_key_releases', 'job_recruitment_answer_key_items', 'job_recruitment_results', 'job_notification_devices', 'job_notification_preferences', 'job_notification_campaigns', 'job_notification_deliveries', 'job_notification_campaign_metrics'],
            ],
            [
                'label' => 'Taxonomy & Mocks',
                'description' => 'Exams, questions, mock registry, and taxonomy learning structures.',
                'tables' => ['taxonomy_exams', 'taxonomy_questions', 'taxonomy_mocks', 'taxonomy_subjects', 'taxonomy_master_topics', 'taxonomy_category_topics'],
            ],
            [
                'label' => 'Payments & Billing',
                'description' => 'Cashfree, Play Billing, subscriptions, and transaction ledgers.',
                'tables' => ['payment_orders', 'payment_transactions', 'play_purchases', 'google_play_billing_products', 'subscriptions'],
            ],
        ];

        return collect($groups)->map(function (array $group) {
            $present = collect($group['tables'])->filter(fn (string $table) => Schema::hasTable($table))->count();
            $total = count($group['tables']);

            return [
                'label' => $group['label'],
                'description' => $group['description'],
                'present' => $present,
                'total' => $total,
                'status' => $present === $total ? 'Covered' : ($present > 0 ? 'Partial' : 'Missing'),
            ];
        })->all();
    }

    private function restoreHistory(): array
    {
        if (! Schema::hasTable('admin_backup_restores')) {
            return [];
        }

        return AdminBackupRestore::query()
            ->with(['backup', 'requestedBy', 'approvedBy', 'preRestoreBackup'])
            ->latest('created_at')
            ->take(12)
            ->get()
            ->map(function (AdminBackupRestore $restore): array {
                return [
                    'public_id' => $restore->public_id,
                    'backup_public_id' => $restore->backup?->public_id,
                    'status' => $restore->status,
                    'restore_mode' => $restore->restore_mode,
                    'target_environment' => $restore->target_environment,
                    'target_connection_name' => $restore->target_connection_name,
                    'target_host_masked' => $restore->target_host_masked,
                    'target_database_name_masked' => $restore->target_database_name_masked,
                    'requested_by' => $restore->requestedBy?->name ?? 'Unknown',
                    'approved_by' => $restore->approvedBy?->name,
                    'created_at_label' => optional($restore->created_at)?->format('d M Y, h:i A') ?? 'Unknown',
                    'completed_at_label' => optional($restore->completed_at)?->format('d M Y, h:i A'),
                    'failure_stage' => $restore->failure_stage,
                    'failure_message' => $restore->failure_message,
                    'smoke_status' => data_get($restore->smoke_test_report, 'status'),
                    'cutover_ready' => (bool) data_get($restore->cutover_report, 'restore_completed', false),
                    'pre_restore_backup_public_id' => $restore->preRestoreBackup?->public_id,
                ];
            })
            ->all();
    }

    private function scheduleSummary(): array
    {
        try {
            /** @var Schedule $schedule */
            $schedule = app(Schedule::class);
            $events = collect($schedule->events());
            $backupEvents = $events->filter(function ($event) {
                $summary = strtolower(trim((string) (($event->description ?? '').' '.$event->command)));

                return str_contains($summary, 'backup') || str_contains($summary, 'restore');
            })->values();

            return [
                'configured' => $backupEvents->isNotEmpty(),
                'count' => $backupEvents->count(),
                'next_due_label' => $backupEvents->isNotEmpty() ? 'Configured in scheduler' : 'Not configured',
                'events' => $backupEvents->map(fn ($event) => [
                    'command' => $event->command,
                    'expression' => $event->expression,
                    'description' => $event->description,
                ])->all(),
            ];
        } catch (Throwable) {
            return [
                'configured' => false,
                'count' => 0,
                'next_due_label' => 'Unable to inspect scheduler',
                'events' => [],
            ];
        }
    }

    private function migrationSummary(): array
    {
        try {
            if (! Schema::hasTable('migrations')) {
                return [
                    'count' => 0,
                    'latest_batch' => null,
                ];
            }

            return [
                'count' => (int) DB::table('migrations')->count(),
                'latest_batch' => DB::table('migrations')->max('batch'),
            ];
        } catch (Throwable) {
            return [
                'count' => 0,
                'latest_batch' => null,
            ];
        }
    }

    private function restoreLogs(string $restoreRoot): array
    {
        if (! File::isDirectory($restoreRoot)) {
            return [];
        }

        return collect(File::allFiles($restoreRoot))
            ->filter(fn (\SplFileInfo $file) => in_array(strtolower($file->getExtension()), ['log', 'json', 'txt'], true))
            ->sortByDesc(fn (\SplFileInfo $file) => $file->getMTime())
            ->take(8)
            ->map(fn (\SplFileInfo $file) => [
                'name' => $file->getFilename(),
                'size_label' => $this->formatBytes((int) $file->getSize()),
                'created_at_label' => now()->setTimestamp($file->getMTime())->format('d M Y, h:i A'),
            ])
            ->values()
            ->all();
    }

    private function lastDryRunLabel(): string
    {
        if (! Schema::hasTable('admin_backups')) {
            return 'No restore test recorded';
        }

        $backup = AdminBackup::query()
            ->whereNotNull('metadata->dry_run_report')
            ->latest('updated_at')
            ->first();

        if (! $backup) {
            return 'No restore test recorded';
        }

        return sprintf(
            '%s · %s',
            (string) data_get($backup->metadata, 'dry_run_report.status', 'unknown'),
            optional($backup->updated_at)?->format('d M Y, h:i A') ?? 'unknown time'
        );
    }

    private function databaseToolStatus(): array
    {
        $path = $this->findExecutable([
            (string) config('backup.mysqldump_binary'),
            'C:\\xampp\\mysql\\bin\\mysqldump.exe',
            'C:\\xampp\\mysql\\bin\\mysqldump',
            '/usr/bin/mysqldump',
            '/usr/local/bin/mysqldump',
        ]);

        return [
            'available' => $path !== null,
            'path' => $path,
            'label' => $path ? 'mysqldump ready' : 'mysqldump not found',
        ];
    }

    private function databaseRestoreToolStatus(): array
    {
        $path = $this->findExecutable([
            (string) config('backup.mysql_binary'),
            'C:\\xampp\\mysql\\bin\\mysql.exe',
            'C:\\xampp\\mysql\\bin\\mysql',
            '/usr/bin/mysql',
            '/usr/local/bin/mysql',
        ]);

        return [
            'available' => $path !== null,
            'path' => $path,
            'label' => $path ? 'mysql restore client ready' : 'mysql restore client not found',
        ];
    }

    private function s3Status(): array
    {
        $bucket = (string) config('filesystems.disks.s3.bucket');
        $region = (string) config('filesystems.disks.s3.region');
        $key = (string) config('filesystems.disks.s3.key');
        $secret = (string) config('filesystems.disks.s3.secret');
        $configured = $bucket !== '' && $region !== '' && $key !== '' && $secret !== '';

        return [
            'configured' => $configured,
            'status' => $configured ? 'Connected via config' : 'Not configured',
            'bucket' => $bucket !== '' ? $bucket : 'Not set',
            'region' => $region !== '' ? $region : 'Not set',
        ];
    }

    private function findExecutable(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function isWritableDirectory(string $path): bool
    {
        if (! File::isDirectory($path)) {
            return false;
        }

        return is_writable($path);
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) floor(log($bytes, 1024));
        $power = min($power, count($units) - 1);
        $value = $bytes / (1024 ** $power);

        return number_format($value, $power === 0 ? 0 : 2).' '.$units[$power];
    }
}
