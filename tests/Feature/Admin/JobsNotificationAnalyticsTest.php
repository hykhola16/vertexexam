<?php

namespace Tests\Feature\Admin;

use App\Models\JobNotificationCampaign;
use App\Models\JobNotificationDevice;
use App\Models\JobNotificationOperationalAlert;
use App\Models\JobRecruitment;
use App\Models\JobRecruitmentUpdate;
use App\Models\User;
use App\Services\Jobs\JobNotificationAnalyticsService;
use App\Services\Jobs\JobNotificationDeliveryService;
use App\Services\Jobs\JobNotificationOperationalAlertService;
use App\Services\Jobs\JobNotificationProviderMetricsService;
use App\Support\Jobs\JobAlertOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsNotificationAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('jobs_portal.data_source', 'database');
        config()->set('jobs_portal.allow_static_fallback', true);
        config()->set('jobs_alerts.enabled', true);
        config()->set('jobs_alerts.web_push_enabled', true);
        config()->set('jobs_alerts.mobile_push_enabled', true);
        config()->set('jobs_alerts.analytics_enabled', true);
        config()->set('jobs_alerts.health_monitoring_enabled', true);
        config()->set('jobs_alerts.send_enabled', false);
        config()->set('queue.default', 'database');

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);
        $this->author = User::factory()->create();
    }

    public function test_admin_analytics_pages_render_and_export_masks_subscription_ids(): void
    {
        [$campaign, $device, $delivery] = $this->seedAnalyticsScenario();

        app(JobNotificationAnalyticsService::class)->aggregateDate(now());
        app(JobNotificationProviderMetricsService::class)->aggregateHour(now());

        $overview = $this->actingAs($this->admin)->get(route('jobs.admin.notifications.analytics'));
        $overview->assertOk();
        $overview->assertSee('Analytics Overview');
        $overview->assertSee('Provider Health');

        $devices = $this->actingAs($this->admin)->get(route('jobs.admin.notifications.analytics.devices'));
        $devices->assertOk();
        $devices->assertSee('Device Health');
        $devices->assertSee('••••••••');

        $export = $this->actingAs($this->admin)->get(route('jobs.admin.notifications.analytics.export', ['type' => 'device-health']));
        $export->assertOk();
        $csv = $export->streamedContent();
        $this->assertStringContainsString($device->public_id, $csv);
        $this->assertStringNotContainsString('onesignal-subscription-secret-0001', $csv);
    }

    public function test_retry_route_reuses_same_delivery_row_and_operational_alerts_dedupe(): void
    {
        [, , $delivery] = $this->seedAnalyticsScenario();

        $countBefore = \App\Models\JobNotificationDelivery::query()->count();

        $response = $this->actingAs($this->admin)->post(route('jobs.admin.notifications.retries.retry', $delivery));
        $response->assertRedirect();

        $this->assertDatabaseCount('job_notification_deliveries', $countBefore);
        $this->assertDatabaseHas('job_notification_deliveries', [
            'id' => $delivery->id,
            'status' => JobAlertOptions::DELIVERY_QUEUED,
        ]);

        $alerts = app(JobNotificationOperationalAlertService::class);
        $alerts->open('provider_degraded', 'warning', 'OneSignal degraded', 'Failure rate is elevated.', [
            'provider' => 'onesignal',
            'channel' => 'mobile_push',
            'dedupe_key' => 'provider_degraded|onesignal',
        ]);
        $alerts->open('provider_degraded', 'warning', 'OneSignal degraded', 'Failure rate is elevated.', [
            'provider' => 'onesignal',
            'channel' => 'mobile_push',
            'dedupe_key' => 'provider_degraded|onesignal',
        ]);

        $this->assertDatabaseCount('job_notification_operational_alerts', 1);
        $this->assertSame(1, JobNotificationOperationalAlert::query()->where('active_dedupe_key', 'provider_degraded|onesignal')->count());
    }

    private function seedAnalyticsScenario(): array
    {
        $recruitment = $this->createPublishedRecruitment();

        $campaign = JobNotificationCampaign::query()->create([
            'public_id' => 'JCP-ANALYT1',
            'recruitment_id' => $recruitment->id,
            'title' => 'SSC Admit Card Alert',
            'body' => 'Admit card is live now.',
            'target_url' => route('jobs.show', $recruitment->slug),
            'audience_type' => JobAlertOptions::AUDIENCE_RECRUITMENT_FOLLOWERS,
            'channel' => JobAlertOptions::CHANNEL_MOBILE_PUSH,
            'provider' => JobAlertOptions::PROVIDER_ONESIGNAL,
            'status' => JobAlertOptions::CAMPAIGN_PROCESSING,
            'created_by' => $this->admin->id,
            'started_at' => now()->subMinutes(3),
        ]);

        $device = JobNotificationDevice::query()->create([
            'public_id' => 'JAD-ANALYT1',
            'installation_uuid' => 'install-analytics-01',
            'management_secret_hash' => bcrypt('secret'),
            'channel' => JobAlertOptions::CHANNEL_MOBILE_PUSH,
            'provider' => JobAlertOptions::PROVIDER_ONESIGNAL,
            'platform' => JobAlertOptions::PLATFORM_ANDROID,
            'push_token_hash' => hash('sha256', 'onesignal-subscription-secret-0001'),
            'push_token' => 'onesignal-subscription-secret-0001',
            'permission_status' => JobAlertOptions::PERMISSION_GRANTED,
            'is_active' => true,
        ]);

        $delivery = app(JobNotificationDeliveryService::class)->queue($campaign, $device, JobAlertOptions::CHANNEL_MOBILE_PUSH);
        $delivery = app(JobNotificationDeliveryService::class)->markSending($delivery);
        $delivery = app(JobNotificationDeliveryService::class)->markFailed($delivery, [
            'status' => 'failed',
            'provider' => 'onesignal',
            'response_code' => '429',
            'response_body' => '{"errors":"rate limited"}',
            'error_message' => 'OneSignal request failed with status 429',
        ]);

        return [$campaign->fresh(), $device->fresh(), $delivery->fresh()];
    }

    private function createPublishedRecruitment(array $recruitmentOverrides = [], array $updateOverrides = []): JobRecruitment
    {
        $recruitment = JobRecruitment::query()->create(array_merge([
            'public_id' => 'REC-'.strtoupper((string) str()->random(8)),
            'title' => 'SSC Admit Card Recruitment',
            'slug' => 'ssc-admit-card-recruitment-'.strtolower((string) str()->random(4)),
            'organization_name' => 'Staff Selection Commission',
            'department_name' => 'Recruitment',
            'scope' => 'All India',
            'state_name' => 'All India',
            'category_name' => 'Graduate',
            'exam_name' => 'SSC CGL',
            'short_description' => 'Recruitment summary.',
            'content' => 'Recruitment detail content.',
            'verification_status' => 'Verified',
            'publish_status' => 'Published',
            'is_public' => true,
            'published_at' => now()->subDay(),
            'current_stage' => 'admit_card',
        ], $recruitmentOverrides));

        $update = JobRecruitmentUpdate::query()->create(array_merge([
            'recruitment_id' => $recruitment->id,
            'public_id' => 'UPD-'.strtoupper((string) str()->random(8)),
            'type' => 'admit_card',
            'title' => 'Admit Card Released',
            'summary' => 'Summary',
            'content' => 'Public lifecycle update.',
            'stage_status' => 'Released',
            'verification_status' => 'Verified',
            'publish_status' => 'Published',
            'is_public' => true,
            'published_at' => now()->subDay(),
            'effective_date' => now()->subDay(),
            'sort_order' => 1,
            'created_by' => $this->author->id,
            'updated_by' => $this->author->id,
        ], $updateOverrides));

        $recruitment->forceFill([
            'latest_update_id' => $update->id,
            'latest_public_update_at' => $update->published_at,
            'current_stage' => $update->type,
            'publish_status' => 'Published',
            'is_public' => true,
        ])->save();

        return $recruitment->fresh();
    }
}
