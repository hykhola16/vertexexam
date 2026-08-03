<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\TaxonomyBookmark;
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
use App\Models\TaxonomyRevisionItem;
use App\Models\TaxonomySubject;
use App\Models\User;
use App\Services\TaxonomyQuestionViewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AnswerDeltaV2Test extends TestCase
{
    use RefreshDatabase;

    public function test_mock_answer_v2_returns_small_delta_without_full_payload(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildSimpleTaxonomy();
        $question = $this->createTaxonomyQuestion($category, 'Delta mock question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Delta Mock', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);
        $user = $this->createPremiumStudent();

        $attempt = $this->startMockAttempt($user, $mock);
        $answerId = data_get($attempt, 'answers.0.id');
        $optionA = app(TaxonomyQuestionViewService::class)->optionId($question, 'A');

        $response = $this->actingAs($user)->postJson("/api/v2/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answerId,
            'selected_option_id' => $optionA,
            'bookmark' => true,
            'mark_for_review' => false,
            'time_spent_seconds' => 42,
            'elapsed_seconds' => 420,
            'option_switch_count' => 1,
            'final_answer_changed' => false,
            'was_revisited' => false,
            'operation_id' => (string) Str::uuid(),
            'expected_version' => 0,
        ])->assertOk();

        $response->assertJsonStructure([
            'status',
            'attempt' => ['id', 'status', 'elapsed_seconds', 'time_remaining_seconds'],
            'answer' => ['id', 'selected_option_id', 'version', 'updated_at'],
        ]);

        $payload = $response->json();

        $this->assertSame('saved', $payload['status']);
        $this->assertArrayNotHasKey('answers', $payload);
        $this->assertArrayNotHasKey('questions', $payload);
        $this->assertLessThan(5120, strlen($response->getContent()));
        $this->assertStringNotContainsString('question_text', $response->getContent());
    }

    public function test_duplicate_mock_operation_id_does_not_repeat_side_effects(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildSimpleTaxonomy();
        $question = $this->createTaxonomyQuestion($category, 'Duplicate op question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Duplicate Op Mock', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);
        $user = $this->createPremiumStudent();
        $attempt = $this->startMockAttempt($user, $mock);
        $answerId = data_get($attempt, 'answers.0.id');
        $optionA = app(TaxonomyQuestionViewService::class)->optionId($question, 'A');
        $operationId = (string) Str::uuid();

        $first = $this->actingAs($user)->postJson("/api/v2/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answerId,
            'selected_option_id' => $optionA,
            'bookmark' => true,
            'mark_for_review' => false,
            'time_spent_seconds' => 18,
            'elapsed_seconds' => 180,
            'option_switch_count' => 1,
            'final_answer_changed' => false,
            'was_revisited' => false,
            'operation_id' => $operationId,
            'expected_version' => 0,
        ])->assertOk();

        $second = $this->actingAs($user)->postJson("/api/v2/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answerId,
            'selected_option_id' => $optionA,
            'bookmark' => true,
            'mark_for_review' => false,
            'time_spent_seconds' => 18,
            'elapsed_seconds' => 180,
            'option_switch_count' => 1,
            'final_answer_changed' => false,
            'was_revisited' => false,
            'operation_id' => $operationId,
            'expected_version' => 0,
        ])->assertOk();

        $this->assertSame(1, (int) $first->json('answer.version'));
        $this->assertSame(1, (int) $second->json('answer.version'));
        $this->assertDatabaseCount('taxonomy_bookmarks', 1);
        $this->assertDatabaseHas('taxonomy_bookmarks', [
            'user_id' => $user->id,
            'taxonomy_question_id' => $question->id,
        ]);

        $revision = TaxonomyRevisionItem::query()
            ->where('user_id', $user->id)
            ->where('taxonomy_question_id', $question->id)
            ->where('source', 'mock_error')
            ->firstOrFail();

        $this->assertSame(1, (int) $revision->strength_score);
        $this->assertSame('reviewed', (string) $revision->status);
    }

    public function test_stale_expected_version_returns_authoritative_mock_delta(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildSimpleTaxonomy();
        $question = $this->createTaxonomyQuestion($category, 'Conflict question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Conflict Mock', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);
        $user = $this->createPremiumStudent();
        $attempt = $this->startMockAttempt($user, $mock);
        $answerId = data_get($attempt, 'answers.0.id');
        $viewService = app(TaxonomyQuestionViewService::class);
        $optionA = $viewService->optionId($question, 'A');
        $optionB = $viewService->optionId($question, 'B');

        $first = $this->actingAs($user)->postJson("/api/v2/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answerId,
            'selected_option_id' => $optionA,
            'bookmark' => false,
            'mark_for_review' => false,
            'time_spent_seconds' => 12,
            'elapsed_seconds' => 120,
            'option_switch_count' => 1,
            'final_answer_changed' => false,
            'was_revisited' => false,
            'operation_id' => (string) Str::uuid(),
            'expected_version' => 0,
        ])->assertOk();

        $conflict = $this->actingAs($user)->postJson("/api/v2/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answerId,
            'selected_option_id' => $optionB,
            'bookmark' => false,
            'mark_for_review' => false,
            'time_spent_seconds' => 20,
            'elapsed_seconds' => 200,
            'option_switch_count' => 2,
            'final_answer_changed' => true,
            'was_revisited' => true,
            'operation_id' => (string) Str::uuid(),
            'expected_version' => 0,
        ])->assertStatus(409);

        $conflict->assertJsonPath('code', 'ANSWER_VERSION_CONFLICT');
        $conflict->assertJsonPath('current_version', 1);
        $conflict->assertJsonPath('answer.selected_option_id', $first->json('answer.selected_option_id'));
    }

    public function test_rapid_mock_answer_changes_end_with_latest_state(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildSimpleTaxonomy();
        $question = $this->createTaxonomyQuestion($category, 'Rapid state question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Rapid Mock', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);
        $user = $this->createPremiumStudent();
        $attempt = $this->startMockAttempt($user, $mock);
        $answerId = data_get($attempt, 'answers.0.id');
        $viewService = app(TaxonomyQuestionViewService::class);

        $this->actingAs($user)->postJson("/api/v2/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answerId,
            'selected_option_id' => $viewService->optionId($question, 'B'),
            'bookmark' => false,
            'mark_for_review' => false,
            'time_spent_seconds' => 10,
            'elapsed_seconds' => 100,
            'option_switch_count' => 1,
            'final_answer_changed' => false,
            'was_revisited' => false,
            'operation_id' => (string) Str::uuid(),
            'expected_version' => 0,
        ])->assertOk();

        $this->actingAs($user)->postJson("/api/v2/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answerId,
            'selected_option_id' => $viewService->optionId($question, 'A'),
            'bookmark' => false,
            'mark_for_review' => false,
            'time_spent_seconds' => 20,
            'elapsed_seconds' => 200,
            'option_switch_count' => 2,
            'final_answer_changed' => true,
            'was_revisited' => true,
            'operation_id' => (string) Str::uuid(),
            'expected_version' => 1,
        ])->assertOk();

        $final = $this->actingAs($user)->postJson("/api/v2/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answerId,
            'selected_option_id' => $viewService->optionId($question, 'A'),
            'bookmark' => true,
            'mark_for_review' => true,
            'time_spent_seconds' => 25,
            'elapsed_seconds' => 250,
            'option_switch_count' => 2,
            'final_answer_changed' => true,
            'was_revisited' => true,
            'operation_id' => (string) Str::uuid(),
            'expected_version' => 2,
        ])->assertOk();

        $answer = TaxonomyMockAttemptAnswer::query()->findOrFail($answerId);

        $this->assertSame('A', (string) $answer->selected_option_key);
        $this->assertTrue((bool) $answer->is_marked_for_review);
        $this->assertTrue((bool) $answer->is_bookmarked);
        $this->assertSame(3, (int) $answer->version);
        $final->assertJsonPath('answer.version', 3);
    }

    public function test_practice_answer_v2_updates_counters_incrementally_and_keeps_payload_small(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildSimpleTaxonomy();
        $question = $this->createTaxonomyQuestion($category, 'Practice delta question', 'A', 'medium');
        $user = $this->createPremiumStudent();

        $session = $this->startPracticeSession($user, $exam, $subject, $masterTopic, [$question]);
        $sessionQuestionId = data_get($session, 'session_questions.0.id');
        $viewService = app(TaxonomyQuestionViewService::class);

        $correct = $this->actingAs($user)->postJson("/api/v2/practice-sessions/{$session['id']}/answer", [
            'session_question_id' => $sessionQuestionId,
            'selected_option_id' => $viewService->optionId($question, 'A'),
            'bookmark' => false,
            'is_skipped' => false,
            'time_spent_seconds' => 35,
            'operation_id' => (string) Str::uuid(),
            'expected_version' => 0,
        ])->assertOk();

        $wrong = $this->actingAs($user)->postJson("/api/v2/practice-sessions/{$session['id']}/answer", [
            'session_question_id' => $sessionQuestionId,
            'selected_option_id' => $viewService->optionId($question, 'B'),
            'bookmark' => false,
            'is_skipped' => false,
            'time_spent_seconds' => 40,
            'operation_id' => (string) Str::uuid(),
            'expected_version' => 1,
        ])->assertOk();

        $skipped = $this->actingAs($user)->postJson("/api/v2/practice-sessions/{$session['id']}/answer", [
            'session_question_id' => $sessionQuestionId,
            'selected_option_id' => null,
            'bookmark' => true,
            'is_skipped' => true,
            'time_spent_seconds' => 45,
            'operation_id' => (string) Str::uuid(),
            'expected_version' => 2,
        ])->assertOk();

        $correct->assertJsonPath('session.answered_count', 1);
        $correct->assertJsonPath('session.correct_count', 1);
        $correct->assertJsonPath('session.wrong_count', 0);
        $correct->assertJsonPath('session.skipped_count', 0);

        $wrong->assertJsonPath('session.answered_count', 1);
        $wrong->assertJsonPath('session.correct_count', 0);
        $wrong->assertJsonPath('session.wrong_count', 1);
        $wrong->assertJsonPath('session.skipped_count', 0);

        $skipped->assertJsonPath('session.answered_count', 0);
        $skipped->assertJsonPath('session.correct_count', 0);
        $skipped->assertJsonPath('session.wrong_count', 0);
        $skipped->assertJsonPath('session.skipped_count', 1);
        $skipped->assertJsonPath('question.version', 3);
        $this->assertArrayNotHasKey('session_questions', $skipped->json());
        $this->assertLessThan(5120, strlen($skipped->getContent()));

        $freshSession = TaxonomyPracticeSession::query()->findOrFail($session['id']);

        $this->assertSame(0, (int) $freshSession->answered_count);
        $this->assertSame(0, (int) $freshSession->correct_count);
        $this->assertSame(0, (int) $freshSession->wrong_count);
        $this->assertSame(1, (int) $freshSession->skipped_count);
        $this->assertSame(45, (int) $freshSession->time_spent_seconds);
    }

    public function test_v2_answer_enforces_parent_ownership(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildSimpleTaxonomy();
        $question = $this->createTaxonomyQuestion($category, 'Ownership question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Ownership Mock', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);
        $owner = $this->createPremiumStudent();
        $intruder = $this->createPremiumStudent();
        $attempt = $this->startMockAttempt($owner, $mock);
        $answerId = data_get($attempt, 'answers.0.id');

        $this->actingAs($intruder)->postJson("/api/v2/mock-attempts/{$attempt['id']}/answer", [
            'answer_id' => $answerId,
            'selected_option_id' => app(TaxonomyQuestionViewService::class)->optionId($question, 'A'),
            'bookmark' => false,
            'mark_for_review' => false,
            'time_spent_seconds' => 12,
            'elapsed_seconds' => 120,
            'option_switch_count' => 1,
            'final_answer_changed' => false,
            'was_revisited' => false,
            'operation_id' => (string) Str::uuid(),
            'expected_version' => 0,
        ])->assertForbidden();
    }

    public function test_submitted_mock_attempt_rejects_v2_writes_with_small_response(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildSimpleTaxonomy();
        $question = $this->createTaxonomyQuestion($category, 'Submitted question', 'A', 'medium');
        $mock = $this->createTaxonomyMock($exam, 'Submitted Mock', 'full', [$question], [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);
        $user = $this->createPremiumStudent();

        $attempt = TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'started_at' => now()->subMinutes(20),
            'submitted_at' => now()->subMinute(),
        ]);

        $answer = TaxonomyMockAttemptAnswer::query()->create([
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_question_id' => $question->id,
            'position' => 1,
        ]);

        $response = $this->actingAs($user)->postJson("/api/v2/mock-attempts/{$attempt->id}/answer", [
            'answer_id' => $answer->id,
            'selected_option_id' => app(TaxonomyQuestionViewService::class)->optionId($question, 'A'),
            'bookmark' => false,
            'mark_for_review' => false,
            'time_spent_seconds' => 12,
            'elapsed_seconds' => 120,
            'option_switch_count' => 1,
            'final_answer_changed' => false,
            'was_revisited' => false,
            'operation_id' => (string) Str::uuid(),
            'expected_version' => 0,
        ])->assertStatus(409);

        $response->assertJsonPath('status', 'submitted');
        $response->assertJsonPath('code', 'ATTEMPT_ALREADY_SUBMITTED');
        $this->assertArrayNotHasKey('answers', $response->json());
        $this->assertLessThan(5120, strlen($response->getContent()));
    }

    protected function buildSimpleTaxonomy(): array
    {
        Exam::query()->create([
            'name' => 'Phase D Exam',
            'slug' => 'phase-d-exam',
            'code' => 'PDEXAM',
            'status' => 'active',
        ]);

        $exam = TaxonomyExam::query()->create([
            'name' => 'Phase D Exam',
            'slug' => 'phase-d-exam',
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Reasoning',
            'slug' => 'reasoning-phase-d',
            'is_active' => true,
        ]);

        $masterTopic = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Analogy',
            'slug' => 'analogy-phase-d',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $category = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterTopic->id,
            'name' => 'Direct Analogy',
            'slug' => 'direct-analogy-phase-d',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$exam, $subject, $masterTopic, $category];
    }

    protected function createPremiumStudent(): User
    {
        return User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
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
            'question_uid' => 'PHD-'.(string) Str::uuid(),
            'question_text' => $questionText,
            'language' => 'english',
            'difficulty' => $difficulty,
            'source_name' => 'Phase D Test Source',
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
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(8)),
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

    protected function startMockAttempt(User $user, TaxonomyMock $mock): array
    {
        return $this->actingAs($user)
            ->postJson("/api/v2/mock-tests/{$mock->id}/start", [
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertCreated()
            ->json();
    }

    protected function startPracticeSession(
        User $user,
        TaxonomyExam $exam,
        TaxonomySubject $subject,
        TaxonomyMasterTopic $masterTopic,
        array $questions
    ): array {
        return $this->actingAs($user)
            ->postJson('/api/v2/practice-sessions', [
                'exam_id' => $exam->id,
                'subject_id' => $subject->id,
                'topic_id' => $masterTopic->id,
                'mode' => 'mixed',
                'question_count' => count($questions),
                'question_ids' => collect($questions)->pluck('id')->all(),
                'client_request_id' => (string) Str::uuid(),
            ])
            ->assertCreated()
            ->json();
    }
}
