<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\MockAttempt;
use App\Models\MockAttemptAnswer;
use App\Models\MockTest;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use App\Models\UserTopicGlobalWeakness;
use App\Models\TopicPerformance;
use App\Services\GlobalWeaknessService;
use App\Services\MockService;
use App\Services\WeaknessDetectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WeaknessDetectionSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_calculates_topic_weakness_with_the_configured_formula(): void
    {
        [$user, $mockTest, $topic] = $this->createBaseFixture();

        $questionOne = $this->createQuestion($mockTest, $topic, 'easy');
        $questionTwo = $this->createQuestion($mockTest, $topic, 'easy');

        $wrongOption = $questionOne->options()->where('option_key', 'B')->firstOrFail();

        $attempt = MockAttempt::create([
            'mock_test_id' => $mockTest->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'started_at' => now()->subMinutes(20),
            'submitted_at' => now(),
        ]);

        MockAttemptAnswer::create([
            'mock_attempt_id' => $attempt->id,
            'question_id' => $questionOne->id,
            'selected_option_id' => $wrongOption->id,
            'is_correct' => false,
            'time_spent_seconds' => 10,
            'position' => 1,
        ]);

        MockAttemptAnswer::create([
            'mock_attempt_id' => $attempt->id,
            'question_id' => $questionTwo->id,
            'selected_option_id' => null,
            'is_correct' => null,
            'time_spent_seconds' => 0,
            'position' => 2,
        ]);

        $analysis = app(WeaknessDetectionService::class)->analyze($attempt->fresh());
        $topicAnalysis = collect($analysis['topics'])->firstWhere('topic_id', $topic->id);

        $this->assertNotNull($topicAnalysis);
        $this->assertSame(0.7, $topicAnalysis['P']);
        $this->assertSame(0.15, $topicAnalysis['B']);
        $this->assertSame(0.745, $topicAnalysis['Raw']);
        $this->assertSame(0.5, $topicAnalysis['Confidence']);
        $this->assertSame(37.25, $topicAnalysis['Weakness']);
    }

    public function test_submit_treats_e_option_as_unattempted_and_stores_weakness_analysis(): void
    {
        [$user, $mockTest, $topic] = $this->createBaseFixture();

        $questionOne = $this->createQuestion($mockTest, $topic, 'easy');
        $questionTwo = $this->createQuestion($mockTest, $topic, 'medium');

        $skipOption = $questionOne->options()->where('option_key', 'E')->firstOrFail();
        $correctOption = $questionTwo->options()->where('option_key', 'A')->firstOrFail();

        $attempt = MockAttempt::create([
            'mock_test_id' => $mockTest->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(15),
        ]);

        MockAttemptAnswer::create([
            'mock_attempt_id' => $attempt->id,
            'question_id' => $questionOne->id,
            'selected_option_id' => $skipOption->id,
            'is_correct' => false,
            'time_spent_seconds' => 12,
            'position' => 1,
        ]);

        MockAttemptAnswer::create([
            'mock_attempt_id' => $attempt->id,
            'question_id' => $questionTwo->id,
            'selected_option_id' => $correctOption->id,
            'is_correct' => true,
            'time_spent_seconds' => 48,
            'position' => 2,
        ]);

        $submitted = app(MockService::class)->submit($attempt->fresh());

        $this->assertSame('submitted', $submitted->status);
        $this->assertSame(1, $submitted->correct_count);
        $this->assertSame(0, $submitted->wrong_count);
        $this->assertSame(1, $submitted->skipped_count);
        $this->assertIsArray($submitted->analysis);
        $this->assertArrayHasKey('topics', $submitted->analysis);
        $this->assertArrayHasKey('ui', $submitted->analysis);
    }

    public function test_sectional_topic_mock_persists_topic_performance_and_global_rows(): void
    {
        [$user, , $topic] = $this->createBaseFixture();

        $secondTopic = Topic::create([
            'subject_id' => $topic->subject_id,
            'name' => 'Percentage',
            'slug' => 'percentage',
        ]);

        $mockTest = MockTest::create([
            'exam_id' => $topic->subject->exam_id,
            'title' => 'Profit and Loss Topic Test',
            'slug' => 'profit-loss-topic-test',
            'category' => 'sectional',
            'difficulty' => 'adaptive',
            'duration_minutes' => 30,
            'question_count' => 2,
            'status' => 'active',
            'visibility_plan' => 'all',
            'meta' => [
                'generated_type' => 'topic',
                'topic_id' => $topic->id,
                'subject_id' => $topic->subject_id,
                'mark_per_question' => 1,
                'negative_mark' => 0,
            ],
        ]);

        $user->update(['selected_exam_id' => $topic->subject->exam_id]);

        $questionOne = $this->createQuestion($mockTest, $topic, 'medium');
        $questionTwo = $this->createQuestion($mockTest, $topic, 'hard');
        $wrongOption = $questionOne->options()->where('option_key', 'B')->firstOrFail();
        $correctOption = $questionTwo->options()->where('option_key', 'A')->firstOrFail();

        $attempt = MockAttempt::create([
            'mock_test_id' => $mockTest->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(12),
        ]);

        MockAttemptAnswer::create([
            'mock_attempt_id' => $attempt->id,
            'question_id' => $questionOne->id,
            'selected_option_id' => $wrongOption->id,
            'is_correct' => false,
            'time_spent_seconds' => 18,
            'position' => 1,
        ]);

        MockAttemptAnswer::create([
            'mock_attempt_id' => $attempt->id,
            'question_id' => $questionTwo->id,
            'selected_option_id' => $correctOption->id,
            'is_correct' => true,
            'time_spent_seconds' => 70,
            'position' => 2,
        ]);

        $submitted = app(MockService::class)->submit($attempt->fresh());

        $this->assertSame('topic', $submitted->analysis['mock_type']);
        $this->assertDatabaseHas('topic_performances', [
            'mock_attempt_id' => $submitted->id,
            'topic_id' => $topic->id,
            'mock_type' => 'topic',
        ]);

        $performance = TopicPerformance::query()->where('mock_attempt_id', $submitted->id)->where('topic_id', $topic->id)->first();
        $this->assertNotNull($performance);
        $this->assertSame(2, $performance->num_questions);

        $globalRows = UserTopicGlobalWeakness::query()->where('user_id', $user->id)->get()->keyBy('topic_id');
        $this->assertTrue($globalRows->has($topic->id));
        $this->assertTrue($globalRows->has($secondTopic->id));
        $this->assertSame(
            round((float) data_get($globalRows->get($secondTopic->id)->meta, 'subject_average'), 4),
            round((float) $globalRows->get($secondTopic->id)->global_weakness, 4)
        );
    }

    public function test_pyq_generated_mock_is_treated_as_full_for_global_context(): void
    {
        [$user, , $topic] = $this->createBaseFixture();

        $mockTest = MockTest::create([
            'exam_id' => $topic->subject->exam_id,
            'title' => 'PYQ Haryana Set',
            'slug' => 'pyq-haryana-set',
            'category' => 'sectional',
            'difficulty' => 'adaptive',
            'duration_minutes' => 30,
            'question_count' => 1,
            'status' => 'active',
            'visibility_plan' => 'all',
            'meta' => [
                'generated_type' => 'pyq',
                'mark_per_question' => 1,
                'negative_mark' => 0,
            ],
        ]);

        $question = $this->createQuestion($mockTest, $topic, 'medium');
        $correctOption = $question->options()->where('option_key', 'A')->firstOrFail();

        $attempt = MockAttempt::create([
            'mock_test_id' => $mockTest->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(5),
        ]);

        MockAttemptAnswer::create([
            'mock_attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'selected_option_id' => $correctOption->id,
            'is_correct' => true,
            'time_spent_seconds' => 40,
            'position' => 1,
        ]);

        $submitted = app(MockService::class)->submit($attempt->fresh());

        $this->assertSame('full', $submitted->analysis['mock_type']);
        $this->assertDatabaseHas('topic_performances', [
            'mock_attempt_id' => $submitted->id,
            'topic_id' => $topic->id,
            'mock_type' => 'full',
        ]);
    }

    protected function createBaseFixture(): array
    {
        $user = User::factory()->create();
        $exam = Exam::create([
            'name' => 'CET Group D',
            'slug' => 'cet-group-d',
            'code' => 'CETGD',
        ]);
        $subject = Subject::create([
            'exam_id' => $exam->id,
            'name' => 'Mathematics',
            'slug' => 'mathematics',
            'icon' => 'BookOpen',
        ]);
        $topic = Topic::create([
            'subject_id' => $subject->id,
            'name' => 'Profit and Loss',
            'slug' => 'profit-and-loss',
        ]);
        $mockTest = MockTest::create([
            'exam_id' => $exam->id,
            'title' => 'FULL MOCK 01',
            'slug' => 'full-mock-01-test',
            'category' => 'full',
            'difficulty' => 'medium',
            'duration_minutes' => 90,
            'question_count' => 2,
            'status' => 'active',
            'visibility_plan' => 'all',
            'meta' => [
                'mark_per_question' => 1,
                'negative_mark' => 0,
            ],
        ]);

        return [$user, $mockTest, $topic];
    }

    protected function createQuestion(MockTest $mockTest, Topic $topic, string $difficulty): Question
    {
        $question = Question::create([
            'exam_id' => $mockTest->exam_id,
            'subject_id' => $topic->subject_id,
            'topic_id' => $topic->id,
            'question_type' => 'mcq',
            'difficulty' => $difficulty,
            'language' => 'english',
            'question_text' => 'Sample question '.$difficulty,
            'is_active' => true,
        ]);

        $optionA = QuestionOption::create([
            'question_id' => $question->id,
            'option_key' => 'A',
            'option_text' => 'Correct option',
            'is_correct' => true,
        ]);

        QuestionOption::create([
            'question_id' => $question->id,
            'option_key' => 'B',
            'option_text' => 'Wrong option',
            'is_correct' => false,
        ]);

        QuestionOption::create([
            'question_id' => $question->id,
            'option_key' => 'E',
            'option_text' => 'Not Attempted',
            'is_correct' => false,
        ]);

        $mockTest->questions()->attach($question->id, ['position' => $mockTest->questions()->count() + 1]);

        return $question->fresh('options');
    }
}
