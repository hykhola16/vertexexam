<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\PlanAccessRule;
use App\Models\TaxonomyCategoryPerformance;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\TaxonomySubject;
use App\Models\User;
use App\Services\TaxonomyCategoryProgressService;
use App\Services\TaxonomyCoverageGapService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TaxonomyV2StudentFlowTest extends TestCase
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

        PlanAccessRule::query()->create([
            'plan_type' => 'trial',
            'daily_mock_limit' => 1,
            'weekly_mock_limit' => 7,
            'daily_random_practice_limit' => 0,
            'daily_subject_practice_limit' => 25,
            'hard_only' => true,
            'ai_enabled' => true,
        ]);

        PlanAccessRule::query()->create([
            'plan_type' => 'premium',
            'daily_mock_limit' => 20,
            'weekly_mock_limit' => 100,
            'daily_random_practice_limit' => 250,
            'daily_subject_practice_limit' => 250,
            'hard_only' => false,
            'ai_enabled' => true,
        ]);
    }

    public function test_old_admin_mock_route_redirects_to_v2_builder(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.mocks.index'))
            ->assertRedirect(route('admin.taxonomy.mocks.index'));
    }

    public function test_premium_user_can_complete_v2_mock_and_get_master_topic_analysis_everywhere(): void
    {
        [$exam, $subject, $masterA, $masterB, $categoryA1, $categoryA2, $categoryB1] = $this->buildBasicTaxonomy();
        $q1 = $this->createTaxonomyQuestion($categoryA1, 'HCF question', 'A', 'hard');
        $q2 = $this->createTaxonomyQuestion($categoryA2, 'LCM question', 'A', 'medium');
        $q3 = $this->createTaxonomyQuestion($categoryB1, 'Profit question', 'A', 'easy');
        $mock = $this->createTaxonomyMock($exam, 'Math Full Mock', 'full', [$q1, $q2, $q3], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
            'difficulty' => 'adaptive',
        ]);
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
            'preferred_language' => 'english',
        ]);

        $this->actingAs($user);

        $start = $this->postJson("/student-api/mock-tests/{$mock->id}/start");
        $start->assertCreated();
        $attempt = $start->json();

        $this->assertCount(3, $attempt['answers']);
        $this->assertSame($masterA->name, $attempt['answers'][0]['question']['topic']['name']);

        $answer1 = $attempt['answers'][0];
        $answer2 = $attempt['answers'][1];
        $answer3 = $attempt['answers'][2];

        $wrongOption1 = collect($answer1['question']['options'])->firstWhere('option_key', 'B');
        $wrongOption2 = collect($answer2['question']['options'])->firstWhere('option_key', 'B');
        $correctOption3 = collect($answer3['question']['options'])->firstWhere('option_key', 'A');

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answer1['id'],
            'selected_option_id' => $wrongOption1['id'],
            'time_spent_seconds' => 61,
        ])->assertOk();

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answer2['id'],
            'selected_option_id' => $wrongOption2['id'],
            'time_spent_seconds' => 57,
        ])->assertOk();

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answer3['id'],
            'selected_option_id' => $correctOption3['id'],
            'time_spent_seconds' => 32,
        ])->assertOk();

        $submitted = $this->postJson("/student-api/mock-attempts/{$attempt['id']}/submit");
        $submitted->assertOk()
            ->assertJsonPath('status', 'submitted')
            ->assertJsonPath('analysis.ui.weak_topics.0.name', $masterA->name);

        $this->assertDatabaseCount('taxonomy_category_performances', 3);
        $this->assertSame(
            3,
            TaxonomyUserCategoryGlobalWeakness::query()
                ->where('user_id', $user->id)
                ->whereIn('taxonomy_category_topic_id', [$categoryA1->id, $categoryA2->id, $categoryB1->id])
                ->count()
        );
        $this->assertDatabaseHas('taxonomy_user_master_topic_weaknesses', [
            'user_id' => $user->id,
            'taxonomy_master_topic_id' => $masterA->id,
        ]);

        $topMaster = TaxonomyUserMasterTopicWeakness::query()
            ->where('user_id', $user->id)
            ->orderByDesc('weakness_index')
            ->first();

        $this->assertNotNull($topMaster);
        $this->assertSame($masterA->id, $topMaster->taxonomy_master_topic_id);

        $bootstrap = $this->getJson('/student-api/bootstrap');
        $bootstrap->assertOk()
            ->assertJsonPath('ui.mentor.hero.topic', $masterA->name)
            ->assertJsonPath('ui.mock_center.full_mocks.0.title', 'Math Full Mock');
    }

    public function test_trial_user_stays_locked_until_first_submitted_v2_mock_then_mentor_unlocks(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $q1 = $this->createTaxonomyQuestion($categoryA1, 'Trial question', 'A', 'hard');
        $mock = $this->createTaxonomyMock($exam, 'Trial Full Mock', 'full', [$q1], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'trial',
            'selected_exam_id' => $legacyExamId,
            'trial_started_at' => now(),
            'trial_ends_at' => now()->addDays(2),
        ]);

        $this->actingAs($user);

        $before = $this->getJson('/student-api/bootstrap');
        $before->assertOk()
            ->assertJsonPath('ui.trial_experience.mentor_locked', true)
            ->assertJsonPath('ui.trial_experience.diagnostic_card.id', $mock->id);

        $start = $this->postJson("/student-api/mock-tests/{$mock->id}/start")->assertCreated();
        $attempt = $start->json();
        $correctOption = collect($attempt['answers'][0]['question']['options'])->firstWhere('option_key', 'A');

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $attempt['answers'][0]['id'],
            'selected_option_id' => $correctOption['id'],
            'time_spent_seconds' => 40,
        ])->assertOk();

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/submit")->assertOk();

        $after = $this->getJson('/student-api/bootstrap');
        $after->assertOk()
            ->assertJsonPath('ui.trial_experience.mentor_locked', false)
            ->assertJsonPath('ui.mentor.hero.topic', $masterA->name);
    }

    public function test_expired_trial_free_user_can_start_only_full_v2_mock_and_free_mode_bootstrap_is_enabled(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $q1 = $this->createTaxonomyQuestion($categoryA1, 'Full mock question', 'A', 'medium');
        $q2 = $this->createTaxonomyQuestion($categoryA1, 'Subject mock question', 'A', 'medium');
        $fullMock = $this->createTaxonomyMock($exam, 'Free Full Mock', 'full', [$q1], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $subjectMock = $this->createTaxonomyMock($exam, 'Free Subject Mock', 'subject', [$q2], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'free',
            'selected_exam_id' => $legacyExamId,
            'trial_started_at' => now()->subDays(3),
            'trial_ends_at' => now()->subDay(),
        ]);

        $this->actingAs($user);

        $bootstrap = $this->getJson('/student-api/bootstrap');
        $bootstrap->assertOk()
            ->assertJsonPath('ui.free_mode_experience.enabled', true)
            ->assertJsonPath('ui.free_mode_experience.mock.allowed_view', 'full');

        $this->postJson("/student-api/mock-tests/{$fullMock->id}/start")
            ->assertCreated();

        $this->postJson("/student-api/mock-tests/{$subjectMock->id}/start")
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan');
    }

    public function test_mock_and_practice_both_feed_category_progress_and_coverage_gap(): void
    {
        Carbon::setTestNow('2026-05-15 09:00:00');

        [$exam, $subject, $masterA, $masterB, $categoryA1, , $categoryB1] = $this->buildBasicTaxonomy();
        $mockQuestion = $this->createTaxonomyQuestion($categoryA1, 'Mock-based category question', 'A', 'hard');
        $practiceQuestion = $this->createTaxonomyQuestion($categoryB1, 'Practice-based category question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Coverage Full Mock', 'full', [$mockQuestion], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->actingAs($user);

        $attempt = $this->postJson("/student-api/mock-tests/{$mock->id}/start")->json();
        $wrongOption = collect($attempt['answers'][0]['question']['options'])->firstWhere('option_key', 'B');
        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $attempt['answers'][0]['id'],
            'selected_option_id' => $wrongOption['id'],
            'time_spent_seconds' => 44,
        ])->assertOk();
        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/submit")->assertOk();

        $mockAttemptModel = \App\Models\TaxonomyMockAttempt::query()->findOrFail($attempt['id']);
        $mockAttemptModel->forceFill([
            'created_at' => now()->subDays(8),
            'updated_at' => now()->subDays(8),
            'submitted_at' => now()->subDays(8),
        ])->save();

        $practice = $this->postJson('/student-api/practice-sessions', [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'topic_id' => $masterB->id,
            'mode' => 'subject',
            'question_count' => 1,
            'taxonomy_question_ids' => [$practiceQuestion->id],
        ]);
        $practice->assertCreated();
        $session = $practice->json();
        $correctOption = collect($session['session_questions'][0]['question']['options'])->firstWhere('option_key', 'A');

        $this->postJson("/student-api/practice-sessions/{$session['id']}/answer", [
            'session_question_id' => $session['session_questions'][0]['id'],
            'selected_option_id' => $correctOption['id'],
            'time_spent_seconds' => 36,
        ])->assertOk();
        $this->postJson("/student-api/practice-sessions/{$session['id']}/complete")->assertOk();

        $sessionModel = \App\Models\TaxonomyPracticeSession::query()->findOrFail($session['id']);
        $sessionModel->forceFill([
            'created_at' => now()->subDays(6),
            'updated_at' => now()->subDays(6),
            'completed_at' => now()->subDays(6),
        ])->save();

        app(TaxonomyCategoryProgressService::class)->sync($user);

        $this->assertDatabaseHas('taxonomy_user_category_progresses', [
            'user_id' => $user->id,
            'taxonomy_category_topic_id' => $categoryA1->id,
            'mock_questions_practiced' => 1,
        ]);

        $this->assertDatabaseHas('taxonomy_user_category_progresses', [
            'user_id' => $user->id,
            'taxonomy_category_topic_id' => $categoryB1->id,
            'practice_questions_practiced' => 1,
        ]);

        $coverageGap = app(TaxonomyCoverageGapService::class)->getCoverageGap($user, $subject->id);
        $this->assertNotEmpty($coverageGap['top_categories']);
        $this->assertContains($coverageGap['top_categories'][0]['category_id'], [$categoryA1->id, $categoryB1->id]);

        $payload = app(TaxonomyCoverageGapService::class)->buildPracticePayload($user, $coverageGap, $subject->id);
        $this->assertNotNull($payload);
        $this->assertNotEmpty($payload['taxonomy_question_ids']);

        Carbon::setTestNow();
    }

    public function test_bootstrap_prioritizes_last_paused_full_mock_then_first_unattempted_then_last_completed(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $question = $this->createTaxonomyQuestion($categoryA1, 'Priority mock question', 'A', 'medium');
        $mock01 = $this->createTaxonomyMock($exam, 'Mock 01', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $mock02 = $this->createTaxonomyMock($exam, 'Mock 02', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $mock03 = $this->createTaxonomyMock($exam, 'Mock 03', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock01->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 72,
            'accuracy' => 72.0,
            'correct_count' => 18,
            'wrong_count' => 7,
            'skipped_count' => 0,
            'time_spent_seconds' => 3200,
            'started_at' => now()->subDays(5),
            'submitted_at' => now()->subDays(4),
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(4),
        ]);

        TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock03->id,
            'user_id' => $user->id,
            'status' => 'paused',
            'score' => 0,
            'accuracy' => 0,
            'correct_count' => 0,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'time_spent_seconds' => 900,
            'started_at' => now()->subMinutes(8),
            'paused_at' => now()->subMinutes(3),
            'created_at' => now()->subMinutes(8),
            'updated_at' => now()->subMinutes(3),
        ]);

        $this->actingAs($user);

        $this->getJson('/student-api/bootstrap')
            ->assertOk()
            ->assertJsonPath('ui.mock_center.full_mocks.0.title', 'Mock 03')
            ->assertJsonPath('ui.mock_center.full_mocks.0.action_type', 'resume_mock')
            ->assertJsonPath('ui.mock_center.full_mocks.1.title', 'Mock 02')
            ->assertJsonPath('ui.mock_center.full_mocks.1.action_type', 'mock')
            ->assertJsonPath('ui.mock_center.full_mocks.2.title', 'Mock 01')
            ->assertJsonPath('ui.mock_center.full_mocks.2.action_type', 'submitted_mock')
            ->assertJsonPath('ui.home.banners.0.title', 'Mock 03');
    }

    public function test_bootstrap_uses_first_unattempted_then_latest_completed_when_no_paused_full_mock_exists(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $question = $this->createTaxonomyQuestion($categoryA1, 'Fallback mock question', 'A', 'medium');
        $mock01 = $this->createTaxonomyMock($exam, 'Mock 01', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $mock02 = $this->createTaxonomyMock($exam, 'Mock 02', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $mock03 = $this->createTaxonomyMock($exam, 'Mock 03', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock01->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 64,
            'accuracy' => 64.0,
            'correct_count' => 16,
            'wrong_count' => 9,
            'skipped_count' => 0,
            'time_spent_seconds' => 3300,
            'started_at' => now()->subDays(7),
            'submitted_at' => now()->subDays(6),
            'created_at' => now()->subDays(7),
            'updated_at' => now()->subDays(6),
        ]);

        TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock03->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 78,
            'accuracy' => 78.0,
            'correct_count' => 19,
            'wrong_count' => 6,
            'skipped_count' => 0,
            'time_spent_seconds' => 3400,
            'started_at' => now()->subDays(3),
            'submitted_at' => now()->subDays(2),
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(2),
        ]);

        $this->actingAs($user);

        $this->getJson('/student-api/bootstrap')
            ->assertOk()
            ->assertJsonPath('ui.mock_center.full_mocks.0.title', 'Mock 02')
            ->assertJsonPath('ui.mock_center.full_mocks.0.action_type', 'mock')
            ->assertJsonPath('ui.mock_center.full_mocks.1.title', 'Mock 03')
            ->assertJsonPath('ui.mock_center.full_mocks.1.action_type', 'submitted_mock')
            ->assertJsonPath('ui.mock_center.full_mocks.2.title', 'Mock 01')
            ->assertJsonPath('ui.home.banners.0.title', 'Mock 02');
    }

    protected function buildBasicTaxonomy(): array
    {
        Exam::query()->create([
            'name' => 'Taxonomy Exam',
            'slug' => 'taxonomy-exam',
            'code' => 'TXEXAM',
            'status' => 'active',
        ]);

        $exam = TaxonomyExam::query()->create([
            'name' => 'Taxonomy Exam',
            'slug' => 'taxonomy-exam',
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Mathematics',
            'slug' => 'mathematics',
            'is_active' => true,
        ]);

        $masterA = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Number System',
            'slug' => 'number-system',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $masterB = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Profit and Loss',
            'slug' => 'profit-loss',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $categoryA1 = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterA->id,
            'name' => 'HCF',
            'slug' => 'hcf',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $categoryA2 = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterA->id,
            'name' => 'LCM',
            'slug' => 'lcm',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $categoryB1 = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterB->id,
            'name' => 'Basic P&L',
            'slug' => 'basic-pl',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$exam, $subject, $masterA, $masterB, $categoryA1, $categoryA2, $categoryB1];
    }

    protected function buildSingleMasterTaxonomy(): array
    {
        Exam::query()->create([
            'name' => 'Single Master Exam',
            'slug' => 'single-master-exam',
            'code' => 'SMEXAM',
            'status' => 'active',
        ]);

        [$exam, $subject, $masterA, $masterB, $categoryA1] = [
            TaxonomyExam::query()->create([
                'name' => 'Single Master Exam',
                'slug' => 'single-master-exam',
                'is_active' => true,
            ]),
            null,
            null,
            null,
            null,
        ];

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Reasoning',
            'slug' => 'reasoning',
            'is_active' => true,
        ]);

        $masterA = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Analogy',
            'slug' => 'analogy',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $masterB = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Series',
            'slug' => 'series',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $categoryA1 = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterA->id,
            'name' => 'Direct Analogy',
            'slug' => 'direct-analogy',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$exam, $subject, $masterA, $masterB, $categoryA1];
    }

    protected function createTaxonomyQuestion(
        TaxonomyCategoryTopic $category,
        string $questionText,
        string $correctOption = 'A',
        string $difficulty = 'medium'
    ): TaxonomyQuestion {
        return TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'Q-'.TaxonomyQuestion::query()->count().'-'.(string) Str::uuid(),
            'question_text' => $questionText,
            'language' => 'english',
            'difficulty' => $difficulty,
            'source_name' => 'Test Source',
            'payload' => [
                'question_text_en' => $questionText,
                'question_text_hi' => '',
                'option_a_en' => 'Option A',
                'option_b_en' => 'Option B',
                'option_c_en' => 'Option C',
                'option_d_en' => 'Option D',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'correct_option' => $correctOption,
                'explanation_en' => 'Explanation',
                'explanation_hi' => '',
            ],
            'is_active' => true,
        ]);
    }

    protected function createTaxonomyMock(
        TaxonomyExam $exam,
        string $name,
        string $mockType,
        array $questions,
        array $summary = []
    ): TaxonomyMock {
        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => $name,
            'slug' => Str::slug($name).'-'.TaxonomyMock::query()->count(),
            'mock_type' => $mockType,
            'total_questions' => count($questions),
            'duration_minutes' => 10,
            'order_mode' => 'random',
            'comment' => null,
            'builder_payload' => [
                'mock_type' => $mockType,
                'subjects' => [[
                    'subject_id' => $summary['primary_subject_id'] ?? null,
                    'subject_name' => $summary['primary_subject_name'] ?? null,
                    'question_count' => count($questions),
                    'masters' => [[
                        'master_topic_id' => $summary['primary_master_topic_id'] ?? null,
                        'question_count' => count($questions),
                    ]],
                ]],
            ],
            'summary_payload' => $summary,
            'is_active' => true,
        ]);

        foreach (array_values($questions) as $index => $question) {
            TaxonomyMockQuestion::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'taxonomy_question_id' => $question->id,
                'position' => $index + 1,
                'selection_meta' => [],
            ]);
        }

        return $mock;
    }
}
