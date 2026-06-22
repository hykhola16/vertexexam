<?php

namespace Tests\Feature\Jobs;

use App\Models\JobNotificationCampaign;
use App\Models\JobNotificationDelivery;
use App\Models\JobNotificationDevice;
use App\Models\JobRecruitment;
use App\Models\JobRecruitmentUpdate;
use App\Models\User;
use App\Support\Jobs\JobAlertOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsNotificationClickTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('jobs_portal.data_source', 'database');
        config()->set('jobs_portal.allow_static_fallback', true);
        config()->set('jobs_alerts.enabled', true);
        config()->set('jobs_alerts.click_tracking_enabled', true);

        $this->author = User::factory()->create();
    }

    public function test_valid_delivery_click_redirect_is_tracked_and_repeat_clicks_increment(): void
    {
        $recruitment = $this->createPublishedRecruitment([
            'title' => 'SSC CGL Recruitment 2026',
            'slug' => 'ssc-cgl-recruitment-2026',
        ]);

        [$delivery] = $this->createCampaignGraph($recruitment, route('jobs.show', $recruitment->slug));

        $first = $this->get(route('jobs.alerts.click', ['deliveryPublicId' => $delivery->public_id]));
        $first->assertRedirect(route('jobs.show', $recruitment->slug));

        $this->assertDatabaseHas('job_notification_clicks', [
            'delivery_id' => $delivery->id,
            'click_count' => 1,
        ]);

        $second = $this->get(route('jobs.alerts.click', ['deliveryPublicId' => $delivery->public_id]));
        $second->assertRedirect(route('jobs.show', $recruitment->slug));

        $this->assertDatabaseHas('job_notification_clicks', [
            'delivery_id' => $delivery->id,
            'click_count' => 2,
        ]);
    }

    public function test_unsafe_target_falls_back_to_jobs_index(): void
    {
        $recruitment = $this->createPublishedRecruitment([
            'title' => 'Haryana Police Result 2026',
            'slug' => 'haryana-police-result-2026',
        ]);

        [$delivery] = $this->createCampaignGraph($recruitment, 'javascript:alert(1)');

        $response = $this->get(route('jobs.alerts.click', ['deliveryPublicId' => $delivery->public_id]));
        $response->assertRedirect(route('jobs.index'));
    }

    private function createCampaignGraph(JobRecruitment $recruitment, string $targetUrl): array
    {
        $campaign = JobNotificationCampaign::query()->create([
            'public_id' => 'JCP-CLICK01',
            'recruitment_id' => $recruitment->id,
            'title' => 'New job update',
            'body' => 'Track this alert click.',
            'target_url' => $targetUrl,
            'audience_type' => JobAlertOptions::AUDIENCE_RECRUITMENT_FOLLOWERS,
            'channel' => JobAlertOptions::CHANNEL_WEB_PUSH,
            'provider' => JobAlertOptions::PROVIDER_WEB_PUSH,
            'status' => JobAlertOptions::CAMPAIGN_COMPLETED,
            'created_by' => $this->author->id,
        ]);

        $device = JobNotificationDevice::query()->create([
            'public_id' => 'JAD-CLICK01',
            'installation_uuid' => 'install-click-01',
            'management_secret_hash' => bcrypt('secret'),
            'channel' => JobAlertOptions::CHANNEL_WEB_PUSH,
            'provider' => JobAlertOptions::PROVIDER_WEB_PUSH,
            'platform' => JobAlertOptions::PLATFORM_WEB,
            'push_endpoint_hash' => hash('sha256', 'https://push.example.test/1'),
            'push_endpoint' => 'https://push.example.test/1',
            'permission_status' => JobAlertOptions::PERMISSION_GRANTED,
            'is_active' => true,
        ]);

        $delivery = JobNotificationDelivery::query()->create([
            'public_id' => 'JDL-CLICK01',
            'campaign_id' => $campaign->id,
            'device_id' => $device->id,
            'channel' => JobAlertOptions::CHANNEL_WEB_PUSH,
            'provider' => JobAlertOptions::PROVIDER_WEB_PUSH,
            'status' => JobAlertOptions::DELIVERY_SENT,
            'sent_at' => now()->subMinute(),
        ]);

        return [$delivery, $campaign, $device];
    }

    private function createPublishedRecruitment(array $recruitmentOverrides = [], array $updateOverrides = []): JobRecruitment
    {
        $recruitment = JobRecruitment::query()->create(array_merge([
            'public_id' => 'REC-'.strtoupper((string) str()->random(8)),
            'title' => 'Sample Recruitment',
            'slug' => 'sample-recruitment-'.strtolower((string) str()->random(6)),
            'organization_name' => 'Staff Selection Commission',
            'department_name' => 'General Department',
            'scope' => 'All India',
            'state_name' => 'All India',
            'category_name' => 'Graduate',
            'exam_name' => 'SSC CGL',
            'short_description' => 'Recruitment summary.',
            'content' => 'Public recruitment detail content.',
            'verification_status' => 'Verified',
            'publish_status' => 'Published',
            'is_public' => true,
            'published_at' => now()->subDay(),
            'current_stage' => 'job_vacancy',
        ], $recruitmentOverrides));

        $update = JobRecruitmentUpdate::query()->create(array_merge([
            'recruitment_id' => $recruitment->id,
            'public_id' => 'UPD-'.strtoupper((string) str()->random(8)),
            'type' => 'job_vacancy',
            'title' => 'Public Vacancy Update',
            'summary' => 'Summary',
            'content' => 'Public lifecycle update.',
            'stage_status' => 'Open',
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
