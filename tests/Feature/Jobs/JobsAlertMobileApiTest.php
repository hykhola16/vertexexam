<?php

namespace Tests\Feature\Jobs;

use App\Models\JobRecruitment;
use App\Models\JobRecruitmentUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsAlertMobileApiTest extends TestCase
{
    use RefreshDatabase;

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

        $this->author = User::factory()->create();
    }

    public function test_mobile_jobs_alert_options_route_is_public(): void
    {
        $recruitment = $this->createPublishedRecruitment([
            'title' => 'SSC CGL Recruitment 2026',
            'slug' => 'ssc-cgl-recruitment-2026',
            'organization_name' => 'Staff Selection Commission',
            'exam_name' => 'SSC CGL',
            'state_name' => 'All India',
            'category_name' => 'Graduate',
        ]);

        $response = $this->getJson('/api/jobs/alerts/options');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.meta.jobs_alerts_enabled', true);
        $response->assertSee($recruitment->title);
    }

    public function test_mobile_device_can_register_load_pause_resume_and_delete_anonymous_jobs_alerts(): void
    {
        $recruitment = $this->createPublishedRecruitment([
            'title' => 'Haryana Police Constable 2026',
            'slug' => 'haryana-police-constable-2026',
            'organization_name' => 'Haryana Police Department',
            'department_name' => 'Police',
            'state_name' => 'Haryana',
            'category_name' => 'Police',
            'exam_name' => 'Haryana Police',
        ]);

        $register = $this->postJson('/api/jobs/alerts/devices/register', [
            'installation_uuid' => '7850fbfd-fb66-42b4-b330-b3747d7cf57c',
            'channel' => 'mobile_push',
            'platform' => 'android',
            'permission_status' => 'granted',
            'push_token' => 'onesignal-subscription-qa-001',
            'app_version' => '1.0.10',
            'locale' => 'en-IN',
            'timezone' => 'Asia/Kolkata',
        ]);

        $register->assertOk();
        $publicId = $register->json('data.device.public_id');
        $deviceSecret = $register->json('data.device.device_secret');

        $this->assertNotEmpty($publicId);
        $this->assertNotEmpty($deviceSecret);

        $update = $this->putJson("/api/jobs/alerts/devices/{$publicId}/preferences", [
            'device_secret' => $deviceSecret,
            'all_jobs' => false,
            'recruitment_ids' => [$recruitment->id],
            'organizations' => ['Haryana Police Department'],
            'states' => ['Haryana'],
            'event_types' => ['admit_card', 'result'],
        ]);

        $update->assertOk();
        $update->assertJsonPath('data.preferences.recruitment_ids.0', $recruitment->id);

        $show = $this->getJson("/api/jobs/alerts/devices/{$publicId}?device_secret={$deviceSecret}");
        $show->assertOk();
        $show->assertJsonPath('data.device.public_id', $publicId);
        $show->assertJsonPath('data.preferences.organizations.0', 'Haryana Police Department');
        $this->assertEqualsCanonicalizing(
            ['admit_card', 'result'],
            $show->json('data.preferences.event_types')
        );

        $pause = $this->postJson("/api/jobs/alerts/devices/{$publicId}/pause", [
            'device_secret' => $deviceSecret,
        ]);
        $pause->assertOk();
        $pause->assertJsonPath('data.device.is_paused', true);

        $resume = $this->postJson("/api/jobs/alerts/devices/{$publicId}/resume", [
            'device_secret' => $deviceSecret,
        ]);
        $resume->assertOk();
        $resume->assertJsonPath('data.device.is_paused', false);

        $destroy = $this->deleteJson("/api/jobs/alerts/devices/{$publicId}", [
            'device_secret' => $deviceSecret,
        ]);
        $destroy->assertOk();

        $retryShow = $this->getJson("/api/jobs/alerts/devices/{$publicId}?device_secret={$deviceSecret}");
        $retryShow->assertForbidden();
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
            'short_description' => 'Mobile jobs alerts recruitment summary.',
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
