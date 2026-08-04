<?php

namespace App\Services\Operations;

use App\Jobs\DeliverRegistrationOtp;
use App\Jobs\RebuildStudentDashboardSnapshot;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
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
