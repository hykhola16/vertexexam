<?php

namespace App\Services;

use App\Models\TaxonomyCategoryPerformance;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Support\Taxonomy\StrongTopicIndex;
use App\Models\User;
use Illuminate\Support\Arr;

class TaxonomyMasterTopicWeaknessService
{
    public function recomputeForUser(User $user): void
    {
        $config = config('weakness_detection');
        $masters = TaxonomyMasterTopic::query()
            ->with(['subject', 'categoryTopics'])
            ->where('is_active', true)
            ->get();

        foreach ($masters as $master) {
            $categoryIds = $master->categoryTopics->pluck('id')->values();
            $rows = TaxonomyUserCategoryGlobalWeakness::query()
                ->where('user_id', $user->id)
                ->whereIn('taxonomy_category_topic_id', $categoryIds)
                ->where('total_questions_seen', '>', 0)
                ->get();

            $touched = $rows->count();
            $total = max(1, $categoryIds->count());
            $coverageRatio = $touched > 0 ? ($touched / $total) : 0.0;

            $weightedAverage = 0.0;
            if ($rows->isNotEmpty()) {
                $weightSum = $rows->sum(fn ($row) => max(0.0001, (float) $row->evidence));
                $weightedSignals = $rows->sum(fn ($row) => (float) $row->global_weakness * max(0.0001, (float) $row->evidence));
                $weightedAverage = $weightSum > 0 ? ($weightedSignals / $weightSum) : 0.0;
            }

            $weaknessIndex = $weightedAverage * $coverageRatio;
            $performanceRows = TaxonomyCategoryPerformance::query()
                ->where('user_id', $user->id)
                ->whereIn('taxonomy_category_topic_id', $categoryIds)
                ->get();
            $questionCount = (int) $performanceRows->sum('num_questions');
            $skippedCount = (int) $performanceRows->sum('skip_count');
            $attemptedCount = max(0, $questionCount - $skippedCount);
            $wrongCount = (int) $performanceRows->sum(function (TaxonomyCategoryPerformance $row) {
                return (int) data_get($row->meta, 'metrics.We', 0)
                    + (int) data_get($row->meta, 'metrics.Wm', 0)
                    + (int) data_get($row->meta, 'metrics.Wh', 0);
            });
            $correctCount = max(0, $questionCount - $wrongCount - $skippedCount);
            $confidence = $questionCount > 0
                ? ($questionCount / ($questionCount + max(0.0001, (float) Arr::get($config, 'CONFIDENCE_K', 2))))
                : 0.0;
            $behaviorNumerator = (int) $performanceRows->sum('fast_wrong_count') + (int) $performanceRows->sum('indecision_count');
            $strongInput = [
                'question_count' => $questionCount,
                'attempted_count' => $attemptedCount,
                'accuracy' => $attemptedCount > 0 ? (($correctCount / $attemptedCount) * 100) : 0.0,
                'skip_ratio' => $questionCount > 0 ? ($skippedCount / $questionCount) : 1.0,
                'behavior_ratio' => $attemptedCount > 0 ? ($behaviorNumerator / $attemptedCount) : 1.0,
                'weakness_index' => (float) $weightedAverage,
                'confidence' => $confidence,
                'coverage_ratio' => $coverageRatio,
            ];
            $strong = StrongTopicIndex::compute($strongInput, (array) Arr::get($config, 'STRONG_SIGNAL', []));
            $emergingStrong = StrongTopicIndex::compute($strongInput, (array) Arr::get($config, 'EMERGING_STRONG_SIGNAL', []));

            TaxonomyUserMasterTopicWeakness::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'taxonomy_master_topic_id' => $master->id,
                ],
                [
                    'taxonomy_subject_id' => $master->taxonomy_subject_id,
                    'weakness_index' => round($weaknessIndex, 4),
                    'touched_categories_count' => $touched,
                    'total_categories_count' => $total,
                    'coverage_ratio' => round($coverageRatio, 4),
                    'meta' => [
                        'weighted_average' => round($weightedAverage, 4),
                        'category_ids' => $categoryIds->all(),
                        'strong_index' => round((float) $strong['index'], 4),
                        'strong_signal' => (bool) $strong['eligible'],
                        'strong_reasons' => $strong['reasons'],
                        'strong_components' => $strong['components'],
                        'emerging_strong_index' => round((float) $emergingStrong['index'], 4),
                        'emerging_strong_signal' => (bool) $emergingStrong['eligible'],
                        'emerging_strong_reasons' => $emergingStrong['reasons'],
                        'emerging_strong_components' => $emergingStrong['components'],
                        'accuracy' => round($attemptedCount > 0 ? (($correctCount / $attemptedCount) * 100) : 0.0, 2),
                        'attempted_count' => $attemptedCount,
                        'question_count' => $questionCount,
                        'correct_count' => $correctCount,
                        'wrong_count' => $wrongCount,
                        'skipped_count' => $skippedCount,
                    ],
                ]
            );
        }
    }
}
