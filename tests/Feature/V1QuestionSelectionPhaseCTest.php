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
use App\Models\TaxonomySubject;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\User;
use App\Services\PracticeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Tests\TestCase;

class V1QuestionSelectionPhaseCTest extends TestCase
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

    public function test_generic_practice_prefers_unseen_then_lower_seen_then_old_seen_with_deterministic_tiebreak(): void
    {
        [$user, $exam, $subject, $master, $category] = $this->buildSingleCategoryFixture('generic-order');

        $questionOne = $this->createTaxonomyQuestion($category, 'Generic unseen question 1');
        $questionTwo = $this->createTaxonomyQuestion($category, 'Generic unseen question 2');
        $questionThree = $this->createTaxonomyQuestion($category, 'Generic old seen once');
        $questionFour = $this->createTaxonomyQuestion($category, 'Generic recent seen once');
        $questionFive = $this->createTaxonomyQuestion($category, 'Generic combined seen twice');

        $this->attachSubmittedMockHistory($user, $exam, [$questionThree], now()->subDays(12));
        $this->attachCompletedPracticeHistory($user, $exam, $subject, $master, [$questionFour], now()->subDay());
        $this->attachSubmittedMockHistory($user, $exam, [$questionFive], now()->subDays(9));
        $this->attachCompletedPracticeHistory($user, $exam, $subject, $master, [$questionFive], now()->subDays(2));

        $payload = $this->genericPayload($exam, $subject, $master, 5);
        $selectedIds = app(ExposedPracticeService::class)
            ->exposedGenericPracticeQuestionIds($user, $payload, collect([$master->id]), null, 5, 'mixed');

        $this->assertSame(
            [$questionOne->id, $questionTwo->id, $questionThree->id, $questionFour->id, $questionFive->id],
            $selectedIds
        );

        $response = $this->actingAs($user)
            ->postJson('/api/practice-sessions', $payload)
            ->assertStatus(201);

        $persistedIds = collect($response->json('session_questions'))->pluck('question_id')->all();
        $this->assertSame($selectedIds, $persistedIds);
        $this->assertCount(5, array_unique($persistedIds));
    }

    public function test_unsubmitted_and_in_progress_histories_and_other_user_history_do_not_affect_generic_ordering(): void
    {
        [$user, $exam, $subject, $master, $category] = $this->buildSingleCategoryFixture('generic-ignore-history');
        $otherUser = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);

        $questionOne = $this->createTaxonomyQuestion($category, 'Ignore history q1');
        $questionTwo = $this->createTaxonomyQuestion($category, 'Ignore history q2');
        $questionThree = $this->createTaxonomyQuestion($category, 'Ignore history q3');
        $questionFour = $this->createTaxonomyQuestion($category, 'Ignore history q4');
        $questionFive = $this->createTaxonomyQuestion($category, 'Ignore history q5');

        $mock = $this->createTaxonomyMock($exam, 'Generic ignore history mock');
        $this->addMockAttemptAnswer($this->createMockAttempt($mock, $user, 'in_progress', null, now()->subHours(4)), $questionTwo, 1);
        $this->addMockAttemptAnswer($this->createMockAttempt($mock, $user, 'paused', null, now()->subHours(3)), $questionThree, 1);
        $inProgressSession = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mixed',
            'status' => 'in_progress',
            'question_count' => 1,
            'timed' => false,
            'started_at' => now()->subHours(2),
            'meta' => ['language' => 'english'],
        ]);
        TaxonomyPracticeSessionQuestion::query()->create([
            'taxonomy_practice_session_id' => $inProgressSession->id,
            'taxonomy_question_id' => $questionFour->id,
            'position' => 1,
        ]);

        $this->attachSubmittedMockHistory($otherUser, $exam, [$questionFive], now()->subHours(6));

        $payload = $this->genericPayload($exam, $subject, $master, 5);
        $selectedIds = app(ExposedPracticeService::class)
            ->exposedGenericPracticeQuestionIds($user, $payload, collect([$master->id]), null, 5, 'mixed');

        $this->assertSame(
            [$questionOne->id, $questionTwo->id, $questionThree->id, $questionFour->id, $questionFive->id],
            $selectedIds
        );
    }

    public function test_generic_practice_fills_from_old_seen_when_unseen_pool_is_insufficient_and_returns_honest_smaller_unique_pack(): void
    {
        [$user, $exam, $subject, $master, $category] = $this->buildSingleCategoryFixture('generic-shortage');

        $questionOne = $this->createTaxonomyQuestion($category, 'Shortage old seen');
        $questionTwo = $this->createTaxonomyQuestion($category, 'Shortage recent seen');
        $questionThree = $this->createTaxonomyQuestion($category, 'Shortage more seen');

        $this->attachSubmittedMockHistory($user, $exam, [$questionOne], now()->subDays(10));
        $this->attachCompletedPracticeHistory($user, $exam, $subject, $master, [$questionTwo], now()->subDay());
        $this->attachSubmittedMockHistory($user, $exam, [$questionThree], now()->subDays(9));
        $this->attachCompletedPracticeHistory($user, $exam, $subject, $master, [$questionThree], now()->subDays(3));

        $response = $this->actingAs($user)
            ->postJson('/api/practice-sessions', $this->genericPayload($exam, $subject, $master, 5))
            ->assertStatus(201);

        $persistedIds = collect($response->json('session_questions'))->pluck('question_id')->all();

        $this->assertSame([$questionOne->id, $questionTwo->id, $questionThree->id], $persistedIds);
        $this->assertCount(3, $persistedIds);
        $this->assertCount(3, array_unique($persistedIds));
    }

    public function test_generic_practice_subject_master_category_and_difficulty_scopes_are_preserved_and_inactive_questions_are_excluded(): void
    {
        [$user, $exam, $subjectA, $masterA, $categoryA] = $this->buildSingleCategoryFixture('generic-scope-a');

        $subjectB = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Mathematics',
            'slug' => 'mathematics-generic-scope',
            'is_active' => true,
        ]);
        $masterB = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subjectB->id,
            'name' => 'Series',
            'slug' => 'series-generic-scope',
            'sort_order' => 2,
            'is_active' => true,
        ]);
        $categoryA2 = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterA->id,
            'name' => 'Category A2',
            'slug' => 'category-a2-generic-scope',
            'sort_order' => 2,
            'is_active' => true,
        ]);
        $categoryB = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterB->id,
            'name' => 'Category B',
            'slug' => 'category-b-generic-scope',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $subjectQuestion = $this->createTaxonomyQuestion($categoryA, 'Subject scope question');
        $masterQuestion = $this->createTaxonomyQuestion($categoryA2, 'Master scope question');
        $categoryQuestion = $this->createTaxonomyQuestion($categoryA, 'Category scope question', 'A', 'hard');
        $otherSubjectQuestion = $this->createTaxonomyQuestion($categoryB, 'Other subject question');
        $inactiveQuestion = $this->createTaxonomyQuestion($categoryA, 'Inactive question');
        $inactiveQuestion->update(['is_active' => false]);

        $subjectResponse = $this->actingAs($user)
            ->postJson('/api/practice-sessions', [
                'exam_id' => $exam->id,
                'subject_id' => $subjectA->id,
                'mode' => 'mixed',
                'question_count' => 10,
            ])
            ->assertStatus(201);

        $this->assertNotContains($otherSubjectQuestion->id, collect($subjectResponse->json('session_questions'))->pluck('question_id')->all());
        $this->assertNotContains($inactiveQuestion->id, collect($subjectResponse->json('session_questions'))->pluck('question_id')->all());

        $masterResponse = $this->postJson('/api/practice-sessions', [
            'exam_id' => $exam->id,
            'subject_id' => $subjectA->id,
            'topic_id' => $masterA->id,
            'mode' => 'mixed',
            'question_count' => 10,
        ])->assertStatus(201);

        $masterQuestionIds = collect($masterResponse->json('session_questions'))->pluck('question_id')->all();
        $this->assertContains($subjectQuestion->id, $masterQuestionIds);
        $this->assertContains($masterQuestion->id, $masterQuestionIds);
        $this->assertContains($categoryQuestion->id, $masterQuestionIds);
        $this->assertNotContains($otherSubjectQuestion->id, $masterQuestionIds);

        $categoryResponse = $this->postJson('/api/practice-sessions', [
            'exam_id' => $exam->id,
            'subject_id' => $subjectA->id,
            'mode' => 'mixed',
            'question_count' => 10,
            'taxonomy_category_topic_ids' => [$categoryA->id],
        ])->assertStatus(201);

        $categoryQuestionIds = collect($categoryResponse->json('session_questions'))->pluck('question_id')->all();
        $this->assertContains($subjectQuestion->id, $categoryQuestionIds);
        $this->assertContains($categoryQuestion->id, $categoryQuestionIds);
        $this->assertNotContains($masterQuestion->id, $categoryQuestionIds);
        $this->assertNotContains($otherSubjectQuestion->id, $categoryQuestionIds);

        $difficultyResponse = $this->postJson('/api/practice-sessions', [
            'exam_id' => $exam->id,
            'subject_id' => $subjectA->id,
            'mode' => 'mixed',
            'question_count' => 10,
            'difficulty' => 'hard',
        ])->assertStatus(201);

        $this->assertSame(['hard'], array_values(array_unique(collect($difficultyResponse->json('session_questions'))->pluck('question.difficulty')->all())));
        $this->assertContains($categoryQuestion->id, collect($difficultyResponse->json('session_questions'))->pluck('question_id')->all());
        $this->assertNotContains($subjectQuestion->id, collect($difficultyResponse->json('session_questions'))->pluck('question_id')->all());
        $this->assertNotContains($masterQuestion->id, collect($difficultyResponse->json('session_questions'))->pluck('question_id')->all());
    }

    public function test_exact_supplied_question_ids_preserve_input_order_and_zero_eligible_generic_scope_returns_422(): void
    {
        [$user, $exam, $subject, $master, $category] = $this->buildSingleCategoryFixture('generic-exact-order');

        $questionOne = $this->createTaxonomyQuestion($category, 'Exact order one');
        $questionTwo = $this->createTaxonomyQuestion($category, 'Exact order two');
        $questionThree = $this->createTaxonomyQuestion($category, 'Exact order three');

        $exactResponse = $this->actingAs($user)
            ->postJson('/api/practice-sessions', [
                'exam_id' => $exam->id,
                'subject_id' => $subject->id,
                'topic_id' => $master->id,
                'mode' => 'mixed',
                'question_count' => 3,
                'taxonomy_question_ids' => [$questionThree->id, $questionOne->id, $questionTwo->id],
            ])
            ->assertStatus(201);

        $this->assertSame(
            [$questionThree->id, $questionOne->id, $questionTwo->id],
            collect($exactResponse->json('session_questions'))->pluck('question_id')->all()
        );

        TaxonomyQuestion::query()->update(['is_active' => false]);

        $this->postJson('/api/practice-sessions', [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'topic_id' => $master->id,
            'mode' => 'mixed',
            'question_count' => 3,
        ])->assertStatus(422)
            ->assertJsonPath('errors.questions.0', 'No questions available for the selected setup.');

        $this->assertSame(1, TaxonomyPracticeSession::query()->count());
    }

    protected function buildSingleCategoryFixture(string $suffix): array
    {
        $legacyExam = Exam::query()->create([
            'name' => 'Phase C '.$suffix,
            'slug' => 'phase-c-'.$suffix,
            'code' => strtoupper(substr(str_replace('-', '', $suffix), 0, 6)),
            'status' => 'active',
        ]);

        $exam = TaxonomyExam::query()->create([
            'name' => 'Phase C '.$suffix,
            'slug' => 'phase-c-'.$suffix,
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

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
            'selected_exam_id' => $legacyExam->id,
        ]);

        return [$user, $exam, $subject, $master, $category];
    }

    protected function genericPayload(TaxonomyExam $exam, TaxonomySubject $subject, TaxonomyMasterTopic $master, int $count): array
    {
        return [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'topic_id' => $master->id,
            'mode' => 'mixed',
            'question_count' => $count,
            'language' => 'english',
            'explanation_mode' => 'smart',
        ];
    }

    protected function createTaxonomyQuestion(
        TaxonomyCategoryTopic $category,
        string $questionText,
        string $correctOption = 'A',
        string $difficulty = 'medium'
    ): TaxonomyQuestion {
        return TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'V1C-'.Str::uuid(),
            'question_text' => $questionText,
            'language' => 'english',
            'difficulty' => $difficulty,
            'source_name' => 'Phase C Test Source',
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

    protected function attachSubmittedMockHistory(User $user, TaxonomyExam $exam, array $questions, Carbon $submittedAt): void
    {
        $mock = $this->createTaxonomyMock($exam, 'History mock '.Str::lower((string) Str::uuid()));
        $attempt = $this->createMockAttempt($mock, $user, 'submitted', $submittedAt, $submittedAt->copy()->subMinutes(30));

        foreach (array_values($questions) as $index => $question) {
            $this->addMockAttemptAnswer($attempt, $question, $index + 1);
        }
    }

    protected function attachCompletedPracticeHistory(
        User $user,
        TaxonomyExam $exam,
        TaxonomySubject $subject,
        TaxonomyMasterTopic $master,
        array $questions,
        Carbon $completedAt
    ): void {
        $session = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mixed',
            'status' => 'completed',
            'question_count' => count($questions),
            'answered_count' => count($questions),
            'correct_count' => count($questions),
            'wrong_count' => 0,
            'skipped_count' => 0,
            'timed' => false,
            'started_at' => $completedAt->copy()->subMinutes(20),
            'completed_at' => $completedAt,
            'meta' => ['language' => 'english'],
        ]);

        foreach (array_values($questions) as $index => $question) {
            TaxonomyPracticeSessionQuestion::query()->create([
                'taxonomy_practice_session_id' => $session->id,
                'taxonomy_question_id' => $question->id,
                'selected_option_key' => 'A',
                'is_correct' => true,
                'is_skipped' => false,
                'position' => $index + 1,
            ]);
        }
    }
}

class ExposedPracticeService extends PracticeService
{
    public function exposedGenericPracticeQuestionIds(
        User $user,
        array $payload,
        Collection $masterTopicIds,
        ?string $difficulty,
        int $limit,
        string $mode
    ): array {
        return $this->genericPracticeQuestionIds($user, $payload, $masterTopicIds, $difficulty, $limit, $mode);
    }
}
