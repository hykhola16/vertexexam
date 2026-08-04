<?php

namespace Tests\Feature;

use App\Models\Exam;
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
use App\Models\TaxonomySubject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StartFlowIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_mock_start_is_idempotent_for_the_same_client_request_id_and_preserves_all_rows(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildSimpleTaxonomy();

        $questions = collect(range(1, 100))
            ->map(fn (int $index) => $this->createTaxonomyQuestion($category, 'Mock question '.$index, 'A', 'medium'))
            ->all();

        $mock = $this->createTaxonomyMock($exam, 'Phase C Mock', 'full', $questions, [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
        ]);

        $requestId = (string) Str::uuid();

        $firstResponse = $this->actingAs($user)->postJson("/api/mock-tests/{$mock->id}/start", [
            'client_request_id' => $requestId,
        ])->assertCreated();

        $secondResponse = $this->actingAs($user)->postJson("/api/mock-tests/{$mock->id}/start", [
            'client_request_id' => $requestId,
        ])->assertCreated();

        $attemptId = (int) $firstResponse->json('id');

        $this->assertSame($attemptId, (int) $secondResponse->json('id'));
        $this->assertDatabaseCount('taxonomy_mock_attempts', 1);
        $this->assertDatabaseCount('taxonomy_mock_attempt_answers', 100);
        $this->assertDatabaseHas('taxonomy_mock_attempts', [
            'id' => $attemptId,
            'client_request_id' => $requestId,
        ]);

        $positions = TaxonomyMockAttemptAnswer::query()
            ->where('taxonomy_mock_attempt_id', $attemptId)
            ->orderBy('position')
            ->pluck('position')
            ->all();

        $this->assertSame(range(1, 100), $positions);
    }

    public function test_practice_start_is_idempotent_for_the_same_client_request_id_and_preserves_question_order(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildSimpleTaxonomy();

        $questionOne = $this->createTaxonomyQuestion($category, 'Practice question 1', 'A', 'easy');
        $questionTwo = $this->createTaxonomyQuestion($category, 'Practice question 2', 'A', 'medium');
        $questionThree = $this->createTaxonomyQuestion($category, 'Practice question 3', 'A', 'hard');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
        ]);

        $requestId = (string) Str::uuid();
        $payload = [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'topic_id' => $masterTopic->id,
            'mode' => 'mixed',
            'question_count' => 3,
            'question_ids' => [$questionThree->id, $questionOne->id, $questionTwo->id],
            'client_request_id' => $requestId,
        ];

        $firstResponse = $this->actingAs($user)->postJson('/api/practice-sessions', $payload)->assertCreated();
        $secondResponse = $this->actingAs($user)->postJson('/api/practice-sessions', $payload)->assertCreated();

        $sessionId = (int) $firstResponse->json('id');

        $this->assertSame($sessionId, (int) $secondResponse->json('id'));
        $this->assertDatabaseCount('taxonomy_practice_sessions', 1);
        $this->assertDatabaseCount('taxonomy_practice_session_questions', 3);
        $this->assertDatabaseHas('taxonomy_practice_sessions', [
            'id' => $sessionId,
            'client_request_id' => $requestId,
        ]);

        $orderedQuestionIds = TaxonomyPracticeSessionQuestion::query()
            ->where('taxonomy_practice_session_id', $sessionId)
            ->orderBy('position')
            ->pluck('taxonomy_question_id')
            ->all();

        $this->assertSame([$questionThree->id, $questionOne->id, $questionTwo->id], $orderedQuestionIds);
    }

    public function test_mock_start_still_reuses_the_existing_active_attempt_for_new_request_ids(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildSimpleTaxonomy();

        $questions = [
            $this->createTaxonomyQuestion($category, 'Reuse question 1'),
            $this->createTaxonomyQuestion($category, 'Reuse question 2'),
        ];

        $mock = $this->createTaxonomyMock($exam, 'Reuse Mock', 'full', $questions, [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
        ]);

        $firstAttempt = $this->actingAs($user)->postJson("/api/mock-tests/{$mock->id}/start", [
            'client_request_id' => (string) Str::uuid(),
        ])->assertCreated()->json();

        $secondAttempt = $this->actingAs($user)->postJson("/api/mock-tests/{$mock->id}/start", [
            'client_request_id' => (string) Str::uuid(),
        ])->assertCreated()->json();

        $this->assertSame((int) $firstAttempt['id'], (int) $secondAttempt['id']);
        $this->assertDatabaseCount('taxonomy_mock_attempts', 1);
        $this->assertDatabaseCount('taxonomy_mock_attempt_answers', 2);
    }

    public function test_practice_start_ignores_non_uuid_request_header_when_body_client_request_id_is_valid(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildSimpleTaxonomy();

        $question = $this->createTaxonomyQuestion($category, 'Practice header isolation');
        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
        ]);

        $requestId = (string) Str::uuid();
        $payload = [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'topic_id' => $masterTopic->id,
            'mode' => 'mixed',
            'question_count' => 1,
            'question_ids' => [$question->id],
            'client_request_id' => $requestId,
        ];

        $first = $this->actingAs($user)
            ->withHeaders(['X-Request-ID' => 'student-'.Str::uuid().'-trace-suffix'])
            ->postJson('/api/practice-sessions', $payload)
            ->assertCreated();

        $second = $this->actingAs($user)
            ->withHeaders(['X-Request-ID' => str_repeat('student-', 10)])
            ->postJson('/api/practice-sessions', $payload)
            ->assertCreated();

        $this->assertSame((int) $first->json('id'), (int) $second->json('id'));
        $this->assertDatabaseHas('taxonomy_practice_sessions', [
            'client_request_id' => $requestId,
        ]);
    }

    public function test_mock_start_does_not_fallback_to_request_header_when_client_request_id_is_missing(): void
    {
        [$exam, $subject, $masterTopic, $category] = $this->buildSimpleTaxonomy();

        $questions = [
            $this->createTaxonomyQuestion($category, 'No body id 1'),
            $this->createTaxonomyQuestion($category, 'No body id 2'),
        ];

        $mock = $this->createTaxonomyMock($exam, 'Headerless Mock', 'full', $questions, [
            'primary_subject_id' => $subject->id,
            'primary_master_topic_id' => $masterTopic->id,
        ]);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
        ]);

        $response = $this->actingAs($user)
            ->withHeaders(['X-Request-ID' => 'app-1722752282-deadbeef'])
            ->postJson("/api/mock-tests/{$mock->id}/start", [])
            ->assertCreated();

        $attemptId = (int) $response->json('id');

        $this->assertDatabaseHas('taxonomy_mock_attempts', [
            'id' => $attemptId,
            'client_request_id' => null,
        ]);
    }

    protected function buildSimpleTaxonomy(): array
    {
        Exam::query()->create([
            'name' => 'Phase C Exam',
            'slug' => 'phase-c-exam',
            'code' => 'PHEXAM',
            'status' => 'active',
        ]);

        $exam = TaxonomyExam::query()->create([
            'name' => 'Phase C Exam',
            'slug' => 'phase-c-exam',
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Reasoning',
            'slug' => 'reasoning-phase-c',
            'is_active' => true,
        ]);

        $masterTopic = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Analogy',
            'slug' => 'analogy-phase-c',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $category = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $masterTopic->id,
            'name' => 'Direct Analogy',
            'slug' => 'direct-analogy-phase-c',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$exam, $subject, $masterTopic, $category];
    }

    protected function createTaxonomyQuestion(
        TaxonomyCategoryTopic $category,
        string $questionText,
        string $correctOption = 'A',
        string $difficulty = 'medium'
    ): TaxonomyQuestion {
        return TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'PHC-'.(string) Str::uuid(),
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
};
