<?php

namespace App\Services;

use App\Models\User;

class CoverageGapService
{
    public function getDiscoveryLane(User $user, ?int $subjectId = null): array
    {
        return $this->normalizeLane(
            app(TaxonomyCoverageGapService::class)->getDiscoveryLane($user, $subjectId),
            true
        );
    }

    public function getCoverageGap(User $user, ?int $subjectId = null): array
    {
        return $this->normalizeLane(
            app(TaxonomyCoverageGapService::class)->getCoverageGap($user, $subjectId),
            false
        );
    }

    public function buildDiscoveryPayload(User $user, array $discoveryLane, ?int $subjectId = null): ?array
    {
        $payload = app(TaxonomyCoverageGapService::class)->buildDiscoveryPayload($user, $discoveryLane, $subjectId);

        return $this->normalizePayload($payload, $discoveryLane['top_categories'] ?? $discoveryLane['top_topics'] ?? [], 'discovery');
    }

    public function buildPracticePayload(User $user, array $coverageGap, ?int $subjectId = null): ?array
    {
        $payload = app(TaxonomyCoverageGapService::class)->buildPracticePayload($user, $coverageGap, $subjectId);

        return $this->normalizePayload($payload, $coverageGap['top_categories'] ?? $coverageGap['top_topics'] ?? [], 'coverage_gap');
    }

    public function syncUserTopicActivity(User $user): void
    {
        app(TaxonomyCategoryProgressService::class)->sync($user);
    }

    protected function normalizeLane(array $lane, bool $discovery): array
    {
        $rankedCategories = collect($lane['ranked_categories'] ?? $lane['ranked_topics'] ?? [])
            ->map(fn (array $row) => $this->normalizeLaneItem($row, $discovery))
            ->values();
        $topCategories = collect($lane['top_categories'] ?? $lane['top_topics'] ?? $lane['today_pack'] ?? [])
            ->map(fn (array $row) => $this->normalizeLaneItem($row, $discovery))
            ->values();
        $todayPack = collect($lane['today_pack'] ?? $topCategories->all())
            ->map(fn (array $row) => $this->normalizeLaneItem($row, $discovery))
            ->values();

        return array_merge($lane, [
            'ranked_categories' => $rankedCategories->all(),
            'top_categories' => $topCategories->all(),
            'today_pack' => $todayPack->all(),
            'ranked_topics' => $rankedCategories->all(),
            'top_topics' => $topCategories->all(),
            'more_to_review' => array_values($lane['more_to_review'] ?? []),
        ]);
    }

    protected function normalizeLaneItem(array $row, bool $discovery): array
    {
        return array_merge($row, [
            'topic_id' => (int) ($row['category_id'] ?? 0),
            'topic_name' => (string) ($row['category_name'] ?? 'Category'),
            'master_topic_id' => (int) ($row['master_topic_id'] ?? 0),
            'master_topic_name' => $row['master_topic_name'] ?? null,
            'subject_id' => (int) ($row['subject_id'] ?? 0),
            'subject_name' => $row['subject_name'] ?? null,
            'questions_available' => (int) ($row['active_questions'] ?? 0),
            'questions_practiced' => (int) ($row['questions_practiced'] ?? 0),
            'coverage_state' => $discovery
                ? ((bool) ($row['is_untouched'] ?? false) ? 'new' : 'under_covered')
                : 'revision_due',
            'weakness' => round((float) ($row['weakness'] ?? $row['category_weakness'] ?? 0), 2),
        ]);
    }

    protected function normalizePayload(?array $payload, array $items, string $metaKey): ?array
    {
        if (! $payload) {
            return null;
        }

        $normalizedItems = collect($items)
            ->map(fn (array $row) => $this->normalizeLaneItem($row, $metaKey === 'discovery'))
            ->values();
        $questionIds = collect($payload['taxonomy_question_ids'] ?? $payload['question_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();
        $categoryIds = collect($payload['taxonomy_category_topic_ids'] ?? $normalizedItems->pluck('topic_id')->all())
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();
        $masterTopicIds = collect($payload['taxonomy_master_topic_ids'] ?? $normalizedItems->pluck('master_topic_id')->all())
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();

        $normalizedPayload = array_merge($payload, [
            'question_ids' => $questionIds,
            'topic_ids' => $categoryIds,
            'master_topic_ids' => $masterTopicIds,
        ]);

        if (isset($normalizedPayload[$metaKey])) {
            $normalizedPayload[$metaKey]['topics'] = $normalizedItems->all();
            $normalizedPayload[$metaKey]['master_topic_ids'] = $masterTopicIds;
        }

        return $normalizedPayload;
    }
}
