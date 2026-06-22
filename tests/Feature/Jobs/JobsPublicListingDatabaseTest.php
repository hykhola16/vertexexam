<?php

namespace Tests\Feature\Jobs;

use App\Models\JobRecruitment;
use App\Models\JobRecruitmentUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsPublicListingDatabaseTest extends TestCase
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

    public function test_database_listing_shows_only_public_published_recruitments(): void
    {
        $visible = $this->createPublishedRecruitment([
            'title' => 'Visible Public Recruitment',
            'slug' => 'visible-public-recruitment',
        ]);

        $this->createPublishedRecruitment([
            'title' => 'Private Recruitment',
            'slug' => 'private-recruitment',
            'is_public' => false,
        ]);

        $this->createPublishedRecruitment([
            'title' => 'Archived Recruitment',
            'slug' => 'archived-recruitment',
            'archived_at' => now(),
        ]);

        $draft = $this->createPublishedRecruitment([
            'title' => 'Draft Recruitment',
            'slug' => 'draft-recruitment',
        ]);

        $draft->updates()->update([
            'publish_status' => 'Draft',
            'is_public' => false,
            'published_at' => null,
        ]);
        $draft->forceFill([
            'publish_status' => 'Draft',
            'is_public' => false,
            'latest_public_update_at' => null,
        ])->save();

        $response = $this->get(route('jobs.index'));

        $response->assertOk();
        $response->assertSee($visible->title);
        $response->assertDontSee('Private Recruitment');
        $response->assertDontSee('Archived Recruitment');
        $response->assertDontSee('Draft Recruitment');
    }

    public function test_database_listing_respects_current_stage_filter_and_db_slug_wins_static_duplicate(): void
    {
        $resultRecruitment = $this->createPublishedRecruitment([
            'title' => 'DB Result Recruitment',
            'slug' => 'ssc-cgl-2026-recruitment',
            'current_stage' => 'result',
        ], [
            'type' => 'result',
            'title' => 'DB Result Released',
        ]);

        $vacancyRecruitment = $this->createPublishedRecruitment([
            'title' => 'DB Vacancy Recruitment',
            'slug' => 'db-vacancy-recruitment',
            'current_stage' => 'job_vacancy',
        ]);

        $response = $this->get(route('jobs.index', ['type' => 'result']));

        $response->assertOk();
        $response->assertSee($resultRecruitment->title);
        $response->assertDontSee($vacancyRecruitment->title);

        $detailResponse = $this->get(route('jobs.show', $resultRecruitment->slug));
        $detailResponse->assertOk();
        $detailResponse->assertSee('DB Result Recruitment');
        $detailResponse->assertDontSee('SSC CGL 2026 Recruitment - 14,582 Vacancies Across India');
    }

    public function test_static_fallback_is_used_when_database_source_has_no_public_records(): void
    {
        $response = $this->get(route('jobs.index'));

        $response->assertOk();
        $response->assertSee('SSC CGL 2026 Recruitment');
        $response->assertSee('Featured Updates');
    }

    public function test_future_scheduled_and_soft_deleted_recruitments_are_excluded_from_listing(): void
    {
        $visible = $this->createPublishedRecruitment([
            'title' => 'Visible Recruitment',
            'slug' => 'visible-recruitment',
        ]);

        $this->createPublishedRecruitment([
            'title' => 'Future Recruitment',
            'slug' => 'future-recruitment',
            'published_at' => now()->addDay(),
        ], [
            'published_at' => now()->addDay(),
            'effective_date' => now()->addDay(),
        ]);

        $softDeleted = $this->createPublishedRecruitment([
            'title' => 'Soft Deleted Recruitment',
            'slug' => 'soft-deleted-recruitment',
        ]);
        $softDeleted->delete();

        $response = $this->get(route('jobs.index'));

        $response->assertOk();
        $response->assertSee($visible->title);
        $response->assertDontSee('Future Recruitment');
        $response->assertDontSee('Soft Deleted Recruitment');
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
            'short_description' => 'Public recruitment summary for jobs listing.',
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
