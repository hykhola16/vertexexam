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
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrialPlanLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-04-24 10:00:00');

        PlanAccessRule::query()->create([
            'plan_type' => 'trial',
            'daily_mock_limit' => 1,
            'weekly_mock_limit' => 7,
            'daily_random_practice_limit' => 0,
            'daily_subject_practice_limit' => 25,
            'hard_only' => true,
            'ai_enabled' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_trial_user_can_start_thirty_practice_questions_without_old_twenty_five_question_cap(): void
    {
        [$legacyExam, $taxonomyExam] = $this->createExamPair('practice-cap', 'Exam Practice Cap', 'PRCAP');
        [$subject, $master, $category] = $this->createTaxonomyTree($taxonomyExam, 'Mathematics', 'Algebra', 'Linear Equations');
        $user = $this->createTrialUser($legacyExam);

        Sanctum::actingAs($user);

        for ($i = 1; $i <= 30; $i++) {
            $this->createTaxonomyQuestion($category, "Practice question {$i}", 'hard');
        }

        $response = $this->postJson('/api/practice-sessions', [
            'exam_id' => $taxonomyExam->id,
            'subject_id' => $subject->id,
            'topic_id' => $master->id,
            'mode' => 'subject',
            'question_count' => 30,
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('question_count', 30)
            ->assertJsonCount(30, 'session_questions');
    }

    public function test_diagnostic_mock_does_not_consume_full_mock_quota_and_third_full_mock_is_blocked(): void
    {
        [$legacyExam, $taxonomyExam] = $this->createExamPair('full-mock-cap', 'Exam Full Mock Cap', 'FMCAP');
        [$subject, $master, $category] = $this->createTaxonomyTree($taxonomyExam, 'Reasoning', 'Analogy', 'Direct Analogy');
        $user = $this->createTrialUser($legacyExam);

        Sanctum::actingAs($user);

        $diagnostic = $this->createTaxonomyMock($taxonomyExam, $subject, $master, $category, [
            'name' => 'Diagnostic Mock',
            'mock_type' => 'full',
            'is_diagnostic' => true,
        ]);

        $fullOne = $this->createTaxonomyMock($taxonomyExam, $subject, $master, $category, [
            'name' => 'Full Mock 1',
            'mock_type' => 'full',
        ]);

        $fullTwo = $this->createTaxonomyMock($taxonomyExam, $subject, $master, $category, [
            'name' => 'Full Mock 2',
            'mock_type' => 'full',
        ]);

        $fullThree = $this->createTaxonomyMock($taxonomyExam, $subject, $master, $category, [
            'name' => 'Full Mock 3',
            'mock_type' => 'full',
        ]);

        $this->postJson("/api/mock-tests/{$diagnostic->id}/start")->assertCreated();
        $this->postJson("/api/mock-tests/{$fullOne->id}/start")->assertCreated();
        $this->postJson("/api/mock-tests/{$fullTwo->id}/start")->assertCreated();

        $response = $this->postJson("/api/mock-tests/{$fullThree->id}/start");

        $response
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan')
            ->assertJsonPath('errors.plan.0', 'Trial limit reached. You can attempt up to 2 full mocks during your 2-day trial.');
    }

    public function test_trial_user_can_attempt_only_three_subject_tests(): void
    {
        [$legacyExam, $taxonomyExam] = $this->createExamPair('subject-mock-cap', 'Exam Subject Mock Cap', 'SMCAP');
        $user = $this->createTrialUser($legacyExam);

        Sanctum::actingAs($user);

        $subjects = [
            $this->createTaxonomyTree($taxonomyExam, 'Physics', 'Motion', 'Speed Time Distance'),
            $this->createTaxonomyTree($taxonomyExam, 'Chemistry', 'Bonding', 'Ionic Bond'),
            $this->createTaxonomyTree($taxonomyExam, 'Biology', 'Cell', 'Cell Structure'),
            $this->createTaxonomyTree($taxonomyExam, 'History', 'Modern India', 'Freedom Struggle'),
        ];

        $mocks = [];
        foreach ($subjects as $index => [$subject, $master, $category]) {
            $mocks[] = $this->createTaxonomyMock($taxonomyExam, $subject, $master, $category, [
                'name' => 'Subject Test '.($index + 1),
                'mock_type' => 'subject',
            ]);
        }

        $this->postJson("/api/mock-tests/{$mocks[0]->id}/start")->assertCreated();
        $this->postJson("/api/mock-tests/{$mocks[1]->id}/start")->assertCreated();
        $this->postJson("/api/mock-tests/{$mocks[2]->id}/start")->assertCreated();

        $response = $this->postJson("/api/mock-tests/{$mocks[3]->id}/start");

        $response
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan')
            ->assertJsonPath('errors.plan.0', 'Trial limit reached. You can attempt up to 3 subject tests during your 2-day trial.');
    }

    public function test_trial_topic_tests_respect_same_subject_cap_and_total_cap(): void
    {
        [$legacyExam, $taxonomyExam] = $this->createExamPair('topic-mock-cap', 'Exam Topic Mock Cap', 'TMCAP');
        $user = $this->createTrialUser($legacyExam);

        Sanctum::actingAs($user);

        [$subjectA, $masterA1, $categoryA1] = $this->createTaxonomyTree($taxonomyExam, 'English', 'Grammar 1', 'Sentence Error 1');
        [, $masterA2, $categoryA2] = $this->createTaxonomyTree($taxonomyExam, 'English', 'Grammar 2', 'Sentence Error 2');
        [, $masterA3, $categoryA3] = $this->createTaxonomyTree($taxonomyExam, 'English', 'Grammar 3', 'Sentence Error 3');
        [, $masterA4, $categoryA4] = $this->createTaxonomyTree($taxonomyExam, 'English', 'Grammar 4', 'Sentence Error 4');

        [$subjectB, $masterB1, $categoryB1] = $this->createTaxonomyTree($taxonomyExam, 'Polity', 'Constitution 1', 'Articles 1');
        [, $masterB2, $categoryB2] = $this->createTaxonomyTree($taxonomyExam, 'Polity', 'Constitution 2', 'Articles 2');
        [, $masterB3, $categoryB3] = $this->createTaxonomyTree($taxonomyExam, 'Polity', 'Constitution 3', 'Articles 3');

        [$subjectC, $masterC1, $categoryC1] = $this->createTaxonomyTree($taxonomyExam, 'Geography', 'Climate 1', 'Rainfall 1');

        $englishMocks = [
            $this->createTaxonomyMock($taxonomyExam, $subjectA, $masterA1, $categoryA1, ['name' => 'English Topic 1', 'mock_type' => 'topic']),
            $this->createTaxonomyMock($taxonomyExam, $subjectA, $masterA2, $categoryA2, ['name' => 'English Topic 2', 'mock_type' => 'topic']),
            $this->createTaxonomyMock($taxonomyExam, $subjectA, $masterA3, $categoryA3, ['name' => 'English Topic 3', 'mock_type' => 'topic']),
            $this->createTaxonomyMock($taxonomyExam, $subjectA, $masterA4, $categoryA4, ['name' => 'English Topic 4', 'mock_type' => 'topic']),
        ];

        $polityMocks = [
            $this->createTaxonomyMock($taxonomyExam, $subjectB, $masterB1, $categoryB1, ['name' => 'Polity Topic 1', 'mock_type' => 'topic']),
            $this->createTaxonomyMock($taxonomyExam, $subjectB, $masterB2, $categoryB2, ['name' => 'Polity Topic 2', 'mock_type' => 'topic']),
            $this->createTaxonomyMock($taxonomyExam, $subjectB, $masterB3, $categoryB3, ['name' => 'Polity Topic 3', 'mock_type' => 'topic']),
        ];

        $geographyMock = $this->createTaxonomyMock($taxonomyExam, $subjectC, $masterC1, $categoryC1, [
            'name' => 'Geography Topic 1',
            'mock_type' => 'topic',
        ]);

        $this->postJson("/api/mock-tests/{$englishMocks[0]->id}/start")->assertCreated();
        $this->postJson("/api/mock-tests/{$englishMocks[1]->id}/start")->assertCreated();
        $this->postJson("/api/mock-tests/{$englishMocks[2]->id}/start")->assertCreated();

        $sameSubjectResponse = $this->postJson("/api/mock-tests/{$englishMocks[3]->id}/start");

        $sameSubjectResponse
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan')
            ->assertJsonPath('errors.plan.0', 'Trial limit reached. You can attempt at most 3 subject or topic tests from the same subject during your 2-day trial.');

        $this->postJson("/api/mock-tests/{$polityMocks[0]->id}/start")->assertCreated();
        $this->postJson("/api/mock-tests/{$polityMocks[1]->id}/start")->assertCreated();
        $this->postJson("/api/mock-tests/{$polityMocks[2]->id}/start")->assertCreated();

        $totalCapResponse = $this->postJson("/api/mock-tests/{$geographyMock->id}/start");

        $totalCapResponse
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan')
            ->assertJsonPath('errors.plan.0', 'Trial limit reached. You can attempt up to 6 topic tests during your 2-day trial.');
    }

    protected function createTrialUser(Exam $legacyExam): User
    {
        return User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'trial',
            'selected_exam_id' => $legacyExam->id,
            'trial_started_at' => now(),
            'trial_ends_at' => now()->addDays(2),
        ]);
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
        $subject = TaxonomySubject::query()->firstOrCreate(
            [
                'taxonomy_exam_id' => $exam->id,
                'slug' => Str::slug($subjectName),
            ],
            [
                'name' => $subjectName,
                'is_active' => true,
            ]
        );

        $master = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => $masterName,
            'slug' => Str::slug($masterName).'-'.TaxonomyMasterTopic::query()->count(),
            'sort_order' => TaxonomyMasterTopic::query()->count() + 1,
            'is_active' => true,
        ]);

        $category = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $master->id,
            'name' => $categoryName,
            'slug' => Str::slug($categoryName).'-'.TaxonomyCategoryTopic::query()->count(),
            'sort_order' => TaxonomyCategoryTopic::query()->count() + 1,
            'is_active' => true,
        ]);

        return [$subject, $master, $category];
    }

    protected function createTaxonomyQuestion(TaxonomyCategoryTopic $category, string $text, string $difficulty = 'hard'): TaxonomyQuestion
    {
        return TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'TRIAL-'.Str::uuid(),
            'question_text' => $text,
            'language' => 'english',
            'difficulty' => $difficulty,
            'source_name' => 'Trial Test',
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
                'is_diagnostic' => (bool) ($overrides['is_diagnostic'] ?? false),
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
