<?php

namespace App\Services;

use App\Models\TaxonomyCategoryPerformance;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class TaxonomyGlobalWeaknessService
{
    public function computeForUser(User $user): Collection
    {
        $config = config('global_weakness');
        $this->purgeNonPrimaryMockAttemptContributions($user);

        $categories = TaxonomyCategoryTopic::query()
            ->with('masterTopic.subject')
            ->where('is_active', true)
            ->get();

        $performances = TaxonomyCategoryPerformance::query()
            ->where('user_id', $user->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $decoratedPerformances = $this->decoratePerformances($performances, $categories, $config);
        $overallAverage = $this->weightedAverage($decoratedPerformances);
        $subjectAverages = $decoratedPerformances
            ->groupBy(fn (array $item) => $item['subject_id'])
            ->map(fn (Collection $rows) => $this->weightedAverage($rows));

        $results = $categories
            ->map(function (TaxonomyCategoryTopic $category) use ($user, $decoratedPerformances, $subjectAverages, $overallAverage, $config) {
                $rows = $decoratedPerformances
                    ->where('category_id', $category->id)
                    ->values();

                $totalQuestions = (int) $rows->sum(fn (array $row) => $row['performance']->num_questions);
                $observationCount = $rows->count();
                $subjectAverage = $subjectAverages->get($category->masterTopic?->taxonomy_subject_id);
                $globalWeakness = $this->resolveGlobalWeakness($rows, $subjectAverage, $overallAverage, $totalQuestions, $config);
                $categoryAverage = $this->weightedAverage($rows);
                $confidenceCategory = $this->safeDivide(
                    $totalQuestions,
                    $totalQuestions + (float) Arr::get($config, 'normalization.confidence_denominator', 50.0)
                );
                $offset = $overallAverage !== null && $categoryAverage !== null
                    ? (($categoryAverage - $overallAverage) * $confidenceCategory)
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

                return TaxonomyUserCategoryGlobalWeakness::query()->updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'taxonomy_category_topic_id' => $category->id,
                    ],
                    [
                        'global_weakness' => round($globalWeakness, 4),
                        'normalized_weakness' => round($normalizedWeakness, 4),
                        'evidence' => round($evidence, 4),
                        'recency' => round($recencyBoost, 4),
                        'final_rank' => round($finalRank, 4),
                        'total_questions_seen' => $totalQuestions,
                        'observation_count' => $observationCount,
                        'meta' => [
                            'subject_id' => $category->masterTopic?->taxonomy_subject_id,
                            'subject_name' => $category->masterTopic?->subject?->name,
                            'master_topic_id' => $category->taxonomy_master_topic_id,
                            'master_topic_name' => $category->masterTopic?->name,
                            'category_average' => $categoryAverage,
                            'overall_average' => $overallAverage,
                            'subject_average' => $subjectAverage,
                        ],
                    ]
                );
            })
            ->values();

        app(TaxonomyMasterTopicWeaknessService::class)->recomputeForUser($user);
        app(TaxonomyCategoryProgressService::class)->sync($user);

        return $results;
    }

    protected function purgeNonPrimaryMockAttemptContributions(User $user): void
    {
        $submittedAttempts = TaxonomyMockAttempt::query()
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get(['id', 'taxonomy_mock_id'])
            ->groupBy('taxonomy_mock_id');

        $excludedAttemptIds = $submittedAttempts
            ->flatMap(fn (Collection $attempts) => $attempts->slice(1)->pluck('id'))
            ->values();

        if ($excludedAttemptIds->isEmpty()) {
            return;
        }

        TaxonomyCategoryPerformance::query()
            ->where('user_id', $user->id)
            ->whereIn('taxonomy_mock_attempt_id', $excludedAttemptIds->all())
            ->delete();
    }

    protected function decoratePerformances(Collection $performances, Collection $categories, array $config): Collection
    {
        $categoriesById = $categories->keyBy('id');

        return $performances
            ->groupBy('taxonomy_category_topic_id')
            ->flatMap(function (Collection $group) use ($categoriesById, $config) {
                $ordered = $group->sortBy('created_at')->values();

                return $ordered->map(function (TaxonomyCategoryPerformance $performance, int $index) use ($ordered, $categoriesById, $config) {
                    $category = $categoriesById->get($performance->taxonomy_category_topic_id) ?: $performance->categoryTopic;
                    $idealQuestions = max(1, (int) Arr::get($config, 'density.ideal_question_fallback', 5));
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
                        'category_id' => $performance->taxonomy_category_topic_id,
                        'subject_id' => $category?->masterTopic?->taxonomy_subject_id,
                        'weight' => $weight,
                    ];
                });
            })
            ->values();
    }

    protected function resolveGlobalWeakness(Collection $rows, ?float $subjectAverage, ?float $overallAverage, int $totalQuestions, array $config): float
    {
        $defaultMean = (float) Arr::get($config, 'prior.default_mean', 50.0);
        if ($rows->isEmpty()) {
            return $this->clampGlobal($subjectAverage ?? $overallAverage ?? $defaultMean, $config);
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

    protected function difficultyCoverage(TaxonomyCategoryPerformance $performance): float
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
        $window = $orderedRows->slice(max(0, $index - $lookback + 1), $lookback)->values();
        if ($window->count() < 2) {
            return ['factor' => (float) Arr::get($config, 'velocity.neutral_factor', 1.0), 'slope' => 0.0];
        }

        $first = (float) $window->first()->weakness_score;
        $last = (float) $window->last()->weakness_score;
        $slope = ($last - $first) / max(1, $window->count() - 1);

        if ($slope < (float) Arr::get($config, 'velocity.negative_slope_threshold', -5.0)) {
            return ['factor' => (float) Arr::get($config, 'velocity.negative_factor', 0.8), 'slope' => $slope];
        }

        if ($slope > (float) Arr::get($config, 'velocity.positive_slope_threshold', 5.0)) {
            return ['factor' => (float) Arr::get($config, 'velocity.positive_factor', 1.2), 'slope' => $slope];
        }

        return ['factor' => (float) Arr::get($config, 'velocity.neutral_factor', 1.0), 'slope' => $slope];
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
