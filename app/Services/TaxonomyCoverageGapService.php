<?php

namespace App\Services;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomySubject;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserCategoryProgress;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TaxonomyCoverageGapService
{
    protected array $categoryScopeCache = [];

    public function getCoverageGap(User $user, ?int $subjectId = null): array
    {
        $config = config('coverage_gap');
        $categories = $this->categoryScope($subjectId, $user);
        $progressRows = TaxonomyUserCategoryProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('taxonomy_category_topic_id', $categories->pluck('id'))
            ->get()
            ->keyBy('taxonomy_category_topic_id');
        $weaknessRows = TaxonomyUserCategoryGlobalWeakness::query()
            ->where('user_id', $user->id)
            ->whereIn('taxonomy_category_topic_id', $categories->pluck('id'))
            ->get()
            ->keyBy('taxonomy_category_topic_id');

        $eligible = $categories->map(function (TaxonomyCategoryTopic $category) use ($progressRows, $weaknessRows, $config) {
            $progress = $progressRows->get($category->id);
            if (! $progress?->last_practice_date) {
                return null;
            }

            $activeQuestions = max(0, (int) ($category->active_questions_count ?? 0));
            $practiced = max(0, (int) ($progress->total_questions_practiced ?? 0));
            $readinessThreshold = $this->coverageGapReadinessThreshold($activeQuestions, $config);
            if ($practiced < $readinessThreshold) {
                return null;
            }

            $days = max(0, (int) floor($progress->last_practice_date->copy()->utc()->diffInSeconds(now('UTC')) / 86400));
            if ($days < (int) Arr::get($config, 'cooldown_days', 2)) {
                return null;
            }

            $weakness = (float) ($weaknessRows->get($category->id)?->global_weakness ?? Arr::get($config, 'default_weakness', 50.0));
            $timeFactor = 1 - exp(-($days / max(0.0001, (float) Arr::get($config, 'time_decay_days', 5.0))));
            $practiceFactor = max(
                (float) Arr::get($config, 'practice_floor', 0.4),
                1 / (1 + ($practiced / max(0.0001, (float) Arr::get($config, 'practice_divisor', 40.0))))
            );
            $weaknessFactor = (float) Arr::get($config, 'weakness_base', 0.7)
                + ((float) Arr::get($config, 'weakness_weight', 0.3) * ($weakness / 100));
            $finalScore = pow($timeFactor * $practiceFactor * $weaknessFactor, (float) Arr::get($config, 'spread_exponent', 1.3));

            return [
                'category_id' => $category->id,
                'category_name' => $category->name,
                'master_topic_id' => $category->masterTopic?->id,
                'master_topic_name' => $category->masterTopic?->name,
                'subject_id' => $category->masterTopic?->taxonomy_subject_id,
                'subject_name' => $category->masterTopic?->subject?->name,
                'days_since' => $days,
                'questions_practiced' => $practiced,
                'active_questions' => $activeQuestions,
                'readiness_threshold' => $readinessThreshold,
                'weakness' => round($weakness, 2),
                'final_score' => round($finalScore, 4),
            ];
        })->filter()->sortByDesc('final_score')->values();

        $topicLimit = max(1, (int) Arr::get($config, 'question_pack.topic_limit', 5));
        $topCategories = $this->coverageGapSelectionPack(
            $eligible,
            $topicLimit,
            max(1, (int) Arr::get($config, 'max_per_master_topic', 2))
        );

        return [
            'ranked_categories' => $eligible->all(),
            'top_categories' => $topCategories->all(),
            'today_pack' => $topCategories->all(),
            'message' => $eligible->isEmpty() ? (string) Arr::get($config, 'empty_message') : null,
        ];
    }

    public function getDiscoveryLane(User $user, ?int $subjectId = null): array
    {
        $config = (array) config('coverage_gap.discovery', []);
        $categories = $this->categoryScope($subjectId, $user);
        $progressRows = TaxonomyUserCategoryProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('taxonomy_category_topic_id', $categories->pluck('id'))
            ->get()
            ->keyBy('taxonomy_category_topic_id');
        $weaknessRows = TaxonomyUserCategoryGlobalWeakness::query()
            ->where('user_id', $user->id)
            ->whereIn('taxonomy_category_topic_id', $categories->pluck('id'))
            ->get()
            ->keyBy('taxonomy_category_topic_id');
        $masterWeaknessRows = TaxonomyUserMasterTopicWeakness::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('taxonomy_master_topic_id');

        $eligible = $categories->map(function (TaxonomyCategoryTopic $category) use ($progressRows, $weaknessRows, $masterWeaknessRows, $config) {
            $progress = $progressRows->get($category->id);
            $practiced = (int) ($progress?->total_questions_practiced ?? 0);
            $activeQuestions = max(0, (int) ($category->active_questions_count ?? 0));
            $readinessThreshold = $this->discoveryReadinessThreshold($activeQuestions, $config);

            if ($practiced >= $readinessThreshold) {
                return null;
            }

            $masterTopicId = (int) ($category->masterTopic?->id ?? 0);
            $categoryWeakness = (float) ($weaknessRows->get($category->id)?->global_weakness ?? Arr::get($config, 'default_weakness', 50.0));
            $masterWeakness = (float) ($masterWeaknessRows->get($masterTopicId)?->weakness_index ?? 0.0);
            $mentorAlignment = $this->discoveryMentorAlignment($categoryWeakness, $masterWeakness);
            $questionBankFactor = min(1.0, max(0.2, ((int) ($category->active_questions_count ?? 0)) / 10));
            $untouched = $practiced === 0;
            $lowExposureFactor = $untouched
                ? 1.0
                : max(0.0, 1.0 - min(1.0, $practiced / max(1, $readinessThreshold)));
            $newCoverageIndex = $untouched
                ? 100.0
                : round(
                    70 + (
                        ($lowExposureFactor * (float) Arr::get($config, 'subject_gap_weight', 0.5))
                        + ($mentorAlignment * (float) Arr::get($config, 'weakness_weight', 0.3))
                        + ($questionBankFactor * (float) Arr::get($config, 'question_bank_weight', 0.2))
                    ) * 20,
                    4
                );
            $tieBreakScore = round(($mentorAlignment * 0.65) + ($questionBankFactor * 0.35), 4);

            return [
                'category_id' => $category->id,
                'category_name' => $category->name,
                'master_topic_id' => $masterTopicId,
                'master_topic_name' => $category->masterTopic?->name,
                'subject_id' => $category->masterTopic?->taxonomy_subject_id,
                'subject_name' => $category->masterTopic?->subject?->name,
                'questions_practiced' => $practiced,
                'active_questions' => $activeQuestions,
                'readiness_threshold' => $readinessThreshold,
                'category_weakness' => round($categoryWeakness, 2),
                'mentor_alignment' => round($mentorAlignment, 4),
                'question_bank_factor' => round($questionBankFactor, 4),
                'new_coverage_index' => $newCoverageIndex,
                'final_score' => $newCoverageIndex,
                'tie_break_score' => $tieBreakScore,
                'is_untouched' => $untouched,
                'index_band' => $untouched ? 'untouched' : 'lightly_covered',
            ];
        })->filter()->sort(function (array $left, array $right) {
            if (($left['new_coverage_index'] ?? 0) !== ($right['new_coverage_index'] ?? 0)) {
                return ($right['new_coverage_index'] ?? 0) <=> ($left['new_coverage_index'] ?? 0);
            }

            if (($left['tie_break_score'] ?? 0) !== ($right['tie_break_score'] ?? 0)) {
                return ($right['tie_break_score'] ?? 0) <=> ($left['tie_break_score'] ?? 0);
            }

            if (($left['active_questions'] ?? 0) !== ($right['active_questions'] ?? 0)) {
                return ($right['active_questions'] ?? 0) <=> ($left['active_questions'] ?? 0);
            }

            return ($left['category_id'] ?? 0) <=> ($right['category_id'] ?? 0);
        })->values();

        $poolSize = max(1, (int) Arr::get($config, 'question_pack.topic_limit', 5));
        $pool = $this->discoverySelectionPool($eligible, $poolSize);
        $todayPack = $pool->take($poolSize)->values();
        $untouchedPoolCount = $pool->where('is_untouched', true)->count();
        $lightPoolCount = max(0, $pool->count() - $untouchedPoolCount);

        return [
            'ranked_categories' => $eligible->all(),
            'top_categories' => $pool->all(),
            'today_pack' => $todayPack->all(),
            'candidate_pool_count' => $pool->count(),
            'untouched_pool_count' => $untouchedPoolCount,
            'lightly_covered_pool_count' => $lightPoolCount,
            'pool_mode' => $untouchedPoolCount > 0 && $lightPoolCount === 0 ? 'untouched_pool' : 'mixed_fill',
            'message' => $eligible->isEmpty() ? (string) Arr::get($config, 'empty_message') : null,
        ];
    }

    public function buildPracticePayload(User $user, array $coverageGap, ?int $subjectId = null): ?array
    {
        $top = collect($coverageGap['top_categories'] ?? []);
        if ($top->isEmpty()) {
            return null;
        }

        $questionIds = $this->balancedQuestionIdsForCategories(
            $user,
            $top->pluck('category_id')->map(fn ($id) => (int) $id)->values(),
            max(1, (int) data_get(config('coverage_gap'), 'question_pack.question_count', 20)),
            $subjectId
        );
        if (empty($questionIds)) {
            return null;
        }

        return [
            'exam_id' => $this->resolveExamId($user, $subjectId, $top->first()),
            'subject_id' => $subjectId,
            'topic_id' => null,
            'mode' => 'coverage_gap',
            'question_count' => count($questionIds),
            'difficulty' => null,
            'timed' => false,
            'language' => $user->preferred_language ?: 'english',
            'explanation_mode' => 'smart',
            'taxonomy_question_ids' => $questionIds,
            'taxonomy_category_topic_ids' => $top->pluck('category_id')->values()->all(),
            'taxonomy_master_topic_ids' => $top->pluck('master_topic_id')->unique()->values()->all(),
            'coverage_gap' => [
                'scope' => $subjectId ? 'subject' : 'global',
                'categories' => $top->all(),
            ],
        ];
    }

    public function buildDiscoveryPayload(User $user, array $discoveryLane, ?int $subjectId = null): ?array
    {
        $top = collect($discoveryLane['top_categories'] ?? []);
        if ($top->isEmpty()) {
            return null;
        }

        $questionIds = $this->balancedQuestionIdsForCategories(
            $user,
            $top->pluck('category_id')->map(fn ($id) => (int) $id)->values(),
            max(1, (int) data_get(config('coverage_gap'), 'discovery.question_pack.question_count', 20)),
            $subjectId
        );
        if (empty($questionIds)) {
            return null;
        }

        return [
            'exam_id' => $this->resolveExamId($user, $subjectId, $top->first()),
            'subject_id' => $subjectId,
            'topic_id' => null,
            'mode' => 'discovery',
            'question_count' => count($questionIds),
            'difficulty' => null,
            'timed' => false,
            'language' => $user->preferred_language ?: 'english',
            'explanation_mode' => 'smart',
            'taxonomy_question_ids' => $questionIds,
            'taxonomy_category_topic_ids' => $top->pluck('category_id')->values()->all(),
            'taxonomy_master_topic_ids' => $top->pluck('master_topic_id')->unique()->values()->all(),
            'discovery' => [
                'scope' => $subjectId ? 'subject' : 'global',
                'categories' => $top->all(),
                'pool_mode' => (string) ($discoveryLane['pool_mode'] ?? 'untouched_pool'),
                'candidate_pool_count' => (int) ($discoveryLane['candidate_pool_count'] ?? $top->count()),
                'untouched_pool_count' => (int) ($discoveryLane['untouched_pool_count'] ?? $top->where('is_untouched', true)->count()),
                'lightly_covered_pool_count' => (int) ($discoveryLane['lightly_covered_pool_count'] ?? 0),
            ],
        ];
    }

    public function questionIdsForCategoryIds(
        User $user,
        array $categoryIds,
        int $limit,
        ?int $subjectId = null,
        array $excludeQuestionIds = []
    ): array {
        return $this->questionIdsForCategories(
            $user,
            collect($categoryIds)->map(fn ($id) => (int) $id)->filter()->values(),
            $limit,
            $subjectId,
            $excludeQuestionIds
        );
    }

    protected function questionIdsForCategories(
        User $user,
        Collection $categoryIds,
        int $limit,
        ?int $subjectId = null,
        array $excludeQuestionIds = []
    ): array
    {
        if ($categoryIds->isEmpty()) {
            return [];
        }

        $rows = DB::table('taxonomy_questions as tq')
            ->leftJoinSub(
                DB::table('taxonomy_mock_attempt_answers as tmaa')
                    ->join('taxonomy_mock_attempts as tma', 'tma.id', '=', 'tmaa.taxonomy_mock_attempt_id')
                    ->selectRaw('tmaa.taxonomy_question_id, COUNT(tmaa.id) as seen_count, MAX(COALESCE(tma.submitted_at, tma.updated_at, tma.created_at)) as last_seen_at')
                    ->where('tma.user_id', $user->id)
                    ->where('tma.status', 'submitted')
                    ->groupBy('tmaa.taxonomy_question_id'),
                'mock_seen',
                'mock_seen.taxonomy_question_id',
                '=',
                'tq.id'
            )
            ->leftJoinSub(
                DB::table('taxonomy_practice_session_questions as tpsq')
                    ->join('taxonomy_practice_sessions as tps', 'tps.id', '=', 'tpsq.taxonomy_practice_session_id')
                    ->selectRaw('tpsq.taxonomy_question_id, COUNT(tpsq.id) as seen_count, MAX(COALESCE(tps.completed_at, tps.updated_at, tps.started_at)) as last_seen_at')
                    ->where('tps.user_id', $user->id)
                    ->where('tps.status', 'completed')
                    ->groupBy('tpsq.taxonomy_question_id'),
                'practice_seen',
                'practice_seen.taxonomy_question_id',
                '=',
                'tq.id'
            )
            ->join('taxonomy_category_topics as tct', 'tct.id', '=', 'tq.taxonomy_category_topic_id')
            ->join('taxonomy_master_topics as tmt', 'tmt.id', '=', 'tct.taxonomy_master_topic_id')
            ->whereIn('tq.taxonomy_category_topic_id', $categoryIds)
            ->when(! empty($excludeQuestionIds), fn ($query) => $query->whereNotIn('tq.id', array_values(array_map('intval', $excludeQuestionIds))))
            ->when($subjectId, fn ($query) => $query->where('tmt.taxonomy_subject_id', $subjectId))
            ->where('tq.is_active', true)
            ->select([
                'tq.id',
                'tq.taxonomy_category_topic_id',
                DB::raw('COALESCE(mock_seen.seen_count, 0) + COALESCE(practice_seen.seen_count, 0) as total_seen'),
                DB::raw("CASE WHEN COALESCE(mock_seen.last_seen_at, '1970-01-01') >= COALESCE(practice_seen.last_seen_at, '1970-01-01') THEN COALESCE(mock_seen.last_seen_at, '1970-01-01') ELSE COALESCE(practice_seen.last_seen_at, '1970-01-01') END as last_seen_at"),
            ])
            ->orderBy('total_seen')
            ->orderBy('last_seen_at')
            ->orderBy('tq.id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        return $rows;
    }

    protected function balancedQuestionIdsForCategories(
        User $user,
        Collection $categoryIds,
        int $limit,
        ?int $subjectId = null,
        array $excludeQuestionIds = []
    ): array {
        if ($categoryIds->isEmpty() || $limit <= 0) {
            return [];
        }

        $orderedCategoryIds = $categoryIds
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $rows = DB::table('taxonomy_questions as tq')
            ->leftJoinSub(
                DB::table('taxonomy_mock_attempt_answers as tmaa')
                    ->join('taxonomy_mock_attempts as tma', 'tma.id', '=', 'tmaa.taxonomy_mock_attempt_id')
                    ->selectRaw('tmaa.taxonomy_question_id, COUNT(tmaa.id) as seen_count, MAX(COALESCE(tma.submitted_at, tma.updated_at, tma.created_at)) as last_seen_at')
                    ->where('tma.user_id', $user->id)
                    ->where('tma.status', 'submitted')
                    ->groupBy('tmaa.taxonomy_question_id'),
                'mock_seen',
                'mock_seen.taxonomy_question_id',
                '=',
                'tq.id'
            )
            ->leftJoinSub(
                DB::table('taxonomy_practice_session_questions as tpsq')
                    ->join('taxonomy_practice_sessions as tps', 'tps.id', '=', 'tpsq.taxonomy_practice_session_id')
                    ->selectRaw('tpsq.taxonomy_question_id, COUNT(tpsq.id) as seen_count, MAX(COALESCE(tps.completed_at, tps.updated_at, tps.started_at)) as last_seen_at')
                    ->where('tps.user_id', $user->id)
                    ->where('tps.status', 'completed')
                    ->groupBy('tpsq.taxonomy_question_id'),
                'practice_seen',
                'practice_seen.taxonomy_question_id',
                '=',
                'tq.id'
            )
            ->join('taxonomy_category_topics as tct', 'tct.id', '=', 'tq.taxonomy_category_topic_id')
            ->join('taxonomy_master_topics as tmt', 'tmt.id', '=', 'tct.taxonomy_master_topic_id')
            ->whereIn('tq.taxonomy_category_topic_id', $orderedCategoryIds)
            ->when(! empty($excludeQuestionIds), fn ($query) => $query->whereNotIn('tq.id', array_values(array_map('intval', $excludeQuestionIds))))
            ->when($subjectId, fn ($query) => $query->where('tmt.taxonomy_subject_id', $subjectId))
            ->where('tq.is_active', true)
            ->select([
                'tq.id',
                'tq.taxonomy_category_topic_id',
                DB::raw('COALESCE(mock_seen.seen_count, 0) + COALESCE(practice_seen.seen_count, 0) as total_seen'),
                DB::raw("CASE WHEN COALESCE(mock_seen.last_seen_at, '1970-01-01') >= COALESCE(practice_seen.last_seen_at, '1970-01-01') THEN COALESCE(mock_seen.last_seen_at, '1970-01-01') ELSE COALESCE(practice_seen.last_seen_at, '1970-01-01') END as last_seen_at"),
            ])
            ->orderBy('tq.taxonomy_category_topic_id')
            ->orderBy('total_seen')
            ->orderBy('last_seen_at')
            ->orderBy('tq.id')
            ->get();

        $grouped = $rows
            ->groupBy('taxonomy_category_topic_id')
            ->map(fn (Collection $items) => $items->pluck('id')->map(fn ($id) => (int) $id)->values()->all());

        $selected = [];

        while (count($selected) < $limit) {
            $progressed = false;

            foreach ($orderedCategoryIds as $categoryId) {
                $queue = $grouped->get($categoryId, []);
                if (empty($queue)) {
                    continue;
                }

                $selected[] = array_shift($queue);
                $grouped->put($categoryId, $queue);
                $progressed = true;

                if (count($selected) >= $limit) {
                    break;
                }
            }

            if (! $progressed) {
                break;
            }
        }

        return array_values(array_unique(array_map('intval', $selected)));
    }

    protected function coverageGapReadinessThreshold(int $activeQuestions, array $config): int
    {
        return $this->categoryReadinessThreshold($activeQuestions, $config, 'question_pack.question_count');
    }

    protected function discoveryReadinessThreshold(int $activeQuestions, array $config): int
    {
        return $this->categoryReadinessThreshold($activeQuestions, $config, 'question_pack.question_count');
    }

    protected function discoveryMentorAlignment(float $categoryWeakness, float $masterWeakness): float
    {
        $categoryScore = max(0.0, min(100.0, $categoryWeakness)) / 100;
        $masterScore = max(0.0, min(100.0, $masterWeakness)) / 100;

        return round(($categoryScore * 0.55) + ($masterScore * 0.45), 4);
    }

    protected function discoverySelectionPool(Collection $rankedCategories, int $poolSize): Collection
    {
        if ($rankedCategories->isEmpty()) {
            return collect();
        }

        if ($rankedCategories->count() <= $poolSize) {
            return $rankedCategories->values();
        }

        $boundaryIndex = (float) ($rankedCategories->get($poolSize - 1)['new_coverage_index'] ?? 0);

        return $rankedCategories
            ->filter(fn (array $row) => (float) ($row['new_coverage_index'] ?? 0) >= $boundaryIndex)
            ->values();
    }

    protected function coverageGapSelectionPack(Collection $rankedCategories, int $limit, int $maxPerMasterTopic): Collection
    {
        if ($rankedCategories->isEmpty() || $limit <= 0) {
            return collect();
        }

        $selected = collect();
        $masterCounts = [];

        foreach ($rankedCategories as $row) {
            $masterId = (int) ($row['master_topic_id'] ?? 0);
            $currentCount = $masterCounts[$masterId] ?? 0;

            if ($masterId > 0 && $currentCount >= $maxPerMasterTopic) {
                continue;
            }

            $selected->push($row);
            if ($masterId > 0) {
                $masterCounts[$masterId] = $currentCount + 1;
            }

            if ($selected->count() >= $limit) {
                break;
            }
        }

        if ($selected->count() >= $limit) {
            return $selected->values();
        }

        $selectedIds = $selected->pluck('category_id')->map(fn ($id) => (int) $id)->all();

        return $selected
            ->concat(
                $rankedCategories
                    ->reject(fn (array $row) => in_array((int) ($row['category_id'] ?? 0), $selectedIds, true))
                    ->take($limit - $selected->count())
            )
            ->values();
    }

    protected function categoryReadinessThreshold(int $activeQuestions, array $config, string $questionPackPath): int
    {
        $minQuestions = max(1, (int) data_get(config('coverage_gap'), 'revision_readiness.min_questions', 3));
        $idealRatio = max(0.0, (float) data_get(config('coverage_gap'), 'revision_readiness.ideal_ratio', 0.4));
        $idealPack = max(1, (int) Arr::get($config, $questionPackPath, 20));
        $effectiveBase = max(1, min($activeQuestions > 0 ? $activeQuestions : $idealPack, $idealPack));

        return max($minQuestions, (int) ceil($effectiveBase * $idealRatio));
    }

    protected function categoryScope(?int $subjectId = null, ?User $user = null): Collection
    {
        $resolvedExamId = $subjectId || ! $user
            ? 0
            : $this->resolveExamId($user);
        $cacheKey = implode('|', [
            $subjectId ?: 'all',
            $resolvedExamId > 0 ? $resolvedExamId : 'default',
        ]);

        if (array_key_exists($cacheKey, $this->categoryScopeCache)) {
            return $this->categoryScopeCache[$cacheKey];
        }

        return $this->categoryScopeCache[$cacheKey] = TaxonomyCategoryTopic::query()
            ->with(['masterTopic.subject'])
            ->withCount(['questions as active_questions_count' => fn ($query) => $query->where('is_active', true)])
            ->where('is_active', true)
            ->whereHas('questions', fn ($query) => $query->where('is_active', true))
            ->when($subjectId, fn ($query) => $query->whereHas('masterTopic', fn ($masterQuery) => $masterQuery->where('taxonomy_subject_id', $subjectId)))
            ->when(
                ! $subjectId && $resolvedExamId > 0,
                fn ($query) => $query->whereHas('masterTopic.subject', fn ($subjectQuery) => $subjectQuery->where('taxonomy_exam_id', $resolvedExamId))
            )
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->values();
    }

    protected function resolveExamId(User $user, ?int $subjectId = null, ?array $row = null): int
    {
        $resolvedSubjectId = $subjectId ?: (int) ($row['subject_id'] ?? 0);
        $subjectExamId = $resolvedSubjectId > 0
            ? (int) (TaxonomySubject::query()->whereKey($resolvedSubjectId)->value('taxonomy_exam_id') ?? 0)
            : 0;

        if ($subjectExamId > 0) {
            return $subjectExamId;
        }

        return (int) (app(ExamCatalogBridgeService::class)->resolveTaxonomyExamId($user->selected_exam_id) ?? 1);
    }
}
