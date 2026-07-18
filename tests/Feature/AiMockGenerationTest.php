<?php

namespace Tests\Feature;

use App\Models\PlanAccessRule;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiMockGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        PlanAccessRule::query()->create([
            'plan_type' => 'free',
            'daily_mock_limit' => 0,
            'weekly_mock_limit' => 1,
            'daily_random_practice_limit' => 10,
            'daily_subject_practice_limit' => 0,
            'hard_only' => false,
            'ai_enabled' => false,
        ]);

        PlanAccessRule::query()->create([
            'plan_type' => 'trial',
            'daily_mock_limit' => 1,
            'weekly_mock_limit' => 7,
            'daily_random_practice_limit' => 0,
            'daily_subject_practice_limit' => 25,
            'hard_only' => true,
            'ai_enabled' => true,
        ]);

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

    public function test_premium_hssc_group_d_user_can_generate_random_subject_pool_ai_mock(): void
    {
        [$exam, $questionsBySubject] = $this->createHsscGroupDExamFixture();
        $baselineQuestions = collect($questionsBySubject)->flatMap(fn (array $items) => array_slice($items, 0, 1))->all();
        $baselineBlueprint = $this->defaultHsscFullAiBlueprint($exam);

        $this->createBaselineFullMock($exam, 'HSSC Group D Full Mock 01', $baselineQuestions, $baselineBlueprint);
        $this->createBaselineFullMock($exam, 'HSSC Group D Full Mock 02', $baselineQuestions, $baselineBlueprint);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $exam->id,
            'premium_ends_at' => now()->addMonth(),
        ]);

        $this->actingAs($user)
            ->getJson('/student-api/bootstrap')
            ->assertOk()
            ->assertJsonPath('ui.mock_center.ai_mock.can_generate', true)
            ->assertJsonPath('ui.mock_center.ai_mock.locked', false);

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate')
            ->assertCreated()
            ->assertJsonPath('status', 'created')
            ->assertJsonPath('mock.title', 'HSSC GROUP D AI Mock 01');

        $mock = TaxonomyMock::query()->where('name', 'HSSC GROUP D AI Mock 01')->firstOrFail();
        $this->assertTrue((bool) data_get($mock->builder_payload, 'is_ai_generated'));
        $this->assertSame($user->id, (int) data_get($mock->builder_payload, 'ai_owner_user_id'));
        $this->assertSame(1, (int) data_get($mock->builder_payload, 'ai_mock_sequence'));
        $this->assertSame(100, $mock->total_questions);

        $rows = DB::table('taxonomy_mock_questions')
            ->join('taxonomy_questions', 'taxonomy_questions.id', '=', 'taxonomy_mock_questions.taxonomy_question_id')
            ->join('taxonomy_category_topics', 'taxonomy_category_topics.id', '=', 'taxonomy_questions.taxonomy_category_topic_id')
            ->join('taxonomy_master_topics', 'taxonomy_master_topics.id', '=', 'taxonomy_category_topics.taxonomy_master_topic_id')
            ->join('taxonomy_subjects', 'taxonomy_subjects.id', '=', 'taxonomy_master_topics.taxonomy_subject_id')
            ->where('taxonomy_mock_questions.taxonomy_mock_id', $mock->id)
            ->select([
                'taxonomy_subjects.slug as subject_slug',
                'taxonomy_questions.difficulty',
                'taxonomy_mock_questions.selection_meta',
            ])
            ->get();

        $this->assertCount(100, $rows);
        $counts = $rows
            ->groupBy('subject_slug')
            ->map(fn ($group) => [
                'total' => $group->count(),
                'easy' => $group->where('difficulty', 'easy')->count(),
                'medium' => $group->where('difficulty', 'medium')->count(),
                'hard' => $group->where('difficulty', 'hard')->count(),
            ])
            ->all();

        $this->assertSame(['total' => 25, 'easy' => 5, 'medium' => 13, 'hard' => 7], $counts['haryana-gk']);
        $this->assertSame(['total' => 15, 'easy' => 3, 'medium' => 8, 'hard' => 4], $counts['general-science']);
        $this->assertSame(['total' => 15, 'easy' => 3, 'medium' => 8, 'hard' => 4], $counts['mathematics']);
        $this->assertSame(['total' => 10, 'easy' => 2, 'medium' => 5, 'hard' => 3], $counts['logical-reasoning']);
        $this->assertSame(['total' => 10, 'easy' => 2, 'medium' => 5, 'hard' => 3], $counts['hindi']);
        $this->assertSame(['total' => 10, 'easy' => 2, 'medium' => 5, 'hard' => 3], $counts['english']);
        $this->assertSame(['total' => 15, 'easy' => 3, 'medium' => 8, 'hard' => 4], $counts['general-awareness']);

        foreach ($rows as $row) {
            $selectionMeta = json_decode((string) $row->selection_meta, true);
            $this->assertSame('subject_random_all_masters', data_get($selectionMeta, 'source_type'));
        }

        $this->actingAs($user)
            ->getJson('/student-api/bootstrap')
            ->assertOk()
            ->assertJsonPath('ui.mock_center.full_mocks.0.title', 'HSSC GROUP D AI Mock 01');
    }

    public function test_ai_mock_generation_blocks_until_previous_ai_mock_is_submitted_then_allows_next_generation(): void
    {
        [$exam, $questionsBySubject] = $this->createHsscGroupDExamFixture();
        $baselineQuestions = collect($questionsBySubject)->flatMap(fn (array $items) => array_slice($items, 0, 1))->all();
        $baselineBlueprint = $this->defaultHsscFullAiBlueprint($exam);

        $this->createBaselineFullMock($exam, 'HSSC Group D Full Mock 01', $baselineQuestions, $baselineBlueprint);
        $this->createBaselineFullMock($exam, 'HSSC Group D Full Mock 02', $baselineQuestions, $baselineBlueprint);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $exam->id,
            'premium_ends_at' => now()->addMonth(),
        ]);

        $this->actingAs($user)->postJson('/student-api/ai-mocks/generate')->assertCreated();

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate')
            ->assertStatus(422)
            ->assertJsonValidationErrors('mock');

        $firstAiMock = TaxonomyMock::query()->where('name', 'HSSC GROUP D AI Mock 01')->firstOrFail();
        TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $firstAiMock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 41,
            'accuracy' => 62,
            'correct_count' => 41,
            'wrong_count' => 9,
            'skipped_count' => 50,
            'time_spent_seconds' => 2200,
            'started_at' => now()->subMinutes(40),
            'submitted_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate')
            ->assertCreated()
            ->assertJsonPath('mock.title', 'HSSC GROUP D AI Mock 02');

        $secondAiMock = TaxonomyMock::query()->where('name', 'HSSC GROUP D AI Mock 02')->firstOrFail();
        $firstQuestionIds = $this->mockQuestionIds($firstAiMock);
        $secondQuestionIds = $this->mockQuestionIds($secondAiMock);

        $this->assertSame([], array_values(array_intersect($firstQuestionIds, $secondQuestionIds)));

        $titles = $this->actingAs($user)
            ->getJson('/student-api/bootstrap')
            ->assertOk()
            ->json('ui.mock_center.full_mocks');

        $this->assertSame('HSSC GROUP D AI Mock 02', data_get($titles, '0.title'));
        $this->assertSame('HSSC Group D Full Mock 01', data_get($titles, '1.title'));
        $this->assertSame('HSSC Group D Full Mock 02', data_get($titles, '2.title'));
        $this->assertSame('HSSC GROUP D AI Mock 01', data_get($titles, '3.title'));
    }

    public function test_ai_mock_question_cooldown_uses_only_the_latest_fifty_ai_mocks(): void
    {
        [$exam, $questionsBySubject] = $this->createHsscGroupDExamFixture();
        [$allowedQuestionsBySubject, $recentQuestionsBySubject] = $this->splitCooldownPools($questionsBySubject);
        $baselineQuestions = collect($questionsBySubject)->flatMap(fn (array $items) => array_slice($items, 0, 1))->all();
        $baselineBlueprint = $this->defaultHsscFullAiBlueprint($exam);

        $this->createBaselineFullMock($exam, 'HSSC Group D Full Mock 01', $baselineQuestions, $baselineBlueprint);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $exam->id,
            'premium_ends_at' => now()->addMonth(),
        ]);

        $oldestQuestions = collect($allowedQuestionsBySubject)->flatten()->all();
        $recentQuestions = collect($recentQuestionsBySubject)->flatten()->all();

        $this->createOwnedAiMock($exam, $user, 1, $oldestQuestions, now()->subDays(55));

        foreach (range(2, 51) as $sequence) {
            $this->createOwnedAiMock($exam, $user, $sequence, $recentQuestions, now()->subDays(52 - $sequence));
        }

        $response = $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate')
            ->assertCreated()
            ->assertJsonPath('mock.title', 'HSSC GROUP D AI Mock 52');

        $generatedMock = TaxonomyMock::query()->where('name', 'HSSC GROUP D AI Mock 52')->firstOrFail();
        $generatedQuestionIds = $this->mockQuestionIds($generatedMock);

        $this->assertEqualsCanonicalizing(
            collect($oldestQuestions)->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $generatedQuestionIds
        );
        $this->assertSame([], array_values(array_intersect(
            $generatedQuestionIds,
            collect($recentQuestions)->pluck('id')->map(fn ($id) => (int) $id)->all()
        )));
    }

    public function test_premium_user_can_generate_subject_ai_mock_with_same_subject_cooldown(): void
    {
        [$exam] = $this->createHsscGroupDExamFixture([
            'mathematics' => ['Mathematics', ['easy' => 12, 'medium' => 30, 'hard' => 18]],
        ]);

        $subject = TaxonomySubject::query()
            ->where('taxonomy_exam_id', $exam->id)
            ->where('slug', 'mathematics')
            ->firstOrFail();

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $exam->id,
            'premium_ends_at' => now()->addMonth(),
        ]);

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate', [
                'mode' => 'subject',
                'subject_id' => $subject->id,
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'created');

        $firstMock = TaxonomyMock::query()->where('mock_type', 'subject')->latest('id')->firstOrFail();
        $this->assertSame(30, $firstMock->total_questions);
        $this->assertSame(30, $firstMock->duration_minutes);
        $this->assertSame('subject', data_get($firstMock->builder_payload, 'ai_generation_mode'));
        $this->assertSame($subject->id, (int) data_get($firstMock->builder_payload, 'ai_subject_id'));

        $rows = DB::table('taxonomy_mock_questions')
            ->join('taxonomy_questions', 'taxonomy_questions.id', '=', 'taxonomy_mock_questions.taxonomy_question_id')
            ->where('taxonomy_mock_questions.taxonomy_mock_id', $firstMock->id)
            ->select(['taxonomy_questions.difficulty'])
            ->get();

        $this->assertCount(30, $rows);
        $this->assertSame(6, $rows->where('difficulty', 'easy')->count());
        $this->assertSame(15, $rows->where('difficulty', 'medium')->count());
        $this->assertSame(9, $rows->where('difficulty', 'hard')->count());

        TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $firstMock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 18,
            'accuracy' => 60,
            'correct_count' => 18,
            'wrong_count' => 6,
            'skipped_count' => 6,
            'time_spent_seconds' => 1700,
            'started_at' => now()->subDays(4)->subMinutes(30),
            'submitted_at' => now()->subDays(4),
        ]);

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate', [
                'mode' => 'subject',
                'subject_id' => $subject->id,
            ])
            ->assertCreated();

        $secondMock = TaxonomyMock::query()->where('mock_type', 'subject')->latest('id')->firstOrFail();
        $this->assertSame([], array_values(array_intersect(
            $this->mockQuestionIds($firstMock),
            $this->mockQuestionIds($secondMock)
        )));
    }

    public function test_premium_user_can_generate_topic_ai_mock_with_same_topic_cooldown(): void
    {
        [$exam] = $this->createHsscGroupDExamFixture([
            'english' => ['English', ['easy' => 4, 'medium' => 10, 'hard' => 6]],
        ]);

        $subject = TaxonomySubject::query()
            ->where('taxonomy_exam_id', $exam->id)
            ->where('slug', 'english')
            ->firstOrFail();
        $masterTopic = TaxonomyMasterTopic::query()
            ->where('taxonomy_subject_id', $subject->id)
            ->firstOrFail();

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $exam->id,
            'premium_ends_at' => now()->addMonth(),
        ]);

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate', [
                'mode' => 'topic',
                'subject_id' => $subject->id,
                'master_topic_id' => $masterTopic->id,
            ])
            ->assertCreated();

        $firstMock = TaxonomyMock::query()->where('mock_type', 'topic')->latest('id')->firstOrFail();
        $this->assertSame(10, $firstMock->total_questions);
        $this->assertSame(10, $firstMock->duration_minutes);
        $this->assertSame('topic', data_get($firstMock->builder_payload, 'ai_generation_mode'));
        $this->assertSame($subject->id, (int) data_get($firstMock->builder_payload, 'ai_subject_id'));
        $this->assertSame($masterTopic->id, (int) data_get($firstMock->builder_payload, 'ai_master_topic_id'));

        $rows = DB::table('taxonomy_mock_questions')
            ->join('taxonomy_questions', 'taxonomy_questions.id', '=', 'taxonomy_mock_questions.taxonomy_question_id')
            ->where('taxonomy_mock_questions.taxonomy_mock_id', $firstMock->id)
            ->select(['taxonomy_questions.difficulty'])
            ->get();

        $this->assertCount(10, $rows);
        $this->assertSame(2, $rows->where('difficulty', 'easy')->count());
        $this->assertSame(5, $rows->where('difficulty', 'medium')->count());
        $this->assertSame(3, $rows->where('difficulty', 'hard')->count());

        TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $firstMock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 7,
            'accuracy' => 70,
            'correct_count' => 7,
            'wrong_count' => 2,
            'skipped_count' => 1,
            'time_spent_seconds' => 620,
            'started_at' => now()->subDays(3)->subMinutes(12),
            'submitted_at' => now()->subDays(3),
        ]);

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate', [
                'mode' => 'topic',
                'subject_id' => $subject->id,
                'master_topic_id' => $masterTopic->id,
            ])
            ->assertCreated();

        $secondMock = TaxonomyMock::query()->where('mock_type', 'topic')->latest('id')->firstOrFail();
        $this->assertSame([], array_values(array_intersect(
            $this->mockQuestionIds($firstMock),
            $this->mockQuestionIds($secondMock)
        )));
    }

    public function test_full_subject_and_topic_ai_generation_blockers_are_mode_separate(): void
    {
        [$exam] = $this->createHsscGroupDExamFixture([
            'haryana-gk' => ['Haryana GK', ['easy' => 10, 'medium' => 26, 'hard' => 14]],
            'general-science' => ['General Science', ['easy' => 6, 'medium' => 16, 'hard' => 8]],
            'mathematics' => ['Mathematics', ['easy' => 12, 'medium' => 30, 'hard' => 18]],
            'logical-reasoning' => ['Logical Reasoning', ['easy' => 4, 'medium' => 10, 'hard' => 6]],
            'hindi' => ['Hindi', ['easy' => 4, 'medium' => 10, 'hard' => 6]],
            'english' => ['English', ['easy' => 4, 'medium' => 10, 'hard' => 6]],
            'general-awareness' => ['General Awareness', ['easy' => 6, 'medium' => 16, 'hard' => 8]],
        ]);
        $this->createBaselineFullMock($exam, 'HSSC Group D Full Mock 01', [], $this->defaultHsscFullAiBlueprint($exam));

        $mathSubject = TaxonomySubject::query()
            ->where('taxonomy_exam_id', $exam->id)
            ->where('slug', 'mathematics')
            ->firstOrFail();
        $englishSubject = TaxonomySubject::query()
            ->where('taxonomy_exam_id', $exam->id)
            ->where('slug', 'english')
            ->firstOrFail();
        $englishTopic = TaxonomyMasterTopic::query()
            ->where('taxonomy_subject_id', $englishSubject->id)
            ->firstOrFail();

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $exam->id,
            'premium_ends_at' => now()->addMonth(),
        ]);

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate', [
                'mode' => 'subject',
                'subject_id' => $mathSubject->id,
            ])
            ->assertCreated();

        $subjectMock = TaxonomyMock::query()
            ->where('mock_type', 'subject')
            ->latest('id')
            ->firstOrFail();

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate')
            ->assertCreated()
            ->assertJsonPath('mock.title', 'HSSC GROUP D AI Mock 01');

        $fullMock = TaxonomyMock::query()
            ->where('mock_type', 'full')
            ->where('name', 'HSSC GROUP D AI Mock 01')
            ->firstOrFail();

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate', [
                'mode' => 'topic',
                'subject_id' => $englishSubject->id,
                'master_topic_id' => $englishTopic->id,
            ])
            ->assertCreated();

        $topicMock = TaxonomyMock::query()
            ->where('mock_type', 'topic')
            ->latest('id')
            ->firstOrFail();

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate', [
                'mode' => 'subject',
                'subject_id' => $mathSubject->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('mock');

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate', [
                'mode' => 'topic',
                'subject_id' => $englishSubject->id,
                'master_topic_id' => $englishTopic->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('mock');

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate')
            ->assertStatus(422)
            ->assertJsonValidationErrors('mock');

        TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $subjectMock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 18,
            'accuracy' => 60,
            'correct_count' => 18,
            'wrong_count' => 6,
            'skipped_count' => 6,
            'time_spent_seconds' => 1700,
            'started_at' => now()->subMinutes(35),
            'submitted_at' => now()->subMinutes(5),
        ]);

        TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $topicMock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 7,
            'accuracy' => 70,
            'correct_count' => 7,
            'wrong_count' => 2,
            'skipped_count' => 1,
            'time_spent_seconds' => 620,
            'started_at' => now()->subMinutes(18),
            'submitted_at' => now()->subMinutes(2),
        ]);

        TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $fullMock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 41,
            'accuracy' => 62,
            'correct_count' => 41,
            'wrong_count' => 9,
            'skipped_count' => 50,
            'time_spent_seconds' => 2200,
            'started_at' => now()->subMinutes(45),
            'submitted_at' => now()->subMinute(),
        ]);

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate')
            ->assertCreated()
            ->assertJsonPath('mock.title', 'HSSC GROUP D AI Mock 02');
    }

    public function test_full_ai_mock_uses_configured_full_mock_blueprint_for_non_hssc_exam(): void
    {
        [$exam, $questionsBySubject] = $this->createExamFixture('Railway NTPC', 'railway-ntpc', [
            'reasoning' => ['Reasoning', ['easy' => 16, 'medium' => 40, 'hard' => 24]],
            'mathematics' => ['Mathematics', ['easy' => 12, 'medium' => 30, 'hard' => 18]],
            'general-awareness' => ['General Awareness', ['easy' => 12, 'medium' => 30, 'hard' => 18]],
        ]);

        $baselineQuestions = collect($questionsBySubject)->flatMap(fn (array $items) => array_slice($items, 0, 1))->all();
        $baselineBlueprint = $this->buildFullAiBlueprintSubjects($exam, [
            'reasoning' => ['question_count' => 40, 'difficulty_targets' => ['easy' => 8, 'medium' => 20, 'hard' => 12]],
            'mathematics' => ['question_count' => 30, 'difficulty_targets' => ['easy' => 6, 'medium' => 15, 'hard' => 9]],
            'general-awareness' => ['question_count' => 30, 'difficulty_targets' => ['easy' => 6, 'medium' => 15, 'hard' => 9]],
        ]);

        $this->createBaselineFullMock($exam, 'Railway NTPC Full Mock 01', $baselineQuestions, $baselineBlueprint);

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'premium',
            'selected_exam_id' => $exam->id,
            'premium_ends_at' => now()->addMonth(),
        ]);

        $this->actingAs($user)
            ->getJson('/student-api/bootstrap')
            ->assertOk()
            ->assertJsonPath('ui.mock_center.ai_mock.can_generate', true)
            ->assertJsonPath('ui.mock_center.ai_mock.locked', false);

        $this->actingAs($user)
            ->postJson('/student-api/ai-mocks/generate')
            ->assertCreated()
            ->assertJsonPath('mock.title', 'Railway NTPC AI Mock 01');

        $mock = TaxonomyMock::query()->where('name', 'Railway NTPC AI Mock 01')->firstOrFail();

        $rows = DB::table('taxonomy_mock_questions')
            ->join('taxonomy_questions', 'taxonomy_questions.id', '=', 'taxonomy_mock_questions.taxonomy_question_id')
            ->join('taxonomy_category_topics', 'taxonomy_category_topics.id', '=', 'taxonomy_questions.taxonomy_category_topic_id')
            ->join('taxonomy_master_topics', 'taxonomy_master_topics.id', '=', 'taxonomy_category_topics.taxonomy_master_topic_id')
            ->join('taxonomy_subjects', 'taxonomy_subjects.id', '=', 'taxonomy_master_topics.taxonomy_subject_id')
            ->where('taxonomy_mock_questions.taxonomy_mock_id', $mock->id)
            ->select([
                'taxonomy_subjects.slug as subject_slug',
                'taxonomy_questions.difficulty',
            ])
            ->get();

        $this->assertCount(100, $rows);
        $counts = $rows
            ->groupBy('subject_slug')
            ->map(fn ($group) => [
                'total' => $group->count(),
                'easy' => $group->where('difficulty', 'easy')->count(),
                'medium' => $group->where('difficulty', 'medium')->count(),
                'hard' => $group->where('difficulty', 'hard')->count(),
            ])
            ->all();

        $this->assertSame(['total' => 40, 'easy' => 8, 'medium' => 20, 'hard' => 12], $counts['reasoning']);
        $this->assertSame(['total' => 30, 'easy' => 6, 'medium' => 15, 'hard' => 9], $counts['mathematics']);
        $this->assertSame(['total' => 30, 'easy' => 6, 'medium' => 15, 'hard' => 9], $counts['general-awareness']);
    }

    public function test_free_user_sees_locked_ai_mock_upgrade_card_for_supported_exam(): void
    {
        [$exam] = $this->createHsscGroupDExamFixture();
        $this->createBaselineFullMock($exam, 'HSSC Group D Full Mock 01', [], $this->defaultHsscFullAiBlueprint($exam));

        $user = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'plan_type' => 'free',
            'trial_ends_at' => now()->subDay(),
            'selected_exam_id' => $exam->id,
        ]);

        $this->actingAs($user)
            ->getJson('/student-api/bootstrap')
            ->assertOk()
            ->assertJsonPath('ui.mock_center.ai_mock.locked', true)
            ->assertJsonPath('ui.mock_center.ai_mock.cta_label', 'Unlock Now')
            ->assertJsonPath('ui.mock_center.ai_mock.action_type', 'upgrade');
    }

    protected function createHsscGroupDExamFixture(?array $blueprint = null): array
    {
        $blueprint = $blueprint ?: [
            'haryana-gk' => ['Haryana GK', ['easy' => 10, 'medium' => 26, 'hard' => 14]],
            'general-science' => ['General Science', ['easy' => 6, 'medium' => 16, 'hard' => 8]],
            'mathematics' => ['Mathematics', ['easy' => 6, 'medium' => 16, 'hard' => 8]],
            'logical-reasoning' => ['Logical Reasoning', ['easy' => 4, 'medium' => 10, 'hard' => 6]],
            'hindi' => ['Hindi', ['easy' => 4, 'medium' => 10, 'hard' => 6]],
            'english' => ['English', ['easy' => 4, 'medium' => 10, 'hard' => 6]],
            'general-awareness' => ['General Awareness', ['easy' => 6, 'medium' => 16, 'hard' => 8]],
        ];

        return $this->createExamFixture('HSSC GROUP D', 'hssc-group-d', $blueprint);
    }

    protected function createExamFixture(string $name, string $slugPrefix, array $blueprint): array
    {
        $exam = TaxonomyExam::query()->create([
            'name' => $name,
            'slug' => $slugPrefix.'-'.Str::lower(Str::random(6)),
            'is_active' => true,
        ]);

        $questionsBySubject = [];

        foreach ($blueprint as $slug => [$name, $counts]) {
            $subject = TaxonomySubject::query()->create([
                'taxonomy_exam_id' => $exam->id,
                'name' => $name,
                'slug' => $slug,
                'is_active' => true,
            ]);

            $master = TaxonomyMasterTopic::query()->create([
                'taxonomy_subject_id' => $subject->id,
                'name' => $name.' Master',
                'slug' => $slug.'-master',
                'sort_order' => 1,
                'is_active' => true,
            ]);

            $category = TaxonomyCategoryTopic::query()->create([
                'taxonomy_master_topic_id' => $master->id,
                'name' => $name.' Pool',
                'slug' => $slug.'-pool',
                'sort_order' => 1,
                'is_active' => true,
            ]);

            $questionsBySubject[$slug] = [];

            foreach ($counts as $difficulty => $count) {
                for ($index = 1; $index <= $count; $index++) {
                    $questionsBySubject[$slug][] = $this->createTaxonomyQuestion(
                        $category,
                        sprintf('%s %s Question %02d', $name, ucfirst($difficulty), $index),
                        'A',
                        $difficulty
                    );
                }
            }
        }

        return [$exam, $questionsBySubject];
    }

    protected function defaultHsscFullAiBlueprint(TaxonomyExam $exam): array
    {
        return $this->buildFullAiBlueprintSubjects($exam, [
            'haryana-gk' => ['question_count' => 25, 'difficulty_targets' => ['easy' => 5, 'medium' => 13, 'hard' => 7]],
            'general-science' => ['question_count' => 15, 'difficulty_targets' => ['easy' => 3, 'medium' => 8, 'hard' => 4]],
            'mathematics' => ['question_count' => 15, 'difficulty_targets' => ['easy' => 3, 'medium' => 8, 'hard' => 4]],
            'logical-reasoning' => ['question_count' => 10, 'difficulty_targets' => ['easy' => 2, 'medium' => 5, 'hard' => 3]],
            'hindi' => ['question_count' => 10, 'difficulty_targets' => ['easy' => 2, 'medium' => 5, 'hard' => 3]],
            'english' => ['question_count' => 10, 'difficulty_targets' => ['easy' => 2, 'medium' => 5, 'hard' => 3]],
            'general-awareness' => ['question_count' => 15, 'difficulty_targets' => ['easy' => 3, 'medium' => 8, 'hard' => 4]],
        ]);
    }

    protected function buildFullAiBlueprintSubjects(TaxonomyExam $exam, array $blueprint): array
    {
        $subjects = TaxonomySubject::query()
            ->where('taxonomy_exam_id', $exam->id)
            ->whereIn('slug', array_keys($blueprint))
            ->get()
            ->keyBy('slug');

        return collect($blueprint)
            ->map(function (array $config, string $slug) use ($subjects) {
                $subject = $subjects->get($slug);
                if (! $subject) {
                    throw new \RuntimeException("Missing subject for slug [{$slug}] in test blueprint.");
                }

                return [
                    'subject_id' => $subject->id,
                    'subject_name' => $subject->name,
                    'question_count' => (int) ($config['question_count'] ?? 0),
                    'difficulty_targets' => [
                        'easy' => (int) data_get($config, 'difficulty_targets.easy', 0),
                        'medium' => (int) data_get($config, 'difficulty_targets.medium', 0),
                        'hard' => (int) data_get($config, 'difficulty_targets.hard', 0),
                    ],
                    'masters' => [],
                    'segments' => [],
                ];
            })
            ->values()
            ->all();
    }

    protected function splitCooldownPools(array $questionsBySubject): array
    {
        $difficultyTargets = [
            'haryana-gk' => ['easy' => 5, 'medium' => 13, 'hard' => 7],
            'general-science' => ['easy' => 3, 'medium' => 8, 'hard' => 4],
            'mathematics' => ['easy' => 3, 'medium' => 8, 'hard' => 4],
            'logical-reasoning' => ['easy' => 2, 'medium' => 5, 'hard' => 3],
            'hindi' => ['easy' => 2, 'medium' => 5, 'hard' => 3],
            'english' => ['easy' => 2, 'medium' => 5, 'hard' => 3],
            'general-awareness' => ['easy' => 3, 'medium' => 8, 'hard' => 4],
        ];

        $allowed = [];
        $recent = [];

        foreach ($difficultyTargets as $slug => $targets) {
            $grouped = collect($questionsBySubject[$slug] ?? [])->groupBy(fn (TaxonomyQuestion $question) => (string) $question->difficulty);
            $allowed[$slug] = [];
            $recent[$slug] = [];

            foreach ($targets as $difficulty => $count) {
                $pool = collect($grouped->get($difficulty, []))->values();
                $allowed[$slug] = array_merge($allowed[$slug], $pool->take($count)->all());
                $recent[$slug] = array_merge($recent[$slug], $pool->slice($count, $count)->take($count)->all());
            }
        }

        return [$allowed, $recent];
    }

    protected function createBaselineFullMock(TaxonomyExam $exam, string $name, array $questions, ?array $subjects = null): TaxonomyMock
    {
        $subjects = $subjects ?? [];
        $configuredQuestionCount = collect($subjects)->sum(fn (array $subject) => (int) ($subject['question_count'] ?? 0));
        $totalQuestions = $configuredQuestionCount > 0 ? $configuredQuestionCount : count($questions);

        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'mock_type' => 'full',
            'total_questions' => $totalQuestions,
            'duration_minutes' => 105,
            'order_mode' => 'random',
            'comment' => 'Baseline mock.',
            'builder_payload' => [
                'mock_type' => 'full',
                'mark_per_question' => 1,
                'negative_mark_enabled' => false,
                'negative_mark' => 0,
                'unselected_penalty' => 0,
                'subjects' => $subjects,
            ],
            'summary_payload' => [
                'question_count' => $totalQuestions,
                'mark_per_question' => 1,
                'negative_mark_enabled' => false,
                'negative_mark' => 0,
                'unselected_penalty' => 0,
            ],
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

    protected function createOwnedAiMock(TaxonomyExam $exam, User $user, int $sequence, array $questions, $submittedAt): TaxonomyMock
    {
        $name = sprintf('%s AI Mock %02d', $exam->name, $sequence);
        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'created_by' => $user->id,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'mock_type' => 'full',
            'total_questions' => count($questions),
            'duration_minutes' => 105,
            'order_mode' => 'random',
            'comment' => 'Historical AI mock.',
            'builder_payload' => [
                'mock_type' => 'full',
                'is_ai_generated' => true,
                'ai_owner_user_id' => $user->id,
                'ai_mock_sequence' => $sequence,
                'subjects' => [],
            ],
            'summary_payload' => [
                'is_ai_generated' => true,
                'ai_owner_user_id' => $user->id,
                'ai_mock_sequence' => $sequence,
            ],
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

        TaxonomyMockAttempt::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'submitted',
            'score' => 40,
            'accuracy' => 60,
            'correct_count' => 40,
            'wrong_count' => 10,
            'skipped_count' => max(0, count($questions) - 50),
            'time_spent_seconds' => 2400,
            'started_at' => $submittedAt->copy()->subMinutes(40),
            'submitted_at' => $submittedAt,
        ]);

        return $mock;
    }

    /**
     * @return array<int, int>
     */
    protected function mockQuestionIds(TaxonomyMock $mock): array
    {
        return TaxonomyMockQuestion::query()
            ->where('taxonomy_mock_id', $mock->id)
            ->orderBy('position')
            ->pluck('taxonomy_question_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    protected function createTaxonomyQuestion(
        TaxonomyCategoryTopic $category,
        string $questionText,
        string $correctOption = 'A',
        string $difficulty = 'medium'
    ): TaxonomyQuestion {
        return TaxonomyQuestion::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'Q-'.TaxonomyQuestion::query()->count().'-'.(string) Str::uuid(),
            'question_text' => $questionText,
            'language' => 'english',
            'difficulty' => $difficulty,
            'source_name' => 'AI Mock Test Source',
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
}
