<?php

namespace App\Services;

use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserCategoryProgress;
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
        $categories = $this->categoryScope($subjectId);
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

            $days = max(0, (int) floor($progress->last_practice_date->copy()->utc()->diffInSeconds(now('UTC')) / 86400));
            if ($days < (int) Arr::get($config, 'cooldown_days', 2)) {
                return null;
            }

            $weakness = (float) ($weaknessRows->get($category->id)?->global_weakness ?? Arr::get($config, 'default_weakness', 50.0));
            $timeFactor = 1 - exp(-($days / max(0.0001, (float) Arr::get($config, 'time_decay_days', 5.0))));
            $practiceFactor = max(
                (float) Arr::get($config, 'practice_floor', 0.4),
                1 / (1 + (((int) $progress->total_questions_practiced) / max(0.0001, (float) Arr::get($config, 'practice_divisor', 40.0))))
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
                'questions_practiced' => (int) $progress->total_questions_practiced,
                'weakness' => round($weakness, 2),
                'final_score' => round($finalScore, 4),
            ];
        })->filter()->sortByDesc('final_score')->values();

        return [
            'ranked_categories' => $eligible->all(),
            'top_categories' => $eligible->take(5)->values()->all(),
            'today_pack' => $eligible->take(5)->values()->all(),
            'message' => $eligible->isEmpty() ? (string) Arr::get($config, 'empty_message') : null,
        ];
    }

    public function getDiscoveryLane(User $user, ?int $subjectId = null): array
    {
        $config = (array) config('coverage_gap.discovery', []);
        $categories = $this->categoryScope($subjectId);
        $progressRows = TaxonomyUserCategoryProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('taxonomy_category_topic_id', $categories->pluck('id'))
            ->get()
            ->keyBy('taxonomy_category_topic_id');

        $eligible = $categories->map(function (TaxonomyCategoryTopic $category) use ($progressRows, $config) {
            $progress = $progressRows->get($category->id);
            $practiced = (int) ($progress?->total_questions_practiced ?? 0);
            if ($practiced > 0) {
                return null;
            }

            $questionBankFactor = min(1.0, max(0.2, ((int) ($category->active_questions_count ?? 0)) / 10));

            return [
                'category_id' => $category->id,
                'category_name' => $category->name,
                'master_topic_id' => $category->masterTopic?->id,
                'master_topic_name' => $category->masterTopic?->name,
                'subject_id' => $category->masterTopic?->taxonomy_subject_id,
                'subject_name' => $category->masterTopic?->subject?->name,
                'final_score' => round($questionBankFactor, 4),
            ];
        })->filter()->sortByDesc('final_score')->values();

        return [
            'ranked_categories' => $eligible->all(),
            'top_categories' => $eligible->take(5)->values()->all(),
            'today_pack' => $eligible->take(5)->values()->all(),
            'message' => $eligible->isEmpty() ? (string) Arr::get($config, 'empty_message') : null,
        ];
    }

    public function buildPracticePayload(User $user, array $coverageGap, ?int $subjectId = null): ?array
    {
        $top = collect($coverageGap['top_categories'] ?? []);
        if ($top->isEmpty()) {
            return null;
        }

        $questionIds = $this->questionIdsForCategories($user, $top->pluck('category_id')->map(fn ($id) => (int) $id)->values(), 20, $subjectId);
        if (empty($questionIds)) {
            return null;
        }

        return [
            'exam_id' => 1,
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

        $questionIds = $this->questionIdsForCategories($user, $top->pluck('category_id')->map(fn ($id) => (int) $id)->values(), 20, $subjectId);
        if (empty($questionIds)) {
            return null;
        }

        return [
            'exam_id' => 1,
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
            ],
        ];
    }

    protected function questionIdsForCategories(User $user, Collection $categoryIds, int $limit, ?int $subjectId = null): array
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

    protected function categoryScope(?int $subjectId = null): Collection
    {
        $cacheKey = $subjectId ?: 'all';

        if (array_key_exists($cacheKey, $this->categoryScopeCache)) {
            return $this->categoryScopeCache[$cacheKey];
        }

        return $this->categoryScopeCache[$cacheKey] = TaxonomyCategoryTopic::query()
            ->with(['masterTopic.subject'])
            ->withCount(['questions as active_questions_count' => fn ($query) => $query->where('is_active', true)])
            ->where('is_active', true)
            ->whereHas('questions', fn ($query) => $query->where('is_active', true))
            ->when($subjectId, fn ($query) => $query->whereHas('masterTopic', fn ($masterQuery) => $masterQuery->where('taxonomy_subject_id', $subjectId)))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->values();
    }
}
