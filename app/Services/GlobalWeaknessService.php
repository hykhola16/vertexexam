<?php

namespace App\Services;

use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\User;
use Illuminate\Support\Collection;

class GlobalWeaknessService
{
    public function computeForUser(User $user): Collection
    {
        return app(TaxonomyGlobalWeaknessService::class)
            ->computeForUser($user)
            ->map(fn (TaxonomyUserCategoryGlobalWeakness $row) => $this->mapRow($row));
    }

    public function topWeakTopicsForUser(User $user, int $limit = 50): Collection
    {
        return TaxonomyUserCategoryGlobalWeakness::query()
            ->with('categoryTopic.masterTopic.subject')
            ->where('user_id', $user->id)
            ->orderByDesc('final_rank')
            ->orderByDesc('global_weakness')
            ->limit($limit)
            ->get()
            ->map(fn (TaxonomyUserCategoryGlobalWeakness $row) => $this->mapRow($row));
    }

    protected function mapRow(TaxonomyUserCategoryGlobalWeakness $row): object
    {
        $row->loadMissing('categoryTopic.masterTopic.subject');
        $category = $row->categoryTopic;
        $master = $category?->masterTopic;
        $subject = $master?->subject;

        return (object) [
            'id' => $row->id,
            'user_id' => $row->user_id,
            'topic_id' => (int) $row->taxonomy_category_topic_id,
            'category_id' => (int) $row->taxonomy_category_topic_id,
            'master_topic_id' => (int) ($master?->id ?? 0),
            'subject_id' => (int) ($subject?->id ?? 0),
            'global_weakness' => (float) $row->global_weakness,
            'normalized_weakness' => (float) $row->normalized_weakness,
            'evidence' => (float) $row->evidence,
            'recency' => (float) $row->recency,
            'final_rank' => (float) $row->final_rank,
            'total_questions_seen' => (int) $row->total_questions_seen,
            'observation_count' => (int) $row->observation_count,
            'meta' => array_merge((array) ($row->meta ?? []), [
                'category_name' => $category?->name,
                'master_topic_name' => $master?->name,
                'subject_name' => $subject?->name,
            ]),
            'topic' => (object) [
                'id' => (int) ($category?->id ?? 0),
                'name' => $category?->name,
                'subject' => (object) [
                    'id' => (int) ($subject?->id ?? 0),
                    'name' => $subject?->name,
                ],
                'master_topic_name' => $master?->name,
            ],
        ];
    }
}
