<?php

namespace Tests\Feature\Admin;

use App\Models\SystemAlert;
use App\Models\SystemAlertSetting;
use App\Models\SystemHealthSnapshot;
use App\Models\User;
use App\Notifications\SystemAlertNotification;
use App\Services\Monitoring\SystemAlertService;
use App\Services\Monitoring\SystemHealthService;
use App\Services\Monitoring\SystemMetricService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Tests\TestCase;

class SystemHealthMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_cpu_threshold_alert_requires_three_consecutive_high_average_checks(): void
    {
        Notification::fake();

        $superAdmin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        SystemAlertSetting::query()->create([
            'admin_email' => $superAdmin->email,
            'cpu_threshold' => 60,
            'ram_threshold' => 75,
            'disk_threshold' => 80,
            'alert_cooldown_minutes' => 15,
            'enable_email_alerts' => true,
            'error_threshold' => 5,
            'payment_failure_threshold' => 3,
            'ai_failure_threshold' => 5,
        ]);

        $service = app(SystemAlertService::class);

        $firstMetrics = $this->healthyMetrics([
            'current_cpu' => 61.2,
            'cpu_usage' => 61.2,
            'cpu_1min_avg' => 61.2,
        ]);
        $this->persistSnapshot($firstMetrics);
        $service->evaluate($firstMetrics);
        $this->assertDatabaseMissing('system_alerts', ['alert_key' => 'cpu_high']);

        $secondMetrics = $this->healthyMetrics([
            'current_cpu' => 62.8,
            'cpu_usage' => 62.8,
            'cpu_1min_avg' => 62.0,
            'checked_at' => now()->addMinute(),
        ]);
        $this->persistSnapshot($secondMetrics);
        $service->evaluate($secondMetrics);
        $this->assertDatabaseMissing('system_alerts', ['alert_key' => 'cpu_high']);

        $thirdMetrics = $this->healthyMetrics([
            'current_cpu' => 63.5,
            'cpu_usage' => 63.5,
            'cpu_1min_avg' => 62.5,
            'checked_at' => now()->addMinutes(2),
        ]);
        $this->persistSnapshot($thirdMetrics);
        $service->evaluate($thirdMetrics);

        $this->assertDatabaseHas('system_alerts', [
            'alert_key' => 'cpu_high',
            'severity' => 'warning',
            'status' => 'open',
        ]);

        Notification::assertSentOnDemand(SystemAlertNotification::class);
    }

    public function test_cooldown_prevents_duplicate_email(): void
    {
        Notification::fake();

        $superAdmin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        SystemAlertSetting::query()->create([
            'admin_email' => $superAdmin->email,
            'cpu_threshold' => 60,
            'ram_threshold' => 75,
            'disk_threshold' => 80,
            'alert_cooldown_minutes' => 15,
            'enable_email_alerts' => true,
            'error_threshold' => 5,
            'payment_failure_threshold' => 3,
            'ai_failure_threshold' => 5,
        ]);

        $service = app(SystemAlertService::class);

        $this->persistSnapshot($this->healthyMetrics([
            'current_cpu' => 70,
            'cpu_usage' => 70,
            'cpu_1min_avg' => 70,
        ]));
        $service->evaluate($this->healthyMetrics([
            'current_cpu' => 70,
            'cpu_usage' => 70,
            'cpu_1min_avg' => 70,
        ]));

        $this->persistSnapshot($this->healthyMetrics([
            'current_cpu' => 71,
            'cpu_usage' => 71,
            'cpu_1min_avg' => 70.5,
            'checked_at' => now()->addMinute(),
        ]));
        $service->evaluate($this->healthyMetrics([
            'current_cpu' => 71,
            'cpu_usage' => 71,
            'cpu_1min_avg' => 70.5,
            'checked_at' => now()->addMinute(),
        ]));

        $triggerMetrics = $this->healthyMetrics([
            'current_cpu' => 72,
            'cpu_usage' => 72,
            'cpu_1min_avg' => 71,
            'checked_at' => now()->addMinutes(2),
        ]);
        $this->persistSnapshot($triggerMetrics);
        $service->evaluate($triggerMetrics);
        $firstAlert = SystemAlert::query()->where('alert_key', 'cpu_high')->firstOrFail();
        $firstSentAt = $firstAlert->email_sent_at;
        $firstCooldown = $firstAlert->cooldown_until;

        $this->travel(5)->minutes();

        $followUpMetrics = $this->healthyMetrics([
            'current_cpu' => 73,
            'cpu_usage' => 73,
            'cpu_1min_avg' => 72,
            'checked_at' => now(),
        ]);
        $this->persistSnapshot($followUpMetrics);
        $service->evaluate($followUpMetrics);
        $secondAlert = SystemAlert::query()->where('alert_key', 'cpu_high')->firstOrFail();

        $this->assertTrue($secondAlert->email_sent_at?->equalTo($firstSentAt));
        $this->assertTrue($secondAlert->cooldown_until?->equalTo($firstCooldown));
    }

    public function test_system_health_service_stores_current_cpu_average_and_load_average(): void
    {
        $metrics = Mockery::mock(SystemMetricService::class);
        $metrics->shouldReceive('collect')
            ->once()
            ->andReturn($this->healthyMetrics([
                'current_cpu' => 22.5,
                'cpu_usage' => 22.5,
                'load_average_1min' => 0.73,
            ]));

        $alerts = Mockery::mock(SystemAlertService::class);
        $alerts->shouldReceive('evaluate')
            ->once()
            ->withArgs(function (array $payload) {
                return $payload['current_cpu'] === 22.5
                    && $payload['cpu_1min_avg'] === 26.25
                    && $payload['load_average_1min'] === 0.73;
            });

        SystemHealthSnapshot::query()->create([
            'current_cpu' => 30,
            'cpu_1min_avg' => 30,
            'cpu_usage' => 30,
            'ram_usage' => 20,
            'disk_usage' => 30,
            'queue_status' => 'healthy',
            'db_status' => 'up',
            'recent_500_errors' => 0,
            'payment_failures' => 0,
            'ai_api_failures' => 0,
            'checked_at' => now()->subSeconds(30),
        ]);

        $snapshot = (new SystemHealthService($metrics, $alerts))->runCheck();

        $this->assertSame(22.5, $snapshot->current_cpu);
        $this->assertSame(22.5, $snapshot->cpu_usage);
        $this->assertSame(26.25, $snapshot->cpu_1min_avg);
        $this->assertSame(0.73, $snapshot->load_average_1min);
    }

    public function test_db_down_creates_critical_alert(): void
    {
        Notification::fake();

        $superAdmin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        SystemAlertSetting::query()->create([
            'admin_email' => $superAdmin->email,
        ]);

        app(SystemAlertService::class)->evaluate($this->healthyMetrics([
            'db_status' => 'down',
        ]));

        $this->assertDatabaseHas('system_alerts', [
            'alert_key' => 'db_down',
            'severity' => 'critical',
            'status' => 'open',
        ]);
    }

    public function test_settings_update_only_by_super_admin(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => false,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
        ]);

        $payload = [
            'admin_email' => 'ops@example.com',
            'cpu_threshold' => 65,
            'ram_threshold' => 80,
            'disk_threshold' => 85,
            'alert_cooldown_minutes' => 20,
            'enable_email_alerts' => '1',
            'error_threshold' => 6,
            'payment_failure_threshold' => 4,
            'ai_failure_threshold' => 3,
        ];

        $superResponse = $this->actingAs($superAdmin)->put($this->routePath('admin.system-health.settings.update'), $payload);
        $superResponse->assertRedirect();
        $superResponse->assertSessionHas('status', 'System alert settings saved.');

        $this->assertDatabaseHas('system_alert_settings', [
            'admin_email' => 'ops@example.com',
            'cpu_threshold' => 65,
        ]);

        $this->actingAs($admin)->put($this->routePath('admin.system-health.settings.update'), $payload)->assertForbidden();
        $this->actingAs($student)->put($this->routePath('admin.system-health.settings.update'), $payload)->assertForbidden();
    }

    public function test_normal_admin_and_student_cannot_access_system_health_pages(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => false,
        ]);
        $student = User::factory()->create([
            'role' => 'student',
        ]);

        $this->actingAs($superAdmin)->get($this->routePath('admin.system-health.index'))->assertOk();
        $this->actingAs($admin)->get($this->routePath('admin.system-health.index'))->assertForbidden();
        $this->actingAs($student)->get($this->routePath('admin.system-health.index'))->assertForbidden();
    }

    public function test_test_email_alert_works(): void
    {
        Notification::fake();

        $superAdmin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        SystemAlertSetting::query()->create([
            'admin_email' => $superAdmin->email,
            'enable_email_alerts' => true,
        ]);

        $response = $this->actingAs($superAdmin)->post($this->routePath('admin.system-health.test-email'));

        $response->assertRedirect();
        $response->assertSessionHas('status', 'System alert test email sent.');
        Notification::assertSentOnDemand(SystemAlertNotification::class);
    }

    public function test_resolved_alert_status_updates(): void
    {
        $superAdmin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $alert = SystemAlert::query()->create([
            'alert_key' => 'queue_stuck',
            'title' => 'Queue is stuck',
            'message' => 'Queue has stale jobs.',
            'severity' => 'critical',
            'status' => 'open',
            'source' => 'queue',
            'metric_value' => 'pending=2',
        ]);

        $response = $this->actingAs($superAdmin)->put($this->routePath('admin.system-health.alerts.resolve', $alert));

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Alert marked as resolved.');
        $this->assertDatabaseHas('system_alerts', [
            'id' => $alert->id,
            'status' => 'resolved',
        ]);
    }

    protected function healthyMetrics(array $overrides = []): array
    {
        return array_merge([
            'current_cpu' => 10,
            'cpu_usage' => 10,
            'cpu_1min_avg' => 10,
            'load_average_1min' => 0.25,
            'ram_usage' => 20,
            'disk_usage' => 30,
            'queue_status' => 'healthy',
            'queue_meta' => [
                'pending_jobs' => 0,
                'stale_pending_jobs' => 0,
                'recent_failed_jobs' => 0,
            ],
            'db_status' => 'up',
            'recent_500_errors' => 0,
            'payment_failures' => 0,
            'ai_api_failures' => 0,
            'checked_at' => now(),
        ], $overrides);
    }

    protected function persistSnapshot(array $metrics): SystemHealthSnapshot
    {
        return SystemHealthSnapshot::query()->create([
            'current_cpu' => $metrics['current_cpu'] ?? $metrics['cpu_usage'] ?? null,
            'cpu_1min_avg' => $metrics['cpu_1min_avg'] ?? null,
            'cpu_usage' => $metrics['cpu_usage'] ?? null,
            'load_average_1min' => $metrics['load_average_1min'] ?? null,
            'ram_usage' => $metrics['ram_usage'] ?? null,
            'disk_usage' => $metrics['disk_usage'] ?? null,
            'queue_status' => $metrics['queue_status'] ?? 'unknown',
            'db_status' => $metrics['db_status'] ?? 'unknown',
            'recent_500_errors' => $metrics['recent_500_errors'] ?? 0,
            'payment_failures' => $metrics['payment_failures'] ?? 0,
            'ai_api_failures' => $metrics['ai_api_failures'] ?? 0,
            'checked_at' => $metrics['checked_at'] ?? now(),
        ]);
    }

    protected function routePath(string $name, mixed ...$parameters): string
    {
        $path = (string) parse_url(route($name, ...$parameters), PHP_URL_PATH);
        $basePath = (string) parse_url((string) config('app.url'), PHP_URL_PATH);

        if ($basePath !== '' && $basePath !== '/' && str_starts_with($path, $basePath)) {
            $trimmed = substr($path, strlen($basePath));

            return $trimmed !== '' ? $trimmed : '/';
        }

        return $path;
    }
}
