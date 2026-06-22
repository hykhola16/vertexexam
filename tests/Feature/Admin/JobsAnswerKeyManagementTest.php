<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\Jobs\JobsPublicPortalService;
use App\Services\Jobs\RecruitmentLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsAnswerKeyManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_answer_key_release_with_multiple_shift_rows(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $recruitment = app(RecruitmentLifecycleService::class)->createNewRecruitment([
            'intent' => 'publish',
            'workflow_mode' => 'new_lifecycle',
            'update_type' => 'job_vacancy',
            'title' => 'SSC CHSL Recruitment 2026',
            'slug' => 'ssc-chsl-recruitment-2026',
            'organization' => 'Staff Selection Commission',
            'short_description' => 'Initial vacancy stage.',
            'full_content' => 'Detailed vacancy stage.',
            'content_language' => 'English',
            'status' => 'Published',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/jobs/ssc-chsl',
            'publish_date' => '2026-06-14',
            'publish_time' => '12:30',
            'verification_last_verified_date' => '2026-06-14',
            'verified_by' => 'Admin User',
        ], $admin);

        $response = $this->actingAs($admin)->post('/jobs/admin/'.$recruitment->id.'/answer-key-releases', [
            'release_type' => 'Provisional',
            'release_title' => 'SSC CHSL Provisional Answer Key 2026',
            'release_date' => '2026-08-25',
            'general_answer_key_url' => 'https://example.test/files/ssc-chsl-answer-key.pdf',
            'official_notice_url' => 'https://example.test/jobs/ssc-chsl/answer-key',
            'verification_status' => 'Verified',
            'publish_status' => 'Published',
            'is_public' => '1',
            'items' => [
                [
                    'exam_date' => '2026-08-25',
                    'shift_name' => 'Shift 1',
                    'paper_name' => 'Paper A',
                    'language' => 'English',
                    'answer_key_url' => 'https://example.test/files/ssc-chsl-answer-key-shift-1.pdf',
                ],
                [
                    'exam_date' => '2026-08-25',
                    'shift_name' => 'Shift 2',
                    'paper_name' => 'Paper A',
                    'language' => 'English',
                    'answer_key_url' => 'https://example.test/files/ssc-chsl-answer-key-shift-2.pdf',
                ],
            ],
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('job_recruitment_answer_key_releases', [
            'recruitment_id' => $recruitment->id,
            'release_title' => 'SSC CHSL Provisional Answer Key 2026',
        ]);
        $this->assertDatabaseCount('job_recruitment_answer_key_items', 2);
    }

    public function test_duplicate_answer_key_shift_row_is_rejected(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $recruitment = app(RecruitmentLifecycleService::class)->createNewRecruitment([
            'intent' => 'publish',
            'workflow_mode' => 'new_lifecycle',
            'update_type' => 'job_vacancy',
            'title' => 'RRB NTPC Recruitment 2026',
            'slug' => 'rrb-ntpc-recruitment-2026',
            'organization' => 'RRB / Railway Recruitment Board',
            'short_description' => 'Initial vacancy stage.',
            'full_content' => 'Detailed vacancy stage.',
            'content_language' => 'English',
            'status' => 'Published',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/jobs/rrb-ntpc',
            'publish_date' => '2026-06-14',
            'publish_time' => '13:00',
            'verification_last_verified_date' => '2026-06-14',
            'verified_by' => 'Admin User',
        ], $admin);

        $response = $this->from('/jobs/admin/'.$recruitment->id.'/edit?tab=answer-keys')
            ->actingAs($admin)
            ->post('/jobs/admin/'.$recruitment->id.'/answer-key-releases', [
                'release_type' => 'Provisional',
                'release_title' => 'RRB NTPC Provisional Answer Key 2026',
                'release_date' => '2026-09-12',
                'general_answer_key_url' => 'https://example.test/files/rrb-ntpc-answer-key.pdf',
                'official_notice_url' => 'https://example.test/jobs/rrb-ntpc/answer-key',
                'verification_status' => 'Verified',
                'publish_status' => 'Published',
                'is_public' => '1',
                'items' => [
                    [
                        'exam_date' => '2026-09-12',
                        'shift_name' => 'Shift 1',
                        'paper_name' => 'General Awareness',
                        'language' => 'English',
                    ],
                    [
                        'exam_date' => '2026-09-12',
                        'shift_name' => 'Shift 1',
                        'paper_name' => 'General Awareness',
                        'language' => 'English',
                    ],
                ],
            ]);

        $response->assertSessionHasErrors();
        $this->assertDatabaseCount('job_recruitment_answer_key_items', 0);
    }

    public function test_published_answer_key_release_defaults_to_public_and_published_rows_when_flags_are_omitted(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_super_admin' => true,
        ]);

        $recruitment = app(RecruitmentLifecycleService::class)->createNewRecruitment([
            'intent' => 'publish',
            'workflow_mode' => 'new_lifecycle',
            'update_type' => 'job_vacancy',
            'title' => 'HSSC CET Recruitment 2026',
            'slug' => 'hssc-cet-recruitment-2026',
            'organization' => 'Haryana Staff Selection Commission',
            'short_description' => 'Initial vacancy stage.',
            'full_content' => 'Detailed vacancy stage.',
            'content_language' => 'English',
            'status' => 'Published',
            'verification_status' => 'Verified',
            'official_source_url' => 'https://example.test/jobs/hssc-cet',
            'publish_date' => '2026-06-14',
            'publish_time' => '12:30',
            'verification_last_verified_date' => '2026-06-14',
            'verified_by' => 'Admin User',
        ], $admin);

        $response = $this->actingAs($admin)->post('/jobs/admin/'.$recruitment->id.'/answer-key-releases', [
            'release_type' => 'Final',
            'release_title' => 'HSSC CET Final Answer Key 2026',
            'release_date' => '2026-08-25',
            'general_answer_key_url' => 'https://example.test/files/hssc-cet-answer-key.pdf',
            'official_notice_url' => 'https://example.test/jobs/hssc-cet/answer-key',
            'verification_status' => 'Verified',
            'publish_status' => 'Published',
            'items' => [
                [
                    'exam_date' => '2026-08-25',
                    'shift_name' => 'Shift 1',
                    'paper_name' => 'General Paper',
                    'language' => 'English',
                    'answer_key_url' => 'https://example.test/files/hssc-cet-answer-key-shift-1.pdf',
                ],
            ],
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('job_recruitment_answer_key_releases', [
            'recruitment_id' => $recruitment->id,
            'release_title' => 'HSSC CET Final Answer Key 2026',
            'publish_status' => 'Published',
            'is_public' => 1,
        ]);

        $this->assertDatabaseHas('job_recruitment_answer_key_items', [
            'recruitment_id' => $recruitment->id,
            'shift_name' => 'Shift 1',
            'paper_name' => 'General Paper',
            'is_published' => 1,
        ]);

        config()->set('jobs_portal.data_source', 'database');
        config()->set('jobs_portal.allow_static_fallback', true);

        $publicRecruitment = app(JobsPublicPortalService::class)->findPublishedBySlug($recruitment->slug);

        $this->assertNotNull($publicRecruitment);

        $detail = app(JobsPublicPortalService::class)->buildDetailPageData($publicRecruitment);

        $this->assertNotEmpty($detail['answer_key_releases']);
        $this->assertSame('HSSC CET Final Answer Key 2026', $detail['answer_key_releases'][0]['release_title']);
        $this->assertNotEmpty($detail['answer_key_releases'][0]['items']);
        $this->assertSame('Shift 1', $detail['answer_key_releases'][0]['items'][0]['shift']);
    }
}
