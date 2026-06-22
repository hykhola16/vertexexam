<?php

namespace Tests\Feature\Jobs;

use App\Models\JobRecruitment;
use App\Models\JobRecruitmentUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class JobsAlertPreferencesTest extends TestCase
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
        config()->set('jobs_alerts.web_push.public_key', 'BEl9FakePublicKeyForTests-1234567890abcdefghijklmnop');

        $this->author = User::factory()->create();
    }

    public function test_jobs_alert_manage_route_is_not_captured_by_public_slug_route(): void
    {
        $route = Route::getRoutes()->match(Request::create('/jobs/alerts/manage', 'GET'));

        $this->assertSame('jobs.alerts.manage', $route->getName());
    }

    public function test_public_manage_page_renders_without_login_and_includes_recruitment_options(): void
    {
        $recruitment = $this->createPublishedRecruitment([
            'title' => 'HSSC CET Group D Recruitment 2026',
            'slug' => 'hssc-cet-group-d-recruitment-2026',
        ]);

        $response = $this->get(route('jobs.alerts.manage'));

        $response->assertOk();
        $response->assertSee('Manage Anonymous Job Alerts');
        $response->assertSee($recruitment->title);
        $response->assertSee('No login, no saved jobs, no personal account required.');
    }

    public function test_anonymous_device_can_register_save_and_load_alert_preferences(): void
    {
        $recruitment = $this->createPublishedRecruitment([
            'title' => 'Haryana Police Recruitment 2026',
            'slug' => 'haryana-police-recruitment-2026',
            'organization_name' => 'Haryana Police Department',
            'department_name' => 'Police',
            'category_name' => 'Police',
            'exam_name' => 'Haryana Police',
        ]);

        $registerResponse = $this->postJson(route('jobs.alerts.devices.register'), [
            'installation_uuid' => '20bd9a9f-7558-49c0-bf53-2ce948e3b33f',
            'channel' => 'web_push',
            'platform' => 'web',
            'permission_status' => 'denied',
            'browser_name' => 'Chrome',
            'browser_version' => '126',
            'os_name' => 'Windows',
            'locale' => 'en-IN',
            'timezone' => 'Asia/Kolkata',
        ]);

        $registerResponse->assertOk();
        $registerResponse->assertJsonPath('success', true);

        $publicId = $registerResponse->json('data.device.public_id');
        $deviceSecret = $registerResponse->json('data.device.device_secret');

        $this->assertNotEmpty($publicId);
        $this->assertNotEmpty($deviceSecret);

        $saveResponse = $this->putJson(route('jobs.alerts.preferences.update'), [
            'public_id' => $publicId,
            'device_secret' => $deviceSecret,
            'all_jobs' => false,
            'recruitment_ids' => [$recruitment->id],
            'organizations' => ['Haryana Police Department'],
            'departments' => ['Police'],
            'states' => ['Haryana'],
            'categories' => ['Police'],
            'exams' => ['Haryana Police'],
            'event_types' => ['result'],
        ]);

        $saveResponse->assertOk();
        $saveResponse->assertJsonPath('success', true);
        $saveResponse->assertJsonPath('data.preferences.recruitment_ids.0', $recruitment->id);
        $saveResponse->assertJsonPath('data.preferences.event_types.0', 'result');

        $loadResponse = $this->getJson(route('jobs.alerts.preferences.show', [
            'public_id' => $publicId,
            'device_secret' => $deviceSecret,
        ]));

        $loadResponse->assertOk();
        $loadResponse->assertJsonPath('success', true);
        $loadResponse->assertJsonPath('data.preferences.organizations.0', 'Haryana Police Department');
        $loadResponse->assertJsonPath('data.preferences.states.0', 'Haryana');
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
            'short_description' => 'Public recruitment summary for jobs alerts.',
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
