<?php

namespace App\Services;

use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TaxonomyMentorPracticeService
{
    protected const HERO_QUESTION_TARGET = 10;

    protected const RECOVERY_RETURN_DAYS = 7;

    protected const PROGRESS_STALE_DAYS = 14;

    protected const PROGRESS_STALE_WEEKLY_DECAY = 5;

    protected const PROGRESS_STALE_FLOOR = 20;

    protected const VERIFIED_PROGRESS_CAP = 92;

    protected const QUALIFIED_MIN_QUESTIONS = 8;

    protected const QUALIFIED_MIN_ACCURACY = 50.0;

    protected const QUALIFIED_MAX_SKIP_STREAK = 2;

    protected const QUALIFIED_MIN_AVG_SECONDS = 15.0;

    protected const MAX_ALTERNATE_ROTATIONS = 2;

    protected array $weakMasterRowsCache = [];

    protected array $questionPoolCache = [];

    protected array $latestTrustedValidationAtCache = [];

    protected array $currentInProgressSessionCache = [];

    protected array $qualifiedSessionsCache = [];

    protected array $latestQualifiedBeforeValidationCache = [];

    public function weakestMasterRecommendation(User $user, ?int $subjectId = null): array
    {
        $row = $this->weakMasterRows($user, $subjectId)->first();
        if (! $row) {
            return [
                'master' => null,
                'payload' => null,
                'label' => null,
                'meta' => self::HERO_QUESTION_TARGET.' Questions | Focused master topic',
            ];
        }

        return $this->buildMasterRecommendation(
            $user,
            $row,
            $subjectId,
            self::HERO_QUESTION_TARGET,
            'identified'
        );
    }

    public function heroRecommendation(User $user, ?int $subjectId = null): array
    {
        $weakMasters = $this->weakMasterRows($user, $subjectId)->values();
        $topMaster = $weakMasters->first();

        if (! $topMaster) {
            return [
                'master' => null,
                'payload' => null,
                'label' => null,
                'meta' => self::HERO_QUESTION_TARGET.' Questions | Focused master topic',
                'tag' => 'Next Best Step',
                'reason' => 'Take a guided practice burst to build your first mentor signal.',
                'progress' => null,
                'progress_display' => '--',
                'progress_caption' => 'Not enough data',
                'state' => 'no_data',
            ];
        }

        $validationAt = $this->latestTrustedValidationAt($user);
        $recovery = $this->recoveryContextForMaster($user, $topMaster->taxonomy_master_topic_id, $validationAt);
        $state = 'identified';
        $selected = $topMaster;

        if ($recovery['qualified']) {
            $isStale = ($recovery['attempted_at']?->lte(now()->subDays(self::RECOVERY_RETURN_DAYS)) ?? false)
                || count($recovery['alternate_master_ids']) >= self::MAX_ALTERNATE_ROTATIONS;

            if (! $isStale) {
                $selected = $this->nextAlternateWeakMaster($user, $weakMasters, $topMaster->taxonomy_master_topic_id, $recovery['alternate_master_ids'])
                    ?? $topMaster;
            }

            if ($selected->taxonomy_master_topic_id !== $topMaster->taxonomy_master_topic_id) {
                $state = 'next_weak_area';
            } else {
                $state = $isStale ? 'stale_recovery' : 'awaiting_validation';
            }
        }

        $progressContext = $this->progressContextForMaster($user, $selected, $validationAt);
        if ($selected->taxonomy_master_topic_id === $topMaster->taxonomy_master_topic_id
            && $state === 'identified'
            && ($progressContext['state'] ?? null) === 'verified') {
            $state = 'verified';
        }

        return $this->buildMasterRecommendation(
            $user,
            $selected,
            $subjectId,
            self::HERO_QUESTION_TARGET,
            $state,
            $topMaster,
            $recovery,
            $progressContext
        );
    }

    public function heroRecommendations(User $user, int $limit = 4, ?int $subjectId = null): array
    {
        $weakMasters = $this->weakMasterRows($user, $subjectId)
            ->take(max(1, $limit))
            ->values();

        if ($weakMasters->isEmpty()) {
            return [];
        }

        $validationAt = $this->latestTrustedValidationAt($user);
        $topMasterName = $weakMasters->first()?->masterTopic?->name ?: 'your top weak area';

        return $weakMasters
            ->values()
            ->map(function (TaxonomyUserMasterTopicWeakness $row, int $index) use ($user, $subjectId, $validationAt, $topMasterName) {
                $recommendation = $this->buildMasterRecommendation(
                    $user,
                    $row,
                    $subjectId,
                    self::HERO_QUESTION_TARGET,
                    'identified',
                    $row,
                    [],
                    $this->progressContextForMaster($user, $row, $validationAt)
                );

                $topicName = $row->masterTopic?->name ?: 'Focused master topic';

                return array_merge($recommendation, [
                    'id' => 'mentor-hero-'.$row->taxonomy_master_topic_id,
                    'sequence' => $index + 1,
                    'eyebrow' => $index === 0 ? 'AI Recommended' : 'Next Weak Area',
                    'reason' => $index === 0
                        ? ($recommendation['reason'] ?? 'This master topic is your highest-priority weak area right now.')
                        : sprintf(
                            '%s is another high-priority weak area. You can choose it now if you want to work ahead after %s.',
                            $topicName,
                            $topMasterName
                        ),
                ]);
            })
            ->all();
    }

    public function fullImprovementSet(User $user, ?int $subjectId = null): array
    {
        $coverage = collect(app(TaxonomyCoverageGapService::class)->getCoverageGap($user, $subjectId)['top_categories'] ?? []);
        $discovery = collect(app(TaxonomyCoverageGapService::class)->getDiscoveryLane($user, $subjectId)['top_categories'] ?? []);
        $weakMasters = $this->weakMasterRows($user, $subjectId)->take(5)->values();

        $categoryIds = $coverage->pluck('category_id')
            ->merge($discovery->take(2)->pluck('category_id'))
            ->unique()
            ->values();

        $topCategoriesByMaster = $this->topWeakCategoryIdsByMaster(
            $user,
            $weakMasters->pluck('taxonomy_master_topic_id')->map(fn ($id) => (int) $id)->filter()->values(),
            2
        );

        foreach ($weakMasters as $master) {
            $categoryIds = $categoryIds
                ->merge($topCategoriesByMaster[(int) $master->taxonomy_master_topic_id] ?? [])
                ->unique()
                ->values();
        }

        $questionIds = app(TaxonomyCoverageGapService::class)->buildPracticePayload($user, [
            'top_categories' => $categoryIds->map(fn ($id) => [
                'category_id' => $id,
                'master_topic_id' => null,
            ])->all(),
        ], $subjectId)['taxonomy_question_ids'] ?? [];

        return [
            'payload' => empty($questionIds) ? null : [
                'exam_id' => 1,
                'subject_id' => $subjectId,
                'topic_id' => null,
                'mode' => 'mentor_full_improvement',
                'question_count' => count($questionIds),
                'difficulty' => null,
                'timed' => false,
                'language' => $user->preferred_language ?: 'english',
                'explanation_mode' => 'smart',
                'taxonomy_question_ids' => $questionIds,
                'taxonomy_category_topic_ids' => $categoryIds->all(),
                'taxonomy_master_topic_ids' => $weakMasters->pluck('taxonomy_master_topic_id')->values()->all(),
                'mentor' => [
                    'kind' => 'full_improvement',
                    'coverage_topics' => $coverage->values()->all(),
                    'weak_topics' => $weakMasters->map(fn ($row) => [
                        'master_topic_id' => $row->taxonomy_master_topic_id,
                        'master_topic_name' => $row->masterTopic?->name,
                        'subject_name' => $row->subject?->name,
                        'final_score' => $row->weakness_index,
                    ])->values()->all(),
                ],
            ],
            'coverage_topics' => $coverage->values()->all(),
            'weak_topics' => $weakMasters->map(fn ($row) => [
                'master_topic_id' => $row->taxonomy_master_topic_id,
                'master_topic_name' => $row->masterTopic?->name,
                'subject_name' => $row->subject?->name,
                'final_score' => $row->weakness_index,
            ])->values()->all(),
            'meta' => sprintf('%d Questions | 4 coverage + 6 weak topics', max(1, count($questionIds))),
        ];
    }

    public function trialWeakTopicSet(User $user, int $limit = 10, ?int $subjectId = null): array
    {
        $weakMasters = $this->weakMasterRows($user, $subjectId)->take(3)->values();
        $categoryIds = collect();

        $topCategoriesByMaster = $this->topWeakCategoryIdsByMaster(
            $user,
            $weakMasters->pluck('taxonomy_master_topic_id')->map(fn ($id) => (int) $id)->filter()->values(),
            2
        );

        foreach ($weakMasters as $master) {
            $categoryIds = $categoryIds
                ->merge($topCategoriesByMaster[(int) $master->taxonomy_master_topic_id] ?? [])
                ->unique()
                ->values();
        }

        $questionIds = app(TaxonomyCoverageGapService::class)->buildPracticePayload($user, [
            'top_categories' => $categoryIds->map(fn ($id) => ['category_id' => $id, 'master_topic_id' => null])->all(),
        ], $subjectId)['taxonomy_question_ids'] ?? [];

        return [
            'payload' => empty($questionIds) ? null : [
                'exam_id' => 1,
                'subject_id' => $subjectId,
                'topic_id' => null,
                'mode' => 'mentor_trial_weak_topics',
                'question_count' => min($limit, count($questionIds)),
                'difficulty' => null,
                'timed' => false,
                'language' => $user->preferred_language ?: 'english',
                'explanation_mode' => 'smart',
                'taxonomy_question_ids' => array_slice($questionIds, 0, $limit),
                'taxonomy_category_topic_ids' => $categoryIds->all(),
                'taxonomy_master_topic_ids' => $weakMasters->pluck('taxonomy_master_topic_id')->values()->all(),
                'mentor' => [
                    'kind' => 'trial_weak_topics',
                    'coverage_topics' => [],
                    'weak_topics' => $weakMasters->map(fn ($row) => [
                        'master_topic_name' => $row->masterTopic?->name,
                        'subject_name' => $row->subject?->name,
                        'final_score' => $row->weakness_index,
                    ])->values()->all(),
                ],
            ],
            'coverage_topics' => [],
            'weak_topics' => $weakMasters->map(fn ($row) => [
                'master_topic_name' => $row->masterTopic?->name,
                'subject_name' => $row->subject?->name,
                'final_score' => $row->weakness_index,
            ])->values()->all(),
            'meta' => sprintf('%d Questions | Weak master topic recovery', min($limit, count($questionIds))),
        ];
    }

    protected function weakMasterRows(User $user, ?int $subjectId = null): Collection
    {
        $cacheKey = $user->id.'|'.($subjectId ?: 'all');

        if (array_key_exists($cacheKey, $this->weakMasterRowsCache)) {
            return $this->weakMasterRowsCache[$cacheKey];
        }

        return $this->weakMasterRowsCache[$cacheKey] = TaxonomyUserMasterTopicWeakness::query()
            ->with(['masterTopic.subject', 'subject'])
            ->where('user_id', $user->id)
            ->when($subjectId, fn ($query) => $query->where('taxonomy_subject_id', $subjectId))
            ->where('weakness_index', '>', 0)
            ->orderByDesc('weakness_index')
            ->get();
    }

    protected function topWeakCategoryIdsByMaster(User $user, Collection $masterTopicIds, int $limitPerMaster): array
    {
        if ($masterTopicIds->isEmpty()) {
            return [];
        }

        return TaxonomyUserCategoryGlobalWeakness::query()
            ->with('categoryTopic')
            ->where('user_id', $user->id)
            ->whereHas('categoryTopic', fn ($query) => $query->whereIn('taxonomy_master_topic_id', $masterTopicIds->all()))
            ->orderByDesc('final_rank')
            ->get()
            ->filter(fn (TaxonomyUserCategoryGlobalWeakness $row) => $row->categoryTopic)
            ->groupBy(fn (TaxonomyUserCategoryGlobalWeakness $row) => (int) $row->categoryTopic->taxonomy_master_topic_id)
            ->map(fn (Collection $rows) => $rows
                ->take($limitPerMaster)
                ->pluck('taxonomy_category_topic_id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all())
            ->all();
    }

    protected function buildMasterRecommendation(
        User $user,
        TaxonomyUserMasterTopicWeakness $row,
        ?int $subjectId,
        int $limit,
        string $state = 'identified',
        ?TaxonomyUserMasterTopicWeakness $anchorMaster = null,
        array $recovery = [],
        ?array $progressContext = null
    ): array {
        $anchorMaster = $anchorMaster ?: $row;
        $weighted = $this->weightedQuestionPlanForMaster($user, $row->taxonomy_master_topic_id, $limit);
        $questionIds = $weighted['question_ids'];
        $questionCount = count($questionIds);
        $anchorName = $anchorMaster->masterTopic?->name ?: 'your top weak area';
        $attemptedAt = $recovery['attempted_at'] ?? null;
        $progressContext = $progressContext ?: $this->progressContextForMaster($user, $row, $this->latestTrustedValidationAt($user));

        return [
            'master' => $row,
            'payload' => empty($questionIds) ? null : [
                'exam_id' => 1,
                'subject_id' => $subjectId ?: $row->taxonomy_subject_id,
                'topic_id' => $row->taxonomy_master_topic_id,
                'mode' => 'mentor_weak_topic',
                'question_count' => $questionCount,
                'difficulty' => null,
                'timed' => false,
                'language' => $user->preferred_language ?: 'english',
                'explanation_mode' => 'smart',
                'taxonomy_question_ids' => $questionIds,
                'taxonomy_category_topic_ids' => array_values(array_unique(array_map(
                    fn (array $allocation) => (int) ($allocation['category_topic_id'] ?? 0),
                    $weighted['allocations']
                ))),
                'taxonomy_master_topic_ids' => [$row->taxonomy_master_topic_id],
                'mentor' => [
                    'kind' => 'weakest_master_topic',
                    'state' => $state,
                    'master_topic_id' => $row->taxonomy_master_topic_id,
                    'master_topic_name' => $row->masterTopic?->name,
                    'subject_name' => $row->subject?->name,
                    'final_rank' => $row->weakness_index,
                    'anchor_master_topic_id' => $anchorMaster->taxonomy_master_topic_id,
                    'anchor_master_topic_name' => $anchorName,
                    'anchor_final_rank' => $anchorMaster->weakness_index,
                    'category_allocations' => $weighted['allocations'],
                    'recovery' => [
                        'attempted_at' => $attemptedAt?->toIso8601String(),
                        'alternate_master_ids' => $recovery['alternate_master_ids'] ?? [],
                        'answered_count' => $recovery['answered_count'] ?? 0,
                        'question_count' => $recovery['question_count'] ?? 0,
                        'accuracy' => $recovery['accuracy'] ?? 0,
                    ],
                ],
            ],
            'subject' => $row->subject?->name,
            'subject_name' => $row->subject?->name,
            'topic' => $row->masterTopic?->name,
            'topic_name' => $row->masterTopic?->name,
            'label' => $row->masterTopic?->name,
            'meta' => $this->mentorMetaText($state, $questionCount, $anchorName),
            'tag' => $this->mentorTag($state),
            'reason' => $this->mentorReason($state, $row, $anchorMaster, $recovery),
            'progress' => $progressContext['progress'],
            'progress_display' => $progressContext['progress_display'],
            'progress_caption' => $progressContext['caption'],
            'progress_state' => $progressContext['state'],
            'state' => $state,
        ];
    }

    protected function weightedQuestionPlanForMaster(User $user, int $masterTopicId, int $limit): array
    {
        $fallbackIds = $this->questionIdsForMaster($user, $masterTopicId, $limit);
        $fallbackAllocations = [];

        $categoryRows = TaxonomyUserCategoryGlobalWeakness::query()
            ->with('categoryTopic')
            ->where('user_id', $user->id)
            ->whereHas('categoryTopic', fn ($query) => $query->where('taxonomy_master_topic_id', $masterTopicId))
            ->orderByDesc('final_rank')
            ->get();

        if ($categoryRows->isEmpty()) {
            return [
                'question_ids' => $fallbackIds,
                'allocations' => $fallbackAllocations,
            ];
        }

        $questionPool = $this->questionPoolForMaster($user, $masterTopicId)
            ->groupBy('taxonomy_category_topic_id')
            ->map(fn (Collection $items) => $items->values());

        if ($questionPool->isEmpty()) {
            return [
                'question_ids' => $fallbackIds,
                'allocations' => $fallbackAllocations,
            ];
        }

        $eligibleCategories = $categoryRows
            ->map(function (TaxonomyUserCategoryGlobalWeakness $row) use ($questionPool) {
                $categoryId = (int) $row->taxonomy_category_topic_id;
                $pool = $questionPool->get($categoryId, collect());

                return [
                    'row' => $row,
                    'category_topic_id' => $categoryId,
                    'category_name' => $row->categoryTopic?->name ?: 'Category',
                    'weight' => max(
                        0.25,
                        (float) ($row->final_rank ?: 0),
                        (float) ($row->global_weakness ?: 0) / 2
                    ),
                    'available' => $pool->count(),
                ];
            })
            ->filter(fn (array $item) => $item['available'] > 0)
            ->values();

        if ($eligibleCategories->isEmpty()) {
            return [
                'question_ids' => $fallbackIds,
                'allocations' => $fallbackAllocations,
            ];
        }

        $target = min($limit, (int) $eligibleCategories->sum('available'));
        $allocations = $this->allocateQuestionSlots($eligibleCategories, $target);

        $selectedQuestionIds = [];
        $selectedAllocations = [];

        foreach ($eligibleCategories as $category) {
            $categoryId = (int) $category['category_topic_id'];
            $take = (int) ($allocations[$categoryId] ?? 0);
            if ($take <= 0) {
                continue;
            }

            $picked = $questionPool->get($categoryId, collect())
                ->take($take)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            if (empty($picked)) {
                continue;
            }

            $selectedQuestionIds = array_merge($selectedQuestionIds, $picked);
            $selectedAllocations[] = [
                'category_topic_id' => $categoryId,
                'category_name' => $category['category_name'],
                'planned_questions' => count($picked),
                'final_rank' => round((float) ($category['row']->final_rank ?? 0), 2),
                'global_weakness' => round((float) ($category['row']->global_weakness ?? 0), 2),
            ];
        }

        if (empty($selectedQuestionIds)) {
            return [
                'question_ids' => $fallbackIds,
                'allocations' => $fallbackAllocations,
            ];
        }

        return [
            'question_ids' => array_values(array_slice($selectedQuestionIds, 0, $target)),
            'allocations' => $selectedAllocations,
        ];
    }

    protected function questionIdsForMaster(User $user, int $masterTopicId, int $limit): array
    {
        return $this->questionPoolForMaster($user, $masterTopicId)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->take($limit)
            ->values()
            ->all();
    }

    protected function questionPoolForMaster(User $user, int $masterTopicId): Collection
    {
        $cacheKey = $user->id.'|'.$masterTopicId;

        if (array_key_exists($cacheKey, $this->questionPoolCache)) {
            return $this->questionPoolCache[$cacheKey];
        }

        return $this->questionPoolCache[$cacheKey] = DB::table('taxonomy_questions as tq')
            ->join('taxonomy_category_topics as tct', 'tct.id', '=', 'tq.taxonomy_category_topic_id')
            ->leftJoinSub(
                DB::table('taxonomy_mock_attempt_answers as tmaa')
                    ->join('taxonomy_mock_attempts as tma', 'tma.id', '=', 'tmaa.taxonomy_mock_attempt_id')
                    ->selectRaw('tmaa.taxonomy_question_id, COUNT(tmaa.id) as seen_count')
                    ->where('tma.user_id', $user->id)
                    ->groupBy('tmaa.taxonomy_question_id'),
                'seen',
                'seen.taxonomy_question_id',
                '=',
                'tq.id'
            )
            ->leftJoinSub(
                DB::table('taxonomy_practice_session_questions as tpsq')
                    ->join('taxonomy_practice_sessions as tps', 'tps.id', '=', 'tpsq.taxonomy_practice_session_id')
                    ->selectRaw('tpsq.taxonomy_question_id, COUNT(tpsq.id) as practice_seen_count')
                    ->where('tps.user_id', $user->id)
                    ->groupBy('tpsq.taxonomy_question_id'),
                'practice_seen',
                'practice_seen.taxonomy_question_id',
                '=',
                'tq.id'
            )
            ->where('tct.taxonomy_master_topic_id', $masterTopicId)
            ->where('tq.is_active', true)
            ->selectRaw('tq.id, tq.taxonomy_category_topic_id, COALESCE(seen.seen_count, 0) + COALESCE(practice_seen.practice_seen_count, 0) as seen_count')
            ->orderByRaw('COALESCE(seen.seen_count, 0) + COALESCE(practice_seen.practice_seen_count, 0)')
            ->orderBy('tq.id')
            ->get()
            ->values();
    }

    protected function allocateQuestionSlots(Collection $categories, int $target): array
    {
        $allocations = [];
        $availableByCategory = [];
        $weights = [];
        $totalWeight = max(0.01, (float) $categories->sum('weight'));

        foreach ($categories as $category) {
            $categoryId = (int) $category['category_topic_id'];
            $availableByCategory[$categoryId] = (int) $category['available'];
            $weights[$categoryId] = (float) $category['weight'];
            $allocations[$categoryId] = min(
                $availableByCategory[$categoryId],
                (int) floor(($weights[$categoryId] / $totalWeight) * $target)
            );
        }

        $assigned = array_sum($allocations);
        $ordered = $categories
            ->sortByDesc(fn (array $category) => [$category['weight'], $category['available']])
            ->values();

        if ($assigned === 0) {
            foreach ($ordered as $category) {
                $categoryId = (int) $category['category_topic_id'];
                if ($assigned >= $target) {
                    break;
                }
                if (($availableByCategory[$categoryId] ?? 0) <= 0) {
                    continue;
                }
                $allocations[$categoryId] = 1;
                $assigned++;
            }
        }

        while ($assigned < $target) {
            $fractional = $ordered
                ->map(function (array $category) use ($allocations, $availableByCategory, $weights, $totalWeight, $target) {
                    $categoryId = (int) $category['category_topic_id'];
                    if (($allocations[$categoryId] ?? 0) >= ($availableByCategory[$categoryId] ?? 0)) {
                        return null;
                    }

                    $ideal = ($weights[$categoryId] / $totalWeight) * $target;

                    return [
                        'category_topic_id' => $categoryId,
                        'fractional' => $ideal - ($allocations[$categoryId] ?? 0),
                        'weight' => $weights[$categoryId],
                    ];
                })
                ->filter()
                ->sortByDesc(fn (array $item) => [$item['fractional'], $item['weight']])
                ->values();

            $next = $fractional->first();
            if (! $next) {
                break;
            }

            $categoryId = (int) $next['category_topic_id'];
            $allocations[$categoryId] = ($allocations[$categoryId] ?? 0) + 1;
            $assigned++;
        }

        return $allocations;
    }

    protected function recoveryContextForMaster(User $user, int $masterTopicId, ?CarbonInterface $validationAt = null): array
    {
        $latestRecovery = TaxonomyPracticeSession::query()
            ->where('user_id', $user->id)
            ->where('mode', 'mentor_weak_topic')
            ->where('status', 'completed')
            ->where('taxonomy_master_topic_id', $masterTopicId)
            ->latest('completed_at')
            ->first();

        if (! $latestRecovery || ! $this->isQualifiedRecoverySession($latestRecovery)) {
            return [
                'qualified' => false,
                'attempted_at' => null,
                'alternate_master_ids' => [],
                'answered_count' => 0,
                'question_count' => 0,
                'accuracy' => 0,
            ];
        }

        $attemptedAt = $latestRecovery->completed_at ?: $latestRecovery->updated_at;
        if ($validationAt && $attemptedAt && $attemptedAt->lte($validationAt)) {
            return [
                'qualified' => false,
                'attempted_at' => $attemptedAt,
                'alternate_master_ids' => [],
                'answered_count' => (int) $latestRecovery->answered_count,
                'question_count' => (int) $latestRecovery->question_count,
                'accuracy' => $this->sessionAccuracy($latestRecovery),
            ];
        }

        $alternateMasterIds = TaxonomyPracticeSession::query()
            ->where('user_id', $user->id)
            ->where('mode', 'mentor_weak_topic')
            ->where('status', 'completed')
            ->whereNotNull('taxonomy_master_topic_id')
            ->where('taxonomy_master_topic_id', '!=', $masterTopicId)
            ->where(function ($query) use ($attemptedAt) {
                if ($attemptedAt) {
                    $query->where('completed_at', '>', $attemptedAt)
                        ->orWhere(function ($inner) use ($attemptedAt) {
                            $inner->whereNull('completed_at')
                                ->where('updated_at', '>', $attemptedAt);
                        });
                }
            })
            ->orderBy('completed_at')
            ->get()
            ->filter(fn (TaxonomyPracticeSession $session) => $this->isQualifiedRecoverySession($session))
            ->pluck('taxonomy_master_topic_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return [
            'qualified' => true,
            'attempted_at' => $attemptedAt,
            'alternate_master_ids' => $alternateMasterIds,
            'answered_count' => (int) $latestRecovery->answered_count,
            'question_count' => (int) $latestRecovery->question_count,
            'accuracy' => $this->sessionAccuracy($latestRecovery),
        ];
    }

    protected function isQualifiedRecoverySession(TaxonomyPracticeSession $session): bool
    {
        $questionCount = max(1, (int) $session->question_count);
        $answeredCount = max(0, (int) $session->answered_count);
        $accuracy = $this->sessionAccuracy($session);
        $avgTimeSeconds = $this->sessionAverageAnswerSeconds($session);
        $skipStreak = $this->maxSkipStreak($session);
        $requiredAnswered = min($questionCount, self::QUALIFIED_MIN_QUESTIONS);

        return $answeredCount >= $requiredAnswered
            && $accuracy >= self::QUALIFIED_MIN_ACCURACY
            && $skipStreak <= self::QUALIFIED_MAX_SKIP_STREAK
            && $avgTimeSeconds >= self::QUALIFIED_MIN_AVG_SECONDS;
    }

    protected function sessionAccuracy(TaxonomyPracticeSession $session): float
    {
        $answered = max(1, (int) $session->answered_count);

        return round(((int) $session->correct_count / $answered) * 100, 1);
    }

    protected function sessionAverageAnswerSeconds(TaxonomyPracticeSession $session): float
    {
        $answered = max(1, (int) $session->answered_count);

        return round(max(0, (int) $session->time_spent_seconds) / $answered, 2);
    }

    protected function maxSkipStreak(TaxonomyPracticeSession $session): int
    {
        $session->loadMissing('sessionQuestions');

        if ($session->sessionQuestions->isEmpty()) {
            return max(0, (int) $session->skipped_count) > self::QUALIFIED_MAX_SKIP_STREAK
                ? self::QUALIFIED_MAX_SKIP_STREAK + 1
                : max(0, (int) $session->skipped_count);
        }

        $max = 0;
        $current = 0;

        foreach ($session->sessionQuestions->sortBy('position') as $question) {
            if ($question->is_skipped) {
                $current++;
                $max = max($max, $current);
            } else {
                $current = 0;
            }
        }

        return $max;
    }

    protected function latestTrustedValidationAt(User $user): ?CarbonInterface
    {
        if (array_key_exists($user->id, $this->latestTrustedValidationAtCache)) {
            return $this->latestTrustedValidationAtCache[$user->id];
        }

        return $this->latestTrustedValidationAtCache[$user->id] = TaxonomyMockAttempt::query()
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->latest('submitted_at')
            ->first()?->submitted_at;
    }

    protected function progressContextForMaster(User $user, TaxonomyUserMasterTopicWeakness $row, ?CarbonInterface $validationAt = null): array
    {
        $validationAt = $validationAt ?: $this->latestTrustedValidationAt($user);
        $masterTopicId = (int) $row->taxonomy_master_topic_id;
        $ongoing = $this->currentInProgressSessionForMaster($user, $masterTopicId);

        if ($ongoing) {
            $attempted = max(0, (int) $ongoing->answered_count);
            $questionCount = max(0, (int) $ongoing->question_count);

            return [
                'state' => 'in_progress_session',
                'progress' => 0,
                'progress_display' => '0%',
                'caption' => sprintf('Practice ongoing... (%d/%d questions done)', $attempted, $questionCount),
            ];
        }

        $qualifiedAfterValidation = $this->qualifiedSessionsForMasterSinceValidation($user, $masterTopicId, $validationAt);
        if ($qualifiedAfterValidation->isNotEmpty()) {
            $awaitingProgress = $this->preMockProgressFromSessions($qualifiedAfterValidation);
            $latestAttemptAt = $qualifiedAfterValidation->last()?->completed_at ?: $qualifiedAfterValidation->last()?->updated_at;

            if ($latestAttemptAt && $latestAttemptAt->lt(now()->subDays(self::PROGRESS_STALE_DAYS))) {
                $progress = $this->staleProgressFromBase($awaitingProgress, $latestAttemptAt);

                return [
                    'state' => 'stale_recovery',
                    'progress' => $progress,
                    'progress_display' => $progress.'%',
                    'caption' => 'Recovery Stale - refresh needed',
                ];
            }

            return [
                'state' => 'awaiting_validation',
                'progress' => $awaitingProgress,
                'progress_display' => $awaitingProgress.'%',
                'caption' => 'Recovery Progress (mock to confirm)',
            ];
        }

        if ($validationAt) {
            $verifiedSession = $this->latestQualifiedSessionBeforeValidation($user, $masterTopicId, $validationAt);
            if ($verifiedSession) {
                $verifiedProgress = $this->verifiedProgressForRow($row, $verifiedSession);

                return [
                    'state' => 'verified',
                    'progress' => $verifiedProgress,
                    'progress_display' => $verifiedProgress.'%',
                    'caption' => 'Mock-Verified Improvement',
                ];
            }
        }

        return [
            'state' => 'identified',
            'progress' => 0,
            'progress_display' => '0%',
            'caption' => 'Start your recovery',
        ];
    }

    protected function currentInProgressSessionForMaster(User $user, int $masterTopicId): ?TaxonomyPracticeSession
    {
        $cacheKey = $user->id.'|'.$masterTopicId;

        if (array_key_exists($cacheKey, $this->currentInProgressSessionCache)) {
            return $this->currentInProgressSessionCache[$cacheKey];
        }

        return $this->currentInProgressSessionCache[$cacheKey] = TaxonomyPracticeSession::query()
            ->where('user_id', $user->id)
            ->where('mode', 'mentor_weak_topic')
            ->where('status', 'in_progress')
            ->where('taxonomy_master_topic_id', $masterTopicId)
            ->latest('started_at')
            ->first();
    }

    protected function qualifiedSessionsForMasterSinceValidation(User $user, int $masterTopicId, ?CarbonInterface $validationAt = null): Collection
    {
        $cacheKey = implode('|', [
            $user->id,
            $masterTopicId,
            $validationAt?->toIso8601String() ?: 'none',
        ]);

        if (array_key_exists($cacheKey, $this->qualifiedSessionsCache)) {
            return $this->qualifiedSessionsCache[$cacheKey];
        }

        return $this->qualifiedSessionsCache[$cacheKey] = TaxonomyPracticeSession::query()
            ->with('sessionQuestions')
            ->where('user_id', $user->id)
            ->where('mode', 'mentor_weak_topic')
            ->where('status', 'completed')
            ->where('taxonomy_master_topic_id', $masterTopicId)
            ->when($validationAt, function ($query) use ($validationAt) {
                $query->where(function ($inner) use ($validationAt) {
                    $inner->where('completed_at', '>', $validationAt)
                        ->orWhere(function ($fallback) use ($validationAt) {
                            $fallback->whereNull('completed_at')
                                ->where('updated_at', '>', $validationAt);
                        });
                });
            })
            ->orderBy('completed_at')
            ->get()
            ->filter(fn (TaxonomyPracticeSession $session) => $this->isQualifiedRecoverySession($session))
            ->values();
    }

    protected function latestQualifiedSessionBeforeValidation(User $user, int $masterTopicId, CarbonInterface $validationAt): ?TaxonomyPracticeSession
    {
        $cacheKey = implode('|', [
            $user->id,
            $masterTopicId,
            $validationAt->toIso8601String(),
        ]);

        if (array_key_exists($cacheKey, $this->latestQualifiedBeforeValidationCache)) {
            return $this->latestQualifiedBeforeValidationCache[$cacheKey];
        }

        return $this->latestQualifiedBeforeValidationCache[$cacheKey] = TaxonomyPracticeSession::query()
            ->with('sessionQuestions')
            ->where('user_id', $user->id)
            ->where('mode', 'mentor_weak_topic')
            ->where('status', 'completed')
            ->where('taxonomy_master_topic_id', $masterTopicId)
            ->where(function ($query) use ($validationAt) {
                $query->where('completed_at', '<=', $validationAt)
                    ->orWhere(function ($fallback) use ($validationAt) {
                        $fallback->whereNull('completed_at')
                            ->where('updated_at', '<=', $validationAt);
                    });
            })
            ->orderByDesc('completed_at')
            ->get()
            ->first(fn (TaxonomyPracticeSession $session) => $this->isQualifiedRecoverySession($session));
    }

    protected function preMockProgressFromSessions(Collection $qualifiedSessions): int
    {
        if ($qualifiedSessions->isEmpty()) {
            return 0;
        }

        $recent = $qualifiedSessions->values()->slice(-3)->values();
        $rawScores = $recent->map(fn (TaxonomyPracticeSession $session) => $this->rawSessionScore($session))->values();
        $rawAggregate = $this->weightedRawAggregate($rawScores);
        $sustainedQuality = $this->sustainedQualityScore($qualifiedSessions);
        $qualifiedCount = $qualifiedSessions->count();

        $progress = $qualifiedCount === 1
            ? ($rawAggregate * 0.6)
            : (($rawAggregate * 0.6) + (19 * $sustainedQuality));

        return (int) round(min($progress, 79));
    }

    protected function rawSessionScore(TaxonomyPracticeSession $session): float
    {
        $questionCount = max(1, (int) $session->question_count);
        $answeredCount = max(0, (int) $session->answered_count);
        $coverage = min(1, $answeredCount / $questionCount);
        $accuracy = min(1, max(0, $this->sessionAccuracy($session) / 100));
        $timeFactor = min($this->sessionAverageAnswerSeconds($session) / 45, 1);

        return round((($coverage * 0.25) + ($accuracy * 0.65) + ($timeFactor * 0.10)) * 100, 2);
    }

    protected function weightedRawAggregate(Collection $rawScores): float
    {
        $count = $rawScores->count();
        if ($count <= 0) {
            return 0;
        }

        $weights = match ($count) {
            1 => [1.0],
            2 => [0.6, 0.4],
            default => [0.5, 0.3, 0.2],
        };

        $aggregate = 0.0;
        foreach ($rawScores->values() as $index => $score) {
            $aggregate += ((float) $score) * ($weights[$index] ?? 0);
        }

        return round($aggregate, 2);
    }

    protected function sustainedQualityScore(Collection $qualifiedSessions): float
    {
        $score = 0.0;

        foreach ($qualifiedSessions->values() as $session) {
            $raw = $this->rawSessionScore($session);
            $credit = min(1, max(0, ($raw - 50) / 40));
            $score = (0.5 * $credit) + (0.5 * $score);
        }

        return round($score, 4);
    }

    protected function staleProgressFromBase(int $baseProgress, CarbonInterface $latestAttemptAt): int
    {
        $daysPast = max(0, $latestAttemptAt->diffInDays(now()) - self::PROGRESS_STALE_DAYS);
        $weeksPast = (int) floor($daysPast / 7);
        $decayed = $baseProgress - ($weeksPast * self::PROGRESS_STALE_WEEKLY_DECAY);

        return (int) max($decayed, self::PROGRESS_STALE_FLOOR);
    }

    protected function verifiedProgressForRow(TaxonomyUserMasterTopicWeakness $row, TaxonomyPracticeSession $session): int
    {
        $snapshot = (float) data_get($session->meta, 'mentor.anchor_final_rank', data_get($session->meta, 'mentor.final_rank', $row->weakness_index));
        $oldWeakness = min(1, max(0, $snapshot / 100));
        $newWeakness = min(1, max(0, ((float) $row->weakness_index) / 100));
        $relativeImprovement = $oldWeakness > 0
            ? (($oldWeakness - $newWeakness) / $oldWeakness)
            : 0;

        if ($relativeImprovement > 0) {
            return (int) round(min(30 + (70 * $relativeImprovement), self::VERIFIED_PROGRESS_CAP));
        }

        return (int) round(max(5, 10 + (10 * (1 - $newWeakness))));
    }

    protected function nextAlternateWeakMaster(
        User $user,
        Collection $weakMasters,
        int $anchorMasterTopicId,
        array $practicedAlternateMasterIds
    ): ?TaxonomyUserMasterTopicWeakness {
        return $weakMasters
            ->reject(fn (TaxonomyUserMasterTopicWeakness $row) => $row->taxonomy_master_topic_id === $anchorMasterTopicId)
            ->reject(fn (TaxonomyUserMasterTopicWeakness $row) => in_array($row->taxonomy_master_topic_id, $practicedAlternateMasterIds, true))
            ->first(function (TaxonomyUserMasterTopicWeakness $row) use ($user) {
                return count($this->questionIdsForMaster($user, $row->taxonomy_master_topic_id, self::HERO_QUESTION_TARGET)) > 0;
            });
    }

    protected function mentorTag(string $state): string
    {
        return match ($state) {
            'next_weak_area' => 'Next Weak Area',
            'awaiting_validation' => 'Awaiting Validation',
            'stale_recovery' => 'Still Highest Priority',
            'verified' => 'Mock Verified',
            default => 'Weakest Master Topic',
        };
    }

    protected function mentorMetaText(string $state, int $questionCount, string $anchorName): string
    {
        return match ($state) {
            'next_weak_area' => sprintf('%d Questions | Next weak area while %s awaits validation', max(1, $questionCount), $anchorName),
            'awaiting_validation' => sprintf('%d Questions | Reinforce before mock validation', max(1, $questionCount)),
            'stale_recovery' => sprintf('%d Questions | Recheck top weak area before the next mock', max(1, $questionCount)),
            'verified' => sprintf('%d Questions | Latest mock validated your movement', max(1, $questionCount)),
            default => sprintf('%d Questions | Weakest master topic focus', max(1, $questionCount)),
        };
    }

    protected function mentorReason(
        string $state,
        TaxonomyUserMasterTopicWeakness $selectedMaster,
        TaxonomyUserMasterTopicWeakness $anchorMaster,
        array $recovery
    ): string {
        $selectedName = $selectedMaster->masterTopic?->name ?: 'this area';
        $anchorName = $anchorMaster->masterTopic?->name ?: 'your top weak area';
        $answered = (int) ($recovery['answered_count'] ?? 0);
        $questionCount = max(0, (int) ($recovery['question_count'] ?? 0));
        $accuracy = round((float) ($recovery['accuracy'] ?? 0), 1);

        return match ($state) {
            'next_weak_area' => sprintf(
                'You recently practiced %s (%d/%d answered, %s%% accuracy). Until a new mock validates that recovery, %s is your next weak area to strengthen.',
                $anchorName,
                $answered,
                $questionCount,
                $accuracy,
                $selectedName
            ),
            'awaiting_validation' => sprintf(
                'You already worked on %s (%d/%d answered, %s%% accuracy), but your mock-based weakness profile has not refreshed yet. Keep reinforcing it until the next mock validates improvement.',
                $anchorName,
                $answered,
                $questionCount,
                $accuracy
            ),
            'stale_recovery' => sprintf(
                'You practiced %s recently, but no new mock has validated that recovery yet. It still remains your highest-priority weak area.',
                $anchorName
            ),
            'verified' => sprintf(
                'Your latest mock refreshed the signal for %s. This card now reflects mock-verified movement for the currently recommended topic.',
                $anchorName
            ),
            default => 'This master topic is your highest-priority weak area based on submitted mock performance.',
        };
    }
}
