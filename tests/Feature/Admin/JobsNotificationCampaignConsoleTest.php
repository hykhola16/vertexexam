<?php

namespace Tests\Feature\Admin;

use App\Models\JobRecruitment;
use App\Models\JobRecruitmentUpdate;
use App\Models\User;
use App\Services\Jobs\JobNotificationEventService;
use App\Support\Jobs\JobAlertOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsNotificationCampaignConsoleTest extends TestCase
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
        config()->set('jobs_alerts.send_enabled', false);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);
        $this->author = User::factory()->create();
    }

    public function test_admin_notifications_index_and_create_pages_render(): void
    {
        $event = $this->createLifecycleEvent();

        $index = $this->actingAs($this->admin)->get(route('jobs.admin.notifications.index'));
        $index->assertOk();
        $index->assertSee('Anonymous Device Notification Campaigns');
        $index->assertSee($event->title);

        $create = $this->actingAs($this->admin)->get(route('jobs.admin.notifications.create', ['event' => $event->id]));
        $create->assertOk();
        $create->assertSee('Create Notification Campaign');
        $create->assertSee($event->title);
    }

    public function test_admin_can_create_and_view_jobs_notification_campaign(): void
    {
        $event = $this->createLifecycleEvent();

        $store = $this->actingAs($this->admin)->post(route('jobs.admin.notifications.store'), [
            'notification_event_id' => $event->id,
            'recruitment_id' => $event->recruitment_id,
            'title' => $event->title,
            'body' => $event->summary,
            'target_url' => route('jobs.show', $event->recruitment->slug),
            'audience_type' => JobAlertOptions::AUDIENCE_RECRUITMENT_FOLLOWERS,
            'channel' => JobAlertOptions::CHANNEL_BOTH,
            'is_test_devices_only' => false,
        ]);

        $campaign = \App\Models\JobNotificationCampaign::query()->first();

        $store->assertRedirect(route('jobs.admin.notifications.show', $campaign));

        $this->assertDatabaseHas('job_notification_campaigns', [
            'notification_event_id' => $event->id,
            'recruitment_id' => $event->recruitment_id,
            'title' => $event->title,
            'audience_type' => JobAlertOptions::AUDIENCE_RECRUITMENT_FOLLOWERS,
            'channel' => JobAlertOptions::CHANNEL_BOTH,
        ]);

        $show = $this->actingAs($this->admin)->get(route('jobs.admin.notifications.show', $campaign));
        $show->assertOk();
        $show->assertSee($campaign->title);
        $show->assertSee('Campaign Controls');
        $show->assertSee('Delivery Log');
    }

    private function createLifecycleEvent(): \App\Models\JobNotificationEvent
    {
        $recruitment = $this->createPublishedRecruitment([
            'title' => 'HSSC Result Recruitment 2026',
            'slug' => 'hssc-result-recruitment-2026',
            'organization_name' => 'Haryana Staff Selection Commission',
            'exam_name' => 'HSSC CET 2026',
            'current_stage' => 'result',
        ], [
            'type' => 'result',
            'title' => 'HSSC CET Result Released',
            'stage_status' => 'Released',
        ]);

        return app(JobNotificationEventService::class)->ensureForLifecycleEntity(
            $recruitment,
            'job_recruitment_updates',
            $recruitment->latest_update_id,
            JobAlertOptions::EVENT_RESULT,
            JobAlertOptions::ACTION_PUBLISHED,
            [],
            $this->admin
        );
    }

    private function createPublishedRecruitment(array $recruitmentOverrides = [], array $updateOverrides = []): JobRecruitment
    {
        $recruitment = JobRecruitment::query()->create(array_merge([
            'public_id' => 'REC-'.strtoupper((string) str()->random(8)),
            'title' => 'Sample Recruitment',
            'slug' => 'sample-recruitment-'.strtolower((string) str()->random(6)),
            'organization_name' => 'Haryana Staff Selection Commission',
            'department_name' => 'General Department',
            'scope' => 'Haryana',
            'state_name' => 'Haryana',
            'category_name' => 'General',
            'exam_name' => 'CET',
            'short_description' => 'Public recruitment summary for jobs notifications.',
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
            'type' => $recruitmentOverrides['current_stage'] ?? 'job_vacancy',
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
            'publish_status' => $recruitmentOverrides['publish_status'] ?? $update->publish_status,
            'is_public' => $recruitmentOverrides['is_public'] ?? $update->is_public,
        ])->save();

        return $recruitment->fresh();
    }
}
