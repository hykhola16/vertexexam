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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FreeModeExperienceTest extends TestCase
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
    }

    public function test_bootstrap_enables_free_mode_experience_for_expired_trial_users(): void
    {
        $exam = $this->createExam();

        $expiredTrialUser = User::factory()->create([
            'email' => 'expired-trial@vertexexam.ai',
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'free',
            'selected_exam_id' => $exam->id,
            'trial_started_at' => now()->subDays(3),
            'trial_ends_at' => now()->subDay(),
        ]);

        $regularFreeUser = User::factory()->create([
            'email' => 'regular-free@vertexexam.ai',
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'free',
            'selected_exam_id' => $exam->id,
            'trial_started_at' => null,
            'trial_ends_at' => null,
        ]);

        Sanctum::actingAs($expiredTrialUser);

        $expiredTrialResponse = $this->getJson('/api/student/bootstrap');

        $expiredTrialResponse
            ->assertOk()
            ->assertJsonPath('ui.free_mode_experience.enabled', true)
            ->assertJsonPath('ui.free_mode_experience.source', 'expired_trial_default')
            ->assertJsonPath('ui.free_mode_experience.home.primary_cta.label', 'Start Free Practice')
            ->assertJsonPath('ui.free_mode_experience.mock.allowed_view', 'full');

        Sanctum::actingAs($regularFreeUser);

        $regularResponse = $this->getJson('/api/student/bootstrap');

        $regularResponse
            ->assertOk()
            ->assertJsonPath('ui.free_mode_experience.enabled', false);
    }

    public function test_expired_trial_free_mode_user_can_start_full_mock_but_not_subject_mock(): void
    {
        $exam = $this->createExam();
        [$subject, $topic] = $this->createSubjectTopic($exam);

        $user = User::factory()->create([
            'email' => 'expired-trial@vertexexam.ai',
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'free',
            'selected_exam_id' => $exam->id,
            'trial_started_at' => now()->subDays(3),
            'trial_ends_at' => now()->subDay(),
        ]);

        $fullMock = $this->createFreeExperienceMock($exam, $subject, $topic, [
            'title' => 'Free Full Mock',
            'slug' => 'free-full-mock',
            'category' => 'full',
        ]);

        $subjectMock = $this->createFreeExperienceMock($exam, $subject, $topic, [
            'title' => 'Free Subject Mock',
            'slug' => 'free-subject-mock',
            'category' => 'sectional',
            'meta' => [
                'generated_type' => 'subject',
                'subject_id' => $subject->id,
            ],
        ]);

        Sanctum::actingAs($user);

        $this->postJson("/api/mock-tests/{$fullMock->id}/start")
            ->assertCreated();

        $this->postJson("/api/mock-tests/{$subjectMock->id}/start")
            ->assertStatus(422)
            ->assertJsonValidationErrors('plan')
            ->assertJsonPath('errors.plan.0', 'Free mode currently unlocks only one weekly full mock. Upgrade to access subject, topic, and PYQ tests.');
    }

    protected function createExam(): Exam
    {
        return Exam::query()->create([
            'name' => 'Free Experience Exam',
            'slug' => 'free-experience-exam',
            'code' => 'FREEQA',
            'status' => 'active',
        ]);
    }

    protected function createSubjectTopic(Exam $exam): array
    {
        $subject = Subject::query()->create([
            'exam_id' => $exam->id,
            'name' => 'General Studies',
            'slug' => 'general-studies',
            'sort_order' => 1,
        ]);

        $topic = Topic::query()->create([
            'subject_id' => $subject->id,
            'name' => 'Basics',
            'slug' => 'basics',
            'sort_order' => 1,
            'display_order' => 1,
            'is_active' => true,
            'planner_enabled' => true,
            'practice_enabled' => true,
            'revision_enabled' => true,
            'mock_enabled' => true,
        ]);

        return [$subject, $topic];
    }

    protected function createFreeExperienceMock(Exam $exam, Subject $subject, Topic $topic, array $overrides = []): MockTest
    {
        $question = Question::query()->create([
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'topic_id' => $topic->id,
            'question_type' => 'mcq',
            'difficulty' => 'medium',
            'language' => 'english',
            'is_pyq' => false,
            'question_text' => ($overrides['title'] ?? 'Mock').' question',
            'is_active' => true,
        ]);

        foreach (['A', 'B', 'C', 'D'] as $index => $optionKey) {
            QuestionOption::query()->create([
                'question_id' => $question->id,
                'option_key' => $optionKey,
                'option_text' => 'Option '.$optionKey,
                'is_correct' => $index === 0,
            ]);
        }

        $mock = MockTest::query()->create([
            'exam_id' => $exam->id,
            'title' => $overrides['title'] ?? 'Mock Test',
            'slug' => $overrides['slug'] ?? 'mock-test',
            'category' => $overrides['category'] ?? 'full',
            'difficulty' => 'adaptive',
            'duration_minutes' => 10,
            'question_count' => 1,
            'visibility_plan' => 'all',
            'status' => 'active',
            'labels' => $overrides['labels'] ?? [],
            'instructions' => [],
            'meta' => $overrides['meta'] ?? [],
        ]);

        $mock->questions()->attach($question->id, ['position' => 1]);

        return $mock;
    }
}
