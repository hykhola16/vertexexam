<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyPracticeSessionQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserCategoryProgress;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\User;
use App\Services\TaxonomyMentorPracticeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Tests\TestCase;

class V1QuestionSelectionPhaseATest extends TestCase
{
    use RefreshDatabase;

    public function test_practice_completion_is_idempotent_and_preserves_response_shape(): void
    {
        [, $exam, $subject, $master, $category] = $this->buildSingleCategoryTaxonomy('practice-complete');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);

        $questionOne = $this->createTaxonomyQuestion($category, 'Practice completion correct question');
        $questionTwo = $this->createTaxonomyQuestion($category, 'Practice completion wrong question');
        $session = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mixed',
            'status' => 'in_progress',
            'question_count' => 2,
            'timed' => false,
            'started_at' => now()->subMinutes(20),
            'meta' => [
                'language' => 'english',
                'explanation_mode' => 'smart',
            ],
        ]);

        $this->addPracticeSessionQuestion($session, $questionOne, 1, 'A', true, false, 25);
        $this->addPracticeSessionQuestion($session, $questionTwo, 2, 'B', false, false, 35);

        $this->actingAs($user);

        $firstResponse = $this->postJson("/api/practice-sessions/{$session->id}/complete")
            ->assertOk();

        $session->refresh();
        $firstCompletedAt = $session->completed_at;
        $this->assertSame('completed', $session->status);
        $this->assertNotNull($firstCompletedAt);
        $this->assertSame(1, $session->correct_count);
        $this->assertSame(1, $session->wrong_count);
        $this->assertSame(0, $session->skipped_count);
        $this->assertSame('completed', $firstResponse->json('status'));
        $this->assertNotNull($firstResponse->json('completed_at'));
        $this->assertCount(2, $firstResponse->json('session_questions'));

        $firstProgress = TaxonomyUserCategoryProgress::query()
            ->where('user_id', $user->id)
            ->where('taxonomy_category_topic_id', $category->id)
            ->firstOrFail();

        $this->assertSame(2, $firstProgress->practice_questions_practiced);
        $this->assertSame(2, $firstProgress->total_questions_practiced);
        $this->assertNotNull($firstProgress->last_practice_date);

        Carbon::setTestNow($firstCompletedAt->copy()->addHour());

        try {
            $secondResponse = $this->postJson("/api/practice-sessions/{$session->id}/complete")
                ->assertOk();
        } finally {
            Carbon::setTestNow();
        }

        $session->refresh();
        $secondProgress = TaxonomyUserCategoryProgress::query()
            ->where('user_id', $user->id)
            ->where('taxonomy_category_topic_id', $category->id)
            ->firstOrFail();

        $this->assertSame('completed', $session->status);
        $this->assertTrue($session->completed_at->equalTo($firstCompletedAt));
        $this->assertSame(1, $session->correct_count);
        $this->assertSame(1, $session->wrong_count);
        $this->assertSame(0, $session->skipped_count);
        $this->assertSame($firstResponse->json('completed_at'), $secondResponse->json('completed_at'));
        $this->assertEqualsCanonicalizing(array_keys($firstResponse->json()), array_keys($secondResponse->json()));
        $this->assertEqualsCanonicalizing(
            array_keys($firstResponse->json('session_questions.0')),
            array_keys($secondResponse->json('session_questions.0'))
        );
        $this->assertSame($firstProgress->practice_questions_practiced, $secondProgress->practice_questions_practiced);
        $this->assertSame($firstProgress->total_questions_practiced, $secondProgress->total_questions_practiced);
        $this->assertTrue($secondProgress->last_practice_date->equalTo($firstProgress->last_practice_date));
    }

    public function test_mentor_question_pool_ignores_unsubmitted_and_paused_mock_attempts(): void
    {
        [, $exam, $subject, $master, $category] = $this->buildSingleCategoryTaxonomy('mentor-mock-seen');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);

        $questionOne = $this->createTaxonomyQuestion($category, 'In-progress mock question');
        $questionTwo = $this->createTaxonomyQuestion($category, 'Paused mock question');
        $questionThree = $this->createTaxonomyQuestion($category, 'Submitted mock question');

        $mock = $this->createTaxonomyMock($exam, 'Mentor seen semantics mock');

        $inProgressAttempt = $this->createMockAttempt($mock, $user, 'in_progress', null, now()->subMinutes(20));
        $pausedAttempt = $this->createMockAttempt($mock, $user, 'paused', null, now()->subMinutes(15));
        $submittedAttempt = $this->createMockAttempt($mock, $user, 'submitted', now()->subMinutes(5), now()->subMinutes(25));

        $this->addMockAttemptAnswer($inProgressAttempt, $questionOne, 1);
        $this->addMockAttemptAnswer($pausedAttempt, $questionTwo, 1);
        $this->addMockAttemptAnswer($submittedAttempt, $questionThree, 1);

        $service = new ExposedTaxonomyMentorPracticeService();
        $pool = $service->exposedQuestionPoolForMaster($user, $master->id);
        $rowsById = $pool->keyBy('id');
        $orderedIds = $pool->pluck('id')->all();

        $this->assertSame(0, (int) $rowsById[$questionOne->id]->seen_count);
        $this->assertSame(0, (int) $rowsById[$questionTwo->id]->seen_count);
        $this->assertSame(1, (int) $rowsById[$questionThree->id]->seen_count);
        $this->assertGreaterThan(array_search($questionOne->id, $orderedIds, true), array_search($questionThree->id, $orderedIds, true));
        $this->assertGreaterThan(array_search($questionTwo->id, $orderedIds, true), array_search($questionThree->id, $orderedIds, true));
    }

    public function test_mentor_question_pool_ignores_in_progress_practice_and_prioritizes_completed_history_after_unseen(): void
    {
        [, $exam, $subject, $master, $category] = $this->buildSingleCategoryTaxonomy('mentor-practice-seen');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);

        $questionOne = $this->createTaxonomyQuestion($category, 'In-progress practice question');
        $questionTwo = $this->createTaxonomyQuestion($category, 'Completed practice question');
        $questionThree = $this->createTaxonomyQuestion($category, 'Unseen practice question');

        $inProgressSession = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mentor_weak_topic',
            'status' => 'in_progress',
            'question_count' => 1,
            'timed' => false,
            'started_at' => now()->subMinutes(20),
            'meta' => ['language' => 'english'],
        ]);
        $completedSession = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mentor_weak_topic',
            'status' => 'completed',
            'question_count' => 1,
            'answered_count' => 1,
            'correct_count' => 1,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'timed' => false,
            'started_at' => now()->subHour(),
            'completed_at' => now()->subMinutes(10),
            'meta' => ['language' => 'english'],
        ]);

        $this->addPracticeSessionQuestion($inProgressSession, $questionOne, 1, 'A', true, false, 20);
        $this->addPracticeSessionQuestion($completedSession, $questionTwo, 1, 'A', true, false, 20);

        $service = new ExposedTaxonomyMentorPracticeService();
        $pool = $service->exposedQuestionPoolForMaster($user, $master->id);
        $rowsById = $pool->keyBy('id');
        $orderedIds = $pool->pluck('id')->all();

        $this->assertSame(0, (int) $rowsById[$questionOne->id]->seen_count);
        $this->assertSame(1, (int) $rowsById[$questionTwo->id]->seen_count);
        $this->assertSame(0, (int) $rowsById[$questionThree->id]->seen_count);
        $this->assertGreaterThan(array_search($questionOne->id, $orderedIds, true), array_search($questionTwo->id, $orderedIds, true));
        $this->assertGreaterThan(array_search($questionThree->id, $orderedIds, true), array_search($questionTwo->id, $orderedIds, true));
    }

    public function test_mentor_question_pool_deprioritizes_questions_seen_within_the_last_fifteen_days(): void
    {
        [, $exam, $subject, $master, $category] = $this->buildSingleCategoryTaxonomy('mentor-cooldown');

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);

        $recentQuestion = $this->createTaxonomyQuestion($category, 'Recent cooldown question');
        $staleQuestion = $this->createTaxonomyQuestion($category, 'Stale cooldown question');
        $unseenQuestion = $this->createTaxonomyQuestion($category, 'Unseen cooldown question');

        $recentSession = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mentor_weak_topic',
            'status' => 'completed',
            'question_count' => 1,
            'answered_count' => 1,
            'correct_count' => 1,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'timed' => false,
            'started_at' => now()->subDays(3)->subMinutes(5),
            'completed_at' => now()->subDays(3),
            'meta' => ['language' => 'english'],
        ]);
        $staleSession = TaxonomyPracticeSession::query()->create([
            'user_id' => $user->id,
            'taxonomy_exam_id' => $exam->id,
            'taxonomy_subject_id' => $subject->id,
            'taxonomy_master_topic_id' => $master->id,
            'mode' => 'mentor_weak_topic',
            'status' => 'completed',
            'question_count' => 1,
            'answered_count' => 1,
            'correct_count' => 1,
            'wrong_count' => 0,
            'skipped_count' => 0,
            'timed' => false,
            'started_at' => now()->subDays(20)->subMinutes(5),
            'completed_at' => now()->subDays(20),
            'meta' => ['language' => 'english'],
        ]);

        $this->addPracticeSessionQuestion($recentSession, $recentQuestion, 1, 'A', true, false, 20);
        $this->addPracticeSessionQuestion($staleSession, $staleQuestion, 1, 'A', true, false, 20);

        $service = new ExposedTaxonomyMentorPracticeService();
        $orderedIds = $service->exposedQuestionPoolForMaster($user, $master->id)->pluck('id')->all();

        $this->assertSame(
            [$unseenQuestion->id, $staleQuestion->id, $recentQuestion->id],
            $orderedIds
        );
    }

    public function test_mentor_hero_recommendation_preserves_target_and_weakness_weighting(): void
    {
        [, , $subject, $masterA, $categoryA] = $this->buildSingleCategoryTaxonomy('mentor-hero');
        $masterB = $this->createMasterTopic($subject, 'Series', 'series', 2);
        $categoryB = $this->createCategoryTopic($masterB, 'Series Basics', 'series-basics', 1);

        foreach (range(1, 20) as $index) {
            $this->createTaxonomyQuestion($categoryA, 'Hero A question '.$index);
            $this->createTaxonomyQuestion($categoryB, 'Hero B question '.$index);
        }

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);

        $this->seedCategoryWeakness($user, $categoryA, 84, 90, 12);
        $this->seedCategoryWeakness($user, $categoryB, 52, 60, 8);
        $this->seedMasterWeakness($user, $masterA, 84, 1, 1, 1.0);
        $this->seedMasterWeakness($user, $masterB, 52, 1, 1, 1.0);

        $recommendation = app(TaxonomyMentorPracticeService::class)->heroRecommendation($user, $subject->id);

        $this->assertSame($masterA->id, $recommendation['master']->taxonomy_master_topic_id);
        $this->assertSame(20, (int) data_get($recommendation, 'payload.question_count'));
        $this->assertSame('mentor_weak_topic', data_get($recommendation, 'payload.mode'));
    }

    public function test_smart_premium_pack_composition_remains_unchanged(): void
    {
        [, , $subject, $masterA, $categoryA] = $this->buildSingleCategoryTaxonomy('smart-premium');
        $masterB = $this->createMasterTopic($subject, 'Number Series', 'number-series', 2);
        $masterC = $this->createMasterTopic($subject, 'Classification', 'classification', 3);
        $categoryB = $this->createCategoryTopic($masterB, 'Series Basics', 'series-basics', 1);
        $categoryC = $this->createCategoryTopic($masterC, 'Classify Words', 'classify-words', 1);

        foreach (range(1, 10) as $index) {
            $this->createTaxonomyQuestion($categoryA, 'Smart premium A question '.$index);
            $this->createTaxonomyQuestion($categoryB, 'Smart premium B question '.$index);
            $this->createTaxonomyQuestion($categoryC, 'Smart premium C question '.$index);
        }

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);

        $this->seedCategoryWeakness($user, $categoryA, 88, 92, 12);
        $this->seedCategoryWeakness($user, $categoryB, 74, 82, 10);
        $this->seedCategoryWeakness($user, $categoryC, 63, 74, 8);
        $this->seedMasterWeakness($user, $masterA, 88, 1, 1, 1.0);
        $this->seedMasterWeakness($user, $masterB, 74, 1, 1, 1.0);
        $this->seedMasterWeakness($user, $masterC, 63, 1, 1, 1.0);
        $this->seedCategoryProgress($user, $categoryA, 6, now()->subDays(6));
        $this->seedCategoryProgress($user, $categoryB, 6, now()->subDays(5));
        $this->seedCategoryProgress($user, $categoryC, 6, now()->subDays(4));

        $smartSet = app(TaxonomyMentorPracticeService::class)->smartPracticeSet($user, $subject->id);

        $this->assertSame('smart_improvement', $smartSet['variant']);
        $this->assertSame('mentor_full_improvement', data_get($smartSet, 'payload.mode'));
        $this->assertSame(20, (int) data_get($smartSet, 'payload.question_count'));
        $this->assertSame(13, (int) data_get($smartSet, 'payload.smart_practice.weak_question_count'));
        $this->assertSame(7, (int) data_get($smartSet, 'payload.smart_practice.coverage_question_count'));
        $this->assertSame(0, (int) data_get($smartSet, 'payload.smart_practice.discovery_question_count'));
    }

    public function test_keep_sharp_pack_composition_remains_unchanged_when_no_weak_masters_exist(): void
    {
        [, , $subject, $masterA, $categoryA] = $this->buildSingleCategoryTaxonomy('keep-sharp');
        $masterB = $this->createMasterTopic($subject, 'Series', 'keep-series', 2);
        $masterC = $this->createMasterTopic($subject, 'Classification', 'keep-classification', 3);
        $masterD = $this->createMasterTopic($subject, 'Coding', 'keep-coding', 4);
        $masterE = $this->createMasterTopic($subject, 'Directions', 'keep-directions', 5);
        $masterF = $this->createMasterTopic($subject, 'Venn Diagram', 'keep-venn', 6);
        $masterG = $this->createMasterTopic($subject, 'Blood Relation', 'keep-blood-relation', 7);

        $categoryB = $this->createCategoryTopic($masterB, 'Series Coverage', 'series-coverage', 1);
        $categoryC = $this->createCategoryTopic($masterC, 'Classification Coverage', 'classification-coverage', 1);
        $categoryD = $this->createCategoryTopic($masterD, 'Coding Discovery', 'coding-discovery', 1);
        $categoryE = $this->createCategoryTopic($masterE, 'Directions Discovery', 'directions-discovery', 1);
        $categoryF = $this->createCategoryTopic($masterF, 'Venn Discovery', 'venn-discovery', 1);
        $categoryG = $this->createCategoryTopic($masterG, 'Blood Relation Discovery', 'blood-relation-discovery', 1);

        foreach (range(1, 10) as $index) {
            $this->createTaxonomyQuestion($categoryA, 'Keep sharp A question '.$index);
            $this->createTaxonomyQuestion($categoryB, 'Keep sharp B question '.$index);
            $this->createTaxonomyQuestion($categoryC, 'Keep sharp C question '.$index);
            $this->createTaxonomyQuestion($categoryD, 'Keep sharp D question '.$index);
            $this->createTaxonomyQuestion($categoryE, 'Keep sharp E question '.$index);
            $this->createTaxonomyQuestion($categoryF, 'Keep sharp F question '.$index);
            $this->createTaxonomyQuestion($categoryG, 'Keep sharp G question '.$index);
        }

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'preferred_language' => 'english',
        ]);

        $this->seedCategoryProgress($user, $categoryA, 6, now()->subDays(6));
        $this->seedCategoryProgress($user, $categoryB, 6, now()->subDays(5));
        $this->seedCategoryProgress($user, $categoryC, 6, now()->subDays(4));

        $keepSharp = app(TaxonomyMentorPracticeService::class)->smartPracticeSet($user, $subject->id);

        $this->assertSame('keep_sharp', $keepSharp['variant']);
        $this->assertSame('mentor_full_improvement', data_get($keepSharp, 'payload.mode'));
        $this->assertSame(20, (int) data_get($keepSharp, 'payload.question_count'));
        $this->assertSame(13, (int) data_get($keepSharp, 'payload.smart_practice.coverage_question_count'));
        $this->assertSame(7, (int) data_get($keepSharp, 'payload.smart_practice.discovery_question_count'));
    }

    protected function buildSingleCategoryTaxonomy(string $suffix): array
    {
        $legacyExam = Exam::query()->create([
            'name' => 'Phase A '.$suffix,
            'slug' => 'phase-a-'.$suffix,
            'code' => strtoupper(substr(str_replace('-', '', $suffix), 0, 6)),
            'status' => 'active',
        ]);

        $exam = TaxonomyExam::query()->create([
            'name' => 'Phase A '.$suffix,
            'slug' => 'phase-a-'.$suffix,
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
            'question_uid' => 'V1A-'.Str::uuid(),
            'question_text' => $questionText,
            'language' => 'english',
            'difficulty' => $difficulty,
            'source_name' => 'Phase A Test Source',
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

    protected function seedCategoryProgress(
        User $user,
        TaxonomyCategoryTopic $category,
        int $practiceQuestions,
        Carbon $lastPracticeDate
    ): TaxonomyUserCategoryProgress {
        return TaxonomyUserCategoryProgress::query()->create([
            'user_id' => $user->id,
            'taxonomy_category_topic_id' => $category->id,
            'mock_questions_practiced' => 0,
            'practice_questions_practiced' => $practiceQuestions,
            'total_questions_practiced' => $practiceQuestions,
            'last_practice_date' => $lastPracticeDate,
        ]);
    }
}

class ExposedTaxonomyMentorPracticeService extends TaxonomyMentorPracticeService
{
    public function exposedQuestionPoolForMaster(User $user, int $masterTopicId, array $excludeQuestionIds = []): Collection
    {
        return $this->questionPoolForMaster($user, $masterTopicId, $excludeQuestionIds);
    }
}
