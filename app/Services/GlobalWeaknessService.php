<?php

namespace App\Services;

use App\Models\Topic;
use App\Models\TopicPerformance;
use App\Models\User;
use App\Models\UserTopicGlobalWeakness;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class GlobalWeaknessService
{
    public function computeForUser(User $user): Collection
    {
        $config = config('global_weakness');
        $topics = $this->topicScopeForUser($user);
        if ($topics->isEmpty()) {
            return collect();
        }

        $performances = $this->performanceScopeForUser($user);
        $decoratedPerformances = $this->decoratePerformances($performances, $topics, $config);

        $overallAverage = $this->weightedAverage($decoratedPerformances);
        $subjectAverages = $decoratedPerformances
            ->groupBy(fn (array $item) => $item['subject_id'])
            ->map(fn (Collection $rows) => $this->weightedAverage($rows));

        $results = $topics
            ->map(function (Topic $topic) use ($user, $decoratedPerformances, $subjectAverages, $overallAverage, $config) {
                $rows = $decoratedPerformances
                    ->where('topic_id', $topic->id)
                    ->values();

                $totalQuestions = (int) $rows->sum(fn (array $row) => $row['performance']->num_questions);
                $observationCount = $rows->count();
                $subjectAverage = $subjectAverages->get($topic->subject_id);
                $globalWeakness = $this->resolveGlobalWeakness($rows, $subjectAverage, $overallAverage, $totalQuestions, $config);
                $topicAverage = $this->weightedAverage($rows);
                $confidenceTopic = $this->safeDivide(
                    $totalQuestions,
                    $totalQuestions + (float) Arr::get($config, 'normalization.confidence_denominator', 50.0)
                );
                $offset = $overallAverage !== null && $topicAverage !== null
                    ? (($topicAverage - $overallAverage) * $confidenceTopic)
                    : 0.0;
                $normalizedWeakness = $globalWeakness - $offset;
                $evidence = 1 - exp(-$this->safeDivide($totalQuestions, max(0.0001, (float) Arr::get($config, 'evidence.question_scale', 20.0))));
                $lastSeenAt = $rows
                    ->map(fn (array $row) => $row['performance']->created_at)
                    ->filter()
                    ->sortByDesc(fn ($value) => $value->timestamp)
                    ->first();
                $lastSeenDays = $lastSeenAt
                    ? max(0.0, $lastSeenAt->diffInSeconds(now()) / 86400)
                    : INF;
                $recencyRaw = is_finite($lastSeenDays)
                    ? exp(-$this->safeDivide($lastSeenDays, max(0.0001, (float) Arr::get($config, 'recency.days_scale', 10.0))))
                    : 0.0;
                $recencyBoost = max($recencyRaw, (float) Arr::get($config, 'recency.min_boost', 0.2));
                $finalRank = $normalizedWeakness * ((0.5 * $evidence) + (0.5 * $recencyBoost));

                $meta = [
                    'subject_id' => $topic->subject_id,
                    'subject_name' => $topic->subject?->name,
                    'prior_mean' => $this->resolvePriorMean($subjectAverage, $overallAverage, $config),
                    'prior_weight' => min(
                        (float) Arr::get($config, 'prior.max_weight', 10.0),
                        $this->safeDivide($totalQuestions, max(0.0001, (float) Arr::get($config, 'prior.questions_divisor', 5.0)))
                    ),
                    'topic_average' => $topicAverage,
                    'overall_average' => $overallAverage,
                    'subject_average' => $subjectAverage,
                    'confidence_topic' => $confidenceTopic,
                    'offset' => $offset,
                    'last_seen_days' => is_finite($lastSeenDays) ? round($lastSeenDays, 4) : null,
                    'observations' => $rows->map(fn (array $row) => [
                        'mock_attempt_id' => $row['performance']->mock_attempt_id,
                        'mock_test_id' => $row['performance']->mock_test_id,
                        'mock_type' => $row['performance']->mock_type,
                        'weakness_score' => $row['performance']->weakness_score,
                        'num_questions' => $row['performance']->num_questions,
                        'weight' => round($row['weight'], 4),
                        'components' => $row['components'],
                        'created_at' => optional($row['performance']->created_at)->toISOString(),
                    ])->all(),
                ];

                return UserTopicGlobalWeakness::query()->updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'topic_id' => $topic->id,
                    ],
                    [
                        'global_weakness' => round($globalWeakness, 4),
                        'normalized_weakness' => round($normalizedWeakness, 4),
                        'evidence' => round($evidence, 4),
                        'recency' => round($recencyBoost, 4),
                        'final_rank' => round($finalRank, 4),
                        'total_questions_seen' => $totalQuestions,
                        'observation_count' => $observationCount,
                        'meta' => $meta,
                    ]
                )->loadMissing('topic.subject');
            })
            ->sortByDesc('final_rank')
            ->values();

        $validTopicIds = $topics->pluck('id');
        UserTopicGlobalWeakness::query()
            ->where('user_id', $user->id)
            ->whereNotIn('topic_id', $validTopicIds)
            ->delete();

        app(CoverageGapService::class)->syncUserTopicActivity($user);

        return UserTopicGlobalWeakness::query()
            ->with('topic.subject')
            ->where('user_id', $user->id)
            ->orderByDesc('final_rank')
            ->orderByDesc('global_weakness')
            ->get();
    }

    public function topWeakTopicsForUser(User $user, int $limit = 50): Collection
    {
        return UserTopicGlobalWeakness::query()
            ->with('topic.subject')
            ->where('user_id', $user->id)
            ->orderByDesc('final_rank')
            ->orderByDesc('global_weakness')
            ->limit($limit)
            ->get();
    }

    protected function topicScopeForUser(User $user): Collection
    {
        $query = Topic::query()
            ->with('subject')
            ->when(
                $user->selected_exam_id,
                fn ($builder) => $builder->whereHas('subject', fn ($subjectQuery) => $subjectQuery->where('exam_id', $user->selected_exam_id))
            )
            ->orderBy('subject_id')
            ->orderBy('display_order')
            ->orderBy('name');

        $topics = $query->get();

        if ($topics->isNotEmpty()) {
            return $topics;
        }

        $topicIds = TopicPerformance::query()
            ->where('user_id', $user->id)
            ->pluck('topic_id')
            ->unique()
            ->values();

        if ($topicIds->isEmpty()) {
            return collect();
        }

        return Topic::query()
            ->with('subject')
            ->whereIn('id', $topicIds)
            ->orderBy('subject_id')
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();
    }

    protected function performanceScopeForUser(User $user): Collection
    {
        return TopicPerformance::query()
            ->with('topic.subject')
            ->where('user_id', $user->id)
            ->when(
                $user->selected_exam_id,
                fn ($builder) => $builder->whereHas('topic.subject', fn ($subjectQuery) => $subjectQuery->where('exam_id', $user->selected_exam_id))
            )
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    protected function decoratePerformances(Collection $performances, Collection $topics, array $config): Collection
    {
        $topicsById = $topics->keyBy('id');

        return $performances
            ->groupBy('topic_id')
            ->flatMap(function (Collection $group) use ($topicsById, $config) {
                $ordered = $group->sortBy('created_at')->values();

                return $ordered->map(function (TopicPerformance $performance, int $index) use ($ordered, $topicsById, $config) {
                    $topic = $topicsById->get($performance->topic_id) ?: $performance->topic;
                    $idealQuestions = max(
                        1,
                        (int) ($topic?->ideal_question_count ?: (int) Arr::get($config, 'density.ideal_question_fallback', 5))
                    );
                    $density = min(1.0, $this->safeDivide((int) $performance->num_questions, $idealQuestions));
                    $context = (float) Arr::get($config, 'context_weights.'.$performance->mock_type, 0);
                    $days = max(0.0, now()->diffInSeconds($performance->created_at ?? now()) / 86400);
                    $decay = ((float) Arr::get($config, 'decay.fast_weight', 0.6) * exp(-((float) Arr::get($config, 'decay.fast_rate', 0.099) * $days)))
                        + ((float) Arr::get($config, 'decay.slow_weight', 0.4) * exp(-((float) Arr::get($config, 'decay.slow_rate', 0.023) * $days)));
                    $difficultyCoverage = $this->difficultyCoverage($performance);
                    $reliability = $this->safeDivide(
                        (int) $performance->num_questions,
                        (int) $performance->num_questions + (float) Arr::get($config, 'reliability.question_k', 2)
                    ) * (
                        (float) Arr::get($config, 'reliability.coverage_base', 0.7)
                        + ((float) Arr::get($config, 'reliability.coverage_weight', 0.3) * $difficultyCoverage)
                    );
                    $velocityData = $this->velocityForObservation($ordered, $index, $config);
                    $weight = min(
                        (float) Arr::get($config, 'weights.max_observation_weight', 1.5),
                        $density * $context * $decay * $reliability * $velocityData['factor']
                    );

                    return [
                        'performance' => $performance,
                        'topic_id' => $performance->topic_id,
                        'subject_id' => $topic?->subject_id,
                        'weight' => $weight,
                        'components' => [
                            'density' => round($density, 4),
                            'context' => round($context, 4),
                            'decay' => round($decay, 4),
                            'reliability' => round($reliability, 4),
                            'velocity' => round($velocityData['factor'], 4),
                            'velocity_slope' => round($velocityData['slope'], 4),
                            'difficulty_coverage' => round($difficultyCoverage, 4),
                        ],
                    ];
                });
            })
            ->values();
    }

    protected function resolveGlobalWeakness(Collection $rows, ?float $subjectAverage, ?float $overallAverage, int $totalQuestions, array $config): float
    {
        $defaultMean = (float) Arr::get($config, 'prior.default_mean', 50.0);

        if ($rows->isEmpty()) {
            $fallback = $subjectAverage ?? $overallAverage ?? $defaultMean;

            return $this->clampGlobal($fallback, $config);
        }

        $weightSum = (float) $rows->sum('weight');
        $weightedSignals = $rows->sum(fn (array $row) => $row['weight'] * (float) $row['performance']->weakness_score);
        $priorWeight = min(
            (float) Arr::get($config, 'prior.max_weight', 10.0),
            $this->safeDivide($totalQuestions, max(0.0001, (float) Arr::get($config, 'prior.questions_divisor', 5.0)))
        );
        $priorMean = $this->resolvePriorMean($subjectAverage, $overallAverage, $config);
        $denominator = $weightSum + $priorWeight;
        $globalWeakness = $denominator > 0
            ? (($weightedSignals + ($priorMean * $priorWeight)) / $denominator)
            : $priorMean;

        return $this->clampGlobal($globalWeakness, $config);
    }

    protected function resolvePriorMean(?float $subjectAverage, ?float $overallAverage, array $config): float
    {
        $defaultMean = (float) Arr::get($config, 'prior.default_mean', 50.0);
        $subjectComponent = $subjectAverage ?? $overallAverage ?? $defaultMean;
        $overallComponent = $overallAverage ?? $subjectAverage ?? $defaultMean;

        return (
            ((float) Arr::get($config, 'prior.subject_weight', 0.7) * $subjectComponent)
            + ((float) Arr::get($config, 'prior.overall_weight', 0.3) * $overallComponent)
        );
    }

    protected function weightedAverage(Collection $rows): ?float
    {
        if ($rows->isEmpty()) {
            return null;
        }

        $weightSum = (float) $rows->sum(fn (array $row) => $row['weight'] ?? 0);

        if ($weightSum <= 0) {
            return null;
        }

        return $rows->sum(fn (array $row) => ((float) ($row['weight'] ?? 0)) * (float) $row['performance']->weakness_score) / $weightSum;
    }

    protected function difficultyCoverage(TopicPerformance $performance): float
    {
        $covered = collect([
            (int) $performance->difficulty_easy,
            (int) $performance->difficulty_medium,
            (int) $performance->difficulty_hard,
        ])->filter(fn (int $count) => $count > 0)->count();

        return $covered / 3;
    }

    protected function velocityForObservation(Collection $orderedRows, int $index, array $config): array
    {
        $lookback = max(1, (int) Arr::get($config, 'velocity.lookback', 3));
        $window = $orderedRows
            ->slice(max(0, $index - $lookback + 1), $lookback)
            ->values();

        if ($window->count() < 2) {
            return [
                'factor' => (float) Arr::get($config, 'velocity.neutral_factor', 1.0),
                'slope' => 0.0,
            ];
        }

        $first = (float) $window->first()->weakness_score;
        $last = (float) $window->last()->weakness_score;
        $slope = ($last - $first) / max(1, $window->count() - 1);

        if ($slope < (float) Arr::get($config, 'velocity.negative_slope_threshold', -5.0)) {
            return [
                'factor' => (float) Arr::get($config, 'velocity.negative_factor', 0.8),
                'slope' => $slope,
            ];
        }

        if ($slope > (float) Arr::get($config, 'velocity.positive_slope_threshold', 5.0)) {
            return [
                'factor' => (float) Arr::get($config, 'velocity.positive_factor', 1.2),
                'slope' => $slope,
            ];
        }

        return [
            'factor' => (float) Arr::get($config, 'velocity.neutral_factor', 1.0),
            'slope' => $slope,
        ];
    }

    protected function clampGlobal(float $value, array $config): float
    {
        return max(
            (float) Arr::get($config, 'global.min', 20.0),
            min((float) Arr::get($config, 'global.max', 90.0), $value)
        );
    }

    protected function safeDivide(float|int $numerator, float|int $denominator): float
    {
        return $denominator == 0 ? 0.0 : ($numerator / $denominator);
    }
}
