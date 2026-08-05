<?php

namespace App\Services\Operations;

use App\Jobs\DeliverRegistrationOtp;
use App\Jobs\RebuildStudentDashboardSnapshot;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ProductionInfrastructureAuditService
{
    public function audit(bool $includeSmoke = false): array
    {
        $checks = [
            ...$this->runtimeChecks(),
            ...$this->queueChecks(),
            ...$this->monitoringChecks(),
            ...$this->deploymentChecks(),
            ...$this->reverbChecks(),
        ];

        if ($includeSmoke) {
            $checks = [...$checks, ...$this->smokeChecks()];
        }

        $status = collect($checks)->contains(fn (array $check) => $check['status'] === 'fail')
            ? 'fail'
            : (collect($checks)->contains(fn (array $check) => $check['status'] === 'warn') ? 'warn' : 'pass');

        return [
            'status' => $status,
            'checked_at' => now()->toIso8601String(),
            'checks' => $checks,
        ];
    }

    public function schemaAudit(): array
    {
        $runtimeChecks = $this->schemaRuntimeChecks();
        $databaseHealthy = collect($runtimeChecks)->firstWhere('label', 'Database connectivity')['status'] ?? 'fail';
        $checks = $runtimeChecks;

        if ($databaseHealthy === 'pass') {
            $checks = [
                ...$checks,
                ...$this->schemaTableChecks(),
                ...$this->schemaColumnChecks(),
                ...$this->schemaIndexChecks(),
                ...$this->schemaForeignKeyChecks(),
            ];
        }

        return [
            'status' => collect($checks)->contains(fn (array $check) => $check['status'] === 'fail') ? 'fail' : 'pass',
            'checked_at' => now()->toIso8601String(),
            'checks' => $checks,
        ];
    }

    private function runtimeChecks(): array
    {
        $target = (array) config('production_infrastructure.target', []);
        $connectionName = (string) config('database.default');
        $driver = (string) config("database.connections.{$connectionName}.driver");
        $appUrl = trim((string) config('app.url'));
        $opcacheLoaded = extension_loaded('Zend OPcache');
        $opcacheEnabled = (bool) ini_get('opcache.enable');

        return [
            $this->check('runtime', 'APP_ENV', (string) config('app.env') === (string) ($target['app_env'] ?? 'production'), sprintf('Expected %s, got %s.', $target['app_env'] ?? 'production', config('app.env'))),
            $this->check('runtime', 'APP_DEBUG', (bool) config('app.debug') === (bool) ($target['app_debug'] ?? false), sprintf('Expected %s, got %s.', ($target['app_debug'] ?? false) ? 'true' : 'false', config('app.debug') ? 'true' : 'false')),
            $this->check('runtime', 'DB driver', in_array($driver, (array) ($target['db_drivers'] ?? []), true), sprintf('Expected mysql/pgsql, got %s via %s.', $driver ?: 'unknown', $connectionName ?: 'default')),
            $this->check('runtime', 'CACHE_STORE', (string) config('cache.default') === (string) ($target['cache_store'] ?? 'redis'), sprintf('Expected %s, got %s.', $target['cache_store'] ?? 'redis', config('cache.default'))),
            $this->check('runtime', 'SESSION_DRIVER', (string) config('session.driver') === (string) ($target['session_driver'] ?? 'redis'), sprintf('Expected %s, got %s.', $target['session_driver'] ?? 'redis', config('session.driver'))),
            $this->check('runtime', 'QUEUE_CONNECTION', (string) config('queue.default') === (string) ($target['queue_connection'] ?? 'redis'), sprintf('Expected %s, got %s.', $target['queue_connection'] ?? 'redis', config('queue.default'))),
            $this->check('runtime', 'REDIS_CLIENT', (string) config('database.redis.client') === (string) ($target['redis_client'] ?? 'phpredis'), sprintf('Expected %s, got %s.', $target['redis_client'] ?? 'phpredis', config('database.redis.client'))),
            $this->check('runtime', 'HTTPS', $appUrl !== '' && Str::startsWith(Str::lower($appUrl), 'https://'), sprintf('APP_URL should be HTTPS. Current value: %s', $appUrl !== '' ? $appUrl : '(empty)')),
            $this->check('runtime', 'PHP OPcache', $opcacheLoaded && $opcacheEnabled, sprintf('Zend OPcache loaded=%s, enabled=%s.', $opcacheLoaded ? 'yes' : 'no', $opcacheEnabled ? 'yes' : 'no')),
        ];
    }

    private function queueChecks(): array
    {
        $priorityQueueList = (array) config('production_infrastructure.priority_queues', []);
        $priorityQueues = implode(', ', $priorityQueueList);
        $otpQueue = (new DeliverRegistrationOtp(1, (string) Str::uuid()))->queue;
        $analyticsQueue = (new RebuildStudentDashboardSnapshot(1))->queue;

        return [
            $this->check('queues', 'Priority queue policy', $priorityQueues !== '', 'Expected priority queues: '.$priorityQueues),
            $this->check('queues', 'OTP queue lane', $otpQueue === 'otp', sprintf('DeliverRegistrationOtp should use otp queue, got %s.', $otpQueue ?: '(empty)')),
            $this->check('queues', 'Alternative billing queue lane', (string) config('alternative_billing.queue.name') === 'billing', sprintf('Expected ALTERNATIVE_BILLING_QUEUE=billing, got %s.', config('alternative_billing.queue.name'))),
            $this->check(
                'queues',
                'Student dashboard snapshot queue lane',
                $analyticsQueue !== null && in_array($analyticsQueue, $priorityQueueList, true),
                sprintf(
                    'RebuildStudentDashboardSnapshot queue should be one of [%s], got %s.',
                    $priorityQueues,
                    $analyticsQueue ?: '(empty)'
                )
            ),
        ];
    }

    private function monitoringChecks(): array
    {
        $schedule = app(Schedule::class);
        $commands = collect($schedule->events())->map(fn ($event) => trim((string) $event->command))->filter();
        $hasAlternativeBillingReconcile = $commands->contains(fn (string $command) => str_contains($command, 'billing:reconcile-alternative-reports'));

        return [
            $this->check('monitoring', 'Failed jobs persistence', ! in_array(config('queue.failed.driver'), [null, '', 'null'], true), sprintf('Current failed job driver: %s.', config('queue.failed.driver') ?: 'null')),
            $this->check('monitoring', 'OTP delivery monitor', (bool) config('observability.otp_delivery.enabled', true), 'OTP delivery failure-rate monitor should stay enabled.'),
            $this->check('monitoring', 'Alternative billing deadline monitor', $hasAlternativeBillingReconcile, 'billing:reconcile-alternative-reports must stay scheduled to protect the 24-hour Google reporting deadline.'),
            $this->check('monitoring', 'API latency logging', (bool) config('observability.api_latency.enabled', true), 'API latency logs should be enabled so external p95 can be computed.'),
            $this->check('monitoring', 'DB slow query logging', (bool) config('observability.slow_queries.enabled', true), 'DB slow query logging should be enabled.'),
        ];
    }

    private function deploymentChecks(): array
    {
        return [
            $this->check('deployment', 'Deploy script', is_file(base_path('scripts/deploy-production.sh')), 'scripts/deploy-production.sh should exist.'),
            $this->check('deployment', 'Deployment runbook', is_file(base_path('docs/production/deploy-runbook.md')), 'docs/production/deploy-runbook.md should exist.'),
            $this->check('deployment', 'Queue worker examples', is_file(base_path('deployment/examples/supervisor/vertexexam-workers.conf')) && is_file(base_path('deployment/examples/systemd/vertexexam-workers.service')), 'Supervisor and systemd queue worker examples should exist.'),
            $this->check('deployment', 'Scheduler examples', is_file(base_path('deployment/examples/systemd/vertexexam-scheduler.service')) && is_file(base_path('deployment/examples/systemd/vertexexam-scheduler.timer')), 'Scheduler service/timer examples should exist.'),
            $this->warn('deployment', 'Shared hosting note', 'Queued OTP delivery requires a persistent worker. A once-per-minute cron alone is not sufficient for production OTP UX.'),
        ];
    }

    private function reverbChecks(): array
    {
        $reverbConfigured = filled((string) config('reverb.apps.apps.0.app_id'))
            || filled((string) config('reverb.apps.apps.0.key'))
            || filled((string) config('reverb.servers.reverb.hostname'));

        if (! $reverbConfigured) {
            return [
                $this->warn('reverb', 'Reverb runtime', 'Reverb is not fully configured in the current environment. Keep the service examples available if production uses realtime features.'),
            ];
        }

        return [
            $this->check('reverb', 'Reverb service example', is_file(base_path('deployment/examples/systemd/vertexexam-reverb.service')), 'Reverb service example should exist when realtime is enabled.'),
        ];
    }

    private function smokeChecks(): array
    {
        return collect((array) config('production_infrastructure.smoke_routes', []))
            ->map(function (array $route): array {
                $uri = trim((string) ($route['uri'] ?? ''));
                $method = strtoupper(trim((string) ($route['method'] ?? 'GET')));
                $label = trim((string) ($route['label'] ?? $uri));
                $routeName = trim((string) ($route['route_name'] ?? ''));

                $registered = collect(Route::getRoutes())->contains(function ($candidate) use ($uri, $method, $routeName): bool {
                    if ($routeName !== '' && $candidate->getName() === $routeName) {
                        return true;
                    }

                    return in_array($method, $candidate->methods(), true)
                        && trim($candidate->uri(), '/') === trim($uri, '/');
                });

                return $this->check('smoke', $label, $registered, sprintf('Expected %s %s to be registered.', $method, '/'.ltrim($uri, '/')));
            })
            ->values()
            ->all();
    }

    private function schemaRuntimeChecks(): array
    {
        $databaseCheck = $this->databaseConnectionCheck();
        $pendingMigrationCount = $this->pendingMigrationCount();

        return [
            $this->check(
                'schema',
                'Database connectivity',
                $databaseCheck['ok'],
                $databaseCheck['message']
            ),
            $this->check(
                'schema',
                'Pending migrations',
                $pendingMigrationCount === 0,
                $pendingMigrationCount === 0
                    ? 'No pending migration files were found against the current migrations table.'
                    : sprintf('%d pending migration file(s) still need to run.', $pendingMigrationCount)
            ),
        ];
    }

    private function schemaTableChecks(): array
    {
        return collect((array) config('production_infrastructure.critical_schema.tables', []))
            ->map(fn (string $table) => $this->check(
                'schema',
                sprintf('Table %s', $table),
                Schema::hasTable($table),
                sprintf('Expected table [%s] to exist.', $table)
            ))
            ->all();
    }

    private function schemaColumnChecks(): array
    {
        return collect((array) config('production_infrastructure.critical_schema.columns', []))
            ->map(function (array $columnCheck): array {
                $table = (string) ($columnCheck['table'] ?? '');
                $column = (string) ($columnCheck['column'] ?? '');
                $label = (string) ($columnCheck['label'] ?? sprintf('%s.%s', $table, $column));

                $exists = $table !== '' && $column !== '' && Schema::hasTable($table) && Schema::hasColumn($table, $column);

                return $this->check(
                    'schema',
                    $label,
                    $exists,
                    sprintf('Expected column [%s.%s] to exist.', $table, $column)
                );
            })
            ->all();
    }

    private function schemaIndexChecks(): array
    {
        return collect((array) config('production_infrastructure.critical_schema.indexes', []))
            ->map(function (array $indexCheck): array {
                $table = (string) ($indexCheck['table'] ?? '');
                $index = (string) ($indexCheck['index'] ?? '');
                $label = (string) ($indexCheck['label'] ?? sprintf('%s:%s', $table, $index));

                return $this->check(
                    'schema',
                    $label,
                    $table !== '' && $index !== '' && $this->indexExists($table, $index),
                    sprintf('Expected index [%s] on table [%s].', $index, $table)
                );
            })
            ->all();
    }

    private function schemaForeignKeyChecks(): array
    {
        return collect((array) config('production_infrastructure.critical_schema.foreign_keys', []))
            ->map(function (array $foreignKeyCheck): array {
                $table = (string) ($foreignKeyCheck['table'] ?? '');
                $constraint = (string) ($foreignKeyCheck['constraint'] ?? '');
                $label = (string) ($foreignKeyCheck['label'] ?? sprintf('%s:%s', $table, $constraint));

                return $this->check(
                    'schema',
                    $label,
                    $table !== '' && $constraint !== '' && $this->foreignKeyExists($table, $constraint),
                    sprintf('Expected foreign key [%s] on table [%s].', $constraint, $table)
                );
            })
            ->all();
    }

    private function databaseConnectionCheck(): array
    {
        try {
            DB::connection()->getPdo();
            DB::select('select 1');

            return [
                'ok' => true,
                'message' => sprintf(
                    'Connected to [%s] using driver [%s].',
                    DB::getDatabaseName() ?: '(default)',
                    DB::connection()->getDriverName()
                ),
            ];
        } catch (\Throwable $exception) {
            return [
                'ok' => false,
                'message' => 'Database connectivity check failed: '.$exception->getMessage(),
            ];
        }
    }

    private function pendingMigrationCount(): int
    {
        try {
            if (! Schema::hasTable('migrations')) {
                return count(glob(database_path('migrations/*.php')) ?: []);
            }

            $ran = DB::table('migrations')->pluck('migration')->all();
            $files = collect(glob(database_path('migrations/*.php')) ?: [])
                ->map(fn (string $path) => pathinfo($path, PATHINFO_FILENAME))
                ->all();

            return count(array_diff($files, $ran));
        } catch (\Throwable) {
            return count(glob(database_path('migrations/*.php')) ?: []);
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        if (! Schema::hasTable($table)) {
            return false;
        }

        $driver = DB::connection()->getDriverName();

        return match ($driver) {
            'sqlite' => collect(DB::select(sprintf(
                "PRAGMA index_list('%s')",
                $this->quoteIdentifier($table)
            )))->contains(fn ($index) => ($index->name ?? null) === $indexName),
            'pgsql' => DB::table('pg_indexes')
                ->where('schemaname', DB::raw('current_schema()'))
                ->where('tablename', $table)
                ->where('indexname', $indexName)
                ->exists(),
            default => DB::table('information_schema.statistics')
                ->where('table_schema', DB::getDatabaseName())
                ->where('table_name', $table)
                ->where('index_name', $indexName)
                ->exists(),
        };
    }

    private function foreignKeyExists(string $table, string $constraintName): bool
    {
        if (! Schema::hasTable($table)) {
            return false;
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            return false;
        }

        return DB::table('information_schema.table_constraints')
            ->where(
                'table_schema',
                $driver === 'pgsql' ? DB::raw('current_schema()') : DB::getDatabaseName()
            )
            ->where('table_name', $table)
            ->where('constraint_name', $constraintName)
            ->where('constraint_type', 'FOREIGN KEY')
            ->exists();
    }

    private function quoteIdentifier(string $identifier): string
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
            throw new \InvalidArgumentException(sprintf('Unsafe identifier [%s] passed to schema audit metadata lookup.', $identifier));
        }

        return $identifier;
    }

    private function check(string $group, string $label, bool $pass, string $message): array
    {
        return [
            'group' => $group,
            'label' => $label,
            'status' => $pass ? 'pass' : 'fail',
            'message' => $message,
        ];
    }

    private function warn(string $group, string $label, string $message): array
    {
        return [
            'group' => $group,
            'label' => $label,
            'status' => 'warn',
            'message' => $message,
        ];
    }
}
