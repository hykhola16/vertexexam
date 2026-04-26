<?php

namespace Tests\Feature\Admin;

use App\Models\SystemAlert;
use App\Models\SystemAlertSetting;
use App\Models\User;
use App\Notifications\SystemAlertNotification;
use App\Services\Monitoring\SystemAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SystemHealthMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_cpu_threshold_triggers_alert(): void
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

        app(SystemAlertService::class)->evaluate($this->healthyMetrics([
            'cpu_usage' => 61.2,
        ]));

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
        $service->evaluate($this->healthyMetrics(['cpu_usage' => 70]));
        $firstAlert = SystemAlert::query()->where('alert_key', 'cpu_high')->firstOrFail();
        $firstSentAt = $firstAlert->email_sent_at;
        $firstCooldown = $firstAlert->cooldown_until;

        $this->travel(5)->minutes();

        $service->evaluate($this->healthyMetrics(['cpu_usage' => 72, 'checked_at' => now()]));
        $secondAlert = SystemAlert::query()->where('alert_key', 'cpu_high')->firstOrFail();

        $this->assertTrue($secondAlert->email_sent_at?->equalTo($firstSentAt));
        $this->assertTrue($secondAlert->cooldown_until?->equalTo($firstCooldown));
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

        $superResponse = $this->actingAs($superAdmin)->put(route('admin.system-health.settings.update'), $payload);
        $superResponse->assertRedirect();
        $superResponse->assertSessionHas('status', 'System alert settings saved.');

        $this->assertDatabaseHas('system_alert_settings', [
            'admin_email' => 'ops@example.com',
            'cpu_threshold' => 65,
        ]);

        $this->actingAs($admin)->put(route('admin.system-health.settings.update'), $payload)->assertForbidden();
        $this->actingAs($student)->put(route('admin.system-health.settings.update'), $payload)->assertForbidden();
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

        $this->actingAs($superAdmin)->get(route('admin.system-health.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.system-health.index'))->assertForbidden();
        $this->actingAs($student)->get(route('admin.system-health.index'))->assertForbidden();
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

        $response = $this->actingAs($superAdmin)->post(route('admin.system-health.test-email'));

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

        $response = $this->actingAs($superAdmin)->put(route('admin.system-health.alerts.resolve', $alert));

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
            'cpu_usage' => 10,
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
}
