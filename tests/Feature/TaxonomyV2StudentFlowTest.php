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
use App\Models\TaxonomyPracticeSession;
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
        config()->set('coverage_gap.revision_readiness.min_questions', 1);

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
        config()->set('coverage_gap.revision_readiness.min_questions', 3);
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

    public function test_mentor_hero_uses_ten_weighted_questions_for_top_weak_master_topic(): void
    {
        [$exam, $subject, $masterA, $masterB, $categoryA1, $categoryA2, $categoryB1] = $this->buildBasicTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        foreach (range(1, 7) as $index) {
            $this->createTaxonomyQuestion($categoryA1, 'A1 weighted question '.$index, 'A', 'medium');
        }

        foreach (range(1, 5) as $index) {
            $this->createTaxonomyQuestion($categoryA2, 'A2 weighted question '.$index, 'A', 'medium');
        }

        foreach (range(1, 5) as $index) {
            $this->createTaxonomyQuestion($categoryB1, 'B1 weighted question '.$index, 'A', 'medium');
        }

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
            'preferred_language' => 'english',
        ]);

        $this->createCategoryWeakness($user, $categoryA1, 82, 90, 18);
        $this->createCategoryWeakness($user, $categoryA2, 48, 36, 10);
        $this->createCategoryWeakness($user, $categoryB1, 34, 20, 8);
        $this->createMasterWeakness($user, $masterA, 81, 2, 2, 1.0);
        $this->createMasterWeakness($user, $masterB, 44, 1, 1, 1.0);

        $this->actingAs($user);

        $response = $this->getJson('/student-api/bootstrap')->assertOk();
        $hero = $response->json('ui.mentor.hero');

        $this->assertSame($masterA->name, $hero['topic']);
        $this->assertSame(10, (int) data_get($hero, 'payload.question_count'));
        $this->assertCount(10, data_get($hero, 'payload.taxonomy_question_ids', []));

        $allocations = collect(data_get($hero, 'payload.mentor.category_allocations', []));
        $a1Allocation = (int) ($allocations->firstWhere('category_topic_id', $categoryA1->id)['planned_questions'] ?? 0);
        $a2Allocation = (int) ($allocations->firstWhere('category_topic_id', $categoryA2->id)['planned_questions'] ?? 0);

        $this->assertSame(10, (int) $allocations->sum('planned_questions'));
        $this->assertGreaterThan($a2Allocation, $a1Allocation);
    }

    public function test_mentor_hero_rotates_to_next_weak_topic_after_qualified_top_weak_recovery(): void
    {
        [$exam, $subject, $masterA, $masterB, $categoryA1, $categoryA2, $categoryB1] = $this->buildBasicTaxonomy();
        $masterC = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Geometry',
            'slug' => 'geometry',
            'sort_order' => 3,
            'is_active' => true,
        ]);
        $categoryC1 = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterC->id,
            'name' => 'Triangles',
            'slug' => 'triangles',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        foreach (range(1, 10) as $index) {
            $this->createTaxonomyQuestion($categoryA1, 'A1 recovery question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryA2, 'A2 recovery question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryB1, 'B1 recovery question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryC1, 'C1 recovery question '.$index, 'A', 'medium');
        }

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->createCategoryWeakness($user, $categoryA1, 82, 90, 18);
        $this->createCategoryWeakness($user, $categoryA2, 58, 46, 12);
        $this->createCategoryWeakness($user, $categoryB1, 51, 44, 10);
        $this->createCategoryWeakness($user, $categoryC1, 47, 38, 9);
        $this->createMasterWeakness($user, $masterA, 82, 2, 2, 1.0);
        $this->createMasterWeakness($user, $masterB, 64, 1, 1, 1.0);
        $this->createMasterWeakness($user, $masterC, 56, 1, 1, 1.0);

        TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $masterA->id,
            'mode' => 'mentor_weak_topic',
            'difficulty' => null,
            'status' => 'completed',
            'question_count' => 10,
            'answered_count' => 8,
            'correct_count' => 5,
            'wrong_count' => 3,
            'skipped_count' => 2,
            'time_spent_seconds' => 320,
            'timed' => false,
            'started_at' => now()->subDay()->subMinutes(8),
            'completed_at' => now()->subDay(),
            'meta' => [
                'mentor' => [
                    'kind' => 'weakest_master_topic',
                    'master_topic_id' => $masterA->id,
                ],
            ],
        ]);

        $this->actingAs($user);

        $response = $this->getJson('/student-api/bootstrap')->assertOk();
        $hero = $response->json('ui.mentor.hero');

        $this->assertSame($masterB->name, $hero['topic']);
        $this->assertSame('Next Weak Area', $hero['tag']);
        $this->assertStringContainsString($masterA->name, (string) $hero['reason']);
    }

    public function test_mentor_hero_returns_to_top_weak_topic_after_two_alternate_recovery_sets_without_validation(): void
    {
        [$exam, $subject, $masterA, $masterB, $categoryA1, $categoryA2, $categoryB1] = $this->buildBasicTaxonomy();
        $masterC = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Geometry',
            'slug' => 'geometry',
            'sort_order' => 3,
            'is_active' => true,
        ]);
        $categoryC1 = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterC->id,
            'name' => 'Triangles',
            'slug' => 'triangles',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        foreach (range(1, 10) as $index) {
            $this->createTaxonomyQuestion($categoryA1, 'A1 return question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryA2, 'A2 return question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryB1, 'B1 return question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryC1, 'C1 return question '.$index, 'A', 'medium');
        }

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->createCategoryWeakness($user, $categoryA1, 82, 90, 18);
        $this->createCategoryWeakness($user, $categoryA2, 58, 46, 12);
        $this->createCategoryWeakness($user, $categoryB1, 51, 44, 10);
        $this->createCategoryWeakness($user, $categoryC1, 47, 38, 9);
        $this->createMasterWeakness($user, $masterA, 82, 2, 2, 1.0);
        $this->createMasterWeakness($user, $masterB, 64, 1, 1, 1.0);
        $this->createMasterWeakness($user, $masterC, 56, 1, 1, 1.0);

        foreach ([
            [$masterA->id, now()->subDays(3), 5],
            [$masterB->id, now()->subDays(2), 6],
            [$masterC->id, now()->subDay(), 7],
        ] as [$masterTopicId, $completedAt, $correctCount]) {
            TaxonomyPracticeSession::query()->create([
                'user_id' => $user->id,
                'taxonomy_exam_id' => $exam->id,
                'taxonomy_subject_id' => $subject->id,
                'taxonomy_master_topic_id' => $masterTopicId,
                'mode' => 'mentor_weak_topic',
                'difficulty' => null,
                'status' => 'completed',
                'question_count' => 10,
                'answered_count' => 8,
                'correct_count' => $correctCount,
                'wrong_count' => 8 - $correctCount,
                'skipped_count' => 2,
                'time_spent_seconds' => 320,
                'timed' => false,
                'started_at' => $completedAt->copy()->subMinutes(8),
                'completed_at' => $completedAt,
                'meta' => [
                    'mentor' => [
                        'kind' => 'weakest_master_topic',
                        'master_topic_id' => $masterTopicId,
                    ],
                ],
            ]);
        }

        $this->actingAs($user);

        $response = $this->getJson('/student-api/bootstrap')->assertOk();
        $hero = $response->json('ui.mentor.hero');

        $this->assertSame($masterA->name, $hero['topic']);
        $this->assertSame('Still Highest Priority', $hero['tag']);
    }

    public function test_mentor_hero_identified_progress_starts_at_zero_with_caption(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');
        $this->createTaxonomyQuestion($categoryA1, 'Recovery intro question', 'A', 'medium');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->createCategoryWeakness($user, $categoryA1, 80, 82, 12);
        $this->createMasterWeakness($user, $masterA, 82, 1, 1, 1.0);

        $this->actingAs($user);

        $hero = $this->getJson('/student-api/bootstrap')
            ->assertOk()
            ->json('ui.mentor.hero');

        $this->assertSame(0, $hero['progress']);
        $this->assertSame('0%', $hero['progress_display']);
        $this->assertSame('Start your recovery', $hero['progress_caption']);
        $this->assertSame('identified', $hero['progress_state']);
    }

    public function test_mentor_hero_single_qualified_recovery_session_caps_progress_at_sixty(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');
        $this->createTaxonomyQuestion($categoryA1, 'Perfect recovery question', 'A', 'medium');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->createCategoryWeakness($user, $categoryA1, 80, 82, 12);
        $this->createMasterWeakness($user, $masterA, 82, 1, 1, 1.0);

        TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $masterA->id,
            'mode' => 'mentor_weak_topic',
            'difficulty' => null,
            'status' => 'completed',
            'question_count' => 10,
            'answered_count' => 10,
            'correct_count' => 10,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'time_spent_seconds' => 450,
            'timed' => false,
            'started_at' => now()->subHour()->subMinutes(8),
            'completed_at' => now()->subHour(),
            'meta' => [
                'mentor' => [
                    'kind' => 'weakest_master_topic',
                    'master_topic_id' => $masterA->id,
                    'final_rank' => 82,
                    'anchor_final_rank' => 82,
                ],
            ],
        ]);

        $this->actingAs($user);

        $hero = $this->getJson('/student-api/bootstrap')
            ->assertOk()
            ->json('ui.mentor.hero');

        $this->assertSame(60, $hero['progress']);
        $this->assertSame('60%', $hero['progress_display']);
        $this->assertSame('Recovery Progress (mock to confirm)', $hero['progress_caption']);
        $this->assertSame('awaiting_validation', $hero['progress_state']);
    }

    public function test_mentor_hero_uses_mock_verified_progress_after_validation(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');
        $question = $this->createTaxonomyQuestion($categoryA1, 'Verified progress question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Verified Progress Mock', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->createCategoryWeakness($user, $categoryA1, 32, 60, 10);
        $this->createMasterWeakness($user, $masterA, 30, 1, 1, 1.0);

        TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $masterA->id,
            'mode' => 'mentor_weak_topic',
            'difficulty' => null,
            'status' => 'completed',
            'question_count' => 10,
            'answered_count' => 10,
            'correct_count' => 8,
            'wrong_count' => 2,
            'skipped_count' => 0,
            'time_spent_seconds' => 320,
            'timed' => false,
            'started_at' => now()->subDays(2)->subMinutes(8),
            'completed_at' => now()->subDays(2),
            'meta' => [
                'mentor' => [
                    'kind' => 'weakest_master_topic',
                    'master_topic_id' => $masterA->id,
                    'final_rank' => 80,
                    'anchor_final_rank' => 80,
                ],
            ],
        ]);

        TaxonomyMockAttempt::query()->create([
            'user_id' => $user->id,
            'taxonomy_mock_id' => $mock->id,
            'status' => 'submitted',
            'time_spent_seconds' => 600,
            'correct_count' => 6,
            'wrong_count' => 4,
            'skipped_count' => 0,
            'score' => 24,
            'accuracy' => 60,
            'submitted_at' => now()->subDay(),
            'meta' => [],
        ]);

        $this->actingAs($user);

        $hero = $this->getJson('/student-api/bootstrap')
            ->assertOk()
            ->json('ui.mentor.hero');

        $this->assertSame('verified', $hero['progress_state']);
        $this->assertSame('Mock-Verified Improvement', $hero['progress_caption']);
        $this->assertGreaterThanOrEqual(73, $hero['progress']);
        $this->assertLessThanOrEqual(74, $hero['progress']);
    }

    public function test_hssc_group_d_mock_uses_fixed_scoring_rule_with_unanswered_penalty(): void
    {
        Exam::query()->firstOrCreate(
            ['slug' => 'hssc-group-d'],
            [
                'name' => 'HSSC Group D',
                'code' => 'HSSCGD',
                'status' => 'active',
            ]
        );

        $exam = TaxonomyExam::query()->firstOrCreate(
            ['slug' => 'hssc-group-d'],
            [
                'name' => 'HSSC Group D',
                'is_active' => true,
            ]
        );

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'General Awareness',
            'slug' => 'general-awareness',
            'is_active' => true,
        ]);

        $master = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Static GK',
            'slug' => 'static-gk',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $category = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $master->id,
            'name' => 'India',
            'slug' => 'india',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $q1 = $this->createTaxonomyQuestion($category, 'Q1', 'A', 'easy');
        $q2 = $this->createTaxonomyQuestion($category, 'Q2', 'A', 'easy');
        $q3 = $this->createTaxonomyQuestion($category, 'Q3', 'A', 'easy');
        $mock = $this->createTaxonomyMock($exam, 'HSSC GD Mock', 'full', [$q1, $q2, $q3], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $master->id,
        ]);

        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->actingAs($user);

        $attempt = $this->postJson("/student-api/mock-tests/{$mock->id}/start")->assertCreated()->json();

        $this->assertSame(1.0, (float) data_get($attempt, 'instruction_snapshot.mark_per_question'));
        $this->assertSame(0.0, (float) data_get($attempt, 'instruction_snapshot.negative_mark'));
        $this->assertSame(1.0, (float) data_get($attempt, 'instruction_snapshot.unselected_penalty'));

        $correctOption = collect($attempt['answers'][0]['question']['options'])->firstWhere('option_key', 'A');
        $wrongOption = collect($attempt['answers'][1]['question']['options'])->firstWhere('option_key', 'B');

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $attempt['answers'][0]['id'],
            'selected_option_id' => $correctOption['id'],
            'time_spent_seconds' => 30,
        ])->assertOk();

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $attempt['answers'][1]['id'],
            'selected_option_id' => $wrongOption['id'],
            'time_spent_seconds' => 30,
        ])->assertOk();

        $submitted = $this->postJson("/student-api/mock-attempts/{$attempt['id']}/submit")->assertOk()->json();

        $this->assertSame(1, $submitted['correct_count']);
        $this->assertSame(1, $submitted['wrong_count']);
        $this->assertSame(1, $submitted['skipped_count']);
        $this->assertSame(0, $submitted['score']);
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

    protected function createCategoryWeakness(
        User $user,
        TaxonomyCategoryTopic $category,
        float $globalWeakness,
        float $finalRank,
        int $questionsSeen
    ): TaxonomyUserCategoryGlobalWeakness {
        return TaxonomyUserCategoryGlobalWeakness::query()->create([
            'user_id' => $user->id,
            'taxonomy_category_topic_id' => $category->id,
            'global_weakness' => $globalWeakness,
            'normalized_weakness' => $globalWeakness,
            'evidence' => 0.8,
            'recency' => 0.9,
            'final_rank' => $finalRank,
            'total_questions_seen' => $questionsSeen,
            'observation_count' => max(1, (int) ceil($questionsSeen / 2)),
            'meta' => [],
        ]);
    }

    protected function createMasterWeakness(
        User $user,
        TaxonomyMasterTopic $master,
        float $weaknessIndex,
        int $touchedCategories,
        int $totalCategories,
        float $coverageRatio
    ): TaxonomyUserMasterTopicWeakness {
        return TaxonomyUserMasterTopicWeakness::query()->create([
            'user_id' => $user->id,
            'taxonomy_subject_id' => $master->taxonomy_subject_id,
            'taxonomy_master_topic_id' => $master->id,
            'weakness_index' => $weaknessIndex,
            'touched_categories_count' => $touchedCategories,
            'total_categories_count' => $totalCategories,
            'coverage_ratio' => $coverageRatio,
            'meta' => [],
        ]);
    }
}
