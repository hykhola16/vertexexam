<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\PlanAccessRule;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Str;
use Tests\TestCase;

class FreeModeExperienceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        PlanAccessRule::query()->create([
            'plan_type' => 'free',
            'daily_mock_limit' => 0,
            'weekly_mock_limit' => 1,
            'daily_random_practice_limit' => 10,
            'daily_subject_practice_limit' => 0,
            'hard_only' => false,
            'ai_enabled' => false,
        ]);
    }

    public function test_bootstrap_enables_free_mode_experience_for_expired_trial_users(): void
    {
        [$legacyExam, $taxonomyExam] = $this->createExamPair('free-experience-exam', 'Free Experience Exam', 'FREEQA');

        $expiredTrialUser = User::factory()->create([
            'email' => 'expired-trial@vertexexam.ai',
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'free',
            'selected_exam_id' => $legacyExam->id,
            'trial_started_at' => now()->subDays(3),
            'trial_ends_at' => now()->subDay(),
        ]);

        $regularFreeUser = User::factory()->create([
            'email' => 'regular-free@vertexexam.ai',
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'free',
            'selected_exam_id' => $legacyExam->id,
            'trial_started_at' => null,
            'trial_ends_at' => null,
        ]);

        Sanctum::actingAs($expiredTrialUser);

        $expiredTrialResponse = $this->getJson('/api/student/bootstrap');

        $expiredTrialResponse
            ->assertOk()
            ->assertJsonPath('catalog.exam_id', $taxonomyExam->id)
            ->assertJsonPath('ui.free_mode_experience.enabled', true)
            ->assertJsonPath('ui.free_mode_experience.source', 'expired_trial_default')
            ->assertJsonPath('ui.free_mode_experience.home.primary_cta.label', 'Start Free Practice')
            ->assertJsonPath('ui.free_mode_experience.mock.allowed_view', 'full');

        Sanctum::actingAs($regularFreeUser);

        $regularResponse = $this->getJson('/api/student/bootstrap');

        $regularResponse
            ->assertOk()
            ->assertJsonPath('ui.free_mode_experience.enabled', false);
    }

    public function test_expired_trial_free_mode_user_can_start_full_mock_but_not_subject_mock(): void
    {
        [$legacyExam, $taxonomyExam] = $this->createExamPair('free-mode-start-exam', 'Free Mode Start Exam', 'FREEST');
        [$subject, $master, $category] = $this->createTaxonomyTree($taxonomyExam, 'General Studies', 'Basics', 'General Basics');

        $user = User::factory()->create([
            'email' => 'expired-trial@vertexexam.ai',
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'free',
            'selected_exam_id' => $legacyExam->id,
            'trial_started_at' => now()->subDays(3),
            'trial_ends_at' => now()->subDay(),
        ]);

        $fullMock = $this->createTaxonomyMock($taxonomyExam, $subject, $master, $category, [
            'name' => 'Free Full Mock',
            'mock_type' => 'full',
        ]);

        $subjectMock = $this->createTaxonomyMock($taxonomyExam, $subject, $master, $category, [
            'name' => 'Free Subject Mock',
            'mock_type' => 'subject',
        ]);

        Sanctum::actingAs($user);

        $this->postJson("/api/mock-tests/{$fullMock->id}/start")
            ->assertCreated();

        $this->postJson("/api/mock-tests/{$subjectMock->id}/start")
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan')
            ->assertJsonPath('errors.plan.0', 'Free mode currently unlocks only one weekly full mock. Upgrade to access subject, topic, and PYQ tests.');
    }

    protected function createExamPair(string $slug, string $name, string $code): array
    {
        $legacy = Exam::query()->create([
            'name' => $name,
            'slug' => $slug,
            'code' => $code,
            'status' => 'active',
        ]);

        $taxonomy = TaxonomyExam::query()->create([
            'name' => $name,
            'slug' => $slug,
            'is_active' => true,
        ]);

        return [$legacy, $taxonomy];
    }

    protected function createTaxonomyTree(TaxonomyExam $exam, string $subjectName, string $masterName, string $categoryName): array
    {
        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => $subjectName,
            'slug' => Str::slug($subjectName),
            'is_active' => true,
        ]);

        $master = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => $masterName,
            'slug' => Str::slug($masterName),
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $category = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $master->id,
            'name' => $categoryName,
            'slug' => Str::slug($categoryName).'-'.TaxonomyCategoryTopic::query()->count(),
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$subject, $master, $category];
    }

    protected function createTaxonomyQuestion(TaxonomyCategoryTopic $category, string $text): TaxonomyQuestion
    {
        return TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'FREE-'.Str::uuid(),
            'question_text' => $text,
            'language' => 'english',
            'difficulty' => 'medium',
            'source_name' => 'Free Test',
            'payload' => [
                'question_text_en' => $text,
                'option_a_en' => 'Option A',
                'option_b_en' => 'Option B',
                'option_c_en' => 'Option C',
                'option_d_en' => 'Option D',
                'correct_option' => 'A',
                'explanation_en' => 'Explanation',
            ],
            'is_active' => true,
        ]);
    }

    protected function createTaxonomyMock(
        TaxonomyExam $exam,
        TaxonomySubject $subject,
        TaxonomyMasterTopic $master,
        TaxonomyCategoryTopic $category,
        array $overrides = []
    ): TaxonomyMock {
        $question = $this->createTaxonomyQuestion($category, ($overrides['name'] ?? 'Mock').' question');

        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => $overrides['name'] ?? 'Mock Test',
            'slug' => Str::slug($overrides['name'] ?? 'mock-test').'-'.TaxonomyMock::query()->count(),
            'mock_type' => $overrides['mock_type'] ?? 'full',
            'total_questions' => 1,
            'duration_minutes' => 10,
            'order_mode' => 'random',
            'builder_payload' => [
                'subjects' => [[
                    'subject_id' => $subject->id,
                    'question_count' => 1,
                    'masters' => [[
                        'master_topic_id' => $master->id,
                        'question_count' => 1,
                    ]],
                ]],
            ],
            'summary_payload' => [
                'primary_subject_id' => $subject->id,
                'primary_master_topic_id' => $master->id,
                'difficulty' => 'adaptive',
            ],
            'is_active' => true,
        ]);

        TaxonomyMockQuestion::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'taxonomy_question_id' => $question->id,
            'position' => 1,
            'selection_meta' => [],
        ]);

        return $mock;
    }
}
