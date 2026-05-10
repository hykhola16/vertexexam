<?php

namespace App\Services;

use App\Models\User;

class MentorPracticeService
{
    public function weakestTopicRecommendation(User $user, ?int $subjectId = null): array
    {
        $recommendation = app(TaxonomyMentorPracticeService::class)->weakestMasterRecommendation($user, $subjectId);

        return $this->normalizeRecommendation($recommendation);
    }

    public function fullImprovementSet(User $user, ?int $subjectId = null): array
    {
        return $this->normalizeSet(
            app(TaxonomyMentorPracticeService::class)->fullImprovementSet($user, $subjectId)
        );
    }

    public function trialWeakTopicSet(User $user, int $limit = 10, ?int $subjectId = null): array
    {
        return $this->normalizeSet(
            app(TaxonomyMentorPracticeService::class)->trialWeakTopicSet($user, $limit, $subjectId)
        );
    }

    protected function normalizeRecommendation(array $recommendation): array
    {
        $master = $recommendation['master'] ?? null;

        return array_merge($recommendation, [
            'topic' => $master,
            'topic_name' => $recommendation['topic_name'] ?? $recommendation['label'] ?? $master?->masterTopic?->name,
            'payload' => $this->normalizePayload($recommendation['payload'] ?? null),
        ]);
    }

    protected function normalizeSet(array $result): array
    {
        return array_merge($result, [
            'payload' => $this->normalizePayload($result['payload'] ?? null),
            'coverage_topics' => $this->normalizeTopicCards($result['coverage_topics'] ?? []),
            'weak_topics' => $this->normalizeTopicCards($result['weak_topics'] ?? []),
            'discovery_topics' => $this->normalizeTopicCards($result['discovery_topics'] ?? []),
        ]);
    }

    protected function normalizeTopicCards(array $items): array
    {
        return collect($items)
            ->map(function (array $item) {
                return array_merge($item, [
                    'topic_id' => (int) ($item['master_topic_id'] ?? $item['category_id'] ?? 0),
                    'topic_name' => $item['master_topic_name'] ?? $item['category_name'] ?? null,
                ]);
            })
            ->values()
            ->all();
    }

    protected function normalizePayload(?array $payload): ?array
    {
        if (! $payload) {
            return null;
        }

        $questionIds = collect($payload['taxonomy_question_ids'] ?? $payload['question_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();
        $categoryIds = collect($payload['taxonomy_category_topic_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();
        $masterTopicIds = collect($payload['taxonomy_master_topic_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();

        return array_merge($payload, [
            'question_ids' => $questionIds,
            'topic_ids' => $masterTopicIds,
            'category_ids' => $categoryIds,
            'topic_id' => $payload['topic_id'] ?? ($masterTopicIds[0] ?? null),
        ]);
    }
}
