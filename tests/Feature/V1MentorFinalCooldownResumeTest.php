<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyPracticeSessionQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\User;
use App\Services\TaxonomyMentorPracticeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Tests\TestCase;

class V1MentorFinalCooldownResumeTest extends TestCase
{
    use RefreshDatabase;

    public function test_mentor_weak_topic_soft_avoids_recent_completed_practice_but_not_submitted_mock_history(): void
    {
        [, $exam, $subject, $master, $category] = $this->buildSingleCategoryTaxonomy('mentor-final-weak-soft-avoid');

        $user = $this->createStudent();
        $mockSeenQuestion = $this->createTaxonomyQuestion($category, 'Mock seen question');
        $recentPracticeQuestion = $this->createTaxonomyQuestion($category, 'Recent practice question');
        $freshQuestion = $this->createTaxonomyQuestion($category, 'Fresh question');

        $this->seedCategoryWeakness($user, $category, 82, 90, 10);
        $this->seedMasterWeakness($user, $master, 82, 1, 1, 1.0);

        $mock = $this->createTaxonomyMock($exam, 'Mentor Final Cooldown Mock');
        $attempt = $this->createMockAttempt($mock, $user, 'submitted', now()->subDay(), now()->subDays(2));
        $this->addMockAttemptAnswer($attempt, $mockSeenQuestion, 1);

        $recentSession = $this->createCompletedPracticeSession($user, $exam, $subject, $master, 'mentor_weak_topic', now()->subDays(2));
        $this->addPracticeSessionQuestion($recentSession, $recentPracticeQuestion, 1, 'A', true, false, 25);

        $payload = app(TaxonomyMentorPracticeService::class)->weakTopicPayloadForMaster($user, $master->id, $subject->id, 2);

        $this->assertNotNull($payload);
        $this->assertSame([$freshQuestion->id, $mockSeenQuestion->id], array_slice($payload['taxonomy_question_ids'], 0, 2));
        $this->assertNotContains($recentPracticeQuestion->id, array_slice($payload['taxonomy_question_ids'], 0, 2));
    }

    public function test_mentor_weak_topic_falls_back_to_recent_completed_practice_questions_oldest_first_when_pool_is_thin(): void
    {
        [, $exam, $subject, $master, $category] = $this->buildSingleCategoryTaxonomy('mentor-final-weak-fallback');

        $user = $this->createStudent();
        $oldestRecent = $this->createTaxonomyQuestion($category, 'Oldest recent question');
        $middleRecent = $this->createTaxonomyQuestion($category, 'Middle recent question');
        $newestRecent = $this->createTaxonomyQuestion($category, 'Newest recent question');

        $this->seedCategoryWeakness($user, $category, 79, 84, 9);
        $this->seedMasterWeakness($user, $master, 79, 1, 1, 1.0);

        $this->addPracticeSessionQuestion(
            $this->createCompletedPracticeSession($user, $exam, $subject, $master, 'mentor_weak_topic', now()->subDays(14)),
            $oldestRecent,
            1,
            'A',
            true,
            false,
            20
        );
        $this->addPracticeSessionQuestion(
            $this->createCompletedPracticeSession($user, $exam, $subject, $master, 'mentor_weak_topic', now()->subDays(7)),
            $middleRecent,
            1,
            'A',
            true,
            false,
            20
        );
        $this->addPracticeSessionQuestion(
            $this->createCompletedPracticeSession($user, $exam, $subject, $master, 'mentor_weak_topic', now()->subDays(2)),
            $newestRecent,
            1,
            'A',
            true,
            false,
            20
        );

        $payload = app(TaxonomyMentorPracticeService::class)->weakTopicPayloadForMaster($user, $master->id, $subject->id, 3);

        $this->assertNotNull($payload);
        $this->assertSame([$oldestRecent->id, $middleRecent->id, $newestRecent->id], $payload['taxonomy_question_ids']);
    }

    public function test_category_lane_soft_avoids_recent_completed_practice_questions_when_fresh_alternatives_exist(): void
    {
        [, $exam, $subject, $masterA, $categoryA] = $this->buildSingleCategoryTaxonomy('mentor-final-category-lane');
        $masterB = $this->createMasterTopic($subject, 'Series', 'series-mentor-final-category-lane', 2);
        $categoryB = $this->createCategoryTopic($masterB, 'Series Basics', 'series-basics-mentor-final-category-lane', 1);

        $user = $this->createStudent();
        $freshA = $this->createTaxonomyQuestion($categoryA, 'Fresh A');
        $recentA = $this->createTaxonomyQuestion($categoryA, 'Recent A');
        $freshB = $this->createTaxonomyQuestion($categoryB, 'Fresh B');
        $recentB = $this->createTaxonomyQuestion($categoryB, 'Recent B');

        $this->addPracticeSessionQuestion(
            $this->createCompletedPracticeSession($user, $exam, $subject, $masterA, 'mentor_full_improvement', now()->subDays(10)),
            $recentA,
            1,
            'A',
            true,
            false,
            20
        );
        $this->addPracticeSessionQuestion(
            $this->createCompletedPracticeSession($user, $exam, $subject, $masterB, 'mentor_full_improvement', now()->subDays(5)),
            $recentB,
            1,
            'A',
            true,
            false,
            20
        );

        $topics = collect([
            [
                'category_id' => $categoryA->id,
                'category_name' => $categoryA->name,
                'master_topic_id' => $masterA->id,
                'master_topic_name' => $masterA->name,
                'subject_name' => $subject->name,
                'final_score' => 91.2,
            ],
            [
                'category_id' => $categoryB->id,
                'category_name' => $categoryB->name,
                'master_topic_id' => $masterB->id,
                'master_topic_name' => $masterB->name,
                'subject_name' => $subject->name,
                'final_score' => 84.4,
            ],
        ]);

        $lane = (new ExposedFinalMentorPracticeService())->exposedBuildCategoryLane($user, $topics, 2, $subject->id, [], 1);

        $this->assertSame([$freshA->id, $freshB->id], $lane['question_ids']);
        $this->assertNotContains($recentA->id, $lane['question_ids']);
        $this->assertNotContains($recentB->id, $lane['question_ids']);
    }

    public function test_smart_improvement_in_progress_session_resumes_unchanged(): void
    {
        [, $exam, $subject, $master, $category] = $this->buildSingleCategoryTaxonomy('mentor-final-smart-resume');

        $user = $this->createStudent();
        $questions = collect(range(1, 5))->map(fn (int $index) => $this->createTaxonomyQuestion($category, 'Smart resume question '.$index));

        $session = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mentor_full_improvement',
            'status' => 'in_progress',
            'question_count' => 5,
            'timed' => false,
            'started_at' => now()->subMinutes(30),
            'meta' => [
                'language' => 'english',
                'smart_practice' => [
                    'variant' => 'smart_improvement',
                ],
            ],
        ]);

        foreach ($questions as $index => $question) {
            $this->addPracticeSessionQuestion($session, $question, $index + 1, null, null, false, 0);
        }

        $this->unlockMentorForUser($exam, $user);
        $this->actingAs($user);

        $response = $this->postJson('/api/practice-sessions', [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'mode' => 'mentor_full_improvement',
            'question_count' => 20,
            'smart_practice' => [
                'variant' => 'smart_improvement',
            ],
        ])->assertCreated();

        $this->assertSame($session->id, $response->json('id'));
        $this->assertCount(5, $response->json('session_questions'));
        $this->assertSame(1, TaxonomyPracticeSession::query()->count());
    }

    public function test_keep_sharp_in_progress_session_resumes_unchanged(): void
    {
        [, $exam, $subject, $master, $category] = $this->buildSingleCategoryTaxonomy('mentor-final-keep-resume');

        $user = $this->createStudent();
        $questions = collect(range(1, 4))->map(fn (int $index) => $this->createTaxonomyQuestion($category, 'Keep sharp resume question '.$index));

        $session = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mentor_full_improvement',
            'status' => 'in_progress',
            'question_count' => 4,
            'timed' => false,
            'started_at' => now()->subMinutes(25),
            'meta' => [
                'language' => 'english',
                'smart_practice' => [
                    'variant' => 'keep_sharp',
                ],
            ],
        ]);

        foreach ($questions as $index => $question) {
            $this->addPracticeSessionQuestion($session, $question, $index + 1, null, null, false, 0);
        }

        $this->unlockMentorForUser($exam, $user);
        $this->actingAs($user);

        $response = $this->postJson('/api/practice-sessions', [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'mode' => 'mentor_full_improvement',
            'question_count' => 20,
            'smart_practice' => [
                'variant' => 'keep_sharp',
            ],
        ])->assertCreated();

        $this->assertSame($session->id, $response->json('id'));
        $this->assertCount(4, $response->json('session_questions'));
        $this->assertSame(1, TaxonomyPracticeSession::query()->count());
    }

    public function test_completed_smart_session_allows_a_fresh_new_twenty_question_session(): void
    {
        [, $exam, $subject, $master, $category] = $this->buildSingleCategoryTaxonomy('mentor-final-smart-fresh');

        $user = $this->createStudent();
        $questionIds = collect(range(1, 20))
            ->map(fn (int $index) => $this->createTaxonomyQuestion($category, 'Fresh smart question '.$index)->id)
            ->all();

        TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mentor_full_improvement',
            'status' => 'completed',
            'question_count' => 20,
            'answered_count' => 20,
            'correct_count' => 12,
            'wrong_count' => 8,
            'skipped_count' => 0,
            'timed' => false,
            'started_at' => now()->subDay()->subMinutes(20),
            'completed_at' => now()->subDay(),
            'meta' => [
                'language' => 'english',
                'smart_practice' => [
                    'variant' => 'smart_improvement',
                ],
            ],
        ]);

        $this->unlockMentorForUser($exam, $user);
        $this->actingAs($user);

        $response = $this->postJson('/api/practice-sessions', [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'topic_id' => $master->id,
            'mode' => 'mentor_full_improvement',
            'question_count' => 20,
            'taxonomy_question_ids' => $questionIds,
            'taxonomy_master_topic_ids' => [$master->id],
            'smart_practice' => [
                'variant' => 'smart_improvement',
            ],
        ])->assertCreated();

        $this->assertNotNull($response->json('id'));
        $this->assertCount(20, $response->json('session_questions'));
        $this->assertSame(2, TaxonomyPracticeSession::query()->count());
        $this->assertSame('mentor_full_improvement', $response->json('mode'));
    }

    protected function createStudent(): User
    {
        return User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);
    }

    protected function buildSingleCategoryTaxonomy(string $suffix): array
    {
        $legacyExam = Exam::query()->create([
            'name' => 'Mentor Final '.$suffix,
            'slug' => 'mentor-final-'.$suffix,
            'code' => strtoupper(substr(str_replace('-', '', $suffix), 0, 6)),
            'status' => 'active',
        ]);

        $exam = TaxonomyExam::query()->create([
            'name' => 'Mentor Final '.$suffix,
            'slug' => 'mentor-final-'.$suffix,
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Reasoning',
            'slug' => 'reasoning-'.$suffix,
            'is_active' => true,
        ]);

        $master = $this->createMasterTopic($subject, 'Analogy', 'analogy-'.$suffix, 1);
        $category = $this->createCategoryTopic($master, 'Direct Analogy', 'direct-analogy-'.$suffix, 1);

        return [$legacyExam, $exam, $subject, $master, $category];
    }

    protected function createMasterTopic(TaxonomySubject $subject, string $name, string $slug, int $sortOrder): TaxonomyMasterTopic
    {
        return TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => $name,
            'slug' => $slug,
            'sort_order' => $sortOrder,
            'is_active' => true,
        ]);
    }

    protected function createCategoryTopic(TaxonomyMasterTopic $master, string $name, string $slug, int $sortOrder): TaxonomyCategoryTopic
    {
        return TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $master->id,
            'name' => $name,
            'slug' => $slug,
            'sort_order' => $sortOrder,
            'is_active' => true,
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
            'question_uid' => 'V1MF-'.Str::uuid(),
            'question_text' => $questionText,
            'language' => 'english',
            'difficulty' => $difficulty,
            'source_name' => 'Mentor Final Test Source',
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

    protected function unlockMentorForUser(TaxonomyExam $exam, User $user): TaxonomyMockAttempt
    {
        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Mentor Unlock Mock',
            'slug' => 'mentor-unlock-'.Str::lower((string) Str::uuid()),
            'mock_type' => 'full',
            'total_questions' => 10,
            'duration_minutes' => 60,
            'order_mode' => 'random',
            'builder_payload' => [],
            'summary_payload' => [],
            'is_active' => true,
        ]);

        return TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 0,
            'accuracy' => 0,
            'correct_count' => 0,
            'wrong_count' => 0,
            'skipped_count' => 10,
            'time_spent_seconds' => 600,
            'started_at' => now()->subMinutes(20),
            'submitted_at' => now()->subMinutes(5),
        ]);
    }

    protected function createCompletedPracticeSession(
        User $user,
        TaxonomyExam $exam,
        TaxonomySubject $subject,
        TaxonomyMasterTopic $master,
        string $mode,
        Carbon $completedAt
    ): TaxonomyPracticeSession {
        return TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => $mode,
            'status' => 'completed',
            'question_count' => 1,
            'answered_count' => 1,
            'correct_count' => 1,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'timed' => false,
            'started_at' => $completedAt->copy()->subMinutes(10),
            'completed_at' => $completedAt,
            'meta' => [
                'language' => 'english',
            ],
        ]);
    }

    protected function addPracticeSessionQuestion(
        TaxonomyPracticeSession $session,
        TaxonomyQuestion $question,
        int $position,
        ?string $selectedOptionKey,
        ?bool $isCorrect,
        bool $isSkipped,
        int $timeSpentSeconds
    ): TaxonomyPracticeSessionQuestion {
        return TaxonomyPracticeSessionQuestion::query()->create([
            'taxonomy_practice_session_id' => $session->id,
            'taxonomy_question_id' => $question->id,
            'selected_option_key' => $selectedOptionKey,
            'is_correct' => $isCorrect,
            'is_skipped' => $isSkipped,
            'time_spent_seconds' => $timeSpentSeconds,
            'position' => $position,
        ]);
    }

    protected function seedCategoryWeakness(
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

    protected function seedMasterWeakness(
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

class ExposedFinalMentorPracticeService extends TaxonomyMentorPracticeService
{
    public function exposedBuildCategoryLane(
        User $user,
        Collection $topics,
        int $targetQuestions,
        ?int $subjectId,
        array $excludeQuestionIds,
        int $perTopicCap
    ): array {
        return $this->buildCategoryLane($user, $topics, $targetQuestions, $subjectId, $excludeQuestionIds, $perTopicCap);
    }
}
