<?php

namespace Tests\Unit;

use App\Models\Exam;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomyRevisionItem;
use App\Models\TaxonomySubject;
use App\Models\User;
use App\Services\ReadinessService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReadinessServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_starts_at_zero_when_readiness_evidence_is_missing(): void
    {
        $user = User::factory()->create();

        $payload = app(ReadinessService::class)->calculate($user);

        $this->assertSame(0.0, $payload['score']);
        $this->assertSame('Foundation Mode', $payload['band']);
        $this->assertSame('Insufficient Data', $payload['confidence']);
        $this->assertContains('no_full_mock', $payload['confidence_reasons']);
    }

    public function test_one_strong_mock_is_still_conservative_with_low_evidence(): void
    {
        ['legacyExam' => $legacyExam, 'taxonomyExam' => $taxonomyExam, 'questionsBySubject' => $questionsBySubject] = $this->createExamGraph();

        $user = User::factory()->create([
            'selected_exam_id' => $taxonomyExam->id,
            'created_at' => now()->subDays(35),
        ]);

        $this->createSubmittedFullMock(
            $user,
            $taxonomyExam,
            $questionsBySubject,
            'single-strong-mock',
            [17, 17],
            now()->subDay()
        );

        $payload = app(ReadinessService::class)->calculate($user);

        $this->assertGreaterThan(48, $payload['score']);
        $this->assertLessThan(60, $payload['score']);
        $this->assertContains($payload['band'], ['Developing', 'Competitive Build']);
        $this->assertSame('Low', $payload['confidence']);
        $this->assertGreaterThan(85, $payload['components']['mock_performance']['score']);
    }

    public function test_repeated_balanced_mocks_with_supporting_practice_push_readiness_high(): void
    {
        ['legacyExam' => $legacyExam, 'taxonomyExam' => $taxonomyExam, 'questionsBySubject' => $questionsBySubject] = $this->createExamGraph();

        $user = User::factory()->create([
            'selected_exam_id' => $taxonomyExam->id,
            'created_at' => now()->subDays(45),
        ]);

        $this->createSubmittedFullMock(
            $user,
            $taxonomyExam,
            $questionsBySubject,
            'full-mock-1',
            [16, 16],
            now()->subDays(6)
        );
        $this->createSubmittedFullMock(
            $user,
            $taxonomyExam,
            $questionsBySubject,
            'full-mock-2',
            [16, 17],
            now()->subDays(4)
        );
        $this->createSubmittedFullMock(
            $user,
            $taxonomyExam,
            $questionsBySubject,
            'full-mock-3',
            [17, 17],
            now()->subDays(2)
        );

        $this->createPracticeSessions($user, $taxonomyExam, $questionsBySubject->flatten(1), 6, 30, 24);
        $this->createRevisionItems($user, $questionsBySubject->flatten(1)->take(12), now()->subDays(1));

        $payload = app(ReadinessService::class)->calculate($user);

        $this->assertGreaterThanOrEqual(71, $payload['score']);
        $this->assertContains($payload['band'], ['Strong Readiness', 'Near Exam-Ready']);
        $this->assertContains($payload['confidence'], ['Medium', 'High']);
        $this->assertGreaterThan(80, $payload['breakdown']['mock']);
        $this->assertGreaterThan(60, $payload['breakdown']['weakest_subject']);
    }

    protected function createExamGraph(): array
    {
        $suffix = substr((string) str()->uuid(), 0, 8);
        $examSlug = 'hssc-group-d-test-'.$suffix;
        $examName = 'HSSC Group D Test '.$suffix;

        $legacyExam = Exam::query()->create([
            'name' => $examName,
            'slug' => $examSlug,
            'code' => 'HSSC-GD-T',
            'status' => 'active',
        ]);

        $taxonomyExam = TaxonomyExam::query()->create([
            'name' => $examName,
            'slug' => $examSlug,
            'is_active' => true,
        ]);

        $subjectNames = ['General Knowledge', 'Reasoning'];
        $questionsBySubject = collect();
        $questionSequence = 1;

        foreach ($subjectNames as $subjectIndex => $subjectName) {
            $subject = TaxonomySubject::query()->create([
                'taxonomy_exam_id' => $taxonomyExam->id,
                'name' => $subjectName,
                'slug' => 'subject-'.($subjectIndex + 1),
                'is_active' => true,
            ]);

            $subjectQuestions = collect();
            for ($masterIndex = 1; $masterIndex <= 2; $masterIndex++) {
                $master = TaxonomyMasterTopic::query()->create([
                    'taxonomy_subject_id' => $subject->id,
                    'name' => $subjectName.' Topic '.$masterIndex,
                    'slug' => 'subject-'.($subjectIndex + 1).'-topic-'.$masterIndex,
                    'sort_order' => $masterIndex,
                    'is_active' => true,
                ]);

                $category = TaxonomyCategoryTopic::query()->create([
                    'taxonomy_master_topic_id' => $master->id,
                    'name' => $subjectName.' Category '.$masterIndex,
                    'slug' => 'subject-'.($subjectIndex + 1).'-category-'.$masterIndex.'-'.uniqid(),
                    'sort_order' => $masterIndex,
                    'is_active' => true,
                ]);

                for ($questionIndex = 1; $questionIndex <= 10; $questionIndex++) {
                    $subjectQuestions->push(TaxonomyQuestion::query()->create([
                        'taxonomy_category_topic_id' => $category->id,
                        'question_uid' => 'q-'.$questionSequence,
                        'question_text' => 'Question '.$questionSequence,
                        'language' => 'english',
                        'is_active' => true,
                    ]));
                    $questionSequence++;
                }
            }

            $questionsBySubject->push($subjectQuestions->values());
        }

        return [
            'legacyExam' => $legacyExam,
            'taxonomyExam' => $taxonomyExam,
            'questionsBySubject' => $questionsBySubject,
        ];
    }

    protected function createSubmittedFullMock(
        User $user,
        TaxonomyExam $taxonomyExam,
        Collection $questionsBySubject,
        string $slug,
        array $subjectCorrectCounts,
        Carbon $submittedAt
    ): void {
        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $taxonomyExam->id,
            'created_by' => $user->id,
            'name' => ucfirst(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'mock_type' => 'full',
            'total_questions' => (int) $questionsBySubject->flatten(1)->count(),
            'duration_minutes' => 90,
            'order_mode' => 'fixed',
            'builder_payload' => [],
            'summary_payload' => [],
            'is_active' => true,
        ]);

        $totalCorrect = array_sum($subjectCorrectCounts);
        $totalQuestions = (int) $questionsBySubject->flatten(1)->count();
        $attempt = TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => $totalCorrect * 4,
            'accuracy' => round(($totalCorrect / max(1, $totalQuestions)) * 100, 1),
            'correct_count' => $totalCorrect,
            'wrong_count' => $totalQuestions - $totalCorrect,
            'skipped_count' => 0,
            'time_spent_seconds' => 3600,
            'started_at' => $submittedAt->copy()->subHour(),
            'submitted_at' => $submittedAt,
        ]);
        $attempt->timestamps = false;
        $attempt->created_at = $submittedAt;
        $attempt->updated_at = $submittedAt;
        $attempt->save();

        $rows = [];
        $position = 1;
        foreach ($questionsBySubject as $subjectIndex => $subjectQuestions) {
            $correctLimit = (int) ($subjectCorrectCounts[$subjectIndex] ?? 0);
            foreach ($subjectQuestions as $questionIndex => $question) {
                $rows[] = [
                    'taxonomy_mock_attempt_id' => $attempt->id,
                    'taxonomy_question_id' => $question->id,
                    'selected_option_key' => 'A',
                    'is_correct' => $questionIndex < $correctLimit,
                    'is_marked_for_review' => false,
                    'is_bookmarked' => false,
                    'time_spent_seconds' => 45,
                    'option_switch_count' => 0,
                    'final_answer_changed' => false,
                    'changed_answer_corrected' => false,
                    'was_revisited' => false,
                    'position' => $position,
                    'created_at' => $submittedAt,
                    'updated_at' => $submittedAt,
                ];
                $position++;
            }
        }

        DB::table('taxonomy_mock_attempt_answers')->insert($rows);
    }

    protected function createPracticeSessions(
        User $user,
        TaxonomyExam $taxonomyExam,
        Collection $questions,
        int $sessionCount,
        int $questionsPerSession,
        int $correctPerSession
    ): void {
        for ($sessionIndex = 0; $sessionIndex < $sessionCount; $sessionIndex++) {
            $startedAt = now()->subDays($sessionCount - $sessionIndex);
            $session = TaxonomyPracticeSession::query()->create([
                'user_id' => $user->id,
                'taxonomy_exam_id' => $taxonomyExam->id,
                'mode' => 'practice',
                'status' => 'completed',
                'question_count' => $questionsPerSession,
                'answered_count' => $questionsPerSession,
                'correct_count' => $correctPerSession,
                'wrong_count' => $questionsPerSession - $correctPerSession,
                'skipped_count' => 0,
                'time_spent_seconds' => 1800,
                'started_at' => $startedAt,
                'completed_at' => $startedAt->copy()->addMinutes(30),
                'meta' => [],
            ]);
            $session->timestamps = false;
            $session->created_at = $startedAt;
            $session->updated_at = $startedAt;
            $session->save();

            $rows = [];
            foreach ($questions->take($questionsPerSession)->values() as $questionIndex => $question) {
                $rows[] = [
                    'taxonomy_practice_session_id' => $session->id,
                    'taxonomy_question_id' => $question->id,
                    'selected_option_key' => 'A',
                    'is_correct' => $questionIndex < $correctPerSession,
                    'is_bookmarked' => false,
                    'is_skipped' => false,
                    'time_spent_seconds' => 60,
                    'position' => $questionIndex + 1,
                    'created_at' => $startedAt,
                    'updated_at' => $startedAt,
                ];
            }

            DB::table('taxonomy_practice_session_questions')->insert($rows);
        }
    }

    protected function createRevisionItems(User $user, Collection $questions, Carbon $reviewedAt): void
    {
        foreach ($questions as $question) {
            TaxonomyRevisionItem::query()->create([
                'user_id' => $user->id,
                'taxonomy_question_id' => $question->id,
                'source' => 'wrong_question',
                'status' => 'reviewed',
                'strength_score' => 2,
                'due_at' => $reviewedAt->copy()->addDays(2),
                'last_reviewed_at' => $reviewedAt,
                'next_interval_days' => 2,
                'meta' => ['estimated_time' => 4],
            ]);
        }
    }
}
