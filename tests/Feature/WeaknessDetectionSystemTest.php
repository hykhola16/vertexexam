<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\MockAttempt;
use App\Models\MockAttemptAnswer;
use App\Models\MockTest;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Subject;
use App\Models\TaxonomyCategoryPerformance;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock as TaxonomyMockModel;
use App\Models\TaxonomyMockAttempt as TaxonomyMockAttemptModel;
use App\Models\TaxonomyMockAttemptAnswer as TaxonomyMockAttemptAnswerModel;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion as TaxonomyQuestionModel;
use App\Models\TaxonomySubject;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserCategoryProgress;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\Topic;
use App\Models\User;
use App\Models\UserTopicGlobalWeakness;
use App\Models\TopicPerformance;
use App\Services\CoverageGapService;
use App\Services\GlobalWeaknessService;
use App\Services\MentorPracticeService;
use App\Services\MockService;
use App\Services\TaxonomyWeaknessDetectionService;
use App\Services\WeaknessDetectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

    public function test_submit_treats_unanswered_taxonomy_questions_as_unattempted_and_stores_analysis(): void
    {
        [$user, $mock, $category] = $this->createTaxonomyBaseFixture();

        $questionOne = $this->createTaxonomyQuestion($mock, $category, 'easy');
        $questionTwo = $this->createTaxonomyQuestion($mock, $category, 'medium');

        $attempt = TaxonomyMockAttemptModel::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(15),
        ]);

        TaxonomyMockAttemptAnswerModel::query()->create([
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_question_id' => $questionOne->id,
            'selected_option_key' => null,
            'is_correct' => null,
            'time_spent_seconds' => 0,
            'position' => 1,
        ]);

        TaxonomyMockAttemptAnswerModel::query()->create([
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_question_id' => $questionTwo->id,
            'selected_option_key' => 'A',
            'is_correct' => true,
            'time_spent_seconds' => 48,
            'position' => 2,
        ]);

        $submitted = app(MockService::class)->submit($attempt->fresh());

        $this->assertSame('submitted', $submitted['status']);
        $this->assertSame(1, $submitted['correct_count']);
        $this->assertSame(0, $submitted['wrong_count']);
        $this->assertSame(1, $submitted['skipped_count']);
        $this->assertIsArray($submitted['analysis']);
        $this->assertArrayHasKey('categories', $submitted['analysis']);
        $this->assertArrayHasKey('masters', $submitted['analysis']);
        $this->assertArrayHasKey('ui', $submitted['analysis']);
        $this->assertSame('Abhi attempt se clear picture nahi bani', data_get($submitted, 'analysis.ui.headline'));
    }

    public function test_taxonomy_result_hero_uses_strong_mock_headline_for_clean_high_accuracy_attempts(): void
    {
        [$user, $mock, $category] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);

        $questions = collect(range(1, 5))->map(fn () => $this->createTaxonomyQuestion($mock, $category, 'easy'));

        $attempt = TaxonomyMockAttemptModel::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(25),
        ]);

        foreach ($questions as $index => $question) {
            TaxonomyMockAttemptAnswerModel::query()->create([
                'taxonomy_mock_attempt_id' => $attempt->id,
                'taxonomy_question_id' => $question->id,
                'selected_option_key' => 'A',
                'is_correct' => true,
                'time_spent_seconds' => 30,
                'position' => $index + 1,
            ]);
        }

        $submitted = app(MockService::class)->submit($attempt->fresh());

        $this->assertSame('submitted', $submitted['status']);
        $this->assertSame(5, $submitted['correct_count']);
        $this->assertSame(0, $submitted['wrong_count']);
        $this->assertSame(0, $submitted['skipped_count']);
        $this->assertSame('Bahut badhiya attempt tha', data_get($submitted, 'analysis.ui.headline'));
    }

    public function test_sectional_topic_mock_persists_category_performance_and_global_rows(): void
    {
        [$user, $mock, $category, $subject, $master] = $this->createTaxonomyBaseFixture(['mock_type' => 'topic']);

        $secondMaster = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Percentage',
            'slug' => 'percentage-taxonomy',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $secondCategory = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $secondMaster->id,
            'name' => 'Basic Percentage',
            'slug' => 'basic-percentage-taxonomy',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $questionOne = $this->createTaxonomyQuestion($mock, $category, 'medium');
        $questionTwo = $this->createTaxonomyQuestion($mock, $category, 'hard');

        $attempt = TaxonomyMockAttemptModel::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(12),
        ]);

        TaxonomyMockAttemptAnswerModel::query()->create([
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_question_id' => $questionOne->id,
            'selected_option_key' => 'B',
            'is_correct' => false,
            'time_spent_seconds' => 18,
            'position' => 1,
        ]);

        TaxonomyMockAttemptAnswerModel::query()->create([
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_question_id' => $questionTwo->id,
            'selected_option_key' => 'A',
            'is_correct' => true,
            'time_spent_seconds' => 70,
            'position' => 2,
        ]);

        $submitted = app(MockService::class)->submit($attempt->fresh());

        $this->assertSame('topic', $submitted['analysis']['categories'][0]['mock_type']);
        $this->assertDatabaseHas('taxonomy_category_performances', [
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_category_topic_id' => $category->id,
            'mock_type' => 'topic',
        ]);

        $performance = TaxonomyCategoryPerformance::query()
            ->where('taxonomy_mock_attempt_id', $attempt->id)
            ->where('taxonomy_category_topic_id', $category->id)
            ->first();

        $this->assertNotNull($performance);
        $this->assertSame(2, $performance->num_questions);

        $globalRows = TaxonomyUserCategoryGlobalWeakness::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('taxonomy_category_topic_id');

        $this->assertTrue($globalRows->has($category->id));
        $this->assertTrue($globalRows->has($secondCategory->id));
    }

    public function test_full_taxonomy_mock_is_treated_as_full_for_global_context(): void
    {
        [$user, $mock, $category] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);

        $question = $this->createTaxonomyQuestion($mock, $category, 'medium');

        $attempt = TaxonomyMockAttemptModel::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(15),
        ]);

        TaxonomyMockAttemptAnswerModel::query()->create([
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_question_id' => $question->id,
            'selected_option_key' => 'A',
            'is_correct' => true,
            'time_spent_seconds' => 40,
            'position' => 1,
        ]);

        $submitted = app(MockService::class)->submit($attempt->fresh());

        $this->assertSame('full', $submitted['analysis']['categories'][0]['mock_type']);
        $this->assertDatabaseHas('taxonomy_category_performances', [
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_category_topic_id' => $category->id,
            'mock_type' => 'full',
        ]);
    }

    public function test_repeated_taxonomy_attempts_refresh_category_performance_and_global_weakness(): void
    {
        [$user, $mock, $category] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);

        $questionOne = $this->createTaxonomyQuestion($mock, $category, 'easy');
        $questionTwo = $this->createTaxonomyQuestion($mock, $category, 'easy');

        $firstAttempt = TaxonomyMockAttemptModel::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(20),
        ]);

        TaxonomyMockAttemptAnswerModel::query()->create([
            'taxonomy_mock_attempt_id' => $firstAttempt->id,
            'taxonomy_question_id' => $questionOne->id,
            'selected_option_key' => 'B',
            'is_correct' => false,
            'time_spent_seconds' => 12,
            'position' => 1,
        ]);

        TaxonomyMockAttemptAnswerModel::query()->create([
            'taxonomy_mock_attempt_id' => $firstAttempt->id,
            'taxonomy_question_id' => $questionTwo->id,
            'selected_option_key' => 'B',
            'is_correct' => false,
            'time_spent_seconds' => 14,
            'position' => 2,
        ]);

        $submittedFirst = app(MockService::class)->submit($firstAttempt->fresh());
        $firstGlobalWeakness = (float) TaxonomyUserCategoryGlobalWeakness::query()
            ->where('user_id', $user->id)
            ->where('taxonomy_category_topic_id', $category->id)
            ->value('global_weakness');

        $secondAttempt = TaxonomyMockAttemptModel::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(12),
        ]);

        TaxonomyMockAttemptAnswerModel::query()->create([
            'taxonomy_mock_attempt_id' => $secondAttempt->id,
            'taxonomy_question_id' => $questionOne->id,
            'selected_option_key' => 'A',
            'is_correct' => true,
            'time_spent_seconds' => 20,
            'position' => 1,
        ]);

        TaxonomyMockAttemptAnswerModel::query()->create([
            'taxonomy_mock_attempt_id' => $secondAttempt->id,
            'taxonomy_question_id' => $questionTwo->id,
            'selected_option_key' => 'A',
            'is_correct' => true,
            'time_spent_seconds' => 22,
            'position' => 2,
        ]);

        $submittedSecond = app(MockService::class)->submit($secondAttempt->fresh());

        $this->assertIsArray($submittedSecond['analysis']);
        $this->assertSame(1, TaxonomyCategoryPerformance::query()->where('taxonomy_mock_attempt_id', $firstAttempt->id)->count());
        $this->assertSame(0, TaxonomyCategoryPerformance::query()->where('taxonomy_mock_attempt_id', $secondAttempt->id)->count());

        $currentGlobalWeakness = (float) TaxonomyUserCategoryGlobalWeakness::query()
            ->where('user_id', $user->id)
            ->where('taxonomy_category_topic_id', $category->id)
            ->value('global_weakness');

        $this->assertSame($firstGlobalWeakness, $currentGlobalWeakness);
    }

    public function test_coverage_gap_matches_the_spec_formula_example(): void
    {
        [$user, $mock, $category, $subject, $master] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);

        foreach (range(1, 4) as $index) {
            $this->createTaxonomyQuestion($mock, $category, 'medium');
        }

        $this->seedTaxonomyCoverageRow($user, $category, 60, 30, 20, 20, now()->subDays(14));
        $this->seedTaxonomyMasterWeakness($user, $master, 60);

        $coverage = app(CoverageGapService::class)->getCoverageGap($user);
        $target = collect($coverage['ranked_topics'])->firstWhere('topic_id', $category->id);

        $this->assertNotNull($target);
        $this->assertSame(14, $target['days_since']);
        $this->assertSame(60.0, $target['weakness']);
        $this->assertSame(20, $target['questions_practiced']);
        $this->assertEqualsWithDelta(0.4608, $target['final_score'], 0.01);
    }

    public function test_coverage_gap_builds_a_twenty_question_pack_from_top_five_topics(): void
    {
        [$user, $mock, $category, $subject, $master] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);

        $categories = collect([['category' => $category, 'master' => $master]]);
        foreach (range(1, 4) as $index) {
            [$extraMaster, $extraCategory] = $this->createAdditionalTaxonomyCategory($subject, 'Coverage Topic '.$index);
            $categories->push(['category' => $extraCategory, 'master' => $extraMaster]);
        }

        $categories->values()->each(function (array $item, int $index) use ($user, $mock) {
            foreach (range(1, 4) as $questionIndex) {
                $this->createTaxonomyQuestion($mock, $item['category'], 'medium');
            }

            $this->seedTaxonomyCoverageRow(
                $user,
                $item['category'],
                70 - ($index * 3),
                35 - $index,
                8 + $index,
                8 + $index,
                now()->subDays(12 + $index)
            );
            $this->seedTaxonomyMasterWeakness($user, $item['master'], 70 - $index);
        });

        $coverage = app(CoverageGapService::class)->getCoverageGap($user, $subject->id);
        $payload = app(CoverageGapService::class)->buildPracticePayload($user, $coverage, $subject->id);

        $this->assertNotNull($payload);
        $this->assertSame(20, $payload['question_count']);
        $this->assertCount(20, $payload['question_ids']);
        $this->assertCount(5, $payload['topic_ids']);
    }

    public function test_discovery_lane_prioritizes_never_practiced_topics_separately(): void
    {
        [$user, $mock, $category, $subject, $master] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);
        [$practicedMaster, $practicedCategory] = $this->createAdditionalTaxonomyCategory($subject, 'Already Practiced');

        foreach (range(1, 4) as $questionIndex) {
            $this->createTaxonomyQuestion($mock, $practicedCategory, 'medium');
        }

        $this->seedTaxonomyCoverageRow($user, $practicedCategory, 65, 35, 12, 12, now()->subDays(3));
        $this->seedTaxonomyMasterWeakness($user, $practicedMaster, 65);

        $freshCategories = collect([['category' => $category, 'master' => $master]]);
        foreach (range(1, 4) as $index) {
            [$freshMaster, $freshCategory] = $this->createAdditionalTaxonomyCategory($subject, 'Fresh Topic '.$index);
            $freshCategories->push(['category' => $freshCategory, 'master' => $freshMaster]);
        }

        $freshCategories->each(function (array $item, int $index) use ($mock, $user) {
            foreach (range(1, 4) as $questionIndex) {
                $this->createTaxonomyQuestion($mock, $item['category'], 'medium');
            }

            $this->seedTaxonomyCoverageRow($user, $item['category'], 55 + $index, 20, 0, 0, null);
            $this->seedTaxonomyMasterWeakness($user, $item['master'], 55 + $index);
        });

        $discovery = app(CoverageGapService::class)->getDiscoveryLane($user, $subject->id);
        $payload = app(CoverageGapService::class)->buildDiscoveryPayload($user, $discovery, $subject->id);

        $this->assertNotEmpty($discovery['ranked_topics']);
        $this->assertNull(collect($discovery['ranked_topics'])->firstWhere('topic_id', $practicedCategory->id));
        $this->assertNotNull($payload);
        $this->assertSame(20, $payload['question_count']);
        $this->assertCount(20, $payload['question_ids']);
        $this->assertCount(5, $payload['topic_ids']);
    }

    public function test_coverage_gap_excludes_lightly_practiced_topics_from_revision(): void
    {
        [$user, $mock, $category, $subject, $master] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);

        foreach (range(1, 3) as $questionIndex) {
            $this->createTaxonomyQuestion($mock, $category, 'medium');
        }

        $this->seedTaxonomyCoverageRow($user, $category, 62, 18, 1, 1, now()->subDays(20));
        $this->seedTaxonomyMasterWeakness($user, $master, 62);

        $coverage = app(CoverageGapService::class)->getCoverageGap($user);
        $discovery = app(CoverageGapService::class)->getDiscoveryLane($user);

        $this->assertNull(collect($coverage['ranked_topics'])->firstWhere('topic_id', $category->id));
        $this->assertNotNull(collect($discovery['ranked_topics'])->firstWhere('topic_id', $category->id));
    }

    public function test_coverage_gap_grace_days_reduce_recent_revision_priority(): void
    {
        [$user, $mock, $category, $subject, $master] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);
        [$olderMaster, $olderCategory] = $this->createAdditionalTaxonomyCategory($subject, 'Older Revision Topic');

        foreach (range(1, 4) as $questionIndex) {
            $this->createTaxonomyQuestion($mock, $category, 'medium');
            $this->createTaxonomyQuestion($mock, $olderCategory, 'medium');
        }

        $this->seedTaxonomyCoverageRow($user, $category, 60, 20, 4, 4, now()->subDay());
        $this->seedTaxonomyCoverageRow($user, $olderCategory, 58, 20, 4, 4, now()->subDays(6));
        $this->seedTaxonomyMasterWeakness($user, $master, 60);
        $this->seedTaxonomyMasterWeakness($user, $olderMaster, 58);

        $coverage = app(CoverageGapService::class)->getCoverageGap($user);
        $recent = collect($coverage['ranked_topics'])->firstWhere('topic_id', $category->id);
        $older = collect($coverage['ranked_topics'])->firstWhere('topic_id', $olderCategory->id);

        $this->assertNull($recent);
        $this->assertNotNull($older);
    }

    public function test_mentor_recommendation_uses_global_weakest_topic_with_four_questions(): void
    {
        [$user, $mock, $category, $subject, $master] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);
        [$otherMaster, $otherCategory] = $this->createAdditionalTaxonomyCategory($subject, 'Other Topic');

        foreach (range(1, 4) as $questionIndex) {
            $this->createTaxonomyQuestion($mock, $category, 'medium');
            $this->createTaxonomyQuestion($mock, $otherCategory, 'medium');
        }

        $this->seedTaxonomyCoverageRow($user, $category, 70, 44, 8, 10, now()->subDays(8));
        $this->seedTaxonomyCoverageRow($user, $otherCategory, 40, 21, 8, 10, now()->subDays(8));
        $this->seedTaxonomyMasterWeakness($user, $master, 70);
        $this->seedTaxonomyMasterWeakness($user, $otherMaster, 40);

        $recommendation = app(MentorPracticeService::class)->weakestTopicRecommendation($user);

        $this->assertSame($master->id, $recommendation['topic']->taxonomy_master_topic_id);
        $this->assertNotNull($recommendation['payload']);
        $this->assertSame(4, $recommendation['payload']['question_count']);
        $this->assertCount(4, $recommendation['payload']['question_ids']);
        $this->assertSame($master->id, $recommendation['payload']['topic_id']);
    }

    public function test_full_improvement_set_scales_to_twenty_questions_with_preserved_lane_mix(): void
    {
        [$user, $mock, $category, $subject, $master] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);
        $user->update([
            'plan_type' => 'premium',
            'premium_ends_at' => now()->addDays(10),
        ]);

        $categories = collect([['category' => $category, 'master' => $master]]);
        foreach (range(1, 9) as $index) {
            [$extraMaster, $extraCategory] = $this->createAdditionalTaxonomyCategory($subject, 'Mentor Mix '.$index);
            $categories->push(['category' => $extraCategory, 'master' => $extraMaster]);
        }

        $categories->values()->each(function (array $item, int $index) use ($mock, $user) {
            foreach (range(1, 5) as $questionIndex) {
                $this->createTaxonomyQuestion($mock, $item['category'], 'medium');
            }

            $this->seedTaxonomyCoverageRow(
                $user,
                $item['category'],
                80 - $index,
                50 - $index,
                8,
                10,
                now()->subDays(12 + $index)
            );
            $this->seedTaxonomyMasterWeakness($user, $item['master'], 80 - $index);
        });

        $improvement = app(MentorPracticeService::class)->fullImprovementSet($user, $subject->id);

        $this->assertNotNull($improvement['payload']);
        $this->assertSame(20, $improvement['payload']['question_count']);
        $this->assertCount(20, $improvement['payload']['question_ids']);
        $this->assertSame(13, (int) data_get($improvement, 'payload.smart_practice.weak_question_count'));
        $this->assertSame(7, (int) data_get($improvement, 'payload.smart_practice.coverage_question_count'));
        $this->assertGreaterThanOrEqual(4, count($improvement['coverage_topics']));
        $this->assertCount(4, $improvement['weak_topics']);
    }

    public function test_taxonomy_analysis_computes_strong_index_for_stable_high_accuracy_master_topics(): void
    {
        [$user, $mock, $category, $subject, $master] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);
        [$weakMaster, $weakCategory] = $this->createAdditionalTaxonomyCategory($subject, 'Weak Topic');

        $strongQuestions = collect([
            $this->createTaxonomyQuestion($mock, $category, 'medium'),
            $this->createTaxonomyQuestion($mock, $category, 'medium'),
            $this->createTaxonomyQuestion($mock, $category, 'hard'),
        ]);

        $weakQuestions = collect([
            $this->createTaxonomyQuestion($mock, $weakCategory, 'easy'),
            $this->createTaxonomyQuestion($mock, $weakCategory, 'easy'),
            $this->createTaxonomyQuestion($mock, $weakCategory, 'medium'),
        ]);

        $attempt = TaxonomyMockAttemptModel::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(18),
        ]);

        foreach ($strongQuestions as $index => $question) {
            TaxonomyMockAttemptAnswerModel::query()->create([
                'taxonomy_mock_attempt_id' => $attempt->id,
                'taxonomy_question_id' => $question->id,
                'selected_option_key' => 'A',
                'is_correct' => true,
                'time_spent_seconds' => 65 + $index,
                'position' => $index + 1,
            ]);
        }

        foreach ($weakQuestions as $index => $question) {
            TaxonomyMockAttemptAnswerModel::query()->create([
                'taxonomy_mock_attempt_id' => $attempt->id,
                'taxonomy_question_id' => $question->id,
                'selected_option_key' => 'B',
                'is_correct' => false,
                'time_spent_seconds' => 14 + $index,
                'position' => $strongQuestions->count() + $index + 1,
            ]);
        }

        $submitted = app(MockService::class)->submit($attempt->fresh());
        $masters = collect($submitted['analysis']['masters']);
        $strongMaster = $masters->firstWhere('master_topic_id', $master->id);
        $weakMasterRow = $masters->firstWhere('master_topic_id', $weakMaster->id);

        $this->assertNotNull($strongMaster);
        $this->assertNotNull($weakMasterRow);
        $this->assertGreaterThan(0, (float) ($strongMaster['strong_index'] ?? 0));
        $this->assertSame([], $strongMaster['strong_reasons'] ?? []);
        $this->assertGreaterThan(0, (float) ($strongMaster['emerging_strong_index'] ?? 0));
        $this->assertSame(0.0, (float) ($weakMasterRow['strong_index'] ?? 0));

        $persistedStrong = TaxonomyUserMasterTopicWeakness::query()
            ->where('user_id', $user->id)
            ->where('taxonomy_master_topic_id', $master->id)
            ->first();

        $persistedWeak = TaxonomyUserMasterTopicWeakness::query()
            ->where('user_id', $user->id)
            ->where('taxonomy_master_topic_id', $weakMaster->id)
            ->first();

        $this->assertNotNull($persistedStrong);
        $this->assertNotNull($persistedWeak);
        $this->assertGreaterThan(0, (float) data_get($persistedStrong?->meta, 'strong_index', 0));
        $this->assertSame(0.0, (float) data_get($persistedWeak?->meta, 'strong_index', 0));
    }

    public function test_taxonomy_strong_index_stays_zero_when_topic_evidence_is_too_low(): void
    {
        [$user, $mock, $category] = $this->createTaxonomyBaseFixture(['mock_type' => 'subject']);

        $question = $this->createTaxonomyQuestion($mock, $category, 'medium');

        $attempt = TaxonomyMockAttemptModel::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(8),
        ]);

        TaxonomyMockAttemptAnswerModel::query()->create([
            'taxonomy_mock_attempt_id' => $attempt->id,
            'taxonomy_question_id' => $question->id,
            'selected_option_key' => 'A',
            'is_correct' => true,
            'time_spent_seconds' => 72,
            'position' => 1,
        ]);

        $submitted = app(MockService::class)->submit($attempt->fresh());
        $master = collect($submitted['analysis']['masters'])->first();

        $this->assertNotNull($master);
        $this->assertSame(0.0, (float) ($master['strong_index'] ?? 0));
        $this->assertContains('low_question_volume', $master['strong_reasons'] ?? []);
        $this->assertSame([], data_get($submitted, 'analysis.ui.strong_topics', []));
    }

    public function test_taxonomy_analysis_falls_back_to_emerging_strength_when_confirmed_topics_are_unavailable(): void
    {
        [$user, $mock, $category] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);

        $questions = collect([
            $this->createTaxonomyQuestion($mock, $category, 'medium'),
            $this->createTaxonomyQuestion($mock, $category, 'medium'),
            $this->createTaxonomyQuestion($mock, $category, 'hard'),
        ]);

        $attempt = TaxonomyMockAttemptModel::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(16),
        ]);

        foreach ($questions as $index => $question) {
            TaxonomyMockAttemptAnswerModel::query()->create([
                'taxonomy_mock_attempt_id' => $attempt->id,
                'taxonomy_question_id' => $question->id,
                'selected_option_key' => $index < 2 ? 'A' : null,
                'is_correct' => $index < 2,
                'time_spent_seconds' => 70 + $index,
                'position' => $index + 1,
            ]);
        }

        $submitted = app(MockService::class)->submit($attempt->fresh());
        $master = collect($submitted['analysis']['masters'])->first();

        $this->assertNotNull($master);
        $this->assertSame(0.0, (float) ($master['strong_index'] ?? 0));
        $this->assertGreaterThan(0, (float) ($master['emerging_strong_index'] ?? 0));
        $this->assertContains('high_skip_ratio', $master['strong_reasons'] ?? []);
        $this->assertSame('emerging', data_get($submitted, 'analysis.ui.strong_topics.0.strength_tier'));
    }

    protected function createAdditionalTaxonomyCategory(TaxonomySubject $subject, string $name): array
    {
        $slug = Str::slug($name).'-'.Str::lower(Str::random(6));

        $master = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => $name,
            'slug' => $slug,
            'sort_order' => TaxonomyMasterTopic::query()->where('taxonomy_subject_id', $subject->id)->count() + 1,
            'is_active' => true,
        ]);

        $category = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $master->id,
            'name' => $name.' Category',
            'slug' => $slug.'-category',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$master, $category];
    }

    protected function seedTaxonomyCoverageRow(
        User $user,
        TaxonomyCategoryTopic $category,
        float $weakness,
        float $finalRank,
        int $practiced,
        int $seen,
        ?\Illuminate\Support\Carbon $lastPracticeDate
    ): void {
        TaxonomyUserCategoryProgress::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'taxonomy_category_topic_id' => $category->id,
            ],
            [
                'mock_questions_practiced' => $practiced,
                'practice_questions_practiced' => 0,
                'total_questions_practiced' => $practiced,
                'last_practice_date' => $lastPracticeDate,
            ]
        );

        TaxonomyUserCategoryGlobalWeakness::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'taxonomy_category_topic_id' => $category->id,
            ],
            [
                'global_weakness' => $weakness,
                'normalized_weakness' => $weakness,
                'evidence' => 0.5,
                'recency' => 0.5,
                'final_rank' => $finalRank,
                'total_questions_seen' => $seen,
                'observation_count' => $seen > 0 ? 1 : 0,
                'meta' => [],
            ]
        );
    }

    protected function seedTaxonomyMasterWeakness(User $user, TaxonomyMasterTopic $master, float $weaknessIndex): void
    {
        TaxonomyUserMasterTopicWeakness::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'taxonomy_master_topic_id' => $master->id,
            ],
            [
                'taxonomy_subject_id' => $master->taxonomy_subject_id,
                'weakness_index' => $weaknessIndex,
                'touched_categories_count' => 1,
                'total_categories_count' => 1,
                'coverage_ratio' => 1.0,
                'meta' => [],
            ]
        );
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

    protected function createTaxonomyBaseFixture(array $mockOverrides = []): array
    {
        $legacyExam = Exam::create([
            'name' => 'Taxonomy Weakness Exam',
            'slug' => 'taxonomy-weakness-exam',
            'code' => 'TWEX',
        ]);

        $user = User::factory()->create([
            'selected_exam_id' => $legacyExam->id,
        ]);

        $exam = TaxonomyExam::query()->firstOrCreate(
            ['slug' => 'taxonomy-weakness-exam'],
            [
                'name' => 'Taxonomy Weakness Exam',
                'is_active' => true,
            ]
        );

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Mathematics',
            'slug' => 'mathematics-taxonomy',
            'is_active' => true,
        ]);

        $master = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Profit and Loss',
            'slug' => 'profit-and-loss-taxonomy',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $category = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $master->id,
            'name' => 'Basic Profit and Loss',
            'slug' => 'basic-profit-loss-taxonomy',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $mock = TaxonomyMockModel::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => $mockOverrides['name'] ?? 'Taxonomy Mock',
            'slug' => ($mockOverrides['slug'] ?? 'taxonomy-mock').'-'.Str::uuid(),
            'mock_type' => $mockOverrides['mock_type'] ?? 'full',
            'total_questions' => 0,
            'duration_minutes' => 30,
            'order_mode' => 'random',
            'builder_payload' => [
                'subjects' => [[
                    'subject_id' => $subject->id,
                    'question_count' => 0,
                    'masters' => [[
                        'master_topic_id' => $master->id,
                        'question_count' => 0,
                    ]],
                ]],
            ],
            'summary_payload' => [
                'primary_subject_id' => $subject->id,
                'primary_master_topic_id' => $master->id,
                'difficulty' => 'adaptive',
            ],
            'is_active' => true,
        ]);

        return [$user, $mock, $category, $subject, $master];
    }

    protected function createTaxonomyQuestion(TaxonomyMockModel $mock, TaxonomyCategoryTopic $category, string $difficulty): TaxonomyQuestionModel
    {
        $question = TaxonomyQuestionModel::query()->create([
            'taxonomy_category_topic_id' => $category->id,
            'question_uid' => 'TWQ-'.Str::uuid(),
            'question_text' => 'Taxonomy question '.$difficulty,
            'language' => 'english',
            'difficulty' => $difficulty,
            'source_name' => 'Test Source',
            'payload' => [
                'question_text_en' => 'Taxonomy question '.$difficulty,
                'option_a_en' => 'Correct option',
                'option_b_en' => 'Wrong option',
                'option_c_en' => 'Third option',
                'option_d_en' => 'Fourth option',
                'correct_option' => 'A',
                'explanation_en' => 'Explanation',
            ],
            'is_active' => true,
        ]);

        TaxonomyMockQuestion::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'taxonomy_question_id' => $question->id,
            'position' => TaxonomyMockQuestion::query()->where('taxonomy_mock_id', $mock->id)->count() + 1,
            'selection_meta' => [],
        ]);

        $mock->forceFill([
            'total_questions' => TaxonomyMockQuestion::query()->where('taxonomy_mock_id', $mock->id)->count(),
            'builder_payload' => [
                'subjects' => [[
                    'subject_id' => $category->masterTopic->subject->id,
                    'question_count' => TaxonomyMockQuestion::query()->where('taxonomy_mock_id', $mock->id)->count(),
                    'masters' => [[
                        'master_topic_id' => $category->masterTopic->id,
                        'question_count' => TaxonomyMockQuestion::query()->where('taxonomy_mock_id', $mock->id)->count(),
                    ]],
                ]],
            ],
        ])->save();

        return $question;
    }
}
