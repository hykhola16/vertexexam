<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\MarketingAsset;
use App\Models\PlanAccessRule;
use App\Models\TaxonomyCategoryPerformance;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyPracticeSessionQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserCategoryProgress;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\TaxonomySubject;
use App\Models\UserActivityLog;
use App\Models\User;
use App\Services\HomeBannerService;
use App\Services\TaxonomyCategoryProgressService;
use App\Services\TaxonomyCoverageGapService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class TaxonomyStudentFlowTest extends TestCase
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

    public function test_old_admin_mock_route_redirects_to_the_taxonomy_builder(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.mocks.index'))
            ->assertRedirect(route('admin.taxonomy.mocks.index'));
    }

    public function test_old_taxonomy_workspace_urls_redirect_to_the_new_taxonomy_path(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get('/admin/taxonomy-v2/mocks?type=full')
            ->assertRedirect('/admin/taxonomy/mocks?type=full');
    }

    public function test_premium_user_can_complete_a_taxonomy_mock_and_get_master_topic_analysis_everywhere(): void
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

        TaxonomyMockAttempt::query()
            ->whereKey($attempt['id'])
            ->update(['started_at' => now()->subMinutes(10)->subSeconds(5)]);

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

    public function test_mock_answers_still_save_when_insight_tracking_column_is_not_available(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $question = $this->createTaxonomyQuestion($categoryA1, 'Schema drift mock question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Schema Drift Mock', 'full', [$question], [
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

        $attempt = $this->postJson("/student-api/mock-tests/{$mock->id}/start")
            ->assertCreated()
            ->json();

        $schema = Schema::getFacadeRoot();
        Schema::shouldReceive('hasColumn')
            ->andReturnUsing(static function (string $table, string $column) use ($schema): bool {
                return $table === 'taxonomy_mock_attempts' && $column === 'insight_tracking'
                    ? false
                    : $schema->hasColumn($table, $column);
            });
        TaxonomyMockAttempt::flushInsightTrackingColumnCache();

        $answer = $attempt['answers'][0];
        $correctOption = collect($answer['question']['options'])->firstWhere('option_key', 'A');

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answer['id'],
            'selected_option_id' => $correctOption['id'],
            'time_spent_seconds' => 45,
        ])->assertOk()
            ->assertJsonPath('answers.0.selected_option_id', $correctOption['id']);
    }

    public function test_trial_user_stays_locked_until_a_full_or_pyq_mock_is_submitted_with_ten_minutes_spent_then_mentor_unlocks(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $q1 = $this->createTaxonomyQuestion($categoryA1, 'Trial question', 'A', 'hard');
        $mock = $this->createTaxonomyMock($exam, 'Trial Full Mock', 'full', [$q1], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $pyqMock = $this->createTaxonomyMock($exam, 'Trial PYQ Mock', 'pyq', [$q1], [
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
            ->assertJsonPath('ui.trial_experience.diagnostic_card.id', $mock->id)
            ->assertJsonPath('ui.trial_experience.mentor_lock.subtitle', 'Mentor unlocks after you submit one Full, Expert, or PYQ Mock with at least 10 minutes spent in that test.');

        $start = $this->postJson("/student-api/mock-tests/{$mock->id}/start")->assertCreated();
        $attempt = $start->json();
        $start->assertJsonPath('submit_lock.required', true)
            ->assertJsonPath('submit_lock.minimum_seconds', 600);
        $correctOption = collect($attempt['answers'][0]['question']['options'])->firstWhere('option_key', 'A');

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $attempt['answers'][0]['id'],
            'selected_option_id' => $correctOption['id'],
            'time_spent_seconds' => 40,
        ])->assertOk();

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors('attempt');

        $stillLocked = $this->getJson('/student-api/bootstrap');
        $stillLocked->assertOk()
            ->assertJsonPath('ui.trial_experience.mentor_locked', true);

        $pyqStart = $this->postJson("/student-api/mock-tests/{$pyqMock->id}/start")->assertCreated();
        $pyqAttempt = $pyqStart->json();
        $pyqCorrectOption = collect($pyqAttempt['answers'][0]['question']['options'])->firstWhere('option_key', 'A');

        $this->postJson("/student-api/mock-attempts/{$pyqAttempt['id']}/answer", [
            'answer_id' => $pyqAttempt['answers'][0]['id'],
            'selected_option_id' => $pyqCorrectOption['id'],
            'time_spent_seconds' => 120,
        ])->assertOk();

        TaxonomyMockAttempt::query()
            ->whereKey($pyqAttempt['id'])
            ->update(['started_at' => now()->subMinutes(10)->subSeconds(5)]);

        $this->postJson("/student-api/mock-attempts/{$pyqAttempt['id']}/submit")->assertOk();

        $after = $this->getJson('/student-api/bootstrap');
        $after->assertOk()
            ->assertJsonPath('ui.trial_experience.mentor_locked', false)
            ->assertJsonPath('ui.mentor.hero.topic', $masterA->name);
    }

    public function test_full_mock_manual_submit_stays_locked_before_ten_minutes_but_forced_submit_allows_auto_submission_paths(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $question = $this->createTaxonomyQuestion($categoryA1, 'Force submit question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Auto Submit Full Mock', 'full', [$question], [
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

        $attempt = $this->postJson("/student-api/mock-tests/{$mock->id}/start")->assertCreated()->json();

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors('attempt');

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/submit", [
            'force' => true,
        ])->assertOk()
            ->assertJsonPath('status', 'submitted');
    }

    public function test_expired_trial_free_user_can_start_only_the_full_taxonomy_mock_and_free_mode_bootstrap_is_enabled(): void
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
            ->assertJsonPath('ui.free_mode_experience.mock.allowed_view', 'full')
            ->assertJsonPath('ui.home.banners.0.title', 'Free Full Mock')
            ->assertJsonPath('ui.home.banners.0.action_type', 'mock')
            ->assertJsonPath('ui.home.banners.0.payload.mock_id', $fullMock->id);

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
        TaxonomyMockAttempt::query()
            ->whereKey($attempt['id'])
            ->update(['started_at' => now()->subMinutes(10)->subSeconds(5)]);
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

    public function test_managed_home_banner_for_locked_trial_users_is_sanitized_to_the_diagnostic_mock_action(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $question = $this->createTaxonomyQuestion($categoryA1, 'Locked banner question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Locked Trial Mock', 'full', [$question], [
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

        MarketingAsset::query()->create([
            'asset_type' => HomeBannerService::ASSET_TYPE,
            'title' => 'Unsafe Locked Banner',
            'slug' => 'unsafe-locked-banner',
            'subtitle' => 'This should never bypass the diagnostic gate.',
            'is_active' => true,
            'payload' => [
                'cta_label' => 'Open Practice',
                'action_type' => 'practice',
                'action_payload' => ['mode' => 'mixed', 'question_count' => 25],
                'required_states' => ['mentor_locked'],
                'priority' => 999,
                'display_order' => 1,
            ],
        ]);

        $this->actingAs($user);

        $this->getJson('/student-api/bootstrap')
            ->assertOk()
            ->assertJsonPath('ui.home.banners.0.title', 'Unsafe Locked Banner')
            ->assertJsonPath('ui.home.banners.0.action_type', 'mock')
            ->assertJsonPath('ui.home.banners.0.payload.mock_id', $mock->id);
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
            ->assertJsonPath('ui.mock_center.full_mocks.0.title', 'Mock 01')
            ->assertJsonPath('ui.mock_center.full_mocks.0.action_type', 'submitted_mock')
            ->assertJsonPath('ui.mock_center.full_mocks.1.title', 'Mock 02')
            ->assertJsonPath('ui.mock_center.full_mocks.1.action_type', 'mock')
            ->assertJsonPath('ui.mock_center.full_mocks.2.title', 'Mock 03')
            ->assertJsonPath('ui.mock_center.full_mocks.2.action_type', 'resume_mock')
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
            ->assertJsonPath('ui.mock_center.full_mocks.0.title', 'Mock 01')
            ->assertJsonPath('ui.mock_center.full_mocks.0.action_type', 'submitted_mock')
            ->assertJsonPath('ui.mock_center.full_mocks.1.title', 'Mock 02')
            ->assertJsonPath('ui.mock_center.full_mocks.1.action_type', 'mock')
            ->assertJsonPath('ui.mock_center.full_mocks.2.title', 'Mock 03')
            ->assertJsonPath('ui.home.banners.0.title', 'Mock 02');
    }

    public function test_mock_center_pyq_mocks_keep_numeric_sequence_regardless_of_state(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $question = $this->createTaxonomyQuestion($categoryA1, 'PYQ sequence question', 'A', 'medium');
        $pyq01 = $this->createTaxonomyMock($exam, 'PYQ Mock 01', 'pyq', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $pyq02 = $this->createTaxonomyMock($exam, 'PYQ Mock 02', 'pyq', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $pyq03 = $this->createTaxonomyMock($exam, 'PYQ Mock 03', 'pyq', [$question], [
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
            'taxonomy_mock_id' => $pyq03->id,
            'user_id' => $user->id,
            'status' => 'paused',
            'score' => 0,
            'accuracy' => 0,
            'correct_count' => 0,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'time_spent_seconds' => 300,
            'started_at' => now()->subHours(2),
            'paused_at' => now()->subHour(),
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHour(),
        ]);

        TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $pyq01->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 42,
            'accuracy' => 42.0,
            'correct_count' => 11,
            'wrong_count' => 14,
            'skipped_count' => 0,
            'time_spent_seconds' => 2200,
            'started_at' => now()->subDays(4),
            'submitted_at' => now()->subDays(3),
            'created_at' => now()->subDays(4),
            'updated_at' => now()->subDays(3),
        ]);

        $this->actingAs($user);

        $this->getJson('/student-api/bootstrap')
            ->assertOk()
            ->assertJsonPath('ui.mock_center.pyq_mocks.0.title', 'PYQ Mock 01')
            ->assertJsonPath('ui.mock_center.pyq_mocks.1.title', 'PYQ Mock 02')
            ->assertJsonPath('ui.mock_center.pyq_mocks.2.title', 'PYQ Mock 03');
    }

    public function test_full_mock_cards_include_default_open_attempt_cards_for_completed_and_resumable_attempts(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $question = $this->createTaxonomyQuestion($categoryA1, 'Attempt card question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Mock Attempt Stack', 'full', [$question], [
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

        $attemptOne = TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 68,
            'accuracy' => 68.0,
            'correct_count' => 17,
            'wrong_count' => 8,
            'skipped_count' => 0,
            'time_spent_seconds' => 3000,
            'started_at' => now()->subDays(2),
            'submitted_at' => now()->subDay(),
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDay(),
        ]);

        $attemptTwo = TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'paused',
            'score' => 0,
            'accuracy' => 0,
            'correct_count' => 0,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'time_spent_seconds' => 900,
            'started_at' => now()->subMinutes(20),
            'paused_at' => now()->subMinutes(5),
            'created_at' => now()->subMinutes(20),
            'updated_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($user);

        $this->getJson('/student-api/bootstrap')
            ->assertOk()
            ->assertJsonPath('ui.mock_center.full_mocks.0.title', 'Mock Attempt Stack')
            ->assertJsonPath('ui.mock_center.full_mocks.0.action_type', 'resume_mock')
            ->assertJsonPath('ui.mock_center.full_mocks.0.attempt_card_count', 2)
            ->assertJsonPath('ui.mock_center.full_mocks.0.attempt_cards.0.id', $attemptOne->id)
            ->assertJsonPath('ui.mock_center.full_mocks.0.attempt_cards.0.attempt_label', 'Attempt 1')
            ->assertJsonPath('ui.mock_center.full_mocks.0.attempt_cards.0.status_label', 'Completed')
            ->assertJsonPath('ui.mock_center.full_mocks.0.attempt_cards.1.id', $attemptTwo->id)
            ->assertJsonPath('ui.mock_center.full_mocks.0.attempt_cards.1.attempt_label', 'Attempt 2')
            ->assertJsonPath('ui.mock_center.full_mocks.0.attempt_cards.1.status_label', 'Resume');
    }

    public function test_mock_center_previous_attempts_include_full_submitted_history(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $question = $this->createTaxonomyQuestion($categoryA1, 'History question', 'A', 'medium');
        $mocks = collect(range(1, 7))->map(function (int $index) use ($exam, $subject, $masterA, $question) {
            return $this->createTaxonomyMock($exam, sprintf('History Mock %02d', $index), 'full', [$question], [
                'primary_subject_id' => $subject->id,
                'primary_master_topic_id' => $masterA->id,
            ]);
        });

        $attemptIds = [];

        $mocks->each(function ($mock, int $index) use ($user, &$attemptIds) {
            $attempt = TaxonomyMockAttempt::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'user_id' => $user->id,
                'status' => 'submitted',
                'score' => 50 + $index,
                'accuracy' => 50 + $index,
                'correct_count' => 10 + $index,
                'wrong_count' => 2,
                'skipped_count' => 0,
                'time_spent_seconds' => 1800,
                'started_at' => now()->subDays(14 - $index),
                'submitted_at' => now()->subDays(7 - $index),
                'created_at' => now()->subDays(14 - $index),
                'updated_at' => now()->subDays(7 - $index),
            ]);

            $attemptIds[] = $attempt->id;
        });

        $this->actingAs($user);

        $response = $this->getJson('/student-api/bootstrap')
            ->assertOk();

        $response
            ->assertJsonCount(7, 'ui.mock_center.previous_attempts')
            ->assertJsonPath('ui.mock_center.previous_attempts.0.id', $attemptIds[6])
            ->assertJsonPath('ui.mock_center.previous_attempts.6.id', $attemptIds[0]);
    }

    public function test_submitted_result_attempt_switcher_exposes_labels_without_embedding_full_attempt_payloads(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $question = $this->createTaxonomyQuestion($categoryA1, 'Switcher question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Switcher Mock', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
        ]);

        $attemptIds = [];

        foreach ([55, 61, 73] as $index => $score) {
            $attempt = TaxonomyMockAttempt::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'user_id' => $user->id,
                'status' => 'submitted',
                'score' => $score,
                'accuracy' => $score,
                'correct_count' => 1,
                'wrong_count' => 0,
                'skipped_count' => 0,
                'time_spent_seconds' => 1800 + ($index * 60),
                'started_at' => now()->subDays(5 - $index),
                'submitted_at' => now()->subDays(4 - $index),
                'created_at' => now()->subDays(5 - $index),
                'updated_at' => now()->subDays(4 - $index),
            ]);

            $attemptIds[] = $attempt->id;
        }

        $this->actingAs($user);

        $this->getJson('/api/mock-attempts/'.$attemptIds[2])
            ->assertOk()
            ->assertJsonCount(3, 'attempt_switcher')
            ->assertJsonPath('attempt_switcher.0.label', 'Attempt 1')
            ->assertJsonPath('attempt_switcher.1.label', 'Attempt 2')
            ->assertJsonPath('attempt_switcher.2.label', 'Attempt 3')
            ->assertJsonPath('attempt_switcher.2.active', true)
            ->assertJsonPath('attempt_label', 'Attempt 3')
            ->assertJsonMissingPath('attempt_switch_payloads');
    }

    public function test_mock_attempt_history_trends_compare_only_same_family_and_skip_subject_topic_comparisons(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $question = $this->createTaxonomyQuestion($categoryA1, 'Trend rule question', 'A', 'medium');

        $fullCurrent = $this->createTaxonomyMock($exam, 'Trend Full Current', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $fullPreviousA = $this->createTaxonomyMock($exam, 'Trend Full Previous A', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $fullPreviousB = $this->createTaxonomyMock($exam, 'Trend Full Previous B', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $pyqCurrent = $this->createTaxonomyMock($exam, 'Trend PYQ Current', 'pyq', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $pyqPreviousA = $this->createTaxonomyMock($exam, 'Trend PYQ Previous A', 'pyq', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $pyqPreviousB = $this->createTaxonomyMock($exam, 'Trend PYQ Previous B', 'pyq', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $subjectCurrent = $this->createTaxonomyMock($exam, 'Trend Subject Current', 'subject', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $subjectPrevious = $this->createTaxonomyMock($exam, 'Trend Subject Previous', 'subject', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $topicCurrent = $this->createTaxonomyMock($exam, 'Trend Topic Current', 'topic', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $topicPrevious = $this->createTaxonomyMock($exam, 'Trend Topic Previous', 'topic', [$question], [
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

        $makeAttempt = function (TaxonomyMock $mock, int $accuracy, string $submittedAt) use ($user): TaxonomyMockAttempt {
            $submittedAtCarbon = Carbon::parse($submittedAt);

            return TaxonomyMockAttempt::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'user_id' => $user->id,
                'status' => 'submitted',
                'score' => $accuracy,
                'accuracy' => $accuracy,
                'correct_count' => $accuracy,
                'wrong_count' => 0,
                'skipped_count' => 0,
                'time_spent_seconds' => 1200,
                'started_at' => $submittedAtCarbon->copy()->subMinutes(20),
                'submitted_at' => $submittedAtCarbon,
                'created_at' => $submittedAtCarbon->copy()->subMinutes(20),
                'updated_at' => $submittedAtCarbon,
            ]);
        };

        $makeAttempt($fullCurrent, 68, '2026-05-10 12:00:00');
        $makeAttempt($pyqCurrent, 72, '2026-05-10 11:00:00');
        $makeAttempt($subjectCurrent, 55, '2026-05-10 10:00:00');
        $makeAttempt($topicCurrent, 58, '2026-05-10 09:00:00');
        $makeAttempt($pyqPreviousA, 70, '2026-05-10 08:00:00');
        $makeAttempt($pyqPreviousB, 68, '2026-05-10 07:00:00');
        $makeAttempt($subjectPrevious, 40, '2026-05-10 06:00:00');
        $makeAttempt($topicPrevious, 42, '2026-05-10 05:00:00');
        $makeAttempt($fullPreviousA, 67, '2026-05-10 04:00:00');
        $makeAttempt($fullPreviousB, 65, '2026-05-10 03:00:00');

        $service = app(\App\Services\StudentDashboardService::class);
        $method = new \ReflectionMethod($service, 'buildMockAttemptHistory');
        $method->setAccessible(true);
        $history = collect($method->invoke($service, $user, $exam, null, false));

        $fullRow = $history->firstWhere('title', 'Trend Full Current');
        $pyqRow = $history->firstWhere('title', 'Trend PYQ Current');
        $subjectRow = $history->firstWhere('title', 'Trend Subject Current');
        $topicRow = $history->firstWhere('title', 'Trend Topic Current');

        $this->assertNotNull($fullRow);
        $this->assertSame('Stable', data_get($fullRow, 'trend'));
        $this->assertSame('recent_average', data_get($fullRow, 'trend_payload.basis'));

        $this->assertNotNull($pyqRow);
        $this->assertSame('Stable', data_get($pyqRow, 'trend'));
        $this->assertSame('recent_average', data_get($pyqRow, 'trend_payload.basis'));

        $this->assertNotNull($subjectRow);
        $this->assertSame('Completed', data_get($subjectRow, 'trend'));
        $this->assertSame('non_comparable_type', data_get($subjectRow, 'trend_payload.basis'));

        $this->assertNotNull($topicRow);
        $this->assertSame('Completed', data_get($topicRow, 'trend'));
        $this->assertSame('non_comparable_type', data_get($topicRow, 'trend_payload.basis'));
    }

    public function test_practice_sessions_can_be_scoped_by_multiple_master_topics(): void
    {
        [$exam, $subject, $masterA, $masterB, $categoryA1, $categoryA2, $categoryB1] = $this->buildBasicTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        $questionA1 = $this->createTaxonomyQuestion($categoryA1, 'Master A question 1', 'A', 'medium');
        $questionA2 = $this->createTaxonomyQuestion($categoryA2, 'Master A question 2', 'A', 'medium');
        $questionB1 = $this->createTaxonomyQuestion($categoryB1, 'Master B question 1', 'A', 'medium');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->actingAs($user);

        $response = $this->postJson('/api/practice-sessions', [
            'exam_id' => $exam->id,
            'mode' => 'mock_result_weak_topics',
            'question_count' => 10,
            'taxonomy_master_topic_ids' => [$masterA->id],
        ])->assertCreated();

        $questionIds = collect($response->json('session_questions'))->pluck('question_id')->all();

        $this->assertContains($questionA1->id, $questionIds);
        $this->assertContains($questionA2->id, $questionIds);
        $this->assertNotContains($questionB1->id, $questionIds);
    }

    public function test_submitted_attempt_payloads_keep_attempt_specific_selected_options_and_time_spent(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $question = $this->createTaxonomyQuestion($categoryA1, 'Attempt specific payload question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Attempt Payload Mock', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
        ]);

        $attemptOne = TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 0,
            'accuracy' => 0,
            'correct_count' => 0,
            'wrong_count' => 1,
            'skipped_count' => 0,
            'time_spent_seconds' => 900,
            'started_at' => now()->subDays(2),
            'submitted_at' => now()->subDays(2),
        ]);

        $attemptTwo = TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 0,
            'accuracy' => 0,
            'correct_count' => 0,
            'wrong_count' => 1,
            'skipped_count' => 0,
            'time_spent_seconds' => 960,
            'started_at' => now()->subDay(),
            'submitted_at' => now()->subDay(),
        ]);

        TaxonomyMockAttemptAnswer::query()->create([
            'taxonomy_mock_attempt_id' => $attemptOne->id,
            'taxonomy_question_id' => $question->id,
            'selected_option_key' => 'B',
            'is_correct' => false,
            'time_spent_seconds' => 31,
            'position' => 1,
        ]);

        TaxonomyMockAttemptAnswer::query()->create([
            'taxonomy_mock_attempt_id' => $attemptTwo->id,
            'taxonomy_question_id' => $question->id,
            'selected_option_key' => 'C',
            'is_correct' => false,
            'time_spent_seconds' => 47,
            'position' => 1,
        ]);

        $this->actingAs($user);

        $responseOne = $this->getJson('/api/mock-attempts/'.$attemptOne->id)
            ->assertOk();

        $responseTwo = $this->getJson('/api/mock-attempts/'.$attemptTwo->id)
            ->assertOk();

        $selectedOne = $responseOne->json('answers.0.selected_option_id');
        $selectedTwo = $responseTwo->json('answers.0.selected_option_id');

        $this->assertNotSame($selectedOne, $selectedTwo);
        $responseOne->assertJsonPath('answers.0.time_spent_seconds', 31);
        $responseTwo->assertJsonPath('answers.0.time_spent_seconds', 47);
        $responseOne->assertJsonPath('attempt_label', 'Attempt 1');
        $responseTwo->assertJsonPath('attempt_label', 'Attempt 2');
    }

    public function test_bootstrap_overview_and_subjects_only_use_the_selected_exam_context(): void
    {
        [$examA, $subjectA, $masterA, , $categoryA1] = $this->buildBasicTaxonomy();
        $questionA = $this->createTaxonomyQuestion($categoryA1, 'Exam A question', 'A', 'medium');
        $mockA = $this->createTaxonomyMock($examA, 'Exam A Mock', 'full', [$questionA], [
            'primary_subject_id' => $subjectA->id,
            'primary_master_topic_id' => $masterA->id,
        ]);

        Exam::query()->create([
            'name' => 'Haryana Police',
            'slug' => 'haryana-police',
            'code' => 'HP',
            'status' => 'active',
        ]);

        $examB = TaxonomyExam::query()->create([
            'name' => 'Haryana Police',
            'slug' => 'haryana-police',
            'is_active' => true,
        ]);

        $subjectB = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $examB->id,
            'name' => 'General Knowledge',
            'slug' => 'general-knowledge',
            'is_active' => true,
        ]);

        $masterB = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subjectB->id,
            'name' => 'Polity',
            'slug' => 'polity',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $categoryB = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterB->id,
            'name' => 'Constitution',
            'slug' => 'constitution',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $questionB = $this->createTaxonomyQuestion($categoryB, 'Exam B question', 'A', 'medium');
        $mockB = $this->createTaxonomyMock($examB, 'Exam B Mock', 'full', [$questionB], [
            'primary_subject_id' => $subjectB->id,
            'primary_master_topic_id' => $masterB->id,
        ]);

        $selectedLegacyExamId = Exam::query()->where('slug', $examB->slug)->value('id');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $selectedLegacyExamId,
        ]);

        $attemptA = TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mockA->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 100,
            'accuracy' => 100.0,
            'correct_count' => 1,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'time_spent_seconds' => 600,
            'started_at' => now()->subDays(3),
            'submitted_at' => now()->subDays(3),
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);

        TaxonomyMockAttemptAnswer::query()->create([
            'taxonomy_mock_attempt_id' => $attemptA->id,
            'taxonomy_question_id' => $questionA->id,
            'selected_option_key' => 'A',
            'is_correct' => true,
            'time_spent_seconds' => 45,
            'position' => 1,
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);

        $attemptB = TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mockB->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 0,
            'accuracy' => 0.0,
            'correct_count' => 0,
            'wrong_count' => 1,
            'skipped_count' => 0,
            'time_spent_seconds' => 600,
            'started_at' => now()->subDay(),
            'submitted_at' => now()->subDay(),
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        TaxonomyMockAttemptAnswer::query()->create([
            'taxonomy_mock_attempt_id' => $attemptB->id,
            'taxonomy_question_id' => $questionB->id,
            'selected_option_key' => 'B',
            'is_correct' => false,
            'time_spent_seconds' => 45,
            'position' => 1,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $this->actingAs($user)
            ->getJson('/student-api/bootstrap')
            ->assertOk()
            ->assertJsonPath('catalog.exam_id', $examB->id)
            ->assertJsonPath('user.selected_exam', $examB->name)
            ->assertJsonPath('overview.accuracy', 0)
            ->assertJsonPath('overview.mock_average', 0)
            ->assertJsonPath('overview.recent_mock_average', 0)
            ->assertJsonPath('subjects.0.name', $subjectB->name);
    }

    public function test_bootstrap_starts_fresh_users_with_zero_readiness_and_one_day_streak(): void
    {
        [$exam, $subject] = $this->buildBasicTaxonomy();
        $legacyExamId = (int) Exam::query()->where('slug', $exam->slug)->value('id');

        $user = User::factory()->create([
            'selected_exam_id' => $legacyExamId,
            'created_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson('/api/student/bootstrap')
            ->assertOk()
            ->assertJsonPath('readiness.score', 0)
            ->assertJsonPath('readiness.band', 'Foundation Mode')
            ->assertJsonPath('overview.streak', 1);
    }

    public function test_bootstrap_uses_login_based_daily_streak_from_activity_logs(): void
    {
        Carbon::setTestNow('2026-05-10 09:00:00');

        [$exam] = $this->buildBasicTaxonomy();
        $legacyExamId = (int) Exam::query()->where('slug', $exam->slug)->value('id');

        $user = User::factory()->create([
            'selected_exam_id' => $legacyExamId,
            'created_at' => now()->subDays(10),
        ]);

        UserActivityLog::query()->insert([
            [
                'user_id' => $user->id,
                'action' => 'daily_seen',
                'payload' => null,
                'created_at' => now()->subDay(),
                'updated_at' => now()->subDay(),
            ],
            [
                'user_id' => $user->id,
                'action' => 'daily_seen',
                'payload' => null,
                'created_at' => now()->subDays(2),
                'updated_at' => now()->subDays(2),
            ],
        ]);

        TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'mode' => 'subject',
            'status' => 'completed',
            'question_count' => 10,
            'answered_count' => 10,
            'correct_count' => 10,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'time_spent_seconds' => 600,
            'started_at' => now()->subDays(6)->subMinutes(10),
            'completed_at' => now()->subDays(6),
            'created_at' => now()->subDays(6),
            'updated_at' => now()->subDays(6),
        ]);

        $this->actingAs($user)
            ->getJson('/api/student/bootstrap')
            ->assertOk()
            ->assertJsonPath('overview.streak', 3);

        Carbon::setTestNow();
    }

    public function test_mentor_hero_uses_twenty_weighted_questions_for_top_weak_master_topic(): void
    {
        [$exam, $subject, $masterA, $masterB, $categoryA1, $categoryA2, $categoryB1] = $this->buildBasicTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        foreach (range(1, 12) as $index) {
            $this->createTaxonomyQuestion($categoryA1, 'A1 weighted question '.$index, 'A', 'medium');
        }

        foreach (range(1, 10) as $index) {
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
        $this->assertSame(20, (int) data_get($hero, 'payload.question_count'));
        $this->assertCount(20, data_get($hero, 'payload.taxonomy_question_ids', []));

        $allocations = collect(data_get($hero, 'payload.mentor.category_allocations', []));
        $a1Allocation = (int) ($allocations->firstWhere('category_topic_id', $categoryA1->id)['planned_questions'] ?? 0);
        $a2Allocation = (int) ($allocations->firstWhere('category_topic_id', $categoryA2->id)['planned_questions'] ?? 0);

        $this->assertSame(20, (int) $allocations->sum('planned_questions'));
        $this->assertGreaterThan($a2Allocation, $a1Allocation);
    }

    public function test_top_level_mentor_cards_only_use_the_selected_exam_context(): void
    {
        [$examA, $subjectA, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();

        Exam::query()->create([
            'name' => 'Second Mentor Exam',
            'slug' => 'second-mentor-exam',
            'code' => 'SMEXAM2',
            'status' => 'active',
        ]);

        $examB = TaxonomyExam::query()->create([
            'name' => 'Second Mentor Exam',
            'slug' => 'second-mentor-exam',
            'is_active' => true,
        ]);

        $subjectB = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $examB->id,
            'name' => 'General Science',
            'slug' => 'general-science-second-mentor',
            'is_active' => true,
        ]);

        $masterB = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subjectB->id,
            'name' => 'Biology',
            'slug' => 'biology-second-mentor',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $categoryB1 = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterB->id,
            'name' => 'Cell Structure',
            'slug' => 'cell-structure-second-mentor',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        foreach (range(1, 24) as $index) {
            $this->createTaxonomyQuestion($categoryA1, 'Exam A mentor question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryB1, 'Exam B mentor question '.$index, 'A', 'medium');
        }

        $legacyExamIdB = Exam::query()->where('slug', $examB->slug)->value('id');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamIdB,
            'preferred_language' => 'english',
        ]);

        $this->createCategoryWeakness($user, $categoryA1, 96, 98, 20);
        $this->createMasterWeakness($user, $masterA, 96, 1, 1, 1.0);
        TaxonomyUserCategoryProgress::query()->create([
            'user_id' => $user->id,
            'taxonomy_category_topic_id' => $categoryA1->id,
            'mock_questions_practiced' => 0,
            'practice_questions_practiced' => 10,
            'total_questions_practiced' => 10,
            'last_practice_date' => now()->subDays(5),
        ]);

        $this->createCategoryWeakness($user, $categoryB1, 58, 60, 8);
        $this->createMasterWeakness($user, $masterB, 61, 1, 1, 1.0);

        $response = $this->actingAs($user)
            ->getJson('/student-api/bootstrap')
            ->assertOk();

        $response->assertJsonPath('ui.mentor.hero.topic', $masterB->name);
        $response->assertJsonPath('ui.mentor.hero.payload.topic_id', $masterB->id);
        $response->assertJsonPath('ui.mentor.mini_cards.1.payload', null);
        $response->assertJsonPath('ui.mentor.mini_cards.1.cta', 'No Gaps Yet');

        $discoveryPayload = $response->json('ui.mentor.mini_cards.0.payload');

        $this->assertIsArray($discoveryPayload);
        $this->assertSame([$masterB->id], array_values(array_unique(array_map('intval', $discoveryPayload['taxonomy_master_topic_ids'] ?? []))));
        $this->assertSame([$categoryB1->id], array_values(array_unique(array_map('intval', $discoveryPayload['taxonomy_category_topic_ids'] ?? []))));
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

    public function test_subject_card_hero_uses_subject_scoped_weak_topic_cards(): void
    {
        [$exam, $subject, $masterA, $masterB, $categoryA1, $categoryA2, $categoryB1] = $this->buildBasicTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        foreach (range(1, 10) as $index) {
            $this->createTaxonomyQuestion($categoryA1, 'A1 subject hero question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryA2, 'A2 subject hero question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryB1, 'B1 subject hero question '.$index, 'A', 'medium');
        }

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->createCategoryWeakness($user, $categoryA1, 82, 90, 18);
        $this->createCategoryWeakness($user, $categoryA2, 60, 50, 12);
        $this->createCategoryWeakness($user, $categoryB1, 54, 44, 11);
        $this->createMasterWeakness($user, $masterA, 82, 2, 2, 1.0);
        $this->createMasterWeakness($user, $masterB, 61, 1, 1, 1.0);

        $subjectCard = collect(
            $this->actingAs($user)
                ->getJson('/student-api/bootstrap')
                ->assertOk()
                ->json('ui.mentor.subject_cards')
        )->firstWhere('subject_id', $subject->id);

        $this->assertNotNull($subjectCard);
        $this->assertNotEmpty($subjectCard['hero_cards']);
        $this->assertSame('AI Recommended', data_get($subjectCard, 'hero_cards.0.eyebrow'));
        $this->assertSame($subject->name, data_get($subjectCard, 'hero_cards.0.subject_name'));
        $this->assertSame($masterA->name, data_get($subjectCard, 'hero_cards.0.topic'));
        $this->assertSame('0%', data_get($subjectCard, 'hero_cards.0.progress_display'));
        $this->assertSame('Start your recovery', data_get($subjectCard, 'hero_cards.0.progress_caption'));
        $this->assertSame($masterB->name, data_get($subjectCard, 'hero_cards.1.topic'));
    }

    public function test_subject_card_readiness_starts_at_zero_without_subject_evidence(): void
    {
        [$exam, $subject] = $this->buildSingleMasterTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $subjectCard = collect(
            $this->actingAs($user)
                ->getJson('/student-api/bootstrap')
                ->assertOk()
                ->json('ui.mentor.subject_cards')
        )->firstWhere('subject_id', $subject->id);

        $this->assertNotNull($subjectCard);
        $this->assertSame(0, $subjectCard['readiness']);
    }

    public function test_subject_card_readiness_is_hard_earned_and_not_overstated_by_one_mock(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        $questions = collect(range(1, 10))
            ->map(fn (int $index) => $this->createTaxonomyQuestion($categoryA1, 'Readiness question '.$index, 'A', 'medium'));
        $mock = $this->createTaxonomyMock($exam, 'Single readiness mock', 'full', $questions->all(), [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $attempt = TaxonomyMockAttempt::query()->create([
            'user_id' => $user->id,
            'taxonomy_mock_id' => $mock->id,
            'status' => 'submitted',
            'question_count' => 10,
            'correct_count' => 10,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'accuracy' => 100,
            'score' => 10,
            'time_spent_seconds' => 520,
            'started_at' => now()->subHour(),
            'submitted_at' => now()->subMinutes(45),
        ]);

        $questions->values()->each(function (TaxonomyQuestion $question, int $index) use ($attempt) {
            TaxonomyMockAttemptAnswer::query()->create([
                'taxonomy_mock_attempt_id' => $attempt->id,
                'taxonomy_question_id' => $question->id,
                'selected_option_key' => 'A',
                'is_correct' => true,
                'time_spent_seconds' => 52,
                'position' => $index + 1,
            ]);
        });

        $subjectCard = collect(
            $this->actingAs($user)
                ->getJson('/student-api/bootstrap')
                ->assertOk()
                ->json('ui.mentor.subject_cards')
        )->firstWhere('subject_id', $subject->id);

        $this->assertNotNull($subjectCard);
        $this->assertGreaterThan(0, $subjectCard['readiness']);
        $this->assertLessThanOrEqual(32, $subjectCard['readiness']);
    }

    public function test_subject_card_hero_uses_stateful_primary_recommendation_before_follow_up_weak_topics(): void
    {
        [$exam, $subject, $masterA, $masterB, $categoryA1, $categoryA2, $categoryB1] = $this->buildBasicTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        foreach (range(1, 10) as $index) {
            $this->createTaxonomyQuestion($categoryA1, 'A1 stateful question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryA2, 'A2 stateful question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryB1, 'B1 stateful question '.$index, 'A', 'medium');
        }

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->createCategoryWeakness($user, $categoryA1, 82, 90, 18);
        $this->createCategoryWeakness($user, $categoryA2, 60, 50, 12);
        $this->createCategoryWeakness($user, $categoryB1, 54, 44, 11);
        $this->createMasterWeakness($user, $masterA, 82, 2, 2, 1.0);
        $this->createMasterWeakness($user, $masterB, 61, 1, 1, 1.0);

        TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $masterA->id,
            'mode' => 'mentor_weak_topic',
            'status' => 'completed',
            'question_count' => 10,
            'answered_count' => 8,
            'correct_count' => 6,
            'wrong_count' => 2,
            'skipped_count' => 0,
            'time_spent_seconds' => 240,
            'timed' => false,
            'started_at' => now()->subHours(2),
            'completed_at' => now()->subHour(),
            'meta' => [
                'mentor' => [
                    'kind' => 'weakest_master_topic',
                    'master_topic_id' => $masterA->id,
                ],
            ],
        ]);

        $subjectCard = collect(
            $this->actingAs($user)
                ->getJson('/student-api/bootstrap')
                ->assertOk()
                ->json('ui.mentor.subject_cards')
        )->firstWhere('subject_id', $subject->id);

        $this->assertNotNull($subjectCard);
        $this->assertSame('next_weak_area', $subjectCard['hero_state']);
        $this->assertSame($masterB->name, data_get($subjectCard, 'hero_cards.0.topic'));
        $this->assertSame($masterA->name, data_get($subjectCard, 'hero_cards.1.topic'));
    }

    public function test_subject_card_hero_payload_can_start_practice_session(): void
    {
        [$exam, $subject, $masterA, $masterB, $categoryA1, $categoryA2, $categoryB1] = $this->buildBasicTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');
        $unlockQuestion = $this->createTaxonomyQuestion($categoryA1, 'Unlock mentor mock question', 'A', 'medium');
        $unlockMock = $this->createTaxonomyMock($exam, 'Unlock Mentor Full Mock', 'full', [$unlockQuestion], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);

        foreach (range(1, 10) as $index) {
            $this->createTaxonomyQuestion($categoryA1, 'A1 subject session question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryA2, 'A2 subject session question '.$index, 'A', 'medium');
            $this->createTaxonomyQuestion($categoryB1, 'B1 subject session question '.$index, 'A', 'medium');
        }

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->createCategoryWeakness($user, $categoryA1, 82, 90, 18);
        $this->createCategoryWeakness($user, $categoryA2, 60, 50, 12);
        $this->createCategoryWeakness($user, $categoryB1, 54, 44, 11);
        $this->createMasterWeakness($user, $masterA, 82, 2, 2, 1.0);
        $this->createMasterWeakness($user, $masterB, 61, 1, 1, 1.0);
        $this->createSubmittedMockAttempt(
            $unlockMock,
            $user,
            now()->subHours(2),
            now()->subHour(),
            650
        );

        $subjectCard = collect(
            $this->actingAs($user)
                ->getJson('/student-api/bootstrap')
                ->assertOk()
                ->json('ui.mentor.subject_cards')
        )->firstWhere('subject_id', $subject->id);

        $payload = data_get($subjectCard, 'hero_cards.0.payload');

        $this->assertIsArray($payload);
        $this->assertNotEmpty($payload['taxonomy_question_ids'] ?? []);

        $this->postJson('/api/practice-sessions', $payload)
            ->assertStatus(201)
            ->assertJsonPath('mode', 'mentor_weak_topic')
            ->assertJsonPath('subject_id', $subject->id)
            ->assertJsonPath('topic_id', $masterA->id);
    }

    public function test_mentor_weak_topic_sessions_resume_until_finish_then_create_a_fresh_set(): void
    {
        [$exam, $subject, $masterA, $masterB, $categoryA1] = $this->buildSingleMasterTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');
        $unlockQuestion = $this->createTaxonomyQuestion($categoryA1, 'Unlock resume mentor mock question', 'A', 'medium');
        $unlockMock = $this->createTaxonomyMock($exam, 'Unlock Resume Mentor Mock', 'full', [$unlockQuestion], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);

        $questions = collect(range(1, 24))
            ->map(fn (int $index) => $this->createTaxonomyQuestion($categoryA1, 'Resume question '.$index, 'A', 'medium'));

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
            'preferred_language' => 'english',
        ]);
        $this->createSubmittedMockAttempt(
            $unlockMock,
            $user,
            now()->subHours(3),
            now()->subHours(2),
            700
        );

        $session = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $masterA->id,
            'mode' => 'mentor_weak_topic',
            'status' => 'in_progress',
            'question_count' => 3,
            'answered_count' => 1,
            'correct_count' => 1,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'time_spent_seconds' => 32,
            'timed' => false,
            'started_at' => now()->subMinutes(15),
            'meta' => [
                'language' => 'english',
                'mentor' => [
                    'kind' => 'weakest_master_topic',
                    'master_topic_id' => $masterA->id,
                    'master_topic_name' => $masterA->name,
                    'subject_name' => $subject->name,
                ],
            ],
        ]);

        $questions->take(3)->values()->each(function (TaxonomyQuestion $question, int $index) use ($session) {
            TaxonomyPracticeSessionQuestion::query()->create([
                'taxonomy_practice_session_id' => $session->id,
                'taxonomy_question_id' => $question->id,
                'selected_option_key' => $index === 0 ? 'A' : null,
                'is_correct' => $index === 0 ? true : null,
                'is_skipped' => false,
                'time_spent_seconds' => $index === 0 ? 32 : 0,
                'position' => $index + 1,
            ]);
        });

        $payload = [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'topic_id' => $masterA->id,
            'mode' => 'mentor_weak_topic',
            'question_count' => 20,
            'taxonomy_question_ids' => $questions->pluck('id')->all(),
            'taxonomy_master_topic_ids' => [$masterA->id],
            'language' => 'english',
            'explanation_mode' => 'smart',
            'mentor' => [
                'kind' => 'weakest_master_topic',
                'master_topic_id' => $masterA->id,
                'master_topic_name' => $masterA->name,
                'subject_name' => $subject->name,
            ],
        ];

        $resumed = $this->actingAs($user)
            ->postJson('/api/practice-sessions', $payload)
            ->assertStatus(201);

        $resumedQuestionIds = collect($resumed->json('session_questions'))->pluck('question_id')->all();

        $this->assertSame($session->id, $resumed->json('id'));
        $this->assertSame($questions->take(3)->pluck('id')->all(), $resumedQuestionIds);
        $this->assertSame(
            1,
            TaxonomyPracticeSession::query()
                ->where('user_id', $user->id)
                ->where('mode', 'mentor_weak_topic')
                ->count()
        );

        $this->postJson("/api/practice-sessions/{$session->id}/complete")
            ->assertOk()
            ->assertJsonPath('status', 'completed');

        $fresh = $this->postJson('/api/practice-sessions', $payload)
            ->assertStatus(201);

        $this->assertNotSame($session->id, $fresh->json('id'));
        $this->assertSame('in_progress', $fresh->json('status'));
        $this->assertSame($subject->id, $fresh->json('subject_id'));
        $this->assertSame($masterA->id, $fresh->json('topic_id'));
        $this->assertCount(20, $fresh->json('session_questions'));
        $this->assertSame(
            2,
            TaxonomyPracticeSession::query()
                ->where('user_id', $user->id)
                ->where('mode', 'mentor_weak_topic')
                ->count()
        );
    }

    public function test_locked_premium_user_cannot_start_mentor_practice_session_directly_via_api(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');
        $questions = collect(range(1, 10))
            ->map(fn (int $index) => $this->createTaxonomyQuestion($categoryA1, 'Locked mentor question '.$index, 'A', 'medium'));

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->actingAs($user)
            ->postJson('/api/practice-sessions', [
                'exam_id' => $exam->id,
                'subject_id' => $subject->id,
                'topic_id' => $masterA->id,
                'mode' => 'mentor_weak_topic',
                'question_count' => 10,
                'taxonomy_question_ids' => $questions->pluck('id')->all(),
                'taxonomy_master_topic_ids' => [$masterA->id],
                'language' => 'english',
                'explanation_mode' => 'smart',
                'mentor' => [
                    'kind' => 'weakest_master_topic',
                    'master_topic_id' => $masterA->id,
                    'master_topic_name' => $masterA->name,
                    'subject_name' => $subject->name,
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan')
            ->assertJsonPath('errors.plan.0', 'Complete 1 Full, Expert, or PYQ mock with at least 10 minutes spent to unlock Mentor.');
    }

    public function test_free_user_cannot_start_subject_practice_session_directly_via_api(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');

        foreach (range(1, 12) as $index) {
            $this->createTaxonomyQuestion($categoryA1, 'Free locked subject question '.$index, 'A', 'medium');
        }

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'free',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->actingAs($user)
            ->postJson('/api/practice-sessions', [
                'exam_id' => $exam->id,
                'subject_id' => $subject->id,
                'topic_id' => $masterA->id,
                'mode' => 'subject',
                'question_count' => 10,
                'language' => 'english',
                'explanation_mode' => 'smart',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan')
            ->assertJsonPath('errors.plan.0', 'Free plan currently allows only mixed practice sessions.');
    }

    public function test_hssc_group_d_mock_uses_five_options_with_explicit_not_attempted_and_blank_penalty_scoring(): void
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
        $q4 = $this->createTaxonomyQuestion($category, 'Q4', 'A', 'easy');
        $mock = $this->createTaxonomyMock($exam, 'HSSC GD Mock', 'full', [$q1, $q2, $q3, $q4], [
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
        $this->assertSame(5, (int) data_get($attempt, 'instruction_snapshot.options_per_question'));
        $this->assertSame(105, (int) data_get($attempt, 'instruction_snapshot.duration_minutes'));
        $this->assertCount(5, $attempt['answers'][0]['question']['options']);
        $this->assertSame('E', data_get($attempt, 'answers.0.question.options.4.option_key'));

        $correctOption = collect($attempt['answers'][0]['question']['options'])->firstWhere('option_key', 'A');
        $wrongOption = collect($attempt['answers'][1]['question']['options'])->firstWhere('option_key', 'B');
        $notAttemptedOption = collect($attempt['answers'][2]['question']['options'])->firstWhere('option_key', 'E');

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

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $attempt['answers'][2]['id'],
            'selected_option_id' => $notAttemptedOption['id'],
            'time_spent_seconds' => 30,
        ])->assertOk();

        TaxonomyMockAttempt::query()
            ->whereKey($attempt['id'])
            ->update(['started_at' => now()->subMinutes(10)->subSeconds(5)]);

        $submitted = $this->postJson("/student-api/mock-attempts/{$attempt['id']}/submit")->assertOk()->json();

        $this->assertSame(1, $submitted['correct_count']);
        $this->assertSame(1, $submitted['wrong_count']);
        $this->assertSame(2, $submitted['skipped_count']);
        $this->assertSame(0, $submitted['score']);
        $this->assertSame(50.0, (float) $submitted['accuracy']);
    }

    public function test_custom_mock_scoring_and_duration_can_still_be_used_for_editable_builder_mocks(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $exam->update(['supports_optional_fifth_option' => true]);
        $q1 = $this->createTaxonomyQuestion($categoryA1, 'Custom Q1', 'A', 'easy');
        $q2 = $this->createTaxonomyQuestion($categoryA1, 'Custom Q2', 'A', 'easy');
        $q3 = $this->createTaxonomyQuestion($categoryA1, 'Custom Q3', 'A', 'easy');
        $q4 = $this->createTaxonomyQuestion($categoryA1, 'Custom Q4', 'A', 'easy');
        $mock = $this->createTaxonomyMock($exam, 'Custom Builder Mock', 'full', [$q1, $q2, $q3, $q4], [
            'mark_per_question' => 2.0,
            'negative_mark_enabled' => true,
            'negative_mark' => 1.0,
            'unselected_penalty' => 1.0,
            'scoring_rule' => 'custom_mock_builder',
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterA->id,
        ]);
        $mock->update(['duration_minutes' => 77]);

        $legacyExamId = Exam::query()->where('slug', $exam->slug)->value('id');
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExamId,
        ]);

        $this->actingAs($user);

        $attempt = $this->postJson("/student-api/mock-tests/{$mock->id}/start")->assertCreated()->json();
        $this->assertSame(77, (int) data_get($attempt, 'instruction_snapshot.duration_minutes'));
        $this->assertSame(2.0, (float) data_get($attempt, 'instruction_snapshot.mark_per_question'));
        $this->assertSame(1.0, (float) data_get($attempt, 'instruction_snapshot.negative_mark'));
        $this->assertSame(1.0, (float) data_get($attempt, 'instruction_snapshot.unselected_penalty'));

        $correctOption = collect($attempt['answers'][0]['question']['options'])->firstWhere('option_key', 'A');
        $wrongOption = collect($attempt['answers'][1]['question']['options'])->firstWhere('option_key', 'B');
        $notAttemptedOption = collect($attempt['answers'][2]['question']['options'])->firstWhere('option_key', 'E');

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $attempt['answers'][0]['id'],
            'selected_option_id' => $correctOption['id'],
            'time_spent_seconds' => 25,
        ])->assertOk();

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $attempt['answers'][1]['id'],
            'selected_option_id' => $wrongOption['id'],
            'time_spent_seconds' => 25,
        ])->assertOk();

        $this->postJson("/student-api/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $attempt['answers'][2]['id'],
            'selected_option_id' => $notAttemptedOption['id'],
            'time_spent_seconds' => 25,
        ])->assertOk();

        TaxonomyMockAttempt::query()
            ->whereKey($attempt['id'])
            ->update(['started_at' => now()->subMinutes(12)]);

        $submitted = $this->postJson("/student-api/mock-attempts/{$attempt['id']}/submit")->assertOk()->json();

        $this->assertSame(1, $submitted['correct_count']);
        $this->assertSame(1, $submitted['wrong_count']);
        $this->assertSame(2, $submitted['skipped_count']);
        $this->assertSame(0, $submitted['score']);
        $this->assertSame(50.0, (float) $submitted['accuracy']);
    }

    public function test_mock_attempt_show_and_bootstrap_recompute_accuracy_from_answered_questions_when_stored_value_is_stale(): void
    {
        [$exam, $subject, $masterA, , $categoryA1] = $this->buildSingleMasterTaxonomy();
        $questionOne = $this->createTaxonomyQuestion($categoryA1, 'Accuracy stale Q1', 'A', 'easy');
        $questionTwo = $this->createTaxonomyQuestion($categoryA1, 'Accuracy stale Q2', 'A', 'easy');
        $mock = $this->createTaxonomyMock($exam, 'Accuracy Recompute Mock', 'full', [$questionOne, $questionTwo], [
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

        $attempt = TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 1,
            'accuracy' => 33.0,
            'correct_count' => 1,
            'wrong_count' => 1,
            'skipped_count' => 0,
            'time_spent_seconds' => 120,
            'started_at' => now()->subHour(),
            'submitted_at' => now()->subMinutes(55),
        ]);

        TaxonomyMockAttemptAnswer::query()->create([
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_question_id' => $questionOne->id,
            'selected_option_key' => 'A',
            'is_correct' => true,
            'time_spent_seconds' => 40,
            'position' => 1,
        ]);

        TaxonomyMockAttemptAnswer::query()->create([
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_question_id' => $questionTwo->id,
            'selected_option_key' => 'B',
            'is_correct' => false,
            'time_spent_seconds' => 45,
            'position' => 2,
        ]);

        $this->actingAs($user);

        $this->getJson("/student-api/mock-attempts/{$attempt->id}")
            ->assertOk()
            ->assertJsonPath('accuracy', 50);

        $this->getJson('/student-api/bootstrap')
            ->assertOk()
            ->assertJsonPath('ui.mock_center.full_mocks.0.accuracy', 50);
    }

    public function test_full_mock_result_exposes_strong_topics_and_attempt_scoped_subject_percentiles_without_mixing_attempt_numbers(): void
    {
        [$exam, $mathSubject, $mathMaster, , $mathCategory] = $this->buildSingleMasterTaxonomy();

        $scienceSubject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Science',
            'slug' => 'science',
            'is_active' => true,
        ]);

        $scienceMaster = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $scienceSubject->id,
            'name' => 'Biology',
            'slug' => 'biology',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $scienceCategory = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $scienceMaster->id,
            'name' => 'Cell Biology',
            'slug' => 'cell-biology',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $q1 = $this->createTaxonomyQuestion($mathCategory, 'Math easy 1', 'A', 'easy');
        $q2 = $this->createTaxonomyQuestion($mathCategory, 'Math easy 2', 'A', 'easy');
        $q3 = $this->createTaxonomyQuestion($mathCategory, 'Math hard 1', 'A', 'hard');
        $q4 = $this->createTaxonomyQuestion($scienceCategory, 'Science medium 1', 'A', 'medium');
        $q5 = $this->createTaxonomyQuestion($scienceCategory, 'Science medium 2', 'A', 'medium');
        $q6 = $this->createTaxonomyQuestion($scienceCategory, 'Science hard 1', 'A', 'hard');

        $mock = $this->createTaxonomyMock($exam, 'Smart Insights Mock', 'full', [$q1, $q2, $q3, $q4, $q5, $q6], [
            'primary_subject_id' => $mathSubject->id,
            'primary_master_topic_id' => $mathMaster->id,
        ]);

        $currentUser = User::factory()->create(['role' => 'student', 'status' => 'active', 'plan_type' => 'premium']);
        $peerAttemptOneUser = User::factory()->create(['role' => 'student', 'status' => 'active', 'plan_type' => 'premium']);
        $peerAttemptTwoUser = User::factory()->create(['role' => 'student', 'status' => 'active', 'plan_type' => 'premium']);

        $currentAttemptOne = $this->createSubmittedMockAttempt($mock, $currentUser, now()->subDays(4), now()->subDays(4)->addMinutes(15), 1500);
        $currentAttemptTwo = $this->createSubmittedMockAttempt($mock, $currentUser, now()->subDay(), now()->subDay()->addMinutes(90), 2700);
        $peerOneAttempt = $this->createSubmittedMockAttempt($mock, $peerAttemptOneUser, now()->subDays(2), now()->subDays(2)->addMinutes(60), 2200);
        $peerTwoAttemptOne = $this->createSubmittedMockAttempt($mock, $peerAttemptTwoUser, now()->subDays(3), now()->subDays(3)->addMinutes(45), 2100);
        $peerTwoAttemptTwo = $this->createSubmittedMockAttempt($mock, $peerAttemptTwoUser, now()->subHours(12), now()->subHours(12)->addMinutes(88), 2600);

        $this->seedSubmittedAttemptAnswers($currentAttemptOne, [
            [$q1, 'B', false, 35, false],
            [$q2, 'B', false, 25, false],
            [$q3, 'B', false, 60, false],
            [$q4, 'A', true, 35, false],
            [$q5, 'B', false, 30, false],
            [$q6, 'B', false, 65, false],
        ]);

        $this->seedSubmittedAttemptAnswers($currentAttemptTwo, [
            [$q1, 'A', true, 30, false],
            [$q2, 'B', false, 28, false],
            [$q3, 'A', true, 165, true],
            [$q4, 'A', true, 40, false],
            [$q5, 'A', true, 42, false],
            [$q6, 'A', true, 145, false],
        ]);

        $this->seedSubmittedAttemptAnswers($peerOneAttempt, [
            [$q1, 'A', true, 30, false],
            [$q2, 'A', true, 25, false],
            [$q3, 'A', true, 120, false],
            [$q4, 'A', true, 35, false],
            [$q5, 'A', true, 36, false],
            [$q6, 'A', true, 125, false],
        ]);

        $this->seedSubmittedAttemptAnswers($peerTwoAttemptOne, [
            [$q1, 'B', false, 40, false],
            [$q2, 'A', true, 26, false],
            [$q3, 'B', false, 70, false],
            [$q4, 'A', true, 34, false],
            [$q5, 'B', false, 30, false],
            [$q6, 'B', false, 75, false],
        ]);

        $this->seedSubmittedAttemptAnswers($peerTwoAttemptTwo, [
            [$q1, 'A', true, 29, false],
            [$q2, 'B', false, 27, false],
            [$q3, 'A', true, 150, false],
            [$q4, 'A', true, 39, false],
            [$q5, 'B', false, 35, false],
            [$q6, 'B', false, 120, false],
        ]);

        $this->actingAs($currentUser);

        $response = $this->getJson('/api/mock-attempts/'.$currentAttemptTwo->id)->assertOk();

        $response->assertJsonPath('analysis.ui.strong_topics.0.name', $scienceMaster->name);
        $response->assertJsonPath('analysis.ui.strong_topics.0.strength_tier', 'confirmed');

        $smartInsights = collect($response->json('analysis.ui.smart_insights'));
        $this->assertTrue($smartInsights->pluck('key')->contains('pace_timeline'));
        $this->assertTrue($smartInsights->pluck('key')->contains('subject_percentiles'));
        $this->assertTrue($smartInsights->pluck('key')->contains('marked_questions'));
        $this->assertTrue($smartInsights->pluck('key')->contains('hard_question_time'));
        $this->assertTrue($smartInsights->pluck('key')->contains('easy_question_loss'));

        $subjectInsight = $smartInsights->firstWhere('key', 'subject_percentiles');
        $this->assertNotNull($subjectInsight);

        $mathStanding = collect($subjectInsight['items'] ?? [])->firstWhere('subject_name', $mathSubject->name);
        $scienceStanding = collect($subjectInsight['items'] ?? [])->firstWhere('subject_name', $scienceSubject->name);

        $this->assertNotNull($mathStanding);
        $this->assertNotNull($scienceStanding);
        $this->assertSame(2, (int) ($mathStanding['attempt_number'] ?? 0));
        $this->assertSame(2, (int) ($mathStanding['cohort_size'] ?? 0));
        $this->assertSame(1, (int) ($mathStanding['rank'] ?? 0));
        $this->assertSame(50, (int) ($mathStanding['top_percent'] ?? 0));
        $this->assertSame('rank', $mathStanding['display_mode'] ?? null);
        $this->assertSame($mathSubject->name.' me tum currently 1st ho.', $mathStanding['line'] ?? null);
        $this->assertSame(2, (int) ($scienceStanding['attempt_number'] ?? 0));
        $this->assertSame(2, (int) ($scienceStanding['cohort_size'] ?? 0));
        $this->assertSame(1, (int) ($scienceStanding['rank'] ?? 0));
        $this->assertSame(50, (int) ($scienceStanding['top_percent'] ?? 0));
        $this->assertSame('rank', $scienceStanding['display_mode'] ?? null);
        $this->assertSame('Science me tum currently 1st ho.', $scienceStanding['line'] ?? null);
    }

    public function test_full_mock_smart_insights_use_elapsed_tracking_and_hide_empty_marked_and_hard_sections(): void
    {
        [$exam, $mathSubject, $mathMaster, , $mathCategory] = $this->buildSingleMasterTaxonomy();

        $scienceSubject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Science',
            'slug' => 'science',
            'is_active' => true,
        ]);

        $scienceMaster = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $scienceSubject->id,
            'name' => 'Biology',
            'slug' => 'biology-smart-insight',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $scienceCategory = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $scienceMaster->id,
            'name' => 'Cell Biology',
            'slug' => 'cell-biology-smart-insight',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $q1 = $this->createTaxonomyQuestion($mathCategory, 'Math easy 1', 'A', 'easy');
        $q2 = $this->createTaxonomyQuestion($mathCategory, 'Math hard 1', 'A', 'hard');
        $q3 = $this->createTaxonomyQuestion($scienceCategory, 'Science medium 1', 'A', 'medium');
        $q4 = $this->createTaxonomyQuestion($scienceCategory, 'Science easy 1', 'A', 'easy');

        $mock = $this->createTaxonomyMock($exam, 'Tracked Pace Mock', 'full', [$q1, $q2, $q3, $q4], [
            'primary_subject_id' => $mathSubject->id,
            'primary_master_topic_id' => $mathMaster->id,
        ]);

        $currentUser = User::factory()->create(['role' => 'student', 'status' => 'active', 'plan_type' => 'premium']);
        $peerUser = User::factory()->create(['role' => 'student', 'status' => 'active', 'plan_type' => 'premium']);

        $currentAttempt = $this->createSubmittedMockAttempt($mock, $currentUser, now()->subDay(), now()->subDay()->addMinutes(30), 1800);
        $peerAttempt = $this->createSubmittedMockAttempt($mock, $peerUser, now()->subDay(), now()->subDay()->addMinutes(40), 2400);

        $this->seedSubmittedAttemptAnswers($currentAttempt, [
            [$q1, 'A', true, 45, false],
            [$q2, 'B', false, 80, false],
            [$q3, null, null, 30, false],
            [$q4, null, null, 0, false],
        ]);

        $this->seedSubmittedAttemptAnswers($peerAttempt, [
            [$q1, 'B', false, 50, false],
            [$q2, 'B', false, 88, false],
            [$q3, 'B', false, 30, false],
            [$q4, 'B', false, 18, false],
        ]);

        $this->attachInsightTracking($currentAttempt, [
            1 => [['elapsed' => 300, 'selected_option_key' => 'A', 'marked_for_review' => false, 'time_spent_seconds' => 45]],
            2 => [['elapsed' => 900, 'selected_option_key' => 'B', 'marked_for_review' => false, 'time_spent_seconds' => 80]],
            3 => [['elapsed' => 1500, 'selected_option_key' => null, 'marked_for_review' => false, 'time_spent_seconds' => 30]],
        ]);

        $this->actingAs($currentUser);

        $response = $this->getJson('/api/mock-attempts/'.$currentAttempt->id)->assertOk();

        $smartInsights = collect($response->json('analysis.ui.smart_insights'));
        $this->assertTrue($smartInsights->pluck('key')->contains('pace_timeline'));
        $this->assertTrue($smartInsights->pluck('key')->contains('subject_percentiles'));
        $this->assertTrue($smartInsights->pluck('key')->contains('easy_question_loss'));
        $this->assertFalse($smartInsights->pluck('key')->contains('marked_questions'));
        $this->assertFalse($smartInsights->pluck('key')->contains('hard_question_time'));

        $pace = $smartInsights->firstWhere('key', 'pace_timeline');
        $this->assertSame('single_summary', $pace['variant'] ?? null);
        $this->assertCount(2, $pace['items'] ?? []);
        $this->assertSame('20 min', data_get($pace, 'items.0.label'));
        $this->assertSame(2, (int) data_get($pace, 'items.0.actual_questions'));
        $this->assertSame('30 min', data_get($pace, 'items.1.label'));
        $this->assertSame(3, (int) data_get($pace, 'items.1.actual_questions'));

        $subjectInsight = $smartInsights->firstWhere('key', 'subject_percentiles');
        $this->assertSame('trial_showcase', $subjectInsight['variant'] ?? null);
        $mathStanding = collect($subjectInsight['items'] ?? [])->firstWhere('subject_name', $mathSubject->name);
        $scienceStanding = collect($subjectInsight['items'] ?? [])->firstWhere('subject_name', $scienceSubject->name);

        $this->assertSame('rank', $mathStanding['display_mode'] ?? null);
        $this->assertSame($mathSubject->name.' me tum currently 1st ho.', $mathStanding['line'] ?? null);
        $this->assertSame('rank', $scienceStanding['display_mode'] ?? null);
        $this->assertSame('Science me tum currently 2nd ho.', $scienceStanding['line'] ?? null);
    }

    public function test_hssc_group_d_full_mock_one_uses_single_summary_pace_timeline(): void
    {
        [$exam, $subject, $masterTopic, , $category] = $this->buildSingleMasterTaxonomy();

        $questions = [
            $this->createTaxonomyQuestion($category, 'Question 1', 'A', 'easy'),
            $this->createTaxonomyQuestion($category, 'Question 2', 'A', 'medium'),
            $this->createTaxonomyQuestion($category, 'Question 3', 'A', 'medium'),
            $this->createTaxonomyQuestion($category, 'Question 4', 'A', 'hard'),
        ];

        $mock = $this->createTaxonomyMock($exam, 'HSSC GROUP D FULL MOCK 1', 'full', $questions, [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
        ]);

        $attempt = $this->createSubmittedMockAttempt(
            $mock,
            $user,
            now()->subDay(),
            now()->subDay()->addMinutes(35),
            35 * 60
        );

        $this->seedSubmittedAttemptAnswers($attempt, [
            [$questions[0], 'A', true, 45, false],
            [$questions[1], 'A', true, 45, false],
            [$questions[2], 'A', true, 45, false],
            [$questions[3], 'A', true, 45, false],
        ]);

        $this->attachInsightTracking($attempt, [
            1 => [['elapsed' => 600, 'selected_option_key' => 'A', 'marked_for_review' => false, 'time_spent_seconds' => 45]],
            2 => [['elapsed' => 1200, 'selected_option_key' => 'A', 'marked_for_review' => false, 'time_spent_seconds' => 45]],
            3 => [['elapsed' => 1800, 'selected_option_key' => 'A', 'marked_for_review' => false, 'time_spent_seconds' => 45]],
            4 => [['elapsed' => 2100, 'selected_option_key' => 'A', 'marked_for_review' => false, 'time_spent_seconds' => 45]],
        ]);

        $payload = app(\App\Services\MockService::class)->load($attempt->fresh());
        $pace = collect($payload['analysis']['ui']['smart_insights'] ?? [])->firstWhere('key', 'pace_timeline');

        $this->assertNotNull($pace);
        $this->assertSame('single_summary', $pace['variant'] ?? null);
        $this->assertSame(105 * 60, (int) ($pace['total_duration_seconds'] ?? 0));
        $this->assertCount(2, $pace['items'] ?? []);
        $this->assertSame('20 min', data_get($pace, 'items.0.label'));
        $this->assertSame(20 * 60, (int) data_get($pace, 'items.0.checkpoint_seconds'));
        $this->assertSame(2, (int) data_get($pace, 'items.0.actual_questions'));
        $this->assertSame('35 min', data_get($pace, 'items.1.label'));
        $this->assertSame(35 * 60, (int) data_get($pace, 'items.1.checkpoint_seconds'));
        $this->assertSame(4, (int) data_get($pace, 'items.1.actual_questions'));
        $this->assertSame([
            '20 min tak 2 questions hue.',
            '35 min tak 4 questions hue.',
        ], data_get($pace, 'lines'));
    }

    public function test_hssc_group_d_full_mock_one_uses_trial_subject_standing_showcase_with_real_subject_metrics(): void
    {
        [$exam, $mathSubject, $mathMaster, , $mathCategory] = $this->buildSingleMasterTaxonomy();

        $scienceSubject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Science',
            'slug' => 'science',
            'is_active' => true,
        ]);

        $scienceMaster = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $scienceSubject->id,
            'name' => 'Biology',
            'slug' => 'biology',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $scienceCategory = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $scienceMaster->id,
            'name' => 'Cell Biology',
            'slug' => 'cell-biology',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $q1 = $this->createTaxonomyQuestion($mathCategory, 'Math 1', 'A', 'easy');
        $q2 = $this->createTaxonomyQuestion($mathCategory, 'Math 2', 'A', 'medium');
        $q3 = $this->createTaxonomyQuestion($scienceCategory, 'Science 1', 'A', 'medium');
        $q4 = $this->createTaxonomyQuestion($scienceCategory, 'Science 2', 'A', 'hard');

        $mock = $this->createTaxonomyMock($exam, 'HSSC GROUP D FULL MOCK 1', 'full', [$q1, $q2, $q3, $q4], [
            'primary_subject_id' => $mathSubject->id,
            'primary_master_topic_id' => $mathMaster->id,
        ]);

        $currentUser = User::factory()->create(['role' => 'student', 'status' => 'active', 'plan_type' => 'premium']);
        $peerUser = User::factory()->create(['role' => 'student', 'status' => 'active', 'plan_type' => 'premium']);

        $currentAttempt = $this->createSubmittedMockAttempt($mock, $currentUser, now()->subDay(), now()->subDay()->addMinutes(35), 35 * 60);
        $peerAttempt = $this->createSubmittedMockAttempt($mock, $peerUser, now()->subHours(20), now()->subHours(20)->addMinutes(40), 40 * 60);

        $this->seedSubmittedAttemptAnswers($currentAttempt, [
            [$q1, 'A', true, 60, false],
            [$q2, 'A', true, 70, false],
            [$q3, 'A', true, 80, false],
            [$q4, 'B', false, 90, false],
        ]);

        $this->seedSubmittedAttemptAnswers($peerAttempt, [
            [$q1, 'A', true, 50, false],
            [$q2, 'B', false, 55, false],
            [$q3, 'A', true, 85, false],
            [$q4, 'A', true, 95, false],
        ]);

        $payload = app(\App\Services\MockService::class)->load($currentAttempt->fresh());
        $subjectStanding = collect($payload['analysis']['ui']['smart_insights'] ?? [])->firstWhere('key', 'subject_percentiles');

        $this->assertNotNull($subjectStanding);
        $this->assertSame('trial_showcase', $subjectStanding['variant'] ?? null);
        $this->assertSame('Your performance by subject in this mock', $subjectStanding['subtitle'] ?? null);
        $this->assertSame('2/2 ready', $subjectStanding['badge_text'] ?? null);
        $this->assertSame(1, (int) data_get($subjectStanding, 'summary.first_place_count'));

        $mathStanding = collect($subjectStanding['items'] ?? [])->firstWhere('subject_name', $mathSubject->name);
        $scienceStanding = collect($subjectStanding['items'] ?? [])->firstWhere('subject_name', $scienceSubject->name);

        $this->assertSame(2, (int) ($mathStanding['correct_questions'] ?? 0));
        $this->assertSame(2, (int) ($mathStanding['total_questions'] ?? 0));
        $this->assertSame(2.0, (float) ($mathStanding['correct_marks'] ?? 0));
        $this->assertSame(2.0, (float) ($mathStanding['total_marks'] ?? 0));
        $this->assertSame(130, (int) ($mathStanding['time_spent_seconds'] ?? 0));
        $this->assertSame(1, (int) ($mathStanding['rank'] ?? 0));
        $this->assertSame(2, (int) ($mathStanding['cohort_size'] ?? 0));

        $this->assertSame(1, (int) ($scienceStanding['correct_questions'] ?? 0));
        $this->assertSame(2, (int) ($scienceStanding['total_questions'] ?? 0));
        $this->assertSame(1.0, (float) ($scienceStanding['correct_marks'] ?? 0));
        $this->assertSame(2.0, (float) ($scienceStanding['total_marks'] ?? 0));
        $this->assertSame(170, (int) ($scienceStanding['time_spent_seconds'] ?? 0));
        $this->assertSame(2, (int) ($scienceStanding['rank'] ?? 0));
        $this->assertSame(2, (int) ($scienceStanding['cohort_size'] ?? 0));
    }

    public function test_pyq_mock_result_uses_expanded_pace_and_subject_showcase_variants(): void
    {
        [$exam, $subject, $masterTopic, , $category] = $this->buildSingleMasterTaxonomy();

        $questions = [
            $this->createTaxonomyQuestion($category, 'PYQ Question 1', 'A', 'easy'),
            $this->createTaxonomyQuestion($category, 'PYQ Question 2', 'A', 'medium'),
            $this->createTaxonomyQuestion($category, 'PYQ Question 3', 'A', 'hard'),
        ];

        $mock = $this->createTaxonomyMock($exam, 'Historic PYQ Mock', 'pyq', $questions, [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);

        $currentUser = User::factory()->create(['role' => 'student', 'status' => 'active', 'plan_type' => 'premium']);
        $peerUser = User::factory()->create(['role' => 'student', 'status' => 'active', 'plan_type' => 'premium']);

        $currentAttempt = $this->createSubmittedMockAttempt($mock, $currentUser, now()->subDay(), now()->subDay()->addMinutes(18), 18 * 60);
        $peerAttempt = $this->createSubmittedMockAttempt($mock, $peerUser, now()->subHours(12), now()->subHours(12)->addMinutes(26), 26 * 60);

        $this->seedSubmittedAttemptAnswers($currentAttempt, [
            [$questions[0], 'A', true, 40, false],
            [$questions[1], 'A', true, 45, false],
            [$questions[2], 'B', false, 50, false],
        ]);

        $this->seedSubmittedAttemptAnswers($peerAttempt, [
            [$questions[0], 'A', true, 35, false],
            [$questions[1], 'B', false, 42, false],
            [$questions[2], 'B', false, 55, false],
        ]);

        $this->attachInsightTracking($currentAttempt, [
            1 => [['elapsed' => 300, 'selected_option_key' => 'A', 'marked_for_review' => false, 'time_spent_seconds' => 40]],
            2 => [['elapsed' => 720, 'selected_option_key' => 'A', 'marked_for_review' => false, 'time_spent_seconds' => 45]],
            3 => [['elapsed' => 1080, 'selected_option_key' => 'B', 'marked_for_review' => false, 'time_spent_seconds' => 50]],
        ]);

        $payload = app(\App\Services\MockService::class)->load($currentAttempt->fresh());
        $smartInsights = collect($payload['analysis']['ui']['smart_insights'] ?? []);

        $pace = $smartInsights->firstWhere('key', 'pace_timeline');
        $subjectStanding = $smartInsights->firstWhere('key', 'subject_percentiles');

        $this->assertSame('single_summary', $pace['variant'] ?? null);
        $this->assertCount(1, $pace['items'] ?? []);
        $this->assertSame('10 min', data_get($pace, 'items.0.label'));
        $this->assertSame(1, (int) data_get($pace, 'items.0.actual_questions'));

        $this->assertSame('trial_showcase', $subjectStanding['variant'] ?? null);
        $this->assertSame(2.0, (float) data_get($subjectStanding, 'items.0.correct_marks'));
        $this->assertSame(3.0, (float) data_get($subjectStanding, 'items.0.total_marks'));
    }

    public function test_regular_full_mock_result_uses_expanded_pace_and_subject_showcase_variants(): void
    {
        [$exam, $subject, $masterTopic, , $category] = $this->buildSingleMasterTaxonomy();

        $questions = [
            $this->createTaxonomyQuestion($category, 'Full Question 1', 'A', 'easy'),
            $this->createTaxonomyQuestion($category, 'Full Question 2', 'A', 'medium'),
            $this->createTaxonomyQuestion($category, 'Full Question 3', 'A', 'hard'),
        ];

        $mock = $this->createTaxonomyMock($exam, 'Regular Full Mock', 'full', $questions, [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);

        $currentUser = User::factory()->create(['role' => 'student', 'status' => 'active', 'plan_type' => 'premium']);
        $peerUser = User::factory()->create(['role' => 'student', 'status' => 'active', 'plan_type' => 'premium']);

        $currentAttempt = $this->createSubmittedMockAttempt($mock, $currentUser, now()->subDay(), now()->subDay()->addMinutes(32), 32 * 60);
        $peerAttempt = $this->createSubmittedMockAttempt($mock, $peerUser, now()->subHours(10), now()->subHours(10)->addMinutes(41), 41 * 60);

        $this->seedSubmittedAttemptAnswers($currentAttempt, [
            [$questions[0], 'A', true, 50, false],
            [$questions[1], 'A', true, 55, false],
            [$questions[2], 'B', false, 60, false],
        ]);

        $this->seedSubmittedAttemptAnswers($peerAttempt, [
            [$questions[0], 'A', true, 44, false],
            [$questions[1], 'B', false, 48, false],
            [$questions[2], 'B', false, 70, false],
        ]);

        $this->attachInsightTracking($currentAttempt, [
            1 => [['elapsed' => 600, 'selected_option_key' => 'A', 'marked_for_review' => false, 'time_spent_seconds' => 50]],
            2 => [['elapsed' => 1200, 'selected_option_key' => 'A', 'marked_for_review' => false, 'time_spent_seconds' => 55]],
            3 => [['elapsed' => 1920, 'selected_option_key' => 'B', 'marked_for_review' => false, 'time_spent_seconds' => 60]],
        ]);

        $payload = app(\App\Services\MockService::class)->load($currentAttempt->fresh());
        $smartInsights = collect($payload['analysis']['ui']['smart_insights'] ?? []);

        $pace = $smartInsights->firstWhere('key', 'pace_timeline');
        $subjectStanding = $smartInsights->firstWhere('key', 'subject_percentiles');

        $this->assertSame('single_summary', $pace['variant'] ?? null);
        $this->assertCount(2, $pace['items'] ?? []);
        $this->assertSame('20 min', data_get($pace, 'items.0.label'));
        $this->assertSame('32 min', data_get($pace, 'items.1.label'));

        $this->assertSame('trial_showcase', $subjectStanding['variant'] ?? null);
        $this->assertSame(2.0, (float) data_get($subjectStanding, 'items.0.correct_marks'));
        $this->assertSame(3.0, (float) data_get($subjectStanding, 'items.0.total_marks'));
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
            'duration_minutes' => $mockType === 'full' ? 105 : 10,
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

    protected function createSubmittedMockAttempt(
        TaxonomyMock $mock,
        User $user,
        Carbon $startedAt,
        Carbon $submittedAt,
        int $timeSpentSeconds
    ): TaxonomyMockAttempt {
        return TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 0,
            'accuracy' => 0,
            'correct_count' => 0,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'time_spent_seconds' => $timeSpentSeconds,
            'started_at' => $startedAt,
            'submitted_at' => $submittedAt,
            'created_at' => $submittedAt,
            'updated_at' => $submittedAt,
        ]);
    }

    protected function seedSubmittedAttemptAnswers(TaxonomyMockAttempt $attempt, array $rows): void
    {
        foreach (array_values($rows) as $index => [$question, $selectedOptionKey, $isCorrect, $timeSpentSeconds, $marked]) {
            TaxonomyMockAttemptAnswer::query()->create([
                'taxonomy_mock_attempt_id' => $attempt->id,
                'taxonomy_question_id' => $question->id,
                'selected_option_key' => $selectedOptionKey,
                'is_correct' => $isCorrect,
                'is_marked_for_review' => $marked,
                'time_spent_seconds' => $timeSpentSeconds,
                'position' => $index + 1,
                'created_at' => $attempt->submitted_at,
                'updated_at' => $attempt->submitted_at,
            ]);
        }
    }

    protected function attachInsightTracking(TaxonomyMockAttempt $attempt, array $eventsByPosition): void
    {
        $tracking = ['answers' => []];

        foreach ($attempt->answers()->orderBy('position')->get() as $answer) {
            $events = collect($eventsByPosition[$answer->position] ?? [])
                ->map(function (array $event) {
                    return [
                        'elapsed' => (int) ($event['elapsed'] ?? 0),
                        'selected_option_key' => $event['selected_option_key'] ?? null,
                        'has_selection' => array_key_exists('selected_option_key', $event) && $event['selected_option_key'] !== null,
                        'marked_for_review' => (bool) ($event['marked_for_review'] ?? false),
                        'time_spent_seconds' => (int) ($event['time_spent_seconds'] ?? 0),
                    ];
                })
                ->values()
                ->all();

            if (empty($events)) {
                continue;
            }

            $firstAnswered = collect($events)
                ->first(fn (array $event) => ($event['selected_option_key'] ?? null) !== null);

            $tracking['answers'][(string) $answer->id] = [
                'answer_id' => $answer->id,
                'position' => $answer->position,
                'first_saved_elapsed' => (int) ($events[0]['elapsed'] ?? 0),
                'last_saved_elapsed' => (int) ($events[array_key_last($events)]['elapsed'] ?? 0),
                'first_answered_elapsed' => $firstAnswered ? (int) ($firstAnswered['elapsed'] ?? 0) : null,
                'events' => $events,
            ];
        }

        $attempt->update(['insight_tracking' => $tracking]);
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
