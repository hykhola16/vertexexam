<?php

namespace Tests\Feature;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomyQuestionReport;
use App\Models\TaxonomySubject;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaxonomyQuestionReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_report_question_from_submitted_solution_review_on_web(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        [, , , $category] = $this->buildSingleCategoryTaxonomy();
        $question = $this->createTaxonomyQuestion($category, 'Reported web question');
        $mock = $this->createTaxonomyMock($question);
        $attempt = $this->createMockAttempt($mock, $student, 'submitted');
        $answer = $this->seedAttemptAnswer($attempt, $question);

        $response = $this->actingAs($student)->postJson("/student-api/mock-attempts/{$attempt->id}/report-question", [
            'answer_id' => $answer->id,
            'issue_type' => TaxonomyQuestionReport::ISSUE_FORMATTING,
            'more_info' => 'Option alignment is broken on the web view.',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('reported', true)
            ->assertJsonPath('result.issue_type', TaxonomyQuestionReport::ISSUE_FORMATTING)
            ->assertJsonPath('result.student_report_count', 1);

        $this->assertDatabaseHas('taxonomy_question_reports', [
            'taxonomy_question_id' => $question->id,
            'user_id' => $student->id,
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_mock_attempt_answer_id' => $answer->id,
            'issue_type' => TaxonomyQuestionReport::ISSUE_FORMATTING,
            'reported_via' => 'web',
            'more_info' => 'Option alignment is broken on the web view.',
            'status' => TaxonomyQuestionReport::STATUS_OPEN,
        ]);

        $report = TaxonomyQuestionReport::query()->firstOrFail();

        $this->assertSame('Reported web question', data_get($report->question_snapshot, 'question_text_en'));
    }

    public function test_student_can_report_question_from_submitted_solution_review_on_mobile_api(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        Sanctum::actingAs($student);

        [, , , $category] = $this->buildSingleCategoryTaxonomy();
        $question = $this->createTaxonomyQuestion($category, 'Reported mobile question');
        $mock = $this->createTaxonomyMock($question);
        $attempt = $this->createMockAttempt($mock, $student, 'submitted');
        $answer = $this->seedAttemptAnswer($attempt, $question);

        $response = $this->postJson("/api/mock-attempts/{$attempt->id}/report-question", [
            'answer_id' => $answer->id,
            'issue_type' => TaxonomyQuestionReport::ISSUE_IMAGE_NOT_VISIBLE,
            'more_info' => 'Image is not loading in the app.',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('reported', true)
            ->assertJsonPath('result.issue_type', TaxonomyQuestionReport::ISSUE_IMAGE_NOT_VISIBLE);

        $this->assertDatabaseHas('taxonomy_question_reports', [
            'taxonomy_question_id' => $question->id,
            'user_id' => $student->id,
            'reported_via' => 'mobile',
            'issue_type' => TaxonomyQuestionReport::ISSUE_IMAGE_NOT_VISIBLE,
        ]);
    }

    public function test_student_cannot_report_question_while_attempt_is_running(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        [, , , $category] = $this->buildSingleCategoryTaxonomy();
        $question = $this->createTaxonomyQuestion($category, 'Running attempt question');
        $mock = $this->createTaxonomyMock($question);
        $attempt = $this->createMockAttempt($mock, $student, 'in_progress');
        $answer = $this->seedAttemptAnswer($attempt, $question);

        $response = $this->actingAs($student)->postJson("/student-api/mock-attempts/{$attempt->id}/report-question", [
            'answer_id' => $answer->id,
            'issue_type' => TaxonomyQuestionReport::ISSUE_WRONG_QUESTION,
        ]);

        $response
            ->assertStatus(422)
            ->assertJsonValidationErrors('attempt');

        $this->assertDatabaseCount('taxonomy_question_reports', 0);
    }

    public function test_admin_can_view_reported_questions_in_admin_inbox(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $studentOne = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);
        $studentTwo = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
        ]);

        [, , , $category] = $this->buildSingleCategoryTaxonomy();
        $question = $this->createTaxonomyQuestion($category, 'Admin inbox reported question');
        $mock = $this->createTaxonomyMock($question);
        $attemptOne = $this->createMockAttempt($mock, $studentOne, 'submitted');
        $attemptTwo = $this->createMockAttempt($mock, $studentTwo, 'submitted');
        $answerOne = $this->seedAttemptAnswer($attemptOne, $question);
        $answerTwo = $this->seedAttemptAnswer($attemptTwo, $question);

        TaxonomyQuestionReport::query()->create([
            'taxonomy_question_id' => $question->id,
            'user_id' => $studentOne->id,
            'taxonomy_mock_attempt_id' => $attemptOne->id,
            'taxonomy_mock_attempt_answer_id' => $answerOne->id,
            'issue_type' => TaxonomyQuestionReport::ISSUE_FORMATTING,
            'more_info' => 'First student note',
            'reported_via' => 'web',
            'question_snapshot' => ['question_text_en' => $question->question_text],
            'status' => TaxonomyQuestionReport::STATUS_OPEN,
        ]);

        TaxonomyQuestionReport::query()->create([
            'taxonomy_question_id' => $question->id,
            'user_id' => $studentTwo->id,
            'taxonomy_mock_attempt_id' => $attemptTwo->id,
            'taxonomy_mock_attempt_answer_id' => $answerTwo->id,
            'issue_type' => TaxonomyQuestionReport::ISSUE_OTHER,
            'more_info' => 'Second student note',
            'reported_via' => 'mobile',
            'question_snapshot' => ['question_text_en' => $question->question_text],
            'status' => TaxonomyQuestionReport::STATUS_OPEN,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.reported-questions.index'));

        $editHref = route('admin.taxonomy.questions.index', [
            'search' => $question->question_uid,
            'edit' => $question->id,
        ]);

        $response->assertOk();
        $response->assertSee('Reported Questions');
        $response->assertSee('Admin inbox reported question');
        $response->assertSee('2 students reported');
        $response->assertSee('Formatting Issue');
        $response->assertSee('Second student note');
        $response->assertSee(e($editHref), false);
    }

    protected function buildSingleCategoryTaxonomy(): array
    {
        $exam = TaxonomyExam::query()->create([
            'name' => 'Report Exam',
            'slug' => 'report-exam',
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Reasoning',
            'slug' => 'reasoning',
            'is_active' => true,
        ]);

        $master = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Analogy',
            'slug' => 'analogy',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $category = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $master->id,
            'name' => 'Direct Analogy',
            'slug' => 'direct-analogy',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$exam, $subject, $master, $category];
    }

    protected function createTaxonomyQuestion(TaxonomyCategoryTopic $category, string $questionText): TaxonomyQuestion
    {
        return TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'Q-'.TaxonomyQuestion::query()->count().'-'.(string) Str::uuid(),
            'question_text' => $questionText,
            'language' => 'english',
            'difficulty' => 'medium',
            'source_name' => 'Feature Test',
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
                'correct_option' => 'A',
                'explanation_en' => 'Explanation',
                'explanation_hi' => '',
            ],
            'is_active' => true,
        ]);
    }

    protected function createTaxonomyMock(TaxonomyQuestion $question): TaxonomyMock
    {
        $exam = $question->categoryTopic->masterTopic->subject->exam;
        $subject = $question->categoryTopic->masterTopic->subject;
        $master = $question->categoryTopic->masterTopic;

        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Report Mock',
            'slug' => 'report-mock-'.TaxonomyMock::query()->count(),
            'mock_type' => 'full',
            'total_questions' => 1,
            'duration_minutes' => 60,
            'order_mode' => 'random',
            'builder_payload' => [
                'mock_type' => 'full',
                'subjects' => [[
                    'subject_id' => $subject->id,
                    'subject_name' => $subject->name,
                    'question_count' => 1,
                    'masters' => [[
                        'master_topic_id' => $master->id,
                        'question_count' => 1,
                    ]],
                ]],
            ],
            'summary_payload' => [],
            'is_active' => true,
        ]);

        TaxonomyMockQuestion::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'taxonomy_question_id' => $question->id,
            'position' => 1,
            'selection_meta' => [],
        ]);

        return $mock;
    }

    protected function createMockAttempt(TaxonomyMock $mock, User $user, string $status): TaxonomyMockAttempt
    {
        $startedAt = Carbon::parse('2026-06-21 10:00:00');
        $submittedAt = $status === 'submitted' ? Carbon::parse('2026-06-21 10:30:00') : null;

        return TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => $status,
            'score' => 0,
            'accuracy' => 0,
            'correct_count' => 0,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'time_spent_seconds' => $status === 'submitted' ? 1800 : 600,
            'time_remaining_seconds' => $status === 'submitted' ? 0 : 3000,
            'started_at' => $startedAt,
            'submitted_at' => $submittedAt,
            'created_at' => $startedAt,
            'updated_at' => $submittedAt ?? $startedAt,
        ]);
    }

    protected function seedAttemptAnswer(TaxonomyMockAttempt $attempt, TaxonomyQuestion $question): TaxonomyMockAttemptAnswer
    {
        return TaxonomyMockAttemptAnswer::query()->create([
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_question_id' => $question->id,
            'selected_option_key' => 'A',
            'is_correct' => true,
            'is_marked_for_review' => false,
            'time_spent_seconds' => 45,
            'position' => 1,
            'created_at' => $attempt->created_at,
            'updated_at' => $attempt->updated_at,
        ]);
    }
}
