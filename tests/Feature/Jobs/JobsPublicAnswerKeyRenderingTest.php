<?php

namespace Tests\Feature\Jobs;

use App\Models\JobRecruitment;
use App\Models\JobRecruitmentAnswerKeyItem;
use App\Models\JobRecruitmentAnswerKeyRelease;
use App\Models\JobRecruitmentUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobsPublicAnswerKeyRenderingTest extends TestCase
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

    public function test_multiple_answer_key_releases_and_items_render_without_draft_rows(): void
    {
        $recruitment = $this->createPublishedRecruitment([
            'title' => 'Answer Key Recruitment',
            'slug' => 'answer-key-recruitment',
            'current_stage' => 'final_answer_key',
        ], [
            'type' => 'final_answer_key',
            'title' => 'Final Answer Key Published',
        ]);

        $provisional = JobRecruitmentAnswerKeyRelease::query()->create([
            'recruitment_id' => $recruitment->id,
            'public_id' => 'AKR-'.strtoupper((string) str()->random(8)),
            'release_type' => 'Provisional',
            'release_title' => 'Provisional Answer Key',
            'release_date' => now()->subDays(3),
            'general_answer_key_url' => 'https://example.test/provisional-answer-key',
            'response_sheet_url' => 'https://example.test/provisional-response-sheet',
            'verification_status' => 'Verified',
            'publish_status' => 'Published',
            'is_public' => true,
            'published_at' => now()->subDays(3),
            'sort_order' => 1,
        ]);

        $final = JobRecruitmentAnswerKeyRelease::query()->create([
            'recruitment_id' => $recruitment->id,
            'public_id' => 'AKR-'.strtoupper((string) str()->random(8)),
            'release_type' => 'Final',
            'release_title' => 'Final Answer Key',
            'release_date' => now()->subDay(),
            'official_notice_url' => 'https://example.test/final-notice',
            'general_answer_key_url' => 'https://example.test/final-answer-key',
            'verification_status' => 'Verified',
            'publish_status' => 'Published',
            'is_public' => true,
            'published_at' => now()->subDay(),
            'sort_order' => 2,
        ]);

        JobRecruitmentAnswerKeyItem::query()->create([
            'recruitment_id' => $recruitment->id,
            'answer_key_release_id' => $provisional->id,
            'exam_date' => now()->subDays(4),
            'shift_name' => 'Shift 1',
            'paper_name' => 'General Paper',
            'language' => 'English',
            'answer_key_url' => 'https://example.test/provisional-shift-1',
            'response_sheet_url' => 'https://example.test/provisional-sheet-1',
            'dedupe_key' => 'prov-1',
            'is_published' => true,
            'sort_order' => 1,
        ]);

        JobRecruitmentAnswerKeyItem::query()->create([
            'recruitment_id' => $recruitment->id,
            'answer_key_release_id' => $final->id,
            'exam_date' => now()->subDays(2),
            'shift_name' => 'Shift 2',
            'paper_name' => 'Technical Paper',
            'set_series' => 'B',
            'language' => 'Hindi',
            'answer_key_url' => 'https://example.test/final-shift-2',
            'question_paper_url' => 'https://example.test/final-question-paper',
            'dedupe_key' => 'final-2',
            'is_published' => true,
            'sort_order' => 1,
        ]);

        JobRecruitmentAnswerKeyItem::query()->create([
            'recruitment_id' => $recruitment->id,
            'answer_key_release_id' => $final->id,
            'exam_date' => now()->subDays(2),
            'shift_name' => 'Draft Shift',
            'paper_name' => 'Hidden Paper',
            'dedupe_key' => 'hidden-draft',
            'is_published' => false,
            'sort_order' => 2,
        ]);

        $response = $this->get(route('jobs.show', $recruitment->slug));

        $response->assertOk();
        $response->assertSee('Answer Keys');
        $response->assertSee('Provisional Answer Key');
        $response->assertSee('Final Answer Key');
        $response->assertSee('Shift 1');
        $response->assertSee('Shift 2');
        $response->assertSee('General Paper');
        $response->assertSee('Technical Paper');
        $response->assertSee('Download Answer Key');
        $response->assertDontSee('Draft Shift');
        $response->assertDontSee('Hidden Paper');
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
            'short_description' => 'Answer key lifecycle summary.',
            'content' => 'Answer key lifecycle content.',
            'verification_status' => 'Verified',
            'publish_status' => 'Published',
            'is_public' => true,
            'published_at' => now()->subDays(4),
            'current_stage' => 'answer_key',
        ], $recruitmentOverrides));

        $update = JobRecruitmentUpdate::query()->create(array_merge([
            'recruitment_id' => $recruitment->id,
            'public_id' => 'UPD-'.strtoupper((string) str()->random(8)),
            'type' => $recruitmentOverrides['current_stage'] ?? 'answer_key',
            'title' => 'Answer Key Update',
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
        ])->save();

        return $recruitment->fresh();
    }
}
