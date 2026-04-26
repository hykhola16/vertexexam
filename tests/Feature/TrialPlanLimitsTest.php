<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\MockTest;
use App\Models\PlanAccessRule;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $exam = $this->createExam('practice-cap');
        [$subject, $topic] = $this->createSubjectTopic($exam, 'Mathematics', 'Algebra');
        $user = $this->createTrialUser($exam);

        Sanctum::actingAs($user);

        for ($i = 1; $i <= 30; $i++) {
            $this->createQuestion($exam, $subject, $topic, "Practice question {$i}");
        }

        $response = $this->postJson('/api/practice-sessions', [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'topic_id' => $topic->id,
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
        $exam = $this->createExam('full-mock-cap');
        [$subject, $topic] = $this->createSubjectTopic($exam, 'Reasoning', 'Analogy');
        $user = $this->createTrialUser($exam);

        Sanctum::actingAs($user);

        $diagnostic = $this->createTrialMock($exam, $subject, $topic, [
            'title' => 'Diagnostic Mock',
            'slug' => 'diagnostic-mock',
            'category' => 'full',
            'meta' => [
                'generated_type' => 'diagnostic',
                'diagnostic' => true,
            ],
        ]);

        $fullOne = $this->createTrialMock($exam, $subject, $topic, [
            'title' => 'Full Mock 1',
            'slug' => 'full-mock-1',
            'category' => 'full',
        ]);

        $fullTwo = $this->createTrialMock($exam, $subject, $topic, [
            'title' => 'Full Mock 2',
            'slug' => 'full-mock-2',
            'category' => 'full',
        ]);

        $fullThree = $this->createTrialMock($exam, $subject, $topic, [
            'title' => 'Full Mock 3',
            'slug' => 'full-mock-3',
            'category' => 'full',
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
        $exam = $this->createExam('subject-mock-cap');
        $user = $this->createTrialUser($exam);

        Sanctum::actingAs($user);

        $subjects = [
            $this->createSubjectTopic($exam, 'Physics', 'Motion'),
            $this->createSubjectTopic($exam, 'Chemistry', 'Bonding'),
            $this->createSubjectTopic($exam, 'Biology', 'Cell'),
            $this->createSubjectTopic($exam, 'History', 'Modern India'),
        ];

        $mocks = [];
        foreach ($subjects as $index => [$subject, $topic]) {
            $mocks[] = $this->createTrialMock($exam, $subject, $topic, [
                'title' => 'Subject Test '.($index + 1),
                'slug' => 'subject-test-'.($index + 1),
                'category' => 'sectional',
                'meta' => [
                    'generated_type' => 'subject',
                    'subject_id' => $subject->id,
                ],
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
        $exam = $this->createExam('topic-mock-cap');
        $user = $this->createTrialUser($exam);

        Sanctum::actingAs($user);

        [$subjectA, $topicA1] = $this->createSubjectTopic($exam, 'English', 'Grammar 1');
        [, $topicA2] = $this->createSubjectTopic($exam, 'English', 'Grammar 2');
        [, $topicA3] = $this->createSubjectTopic($exam, 'English', 'Grammar 3');
        [, $topicA4] = $this->createSubjectTopic($exam, 'English', 'Grammar 4');

        [$subjectB, $topicB1] = $this->createSubjectTopic($exam, 'Polity', 'Constitution 1');
        [, $topicB2] = $this->createSubjectTopic($exam, 'Polity', 'Constitution 2');
        [, $topicB3] = $this->createSubjectTopic($exam, 'Polity', 'Constitution 3');

        [$subjectC, $topicC1] = $this->createSubjectTopic($exam, 'Geography', 'Climate 1');

        $englishMocks = [
            $this->createTopicMock($exam, $subjectA, $topicA1, 'english-topic-1'),
            $this->createTopicMock($exam, $subjectA, $topicA2, 'english-topic-2'),
            $this->createTopicMock($exam, $subjectA, $topicA3, 'english-topic-3'),
            $this->createTopicMock($exam, $subjectA, $topicA4, 'english-topic-4'),
        ];

        $polityMocks = [
            $this->createTopicMock($exam, $subjectB, $topicB1, 'polity-topic-1'),
            $this->createTopicMock($exam, $subjectB, $topicB2, 'polity-topic-2'),
            $this->createTopicMock($exam, $subjectB, $topicB3, 'polity-topic-3'),
        ];

        $geographyMock = $this->createTopicMock($exam, $subjectC, $topicC1, 'geography-topic-1');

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

    protected function createTrialUser(Exam $exam): User
    {
        return User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'trial',
            'selected_exam_id' => $exam->id,
            'trial_started_at' => now(),
            'trial_ends_at' => now()->addDays(2),
        ]);
    }

    protected function createExam(string $suffix): Exam
    {
        return Exam::query()->create([
            'name' => 'Exam '.ucfirst($suffix),
            'slug' => 'exam-'.$suffix,
            'code' => strtoupper(substr(str_replace('-', '', $suffix), 0, 6)),
            'status' => 'active',
        ]);
    }

    protected function createSubjectTopic(Exam $exam, string $subjectName, string $topicName): array
    {
        $subject = Subject::query()->create([
            'exam_id' => $exam->id,
            'name' => $subjectName,
            'slug' => strtolower(str_replace(' ', '-', $subjectName)).'-'.Subject::query()->count(),
            'sort_order' => Subject::query()->count() + 1,
        ]);

        $topic = Topic::query()->create([
            'subject_id' => $subject->id,
            'name' => $topicName,
            'slug' => strtolower(str_replace(' ', '-', $topicName)).'-'.Topic::query()->count(),
            'sort_order' => Topic::query()->count() + 1,
            'display_order' => Topic::query()->count() + 1,
            'is_active' => true,
            'planner_enabled' => true,
            'practice_enabled' => true,
            'revision_enabled' => true,
            'mock_enabled' => true,
        ]);

        return [$subject, $topic];
    }

    protected function createQuestion(Exam $exam, Subject $subject, Topic $topic, string $questionText, array $overrides = []): Question
    {
        $question = Question::query()->create(array_merge([
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'topic_id' => $topic->id,
            'question_type' => 'mcq',
            'difficulty' => 'hard',
            'language' => 'english',
            'is_pyq' => false,
            'question_text' => $questionText,
            'is_active' => true,
        ], $overrides));

        foreach (['A', 'B', 'C', 'D'] as $index => $optionKey) {
            QuestionOption::query()->create([
                'question_id' => $question->id,
                'option_key' => $optionKey,
                'option_text' => $questionText.' option '.$optionKey,
                'is_correct' => $index === 0,
            ]);
        }

        return $question;
    }

    protected function createTrialMock(Exam $exam, Subject $subject, Topic $topic, array $overrides = []): MockTest
    {
        $question = $this->createQuestion(
            $exam,
            $subject,
            $topic,
            $overrides['title'] ?? 'Mock Question',
            [
                'is_pyq' => (bool) (($overrides['question_overrides']['is_pyq'] ?? false)),
                'source_name' => $overrides['question_overrides']['source_name'] ?? null,
                'pyq_year' => $overrides['question_overrides']['pyq_year'] ?? null,
            ]
        );

        $mock = MockTest::query()->create([
            'exam_id' => $exam->id,
            'title' => $overrides['title'] ?? 'Mock Test',
            'slug' => $overrides['slug'] ?? 'mock-test-'.MockTest::query()->count(),
            'category' => $overrides['category'] ?? 'full',
            'difficulty' => $overrides['difficulty'] ?? 'adaptive',
            'duration_minutes' => $overrides['duration_minutes'] ?? 10,
            'question_count' => 1,
            'visibility_plan' => $overrides['visibility_plan'] ?? 'all',
            'status' => 'active',
            'labels' => $overrides['labels'] ?? [],
            'instructions' => $overrides['instructions'] ?? [],
            'meta' => $overrides['meta'] ?? [],
        ]);

        $mock->questions()->attach($question->id, ['position' => 1]);

        return $mock;
    }

    protected function createTopicMock(Exam $exam, Subject $subject, Topic $topic, string $slug): MockTest
    {
        return $this->createTrialMock($exam, $subject, $topic, [
            'title' => 'Topic Test '.strtoupper(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'category' => 'sectional',
            'meta' => [
                'generated_type' => 'topic',
                'subject_id' => $subject->id,
                'topic_id' => $topic->id,
            ],
        ]);
    }
}
