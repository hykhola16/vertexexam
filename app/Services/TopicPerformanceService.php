<?php

namespace App\Services;

use App\Exceptions\WeaknessAnalysisException;
use App\Models\MockAttempt;
use App\Models\TopicPerformance;
use App\Support\MockTypeResolver;
use Illuminate\Support\Arr;

class TopicPerformanceService
{
    public function contributesToLongitudinalAnalysis(MockAttempt $attempt): bool
    {
        $attempt->loadMissing('mockTest', 'user');

        if ($attempt->status !== 'submitted') {
            return false;
        }

        $firstSubmittedAttemptId = MockAttempt::query()
            ->where('user_id', $attempt->user_id)
            ->where('mock_test_id', $attempt->mock_test_id)
            ->where('status', 'submitted')
            ->orderByRaw('CASE WHEN submitted_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->value('id');

        return (int) $firstSubmittedAttemptId === (int) $attempt->id;
    }

    public function removeForAttempt(MockAttempt $attempt): void
    {
        TopicPerformance::query()
            ->where('mock_attempt_id', $attempt->id)
            ->delete();
    }

    public function syncForAttempt(MockAttempt $attempt, ?array $analysis = null): void
    {
        $analysis = $analysis ?? $attempt->analysis;

        if (! is_array($analysis) || ! array_key_exists('topics', $analysis) || ! is_array($analysis['topics'])) {
            throw new WeaknessAnalysisException(
                'weakness_analysis.topic_rows_missing',
                'Topic performance rows could not be stored because single mock topic analysis is missing.',
                ['attempt_id' => $attempt->id]
            );
        }

        $attempt->loadMissing('mockTest', 'user');

        $mockType = MockTypeResolver::resolveFromMockTest($attempt->mockTest);
        if (! $mockType) {
            throw new WeaknessAnalysisException(
                'weakness_analysis.mock_type_missing',
                'Mock type could not be resolved for topic performance storage.',
                ['attempt_id' => $attempt->id, 'mock_test_id' => $attempt->mock_test_id]
            );
        }

        $observedAt = $attempt->submitted_at ?: $attempt->updated_at ?: now();

        foreach ($analysis['topics'] as $topicAnalysis) {
            $topicId = (int) Arr::get($topicAnalysis, 'topic_id', 0);
            if ($topicId <= 0) {
                throw new WeaknessAnalysisException(
                    'weakness_analysis.topic_id_missing',
                    'Topic performance storage failed because topic_id is missing in single mock analysis output.',
                    ['attempt_id' => $attempt->id]
                );
            }

            TopicPerformance::query()->updateOrCreate(
                [
                    'mock_attempt_id' => $attempt->id,
                    'topic_id' => $topicId,
                ],
                [
                    'user_id' => $attempt->user_id,
                    'mock_test_id' => $attempt->mock_test_id,
                    'mock_type' => $mockType,
                    'weakness_score' => round((float) Arr::get($topicAnalysis, 'weakness_score', Arr::get($topicAnalysis, 'Weakness', 0)), 2),
                    'num_questions' => (int) Arr::get($topicAnalysis, 'num_questions', Arr::get($topicAnalysis, 'question_count', 0)),
                    'difficulty_easy' => (int) Arr::get($topicAnalysis, 'difficulty_distribution.easy', Arr::get($topicAnalysis, 'metrics.Ne', 0)),
                    'difficulty_medium' => (int) Arr::get($topicAnalysis, 'difficulty_distribution.medium', Arr::get($topicAnalysis, 'metrics.Nm', 0)),
                    'difficulty_hard' => (int) Arr::get($topicAnalysis, 'difficulty_distribution.hard', Arr::get($topicAnalysis, 'metrics.Nh', 0)),
                    'avg_time' => Arr::get($topicAnalysis, 'avg_time') !== null ? round((float) Arr::get($topicAnalysis, 'avg_time'), 2) : null,
                    'skip_count' => (int) Arr::get($topicAnalysis, 'behavior_flags.skip', Arr::get($topicAnalysis, 'flags.skip', 0)),
                    'indecision_count' => (int) Arr::get($topicAnalysis, 'behavior_flags.indecision', Arr::get($topicAnalysis, 'flags.indecision', 0)),
                    'fast_wrong_count' => (int) Arr::get($topicAnalysis, 'behavior_flags.fast_wrong', Arr::get($topicAnalysis, 'flags.fast_wrong', 0)),
                    'meta' => [
                        'p' => Arr::get($topicAnalysis, 'P'),
                        'b' => Arr::get($topicAnalysis, 'B'),
                        'raw' => Arr::get($topicAnalysis, 'Raw'),
                        'confidence' => Arr::get($topicAnalysis, 'Confidence'),
                        'metrics' => Arr::get($topicAnalysis, 'metrics', []),
                        'behavior_breakdown' => Arr::get($topicAnalysis, 'behavior_breakdown', []),
                        'flags' => Arr::get($topicAnalysis, 'flags', []),
                    ],
                    'created_at' => $observedAt,
                    'updated_at' => $observedAt,
                ]
            );
        }
    }
}
