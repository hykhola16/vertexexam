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

    public function test_submit_treats_unanswered_v2_question_as_unattempted_and_stores_analysis(): void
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
    }

    public function test_sectional_topic_mock_persists_category_performance_and_global_rows(): void
    {
        [$user, $mock, $category, $subject, $master] = $this->createTaxonomyBaseFixture(['mock_type' => 'topic']);

        $secondMaster = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Percentage',
            'slug' => 'percentage-v2',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $secondCategory = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $secondMaster->id,
            'name' => 'Basic Percentage',
            'slug' => 'basic-percentage-v2',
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

    public function test_full_v2_mock_is_treated_as_full_for_global_context(): void
    {
        [$user, $mock, $category] = $this->createTaxonomyBaseFixture(['mock_type' => 'full']);

        $question = $this->createTaxonomyQuestion($mock, $category, 'medium');

        $attempt = TaxonomyMockAttemptModel::query()->create([
            'taxonomy_mock_id' => $mock->id,
            'user_id' => $user->id,
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(5),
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

    public function test_repeated_v2_attempts_refresh_category_performance_and_global_weakness(): void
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
            'started_at' => now()->subMinutes(8),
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
        $this->assertSame(1, TaxonomyCategoryPerformance::query()->where('taxonomy_mock_attempt_id', $secondAttempt->id)->count());

        $currentGlobalWeakness = (float) TaxonomyUserCategoryGlobalWeakness::query()
            ->where('user_id', $user->id)
            ->where('taxonomy_category_topic_id', $category->id)
            ->value('global_weakness');

        $this->assertNotEquals($firstGlobalWeakness, $currentGlobalWeakness);
        $this->assertLessThan($firstGlobalWeakness, $currentGlobalWeakness);
    }

    public function test_coverage_gap_matches_the_spec_formula_example(): void
    {
        [$user, , $topic] = $this->createBaseFixture();
        $user->update(['selected_exam_id' => $topic->subject->exam_id]);

        foreach (range(1, 5) as $index) {
            $higherTopic = Topic::create([
                'subject_id' => $topic->subject_id,
                'name' => 'Higher Weakness '.$index,
                'slug' => 'higher-weakness-'.$index,
            ]);

            UserTopicGlobalWeakness::create([
                'user_id' => $user->id,
                'topic_id' => $higherTopic->id,
                'global_weakness' => 80 + $index,
                'normalized_weakness' => 80 + $index,
                'evidence' => 0.5,
                'recency' => 0.5,
                'final_rank' => 40 + $index,
                'last_practice_date' => now()->subDays(2),
                'total_questions_practiced' => 10,
                'total_questions_seen' => 10,
                'observation_count' => 1,
            ]);
        }

        UserTopicGlobalWeakness::create([
            'user_id' => $user->id,
            'topic_id' => $topic->id,
            'global_weakness' => 60,
            'normalized_weakness' => 60,
            'evidence' => 0.5,
            'recency' => 0.5,
            'final_rank' => 30,
            'last_practice_date' => now()->subDays(14),
            'total_questions_practiced' => 20,
            'total_questions_seen' => 20,
            'observation_count' => 2,
        ]);

        $coverage = app(CoverageGapService::class)->getCoverageGap($user);
        $target = collect($coverage['ranked_topics'])->firstWhere('topic_id', $topic->id);

        $this->assertNotNull($target);
        $this->assertSame(14, $target['days_since']);
        $this->assertSame(60.0, $target['weakness']);
        $this->assertSame(20, $target['questions_practiced']);
        $this->assertEqualsWithDelta(0.4608, $target['final_score'], 0.01);
    }

    public function test_coverage_gap_builds_a_twenty_question_pack_from_top_five_topics(): void
    {
        [$user, , $topic] = $this->createBaseFixture();
        $user->update(['selected_exam_id' => $topic->subject->exam_id]);

        $topics = collect([$topic]);
        foreach (range(1, 4) as $index) {
            $topics->push(Topic::create([
                'subject_id' => $topic->subject_id,
                'name' => 'Coverage Topic '.$index,
                'slug' => 'coverage-topic-'.$index,
            ]));
        }

        $topics->values()->each(function (Topic $topicItem, int $index) use ($user) {
            UserTopicGlobalWeakness::create([
                'user_id' => $user->id,
                'topic_id' => $topicItem->id,
                'global_weakness' => 70 - ($index * 3),
                'normalized_weakness' => 70 - ($index * 3),
                'evidence' => 0.5,
                'recency' => 0.5,
                'final_rank' => 35 - $index,
                'last_practice_date' => now()->subDays(12 + $index),
                'total_questions_practiced' => 8 + $index,
                'total_questions_seen' => 8 + $index,
                'observation_count' => 1,
            ]);

            foreach (range(1, 4) as $questionIndex) {
                $question = Question::create([
                    'exam_id' => $topicItem->subject->exam_id,
                    'subject_id' => $topicItem->subject_id,
                    'topic_id' => $topicItem->id,
                    'question_type' => 'mcq',
                    'difficulty' => 'medium',
                    'language' => 'english',
                    'question_text' => 'Coverage question '.$topicItem->id.'-'.$questionIndex,
                    'is_active' => true,
                ]);

                QuestionOption::create([
                    'question_id' => $question->id,
                    'option_key' => 'A',
                    'option_text' => 'Correct option',
                    'is_correct' => true,
                ]);
            }
        });

        $coverage = app(CoverageGapService::class)->getCoverageGap($user, $topic->subject_id);
        $payload = app(CoverageGapService::class)->buildPracticePayload($user, $coverage, $topic->subject_id);

        $this->assertNotNull($payload);
        $this->assertSame(20, $payload['question_count']);
        $this->assertCount(20, $payload['question_ids']);
        $this->assertCount(5, $payload['topic_ids']);
    }

    public function test_discovery_lane_prioritizes_never_practiced_topics_separately(): void
    {
        [$user, , $topic] = $this->createBaseFixture();
        $user->update(['selected_exam_id' => $topic->subject->exam_id]);

        $practicedTopic = Topic::create([
            'subject_id' => $topic->subject_id,
            'name' => 'Already Practiced',
            'slug' => 'already-practiced',
        ]);

        $freshTopics = collect([$topic]);
        foreach (range(1, 4) as $index) {
            $freshTopics->push(Topic::create([
                'subject_id' => $topic->subject_id,
                'name' => 'Fresh Topic '.$index,
                'slug' => 'fresh-topic-'.$index,
            ]));
        }

        UserTopicGlobalWeakness::create([
            'user_id' => $user->id,
            'topic_id' => $practicedTopic->id,
            'global_weakness' => 65,
            'normalized_weakness' => 65,
            'evidence' => 0.5,
            'recency' => 0.5,
            'final_rank' => 35,
            'last_practice_date' => now()->subDays(3),
            'total_questions_practiced' => 12,
            'total_questions_seen' => 12,
            'observation_count' => 1,
        ]);

        $freshTopics->each(function (Topic $topicItem, int $index) use ($user) {
            UserTopicGlobalWeakness::create([
                'user_id' => $user->id,
                'topic_id' => $topicItem->id,
                'global_weakness' => 55 + $index,
                'normalized_weakness' => 55 + $index,
                'evidence' => 0.0,
                'recency' => 0.0,
                'final_rank' => 20,
                'last_practice_date' => null,
                'total_questions_practiced' => 0,
                'total_questions_seen' => 0,
                'observation_count' => 0,
            ]);

            foreach (range(1, 4) as $questionIndex) {
                $question = Question::create([
                    'exam_id' => $topicItem->subject->exam_id,
                    'subject_id' => $topicItem->subject_id,
                    'topic_id' => $topicItem->id,
                    'question_type' => 'mcq',
                    'difficulty' => 'medium',
                    'language' => 'english',
                    'question_text' => 'Discovery question '.$topicItem->id.'-'.$questionIndex,
                    'is_active' => true,
                ]);

                QuestionOption::create([
                    'question_id' => $question->id,
                    'option_key' => 'A',
                    'option_text' => 'Correct option',
                    'is_correct' => true,
                ]);
            }
        });

        $discovery = app(CoverageGapService::class)->getDiscoveryLane($user, $topic->subject_id);
        $payload = app(CoverageGapService::class)->buildDiscoveryPayload($user, $discovery, $topic->subject_id);

        $this->assertNotEmpty($discovery['ranked_topics']);
        $this->assertNull(collect($discovery['ranked_topics'])->firstWhere('topic_id', $practicedTopic->id));
        $this->assertNotNull($payload);
        $this->assertSame(20, $payload['question_count']);
        $this->assertCount(20, $payload['question_ids']);
        $this->assertCount(5, $payload['topic_ids']);
    }

    public function test_coverage_gap_excludes_lightly_practiced_topics_from_revision(): void
    {
        [$user, , $topic] = $this->createBaseFixture();
        $user->update(['selected_exam_id' => $topic->subject->exam_id]);

        UserTopicGlobalWeakness::create([
            'user_id' => $user->id,
            'topic_id' => $topic->id,
            'global_weakness' => 62,
            'normalized_weakness' => 62,
            'evidence' => 0.2,
            'recency' => 0.2,
            'final_rank' => 18,
            'last_practice_date' => now()->subDays(20),
            'total_questions_practiced' => 1,
            'total_questions_seen' => 1,
            'observation_count' => 1,
        ]);

        foreach (range(1, 3) as $questionIndex) {
            $question = Question::create([
                'exam_id' => $topic->subject->exam_id,
                'subject_id' => $topic->subject_id,
                'topic_id' => $topic->id,
                'question_type' => 'mcq',
                'difficulty' => 'medium',
                'language' => 'english',
                'question_text' => 'Lightly practiced topic question '.$questionIndex,
                'is_active' => true,
            ]);

            QuestionOption::create([
                'question_id' => $question->id,
                'option_key' => 'A',
                'option_text' => 'Correct option',
                'is_correct' => true,
            ]);
        }

        $coverage = app(CoverageGapService::class)->getCoverageGap($user);
        $discovery = app(CoverageGapService::class)->getDiscoveryLane($user);

        $this->assertNull(collect($coverage['ranked_topics'])->firstWhere('topic_id', $topic->id));
        $this->assertNotNull(collect($discovery['ranked_topics'])->firstWhere('topic_id', $topic->id));
    }

    public function test_coverage_gap_grace_days_reduce_recent_revision_priority(): void
    {
        [$user, , $topic] = $this->createBaseFixture();
        $user->update(['selected_exam_id' => $topic->subject->exam_id]);

        $olderTopic = Topic::create([
            'subject_id' => $topic->subject_id,
            'name' => 'Older Revision Topic',
            'slug' => 'older-revision-topic',
        ]);

        UserTopicGlobalWeakness::create([
            'user_id' => $user->id,
            'topic_id' => $topic->id,
            'global_weakness' => 60,
            'normalized_weakness' => 60,
            'evidence' => 0.4,
            'recency' => 0.4,
            'final_rank' => 20,
            'last_practice_date' => now()->subDays(2),
            'total_questions_practiced' => 4,
            'total_questions_seen' => 4,
            'observation_count' => 1,
        ]);

        UserTopicGlobalWeakness::create([
            'user_id' => $user->id,
            'topic_id' => $olderTopic->id,
            'global_weakness' => 58,
            'normalized_weakness' => 58,
            'evidence' => 0.4,
            'recency' => 0.4,
            'final_rank' => 20,
            'last_practice_date' => now()->subDays(6),
            'total_questions_practiced' => 4,
            'total_questions_seen' => 4,
            'observation_count' => 1,
        ]);

        $coverage = app(CoverageGapService::class)->getCoverageGap($user);
        $recent = collect($coverage['ranked_topics'])->firstWhere('topic_id', $topic->id);
        $older = collect($coverage['ranked_topics'])->firstWhere('topic_id', $olderTopic->id);

        $this->assertNull($recent);
        $this->assertNotNull($older);
    }

    public function test_mentor_recommendation_uses_global_weakest_topic_with_four_questions(): void
    {
        [$user, , $topic] = $this->createBaseFixture();
        $user->update(['selected_exam_id' => $topic->subject->exam_id]);

        $otherTopic = Topic::create([
            'subject_id' => $topic->subject_id,
            'name' => 'Other Topic',
            'slug' => 'other-topic',
        ]);

        foreach ([$topic, $otherTopic] as $index => $topicItem) {
            UserTopicGlobalWeakness::create([
                'user_id' => $user->id,
                'topic_id' => $topicItem->id,
                'global_weakness' => $index === 0 ? 70 : 40,
                'normalized_weakness' => $index === 0 ? 70 : 40,
                'evidence' => 0.6,
                'recency' => 0.6,
                'final_rank' => $index === 0 ? 44 : 21,
                'last_practice_date' => now()->subDays(8),
                'total_questions_practiced' => 8,
                'total_questions_seen' => 8,
                'observation_count' => 1,
            ]);

            foreach (range(1, 4) as $questionIndex) {
                $question = Question::create([
                    'exam_id' => $topicItem->subject->exam_id,
                    'subject_id' => $topicItem->subject_id,
                    'topic_id' => $topicItem->id,
                    'question_type' => 'mcq',
                    'difficulty' => 'medium',
                    'language' => 'english',
                    'question_text' => 'Mentor weakest question '.$topicItem->id.'-'.$questionIndex,
                    'is_active' => true,
                ]);

                QuestionOption::create([
                    'question_id' => $question->id,
                    'option_key' => 'A',
                    'option_text' => 'Correct option',
                    'is_correct' => true,
                ]);
            }
        }

        $recommendation = app(MentorPracticeService::class)->weakestTopicRecommendation($user);

        $this->assertSame($topic->id, $recommendation['topic']->topic_id);
        $this->assertNotNull($recommendation['payload']);
        $this->assertSame(4, $recommendation['payload']['question_count']);
        $this->assertCount(4, $recommendation['payload']['question_ids']);
        $this->assertSame($topic->id, $recommendation['payload']['topic_id']);
    }

    public function test_full_improvement_set_uses_four_coverage_and_six_weak_topic_slots(): void
    {
        [$user, , $topic] = $this->createBaseFixture();
        $user->update(['selected_exam_id' => $topic->subject->exam_id]);

        $topics = collect([$topic]);
        foreach (range(1, 9) as $index) {
            $topics->push(Topic::create([
                'subject_id' => $topic->subject_id,
                'name' => 'Mentor Mix '.$index,
                'slug' => 'mentor-mix-'.$index,
            ]));
        }

        $topics->values()->each(function (Topic $topicItem, int $index) use ($user) {
            UserTopicGlobalWeakness::create([
                'user_id' => $user->id,
                'topic_id' => $topicItem->id,
                'global_weakness' => 80 - $index,
                'normalized_weakness' => 80 - $index,
                'evidence' => 0.5,
                'recency' => 0.5,
                'final_rank' => 50 - $index,
                'last_practice_date' => now()->subDays(12 + $index),
                'total_questions_practiced' => 8,
                'total_questions_seen' => 8,
                'observation_count' => 1,
            ]);

            foreach (range(1, 3) as $questionIndex) {
                $question = Question::create([
                    'exam_id' => $topicItem->subject->exam_id,
                    'subject_id' => $topicItem->subject_id,
                    'topic_id' => $topicItem->id,
                    'question_type' => 'mcq',
                    'difficulty' => 'medium',
                    'language' => 'english',
                    'question_text' => 'Mentor mix question '.$topicItem->id.'-'.$questionIndex,
                    'is_active' => true,
                ]);

                QuestionOption::create([
                    'question_id' => $question->id,
                    'option_key' => 'A',
                    'option_text' => 'Correct option',
                    'is_correct' => true,
                ]);
            }
        });

        $improvement = app(MentorPracticeService::class)->fullImprovementSet($user, $topic->subject_id);

        $this->assertNotNull($improvement['payload']);
        $this->assertSame(10, $improvement['payload']['question_count']);
        $this->assertCount(10, $improvement['payload']['question_ids']);
        $this->assertCount(4, $improvement['coverage_topics']);
        $this->assertCount(6, $improvement['weak_topics']);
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

        $exam = TaxonomyExam::query()->create([
            'name' => 'Taxonomy Weakness Exam',
            'slug' => 'taxonomy-weakness-exam',
            'is_active' => true,
        ]);

        $subject = TaxonomySubject::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => 'Mathematics',
            'slug' => 'mathematics-v2',
            'is_active' => true,
        ]);

        $master = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => $subject->id,
            'name' => 'Profit and Loss',
            'slug' => 'profit-and-loss-v2',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $category = TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => $master->id,
            'name' => 'Basic Profit and Loss',
            'slug' => 'basic-profit-loss-v2',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $mock = TaxonomyMockModel::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'name' => $mockOverrides['name'] ?? 'V2 Mock',
            'slug' => ($mockOverrides['slug'] ?? 'v2-mock').'-'.Str::uuid(),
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
