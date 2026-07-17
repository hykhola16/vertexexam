<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\PlanAccessRule;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyPracticeSessionQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomyRevisionItem;
use App\Models\TaxonomySubject;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\User;
use App\Services\StudentDashboardService;
use App\Services\TaxonomyMentorPracticeService;
use App\Services\TaxonomyRevisionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Tests\TestCase;

class V1QuestionSelectionPhaseBTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_first_mentor_weak_topic_session_preserves_curated_ids_and_order(): void
    {
        [$user, $exam, $subject, $master, $category] = $this->buildMentorWeakTopicFixture('mentor-first');
        $questions = collect(range(1, 24))
            ->map(fn (int $index) => $this->createTaxonomyQuestion($category, 'Mentor first question '.$index));

        $orderedIds = $questions->pluck('id')->reverse()->values()->all();

        $response = $this->actingAs($user)
            ->postJson('/api/practice-sessions', $this->mentorPayload($exam, $subject, $master, $orderedIds))
            ->assertStatus(201);

        $this->assertSame(array_slice($orderedIds, 0, 20), collect($response->json('session_questions'))->pluck('question_id')->all());
        $this->assertSame(20, $response->json('question_count'));
    }

    public function test_in_progress_mentor_weak_topic_session_resumes_existing_order_without_creating_new_session(): void
    {
        [$user, $exam, $subject, $master, $category] = $this->buildMentorWeakTopicFixture('mentor-resume');
        $questions = collect(range(1, 12))
            ->map(fn (int $index) => $this->createTaxonomyQuestion($category, 'Mentor resume question '.$index));

        $session = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mentor_weak_topic',
            'status' => 'in_progress',
            'question_count' => 3,
            'answered_count' => 1,
            'correct_count' => 1,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'time_spent_seconds' => 30,
            'timed' => false,
            'started_at' => now()->subMinutes(15),
            'meta' => [
                'language' => 'english',
                'mentor' => [
                    'kind' => 'weakest_master_topic',
                    'master_topic_id' => $master->id,
                    'master_topic_name' => $master->name,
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
                'time_spent_seconds' => $index === 0 ? 30 : 0,
                'position' => $index + 1,
            ]);
        });

        $response = $this->actingAs($user)
            ->postJson('/api/practice-sessions', $this->mentorPayload($exam, $subject, $master, $questions->pluck('id')->all()))
            ->assertStatus(201);

        $this->assertSame($session->id, $response->json('id'));
        $this->assertSame($questions->take(3)->pluck('id')->all(), collect($response->json('session_questions'))->pluck('question_id')->all());
        $this->assertSame(
            1,
            TaxonomyPracticeSession::query()
                ->where('user_id', $user->id)
                ->where('mode', 'mentor_weak_topic')
                ->count()
        );
    }

    public function test_completed_mentor_weak_topic_session_regenerates_exact_curated_ids_and_reuses_old_questions_only_as_fallback(): void
    {
        [$user, $exam, $subject, $master, $category] = $this->buildMentorWeakTopicFixture('mentor-regenerate');
        $questions = collect(range(1, 24))
            ->map(fn (int $index) => $this->createTaxonomyQuestion($category, 'Mentor regenerate question '.$index));

        $this->seedWeaknessRow($user, $master, $category, 88, 92, 12);
        $originalIds = $questions->take(20)->pluck('id')->all();

        $completedSession = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mentor_weak_topic',
            'status' => 'completed',
            'question_count' => 20,
            'answered_count' => 20,
            'correct_count' => 7,
            'wrong_count' => 13,
            'skipped_count' => 0,
            'time_spent_seconds' => 300,
            'timed' => false,
            'started_at' => now()->subDay()->subMinutes(10),
            'completed_at' => now()->subDay(),
            'meta' => [
                'language' => 'english',
                'mentor' => [
                    'kind' => 'weakest_master_topic',
                    'master_topic_id' => $master->id,
                    'master_topic_name' => $master->name,
                    'subject_name' => $subject->name,
                ],
            ],
        ]);

        foreach ($questions->take(20)->values() as $index => $question) {
            TaxonomyPracticeSessionQuestion::query()->create([
                'taxonomy_practice_session_id' => $completedSession->id,
                'taxonomy_question_id' => $question->id,
                'selected_option_key' => 'A',
                'is_correct' => true,
                'is_skipped' => false,
                'time_spent_seconds' => 30,
                'position' => $index + 1,
            ]);
        }

        $expectedPayload = app(TaxonomyMentorPracticeService::class)
            ->weakTopicPayloadForMaster($user, $master->id, $subject->id, 20);

        $response = $this->actingAs($user)
            ->postJson('/api/practice-sessions', $this->mentorPayload($exam, $subject, $master, $originalIds))
            ->assertStatus(201);

        $persistedIds = collect($response->json('session_questions'))->pluck('question_id')->all();

        $this->assertNotSame($completedSession->id, $response->json('id'));
        $this->assertSame($expectedPayload['taxonomy_question_ids'], $persistedIds);
        $this->assertSame([21, 22, 23, 24], array_map(
            fn ($questionId) => array_search($questionId, $questions->pluck('id')->all(), true) + 1,
            array_slice($persistedIds, 0, 4)
        ));
        $this->assertCount(20, $persistedIds);
        $this->assertCount(20, array_unique($persistedIds));
        $this->assertSame(20, $response->json('question_count'));
    }

    public function test_completed_mentor_regeneration_respects_submitted_and_completed_history_but_ignores_unsubmitted_and_in_progress_history(): void
    {
        [$user, $exam, $subject, $master, $category] = $this->buildMentorWeakTopicFixture('mentor-semantics');
        $questions = collect(range(1, 24))
            ->map(fn (int $index) => $this->createTaxonomyQuestion($category, 'Mentor semantics question '.$index));

        $this->seedWeaknessRow($user, $master, $category, 88, 92, 14);
        $orderedQuestionIds = $questions->pluck('id')->all();

        $firstSession = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mentor_weak_topic',
            'status' => 'completed',
            'question_count' => 20,
            'answered_count' => 20,
            'correct_count' => 6,
            'wrong_count' => 14,
            'skipped_count' => 0,
            'time_spent_seconds' => 300,
            'timed' => false,
            'started_at' => now()->subDays(2)->subMinutes(10),
            'completed_at' => now()->subDays(2),
            'meta' => [
                'language' => 'english',
                'mentor' => [
                    'kind' => 'weakest_master_topic',
                    'master_topic_id' => $master->id,
                    'master_topic_name' => $master->name,
                    'subject_name' => $subject->name,
                ],
            ],
        ]);

        foreach ($questions->take(20)->values() as $index => $question) {
            TaxonomyPracticeSessionQuestion::query()->create([
                'taxonomy_practice_session_id' => $firstSession->id,
                'taxonomy_question_id' => $question->id,
                'selected_option_key' => 'A',
                'is_correct' => true,
                'is_skipped' => false,
                'time_spent_seconds' => 30,
                'position' => $index + 1,
            ]);
        }

        $mock = $this->createTaxonomyMock($exam, 'Mentor semantics mock');
        $submittedAttempt = $this->createMockAttempt($mock, $user, 'submitted', now()->subDay(), now()->subDays(1)->subMinutes(20));
        $unsubmittedAttempt = $this->createMockAttempt($mock, $user, 'in_progress', null, now()->subHours(12));

        $this->addMockAttemptAnswer($submittedAttempt, $questions[20], 1);
        $this->addMockAttemptAnswer($unsubmittedAttempt, $questions[22], 1);

        $inProgressPractice = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mixed',
            'status' => 'in_progress',
            'question_count' => 1,
            'timed' => false,
            'started_at' => now()->subHours(10),
            'meta' => ['language' => 'english'],
        ]);
        TaxonomyPracticeSessionQuestion::query()->create([
            'taxonomy_practice_session_id' => $inProgressPractice->id,
            'taxonomy_question_id' => $questions[23]->id,
            'position' => 1,
        ]);

        $completedPractice = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mixed',
            'status' => 'completed',
            'question_count' => 1,
            'answered_count' => 1,
            'correct_count' => 1,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'timed' => false,
            'started_at' => now()->subHours(9),
            'completed_at' => now()->subHours(8),
            'meta' => ['language' => 'english'],
        ]);
        TaxonomyPracticeSessionQuestion::query()->create([
            'taxonomy_practice_session_id' => $completedPractice->id,
            'taxonomy_question_id' => $questions[21]->id,
            'selected_option_key' => 'A',
            'is_correct' => true,
            'is_skipped' => false,
            'position' => 1,
        ]);

        $response = $this->actingAs($user)
            ->postJson('/api/practice-sessions', $this->mentorPayload($exam, $subject, $master, $orderedQuestionIds))
            ->assertStatus(201);

        $persistedIds = collect($response->json('session_questions'))->pluck('question_id')->all();

        $this->assertSame([$questions[22]->id, $questions[23]->id], array_slice($persistedIds, 0, 2));
        $this->assertContains($questions[0]->id, $persistedIds);
        $this->assertContains($questions[1]->id, $persistedIds);
        $this->assertNotContains($questions[21]->id, $persistedIds);
        $this->assertContains($questions[20]->id, $persistedIds);
    }

    public function test_mentor_weak_topic_without_eligible_questions_returns_error_and_creates_no_empty_session(): void
    {
        [$user, $exam, $subject, $master] = $this->buildMentorWeakTopicFixture('mentor-empty');
        TaxonomyQuestion::query()->update(['is_active' => false]);

        TaxonomyUserMasterTopicWeakness::query()->create([
            'user_id' => $user->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'weakness_index' => 80,
            'touched_categories_count' => 0,
            'total_categories_count' => 1,
            'coverage_ratio' => 0.0,
            'meta' => [],
        ]);

        $response = $this->actingAs($user)
            ->postJson('/api/practice-sessions', $this->mentorPayload($exam, $subject, $master, []))
            ->assertStatus(422);

        $this->assertSame('No questions available for the selected setup.', $response->json('errors.questions.0'));
        $this->assertSame(0, TaxonomyPracticeSession::query()->count());
    }

    public function test_revision_queue_dedupes_multiple_sources_and_uses_first_ordered_row_as_winner(): void
    {
        [$user, , , , $category] = $this->buildRevisionFixture('revision-winner');
        $questionOne = $this->createTaxonomyQuestion($category, 'Revision winner q1');
        $questionTwo = $this->createTaxonomyQuestion($category, 'Revision winner q2');

        $winningItem = $this->createRevisionItem($user, $questionOne, 'skipped', now()->addDay());
        $this->createRevisionItem($user, $questionOne, 'wrong_question', now()->addDay());
        $this->createRevisionItem($user, $questionOne, 'bookmark', now()->addDays(3));
        $secondQuestionItem = $this->createRevisionItem($user, $questionTwo, 'wrong_question', now()->addDays(2));

        $queue = app(TaxonomyRevisionService::class)->queue($user);

        $this->assertCount(2, $queue);
        $this->assertSame([$winningItem->id, $secondQuestionItem->id], array_column($queue, 'id'));
        $this->assertSame([$questionOne->id, $questionTwo->id], array_column($queue, 'question_id'));
        $this->assertSame(['skipped', 'wrong_question'], array_column($queue, 'source'));
        $this->assertSame(array_column($queue, 'id'), array_column(app(TaxonomyRevisionService::class)->queue($user), 'id'));
    }

    public function test_revision_queue_applies_limit_after_dedupe_and_reads_past_early_duplicates(): void
    {
        [$user, , , , $category] = $this->buildRevisionFixture('revision-limit');
        $duplicateQuestion = $this->createTaxonomyQuestion($category, 'Revision duplicate anchor');

        foreach (range(1, 5) as $index) {
            $this->createRevisionItem($user, $duplicateQuestion, 'duplicate_'.$index, now()->addMinutes($index));
        }

        $uniqueQuestions = collect(range(1, 8))
            ->map(fn (int $index) => $this->createTaxonomyQuestion($category, 'Revision unique '.$index));

        foreach ($uniqueQuestions as $index => $question) {
            $this->createRevisionItem($user, $question, 'unique_'.$index, now()->addHours($index + 1));
        }

        $queue = app(TaxonomyRevisionService::class)->queue($user);
        $questionIds = array_column($queue, 'question_id');

        $this->assertCount(8, $queue);
        $this->assertCount(8, array_unique($questionIds));
        $this->assertContains($uniqueQuestions[6]->id, $questionIds);
    }

    public function test_revision_queue_keeps_source_rows_unchanged_and_null_due_items_after_due_dated_rows(): void
    {
        [$user, , , , $category] = $this->buildRevisionFixture('revision-order');
        $questionOne = $this->createTaxonomyQuestion($category, 'Revision ordered due');
        $questionTwo = $this->createTaxonomyQuestion($category, 'Revision ordered null due');

        $this->createRevisionItem($user, $questionOne, 'wrong_question', now()->addHour());
        $this->createRevisionItem($user, $questionTwo, 'bookmark', null);
        $rawCount = TaxonomyRevisionItem::query()->count();

        $queue = app(TaxonomyRevisionService::class)->queue($user);

        $this->assertSame($rawCount, TaxonomyRevisionItem::query()->count());
        $this->assertSame([$questionOne->id, $questionTwo->id], array_column($queue, 'question_id'));
    }

    public function test_revision_queue_bootstrap_payload_and_mobile_ids_are_unique_and_user_scoped(): void
    {
        [$user, $exam, , , $category] = $this->buildRevisionFixture('revision-bootstrap');
        $otherUser = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);

        $questionOne = $this->createTaxonomyQuestion($category, 'Revision bootstrap one');
        $questionTwo = $this->createTaxonomyQuestion($category, 'Revision bootstrap two');
        $otherQuestion = $this->createTaxonomyQuestion($category, 'Revision bootstrap other user');

        $this->createRevisionItem($user, $questionOne, 'wrong_question', now()->addHours(1));
        $this->createRevisionItem($user, $questionOne, 'bookmark', now()->addHours(2));
        $this->createRevisionItem($user, $questionTwo, 'skipped', now()->addHours(3));
        $this->createRevisionItem($otherUser, $otherQuestion, 'wrong_question', now()->addHour());

        $bootstrap = app(StudentDashboardService::class)->bootstrap($user, 'android');
        $revisionQueue = collect($bootstrap['revision_queue'] ?? []);
        $revisionIds = $revisionQueue->pluck('question_id')->all();

        $this->assertCount(2, $revisionQueue);
        $this->assertCount(2, array_unique($revisionIds));
        $this->assertSame([$questionOne->id, $questionTwo->id], $revisionIds);
        $this->assertNotContains($otherQuestion->id, $revisionIds);
    }

    protected function buildMentorWeakTopicFixture(string $suffix): array
    {
        [$legacyExam, $exam, $subject, $master, $category] = $this->buildSingleCategoryTaxonomy($suffix);

        $unlockQuestion = $this->createTaxonomyQuestion($category, 'Unlock question '.$suffix);
        $unlockMock = $this->createTaxonomyMock($exam, 'Unlock mock '.$suffix);
        $submittedAttempt = $this->createMockAttempt($unlockMock, User::factory()->create(), 'submitted', now()->subHour(), now()->subHours(2));
        // keep helper-created mock populated for consistency, though unlock works via dedicated user below
        $this->addMockAttemptAnswer($submittedAttempt, $unlockQuestion, 1);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $legacyExam->id,
            'preferred_language' => 'english',
        ]);

        $userUnlockAttempt = $this->createMockAttempt($unlockMock, $user, 'submitted', now()->subHours(2), now()->subHours(3));
        $userUnlockAttempt->update(['time_spent_seconds' => 700]);
        $this->addMockAttemptAnswer($userUnlockAttempt, $unlockQuestion, 1);

        return [$user, $exam, $subject, $master, $category];
    }

    protected function buildRevisionFixture(string $suffix): array
    {
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);

        [$legacyExam, $exam, $subject, $master, $category] = $this->buildSingleCategoryTaxonomy($suffix);
        $user->forceFill(['selected_exam_id' => $legacyExam->id])->save();

        return [$user, $exam, $subject, $master, $category];
    }

    protected function buildSingleCategoryTaxonomy(string $suffix): array
    {
        $legacyExam = Exam::query()->create([
            'name' => 'Phase B '.$suffix,
            'slug' => 'phase-b-'.$suffix,
            'code' => strtoupper(substr(str_replace('-', '', $suffix), 0, 6)),
            'status' => 'active',
        ]);

        $exam = TaxonomyExam::query()->create([
            'name' => 'Phase B '.$suffix,
            'slug' => 'phase-b-'.$suffix,
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Reasoning',
            'slug' => 'reasoning-'.$suffix,
            'is_active' => true,
        ]);

        $master = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Analogy',
            'slug' => 'analogy-'.$suffix,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $category = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $master->id,
            'name' => 'Direct Analogy',
            'slug' => 'direct-analogy-'.$suffix,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$legacyExam, $exam, $subject, $master, $category];
    }

    protected function mentorPayload(TaxonomyExam $exam, TaxonomySubject $subject, TaxonomyMasterTopic $master, array $questionIds): array
    {
        return [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'topic_id' => $master->id,
            'mode' => 'mentor_weak_topic',
            'question_count' => 20,
            'taxonomy_question_ids' => $questionIds,
            'taxonomy_master_topic_ids' => [$master->id],
            'language' => 'english',
            'explanation_mode' => 'smart',
            'mentor' => [
                'kind' => 'weakest_master_topic',
                'master_topic_id' => $master->id,
                'master_topic_name' => $master->name,
                'subject_name' => $subject->name,
            ],
        ];
    }

    protected function seedWeaknessRow(
        User $user,
        TaxonomyMasterTopic $master,
        TaxonomyCategoryTopic $category,
        float $globalWeakness,
        float $finalRank,
        int $questionsSeen
    ): void
    {
        TaxonomyUserCategoryGlobalWeakness::query()->create([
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

        TaxonomyUserMasterTopicWeakness::query()->create([
            'user_id' => $user->id,
            'taxonomy_subject_id' => $master->taxonomy_subject_id,
            'taxonomy_master_topic_id' => $master->id,
            'weakness_index' => 88,
            'touched_categories_count' => 1,
            'total_categories_count' => 1,
            'coverage_ratio' => 1.0,
            'meta' => [],
        ]);
    }

    protected function createTaxonomyQuestion(
        TaxonomyCategoryTopic $category,
        string $questionText,
        string $correctOption = 'A',
        string $difficulty = 'medium'
    ): TaxonomyQuestion {
        return TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'V1B-'.Str::uuid(),
            'question_text' => $questionText,
            'language' => 'english',
            'difficulty' => $difficulty,
            'source_name' => 'Phase B Test Source',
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

    protected function createTaxonomyMock(TaxonomyExam $exam, string $name): TaxonomyMock
    {
        return TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower((string) Str::uuid()),
            'mock_type' => 'full',
            'total_questions' => 0,
            'duration_minutes' => 60,
            'order_mode' => 'random',
            'builder_payload' => [],
            'summary_payload' => [],
            'is_active' => true,
        ]);
    }

    protected function createMockAttempt(
        TaxonomyMock $mock,
        User $user,
        string $status,
        ?Carbon $submittedAt = null,
        ?Carbon $startedAt = null
    ): TaxonomyMockAttempt {
        return TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => $status,
            'score' => 0,
            'accuracy' => 0,
            'correct_count' => 0,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'time_spent_seconds' => 0,
            'started_at' => $startedAt,
            'paused_at' => $status === 'paused' ? ($startedAt ?: now()) : null,
            'submitted_at' => $submittedAt,
        ]);
    }

    protected function addMockAttemptAnswer(TaxonomyMockAttempt $attempt, TaxonomyQuestion $question, int $position): TaxonomyMockAttemptAnswer
    {
        return TaxonomyMockAttemptAnswer::query()->create([
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_question_id' => $question->id,
            'position' => $position,
        ]);
    }

    protected function createRevisionItem(User $user, TaxonomyQuestion $question, string $source, ?Carbon $dueAt): TaxonomyRevisionItem
    {
        return TaxonomyRevisionItem::query()->create([
            'user_id' => $user->id,
            'taxonomy_question_id' => $question->id,
            'source' => $source,
            'status' => 'due',
            'strength_score' => 0,
            'due_at' => $dueAt,
            'last_reviewed_at' => now()->subDay(),
            'next_interval_days' => 1,
            'meta' => ['estimated_time' => 4],
        ]);
    }
}
