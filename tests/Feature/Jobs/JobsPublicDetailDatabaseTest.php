<?php

namespace Tests\Feature\Jobs;

use App\Models\JobRecruitment;
use App\Models\JobRecruitmentAdmitCard;
use App\Models\JobRecruitmentDate;
use App\Models\JobRecruitmentImportantLink;
use App\Models\JobRecruitmentResult;
use App\Models\JobRecruitmentUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsPublicDetailDatabaseTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('jobs_portal.data_source', 'database');
        config()->set('jobs_portal.allow_static_fallback', true);
        $this->author = User::factory()->create();
    }

    public function test_published_recruitment_detail_renders_timeline_and_public_children_only(): void
    {
        $recruitment = $this->createPublishedRecruitment([
            'title' => 'Lifecycle Detail Recruitment',
            'slug' => 'lifecycle-detail-recruitment',
            'total_vacancies' => 128,
            'qualification_summary' => 'Graduate',
            'application_fee_summary' => 'General: 100',
            'salary_summary' => '25500',
            'pay_level' => 'Level 4',
        ]);

        JobRecruitmentImportantLink::query()->create([
            'recruitment_id' => $recruitment->id,
            'label' => 'Official Notification',
            'type' => 'Official Notification',
            'url' => 'https://example.test/official-notice',
            'is_primary' => true,
            'is_public' => true,
            'sort_order' => 1,
        ]);

        JobRecruitmentDate::query()->create([
            'recruitment_id' => $recruitment->id,
            'event_type' => 'Application Start',
            'start_at' => now()->subDays(10),
            'date_status' => 'confirmed',
            'is_public' => true,
            'sort_order' => 1,
            'created_by' => $this->author->id,
            'updated_by' => $this->author->id,
        ]);

        JobRecruitmentDate::query()->create([
            'recruitment_id' => $recruitment->id,
            'event_type' => 'Application Last Date',
            'start_at' => now()->addDays(10),
            'date_status' => 'confirmed',
            'is_public' => true,
            'sort_order' => 2,
            'created_by' => $this->author->id,
            'updated_by' => $this->author->id,
        ]);

        JobRecruitmentAdmitCard::query()->create([
            'recruitment_id' => $recruitment->id,
            'title' => 'Tier 1 Admit Card',
            'release_date' => now()->subDay(),
            'exam_date' => now()->addDays(5),
            'admit_card_url' => 'https://example.test/admit-card',
            'verification_status' => 'Verified',
            'publish_status' => 'Published',
            'is_public' => true,
            'published_at' => now()->subDay(),
            'sort_order' => 1,
        ]);

        JobRecruitmentAdmitCard::query()->create([
            'recruitment_id' => $recruitment->id,
            'title' => 'Draft Admit Card',
            'release_date' => now(),
            'verification_status' => 'Unverified',
            'publish_status' => 'Draft',
            'is_public' => false,
            'sort_order' => 2,
        ]);

        JobRecruitmentResult::query()->create([
            'recruitment_id' => $recruitment->id,
            'title' => 'Tier 1 Result',
            'result_type' => 'Tier 1 Result',
            'release_date' => now()->subHours(6),
            'result_url' => 'https://example.test/result',
            'scorecard_url' => 'https://example.test/scorecard',
            'verification_status' => 'Verified',
            'publish_status' => 'Published',
            'is_public' => true,
            'published_at' => now()->subHours(6),
            'sort_order' => 1,
        ]);

        JobRecruitmentResult::query()->create([
            'recruitment_id' => $recruitment->id,
            'title' => 'Draft Result',
            'result_type' => 'Draft Result',
            'verification_status' => 'Unverified',
            'publish_status' => 'Draft',
            'is_public' => false,
            'sort_order' => 2,
        ]);

        $response = $this->get(route('jobs.show', $recruitment->slug));

        $response->assertOk();
        $response->assertSee('Recruitment Timeline');
        $response->assertSee('Admit Cards');
        $response->assertSee('Results &amp; Cut-offs', false);
        $response->assertSee('Tier 1 Admit Card');
        $response->assertSee('Tier 1 Result');
        $response->assertDontSee('Draft Admit Card');
        $response->assertDontSee('Draft Result');
        $response->assertSee('Official Notification');
    }

    public function test_draft_private_and_archived_recruitments_return_not_found(): void
    {
        $draft = $this->createPublishedRecruitment([
            'slug' => 'draft-hidden-recruitment',
            'publish_status' => 'Draft',
            'is_public' => false,
            'latest_public_update_at' => null,
        ], [
            'publish_status' => 'Draft',
            'is_public' => false,
            'published_at' => null,
        ]);

        $private = $this->createPublishedRecruitment([
            'slug' => 'private-hidden-recruitment',
            'is_public' => false,
        ]);

        $archived = $this->createPublishedRecruitment([
            'slug' => 'archived-hidden-recruitment',
            'archived_at' => now(),
        ]);

        $this->get(route('jobs.show', $draft->slug))->assertNotFound();
        $this->get(route('jobs.show', $private->slug))->assertNotFound();
        $this->get(route('jobs.show', $archived->slug))->assertNotFound();
    }

    public function test_static_fallback_detail_is_used_only_for_exact_missing_slug_when_enabled(): void
    {
        $this->createPublishedRecruitment([
            'title' => 'Database Recruitment',
            'slug' => 'db-only-recruitment',
        ]);

        $staticFallback = $this->get(route('jobs.show', 'ssc-cgl-2026-recruitment'));
        $staticFallback->assertOk();
        $staticFallback->assertSee('SSC CGL 2026 Recruitment');

        $unknown = $this->get(route('jobs.show', 'totally-unknown-slug'));
        $unknown->assertNotFound();
    }

    private function createPublishedRecruitment(array $recruitmentOverrides = [], array $updateOverrides = []): JobRecruitment
    {
        $recruitment = JobRecruitment::query()->create(array_merge([
            'public_id' => 'REC-'.strtoupper((string) str()->random(8)),
            'title' => 'Sample Recruitment',
            'slug' => 'sample-recruitment-'.strtolower((string) str()->random(6)),
            'organization_name' => 'Haryana Staff Selection Commission',
            'scope' => 'Haryana',
            'state_name' => 'Haryana',
            'short_description' => 'Public recruitment summary for jobs detail.',
            'content' => "First paragraph\nSecond paragraph",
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
            'publish_status' => $recruitmentOverrides['publish_status'] ?? $update->publish_status,
            'is_public' => $recruitmentOverrides['is_public'] ?? $update->is_public,
        ])->save();

        return $recruitment->fresh();
    }
}
