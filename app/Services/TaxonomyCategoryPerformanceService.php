<?php

namespace App\Services;

use App\Models\TaxonomyCategoryPerformance;
use App\Models\TaxonomyMockAttempt;

class TaxonomyCategoryPerformanceService
{
    public function syncForAttempt(TaxonomyMockAttempt $attempt, array $analysis): void
    {
        TaxonomyCategoryPerformance::query()
            ->where('taxonomy_mock_attempt_id', $attempt->id)
            ->delete();

        foreach ((array) ($analysis['categories'] ?? []) as $category) {
            TaxonomyCategoryPerformance::query()->create([
                'user_id' => $attempt->user_id,
                'taxonomy_category_topic_id' => (int) $category['category_topic_id'],
                'taxonomy_mock_id' => $attempt->taxonomy_mock_id,
                'taxonomy_mock_attempt_id' => $attempt->id,
                'mock_type' => (string) $category['mock_type'],
                'weakness_score' => (float) $category['weakness_score'],
                'num_questions' => (int) $category['question_count'],
                'difficulty_easy' => (int) data_get($category, 'metrics.Ne', 0),
                'difficulty_medium' => (int) data_get($category, 'metrics.Nm', 0),
                'difficulty_hard' => (int) data_get($category, 'metrics.Nh', 0),
                'avg_time' => data_get($category, 'avg_time'),
                'skip_count' => (int) data_get($category, 'flags.skip', 0),
                'indecision_count' => (int) data_get($category, 'flags.indecision', 0),
                'fast_wrong_count' => (int) data_get($category, 'flags.fast_wrong', 0),
                'meta' => $category,
                'created_at' => $attempt->submitted_at ?: now(),
                'updated_at' => now(),
            ]);
        }
    }
}
