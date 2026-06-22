<?php

namespace App\Services;

use App\Models\AdminBackupRestore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class AdminBackupRestoreSmokeTestService
{
    public function run(AdminBackupRestore $restore, string $connectionName): array
    {
        $checks = [
            $this->databaseCheck($connectionName),
            $this->countCheck($connectionName, 'users', 'Admin account count', fn () => DB::connection($connectionName)->table('users')->where('role', 'admin')->count()),
            $this->countCheck($connectionName, 'system_settings', 'Settings table readable', fn () => DB::connection($connectionName)->table('system_settings')->count()),
            $this->countCheck($connectionName, 'partners', 'Partner data readable', fn () => DB::connection($connectionName)->table('partners')->count()),
            $this->countCheck($connectionName, 'job_recruitments', 'Jobs recruitment count readable', fn () => DB::connection($connectionName)->table('job_recruitments')->count()),
            $this->countCheck($connectionName, 'job_notification_devices', 'Jobs notification tables readable', fn () => DB::connection($connectionName)->table('job_notification_devices')->count()),
            $this->countCheck($connectionName, 'migrations', 'Migrations table valid', fn () => DB::connection($connectionName)->table('migrations')->count()),
        ];

        if ($restore->restore_mode === AdminBackupRestore::MODE_REPLACE_CURRENT) {
            foreach (['admin.dashboard', 'admin.backups.index', 'partner.admin.dashboard', 'jobs.admin.dashboard'] as $routeName) {
                $checks[] = [
                    'key' => 'route_'.$routeName,
                    'label' => 'Route check: '.$routeName,
                    'status' => Route::has($routeName) ? 'pass' : 'fail',
                    'message' => Route::has($routeName) ? 'Route is registered.' : 'Route is missing.',
                ];
            }
        }

        $hasFailures = collect($checks)->contains(fn (array $check) => $check['status'] === 'fail');
        $hasWarnings = collect($checks)->contains(fn (array $check) => $check['status'] === 'warn');

        return [
            'status' => $hasFailures ? 'failed' : ($hasWarnings ? 'completed_with_warnings' : 'passed'),
            'checked_at' => now()->toIso8601String(),
            'checks' => $checks,
        ];
    }

    private function databaseCheck(string $connectionName): array
    {
        try {
            DB::connection($connectionName)->select('select 1');

            return [
                'key' => 'database_connection',
                'label' => 'Database connection',
                'status' => 'pass',
                'message' => 'Database connection succeeded.',
            ];
        } catch (\Throwable $exception) {
            return [
                'key' => 'database_connection',
                'label' => 'Database connection',
                'status' => 'fail',
                'message' => 'Database connection failed: '.$exception->getMessage(),
            ];
        }
    }

    private function countCheck(string $connectionName, string $table, string $label, callable $resolver): array
    {
        try {
            $count = $resolver();

            return [
                'key' => $table,
                'label' => $label,
                'status' => 'pass',
                'message' => 'Readable. Count: '.$count,
            ];
        } catch (\Throwable $exception) {
            return [
                'key' => $table,
                'label' => $label,
                'status' => 'fail',
                'message' => 'Failed: '.$exception->getMessage(),
            ];
        }
    }
}
