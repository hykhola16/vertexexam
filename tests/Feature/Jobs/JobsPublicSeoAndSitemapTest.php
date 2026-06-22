<?php

namespace Tests\Feature\Jobs;

use App\Models\JobRecruitment;
use App\Models\JobRecruitmentDate;
use App\Models\JobRecruitmentImportantLink;
use App\Models\JobRecruitmentUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsPublicSeoAndSitemapTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('jobs_portal.data_source', 'database');
        config()->set('jobs_portal.allow_static_fallback', false);
        config()->set('jobs_portal.cache.enabled', false);

        $this->author = User::factory()->create();
    }

    public function test_detail_page_renders_canonical_and_valid_job_posting_schema_for_public_vacancy(): void
    {
        $recruitment = $this->createPublishedRecruitment();

        JobRecruitmentDate::query()->create([
            'recruitment_id' => $recruitment->id,
            'event_type' => 'Application Last Date',
            'start_at' => now()->addDays(12),
            'is_public' => true,
            'sort_order' => 1,
        ]);

        JobRecruitmentImportantLink::query()->create([
            'recruitment_id' => $recruitment->id,
            'label' => 'Apply Online',
            'type' => 'Apply Online',
            'url' => 'https://example.test/apply',
            'is_primary' => true,
            'is_public' => true,
            'sort_order' => 1,
        ]);

        $response = $this->get(route('jobs.show', $recruitment->slug));

        $response->assertOk();
        $response->assertSee(route('jobs.show', $recruitment->slug), false);
        $response->assertSee('"@type": "JobPosting"', false);
        $response->assertSee('"title": "Sample Recruitment"', false);
        $response->assertSee('"employmentType": "Full Time"', false);
        $response->assertSee('"directApply": true', false);
    }

    public function test_non_vacancy_stage_detail_excludes_job_posting_schema(): void
    {
        $recruitment = $this->createPublishedRecruitment([
            'title' => 'Published Result Recruitment',
            'slug' => 'published-result-recruitment',
            'current_stage' => 'result',
        ], [
            'type' => 'result',
            'title' => 'Result Released',
            'payload' => [
                'meta_title' => 'Result Meta',
            ],
        ]);

        $response = $this->get(route('jobs.show', $recruitment->slug));

        $response->assertOk();
        $response->assertDontSee('"@type": "JobPosting"', false);
        $response->assertSee('<link rel="canonical" href="'.e(route('jobs.show', $recruitment->slug)).'">', false);
    }

    public function test_jobs_sitemap_contains_only_public_published_canonical_recruitments(): void
    {
        $visible = $this->createPublishedRecruitment([
            'title' => 'Visible Sitemap Recruitment',
            'slug' => 'visible-sitemap-recruitment',
        ]);

        $this->createPublishedRecruitment([
            'title' => 'Private Sitemap Recruitment',
            'slug' => 'private-sitemap-recruitment',
            'is_public' => false,
        ]);

        $this->createPublishedRecruitment([
            'title' => 'Archived Sitemap Recruitment',
            'slug' => 'archived-sitemap-recruitment',
            'archived_at' => now(),
        ]);

        $hiddenByPayload = $this->createPublishedRecruitment([
            'title' => 'No Sitemap Recruitment',
            'slug' => 'no-sitemap-recruitment',
        ], [
            'payload' => [
                'include_in_sitemap' => false,
            ],
        ]);

        $draft = $this->createPublishedRecruitment([
            'title' => 'Draft Sitemap Recruitment',
            'slug' => 'draft-sitemap-recruitment',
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

        $response = $this->get(route('jobs.sitemap'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $response->assertSee(route('jobs.show', $visible->slug), false);
        $response->assertDontSee(route('jobs.show', $hiddenByPayload->slug), false);
        $response->assertDontSee('private-sitemap-recruitment', false);
        $response->assertDontSee('archived-sitemap-recruitment', false);
        $response->assertDontSee('draft-sitemap-recruitment', false);
        $response->assertDontSee('/admit-cards/', false);
        $response->assertDontSee('/results/', false);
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
            'employment_type' => 'Full Time',
            'short_description' => 'Public recruitment summary for jobs listing.',
            'content' => 'Public recruitment detail content.',
            'salary_summary' => 'Rs 25000 per month',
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
            'payload' => [
                'include_in_sitemap' => true,
                'meta_title' => 'SEO Title',
                'meta_description' => 'SEO Description',
            ],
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
