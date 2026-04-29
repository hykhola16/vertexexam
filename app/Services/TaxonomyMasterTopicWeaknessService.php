<?php

namespace App\Services;

use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\User;

class TaxonomyMasterTopicWeaknessService
{
    public function recomputeForUser(User $user): void
    {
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
                    ],
                ]
            );
        }
    }
}
