<?php

namespace Tests\Feature\Admin;

use App\Models\JobRecruitment;
use App\Models\User;
use App\Services\Jobs\RecruitmentLifecycleService;
use App\Support\Jobs\RecruitmentLifecycleOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class JobsLifecycleFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_jobs_admin_dashboard_route_is_not_captured_by_public_slug_route(): void
    {
        $route = Route::getRoutes()->match(Request::create('/jobs/admin/dashboard', 'GET'));

        $this->assertSame('jobs.admin.dashboard', $route->getName());
    }

    public function test_answer_key_lifecycle_save_creates_parent_update_release_item_and_revision_records(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $service = app(RecruitmentLifecycleService::class);

        $recruitment = $service->saveFromForm([
            'workflow_mode' => 'historical_lifecycle',
            'update_type' => 'answer_key',
            'title' => 'HSSC CET Answer Key 2026',
            'slug' => 'hssc-cet-answer-key-2026',
            'organization' => 'Haryana Staff Selection Commission',
            'exam_name' => 'HSSC CET 2026',
            'short_description' => 'Official answer key release with response sheet support.',
            'full_content' => 'Detailed lifecycle content for the first answer key release.',
            'content_language' => 'English',
            'status' => 'Published',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/answer-key',
            'publish_date' => '2026-06-14',
            'publish_time' => '10:30',
            'answer_exam_name' => 'HSSC CET 2026',
            'answer_title' => 'HSSC CET 2026 Provisional Answer Key',
            'answer_key_type' => 'Provisional',
            'answer_release_date' => '2026-06-14',
            'answer_key_url' => 'https://example.test/files/answer-key.pdf',
            'response_sheet_url' => 'https://example.test/files/response-sheet.pdf',
            'question_paper_url' => 'https://example.test/files/question-paper.pdf',
            'version_shift_details' => 'Shift 1',
            'important_links' => [
                [
                    'label' => 'Official Notification',
                    'type' => 'Official Notification',
                    'url' => 'https://example.test/notice',
                    'new_tab' => true,
                    'primary' => true,
                    'sort' => 1,
                ],
            ],
        ], $admin);

        $recruitment->refresh()->load(['latestUpdate', 'answerKeyReleases.items', 'revisions']);

        $this->assertNotNull($recruitment->public_id);
        $this->assertSame('answer_key', $recruitment->current_stage);
        $this->assertSame('Answer Key Released', $recruitment->overall_status);
        $this->assertNotNull($recruitment->latestUpdate);
        $this->assertNotNull($recruitment->latestUpdate->public_id);

        $release = $recruitment->answerKeyReleases->first();

        $this->assertNotNull($release);
        $this->assertNotNull($release->public_id);
        $this->assertCount(1, $release->items);
        $this->assertSame(
            RecruitmentLifecycleOptions::answerKeyDedupeKey([
                'exam_date' => '2026-06-14',
                'shift_name' => 'Shift 1',
                'paper_name' => 'HSSC CET 2026',
                'set_series' => null,
                'language' => 'English',
            ]),
            $release->items->first()->dedupe_key
        );

        $this->assertDatabaseHas('job_recruitments', [
            'id' => $recruitment->id,
            'slug' => 'hssc-cet-answer-key-2026',
            'publish_status' => 'Published',
        ]);

        $this->assertDatabaseHas('job_recruitment_updates', [
            'recruitment_id' => $recruitment->id,
            'type' => 'answer_key',
            'publish_status' => 'Published',
        ]);

        $this->assertDatabaseHas('job_recruitment_answer_key_releases', [
            'recruitment_id' => $recruitment->id,
            'release_title' => 'HSSC CET 2026 Provisional Answer Key',
            'publish_status' => 'Published',
        ]);

        $this->assertDatabaseHas('job_recruitment_revisions', [
            'recruitment_id' => $recruitment->id,
            'entity_type' => 'recruitment_update',
            'admin_id' => $admin->id,
        ]);
    }

    public function test_existing_lifecycle_update_reuses_parent_recruitment(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $service = app(RecruitmentLifecycleService::class);

        $recruitment = $service->saveFromForm([
            'workflow_mode' => 'new_lifecycle',
            'update_type' => 'job_vacancy',
            'title' => 'SSC CGL 2026 Recruitment',
            'slug' => 'ssc-cgl-2026-recruitment',
            'organization' => 'Staff Selection Commission',
            'short_description' => 'Initial vacancy announcement.',
            'full_content' => 'Initial vacancy stage content.',
            'content_language' => 'English',
            'status' => 'Published',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/vacancy',
            'publish_date' => '2026-06-01',
            'publish_time' => '09:00',
            'application_start_date' => '2026-06-01',
            'application_last_date' => '2026-06-30',
            'qualification' => 'Graduate',
            'total_vacancies' => '14582',
        ], $admin);

        $service->saveFromForm([
            'workflow_mode' => 'existing_lifecycle',
            'recruitment_id' => $recruitment->id,
            'update_type' => 'result',
            'title' => 'SSC CGL Tier 1 Result 2026',
            'slug' => 'ssc-cgl-2026-recruitment',
            'organization' => 'Staff Selection Commission',
            'short_description' => 'Tier 1 result released.',
            'full_content' => 'Tier 1 result lifecycle stage.',
            'content_language' => 'English',
            'status' => 'Published',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/result',
            'publish_date' => '2026-08-01',
            'publish_time' => '08:00',
            'result_exam_name' => 'SSC CGL 2026',
            'result_title' => 'SSC CGL Tier 1 Result 2026',
            'result_date' => '2026-08-01',
            'result_url' => 'https://example.test/result.pdf',
        ], $admin);

        $this->assertSame(1, JobRecruitment::query()->count());
        $this->assertDatabaseHas('job_recruitment_updates', [
            'recruitment_id' => $recruitment->id,
            'type' => 'result',
        ]);
    }
}
