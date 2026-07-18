<?php

namespace App\Services;

use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TaxonomyMentorPracticeService
{
    protected const HERO_QUESTION_TARGET = 20;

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

    protected const SMART_PREMIUM_TOTAL = 20;

    protected const SMART_WEAK_ONLY_TOTAL = 20;

    protected const KEEP_SHARP_TOTAL = 20;

    protected const SMART_PREMIUM_WEAK_TARGET = 13;

    protected const SMART_PREMIUM_COVERAGE_TARGET = 7;

    protected const KEEP_SHARP_COVERAGE_TARGET = 13;

    protected const KEEP_SHARP_DISCOVERY_TARGET = 7;

    protected const SMART_PREMIUM_COVERAGE_PER_TOPIC_CAP = 3;

    protected const KEEP_SHARP_COVERAGE_PER_TOPIC_CAP = 5;

    protected const DISCOVERY_PER_TOPIC_CAP = 2;

    protected const SMART_DISCOVERY_FALLBACK_LIMIT = 3;

    protected const SMART_HERO_MIN_QUESTIONS = 5;

    protected const RECENT_REPEAT_COOLDOWN_DAYS = 15;

    protected array $weakMasterRowsCache = [];

    protected array $questionPoolCache = [];

    protected array $latestTrustedValidationAtCache = [];

    protected array $currentInProgressSessionCache = [];

    protected array $recentCompletedPracticeQuestionIdsCache = [];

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

    public function smartPracticeSet(User $user, ?int $subjectId = null, bool $trialUnlocked = true): array
    {
        $coverageService = app(TaxonomyCoverageGapService::class);
        $coverage = collect($coverageService->getCoverageGap($user, $subjectId)['top_categories'] ?? [])->values();
        $discovery = collect($coverageService->getDiscoveryLane($user, $subjectId)['top_categories'] ?? [])->values();
        $weakMasters = $this->weakMasterRows($user, $subjectId)->values();
        $heroRecommendation = $this->heroRecommendation($user, $subjectId);
        $heroTopicId = (int) ($heroRecommendation['master']?->taxonomy_master_topic_id ?? 0);

        if ($weakMasters->isEmpty()) {
            if ($coverage->isEmpty() && $discovery->isEmpty()) {
                return [
                    'variant' => 'no_data',
                    'confidence_level' => 'low',
                    'description' => 'Practice more topics to unlock Smart Practice.',
                    'meta' => 'Not enough data yet',
                    'cta' => 'Start Practice',
                    'payload' => null,
                    'coverage_topics' => [],
                    'weak_topics' => [],
                    'discovery_topics' => [],
                ];
            }
            return $this->buildKeepSharpSet($user, $subjectId, $coverage, $discovery);
        }

        if ($user->plan_type === 'trial') {
            return $this->buildWeakOnlySmartSet(
                $user,
                $subjectId,
                $weakMasters,
                $heroTopicId,
                'trial_recovery',
                self::SMART_WEAK_ONLY_TOTAL,
                3,
                'Focused recovery on your current weak areas.',
                '~20 min | 20 questions',
            );
        }

        if ($this->isLowConfidenceWeakProfile($user, $subjectId, $weakMasters)) {
            return $this->buildWeakOnlySmartSet(
                $user,
                $subjectId,
                $weakMasters,
                $heroTopicId,
                'practice_strengthen',
                self::SMART_WEAK_ONLY_TOTAL,
                2,
                "We're still learning your weak areas.",
                '~20 min | 20 questions',
            );
        }

        return $this->buildPremiumSmartSet($user, $subjectId, $weakMasters, $coverage, $discovery, $heroTopicId);
    }

    public function fullImprovementSet(User $user, ?int $subjectId = null): array
    {
        return $this->smartPracticeSet($user, $subjectId, true);
    }

    public function trialWeakTopicSet(User $user, int $limit = 20, ?int $subjectId = null): array
    {
        return $this->buildWeakOnlySmartSet(
            $user,
            $subjectId,
            $this->weakMasterRows($user, $subjectId)->values(),
            (int) ($this->heroRecommendation($user, $subjectId)['master']?->taxonomy_master_topic_id ?? 0),
            'trial_recovery',
            max(1, $limit),
            3,
            'Focused recovery on your current weak areas.',
            sprintf('~%d min | %d questions', max(1, $limit), max(1, $limit)),
        );
    }

    public function weakTopicPayloadForMaster(User $user, int $masterTopicId, ?int $subjectId = null, ?int $limit = null): ?array
    {
        $limit = max(1, (int) ($limit ?? self::HERO_QUESTION_TARGET));
        $row = $this->weakMasterRows($user, $subjectId)
            ->firstWhere('taxonomy_master_topic_id', $masterTopicId);

        if (! $row) {
            $row = TaxonomyUserMasterTopicWeakness::query()
                ->with(['masterTopic.subject', 'subject'])
                ->where('user_id', $user->id)
                ->where('taxonomy_master_topic_id', $masterTopicId)
                ->when($subjectId, fn ($query) => $query->where('taxonomy_subject_id', $subjectId))
                ->where('weakness_index', '>', 0)
                ->first();
        }

        if (! $row) {
            $fallbackQuestionIds = $this->questionIdsForMasterWithPracticeCooldown($user, $masterTopicId, $limit);
            if (empty($fallbackQuestionIds)) {
                return null;
            }

            $masterTopic = TaxonomyMasterTopic::query()
                ->with('subject')
                ->find($masterTopicId);

            if (! $masterTopic) {
                return null;
            }

            $resolvedSubjectId = $subjectId ?: (int) $masterTopic->taxonomy_subject_id;

            return [
                'exam_id' => $this->resolveExamId($user, $resolvedSubjectId),
                'subject_id' => $resolvedSubjectId,
                'topic_id' => $masterTopicId,
                'mode' => 'mentor_weak_topic',
                'question_count' => count($fallbackQuestionIds),
                'difficulty' => null,
                'timed' => false,
                'language' => $user->preferred_language ?: 'english',
                'explanation_mode' => 'smart',
                'taxonomy_question_ids' => $fallbackQuestionIds,
                'taxonomy_category_topic_ids' => [],
                'taxonomy_master_topic_ids' => [$masterTopicId],
                'mentor' => [
                    'kind' => 'weakest_master_topic',
                    'state' => 'identified',
                    'master_topic_id' => $masterTopicId,
                    'master_topic_name' => $masterTopic->name,
                    'subject_name' => $masterTopic->subject?->name,
                    'category_allocations' => [],
                    'recovery' => [
                        'attempted_at' => null,
                        'alternate_master_ids' => [],
                        'answered_count' => 0,
                        'question_count' => 0,
                        'accuracy' => 0,
                    ],
                ],
            ];
        }

        return $this->buildMasterRecommendation(
            $user,
            $row,
            $subjectId,
            $limit,
            'identified'
        )['payload'] ?? null;
    }

    public function buildPracticeImpact(TaxonomyPracticeSession $session): ?array
    {
        if (! $this->isSmartPracticeMode($session->mode)) {
            return null;
        }

        $smartMeta = (array) data_get($session->meta, 'smart_practice', []);
        $variant = (string) ($smartMeta['variant'] ?? 'smart_improvement');
        $heroTopicId = (int) ($smartMeta['hero_topic_id'] ?? 0);
        $session->loadMissing('sessionQuestions.question.categoryTopic.masterTopic.subject');

        $heroQuestions = collect($session->sessionQuestions)
            ->filter(fn ($item) => (int) ($item->question?->categoryTopic?->taxonomy_master_topic_id ?? 0) === $heroTopicId)
            ->values();
        $heroAnswered = $heroQuestions->filter(fn ($item) => $item->is_correct !== null)->values();
        $heroCorrect = $heroAnswered->where('is_correct', true)->count();
        $heroAnsweredCount = $heroAnswered->count();
        $heroAverageSeconds = $heroAnsweredCount > 0
            ? round(($heroAnswered->sum('time_spent_seconds')) / $heroAnsweredCount, 2)
            : 0.0;
        $heroAccuracy = $heroAnsweredCount > 0
            ? round(($heroCorrect / $heroAnsweredCount) * 100, 1)
            : 0.0;
        $heroSkipStreak = $this->maxSkipStreakForQuestions($heroQuestions);
        $heroTopicName = (string) ($smartMeta['hero_topic_name'] ?? $heroQuestions->first()?->question?->categoryTopic?->masterTopic?->name ?? 'your top weak topic');

        $status = 'not_applicable';
        if ($heroTopicId > 0) {
            if ($heroQuestions->isEmpty()) {
                $status = 'not_included';
            } elseif ($heroQuestions->count() < self::SMART_HERO_MIN_QUESTIONS) {
                $status = 'included_insufficient_present';
            } elseif ($heroAnsweredCount < self::SMART_HERO_MIN_QUESTIONS) {
                $status = 'included_insufficient_answered';
            } elseif (
                $heroAccuracy < self::QUALIFIED_MIN_ACCURACY
                || $heroSkipStreak > self::QUALIFIED_MAX_SKIP_STREAK
                || $heroAverageSeconds < self::QUALIFIED_MIN_AVG_SECONDS
            ) {
                $status = 'included_failed_quality';
            } else {
                $status = 'qualified';
            }
        }

        $nextActionLabel = $heroTopicId > 0
            ? sprintf('Take 10-question mock on %s', $heroTopicName)
            : 'Continue with your next smart set';
        $summaryText = match ($status) {
            'qualified' => sprintf(
                'You practiced %d questions (%d weak, %d coverage). Recovery progress on %s has been recorded.',
                (int) ($smartMeta['total_questions'] ?? max(0, (int) $session->question_count)),
                (int) ($smartMeta['weak_question_count'] ?? 0),
                (int) ($smartMeta['coverage_question_count'] ?? 0),
                $heroTopicName
            ),
            'included_failed_quality' => sprintf(
                'You refreshed key topics, but %s still needs a stronger session before recovery progress can count.',
                $heroTopicName
            ),
            'included_insufficient_answered' => sprintf(
                'You started working on %s, but answer at least %d questions there for recovery progress to count.',
                $heroTopicName,
                self::SMART_HERO_MIN_QUESTIONS
            ),
            'included_insufficient_present' => sprintf(
                'This set refreshed useful areas, but it did not include enough %s questions to count toward recovery progress.',
                $heroTopicName
            ),
            'not_included' => 'You refreshed useful areas and kept your practice momentum going.',
            default => 'Your practice has been recorded. Keep going to unlock sharper recommendations.',
        };

        return [
            'variant' => $variant,
            'confidence_level' => (string) ($smartMeta['confidence_level'] ?? 'normal'),
            'total_questions' => (int) ($smartMeta['total_questions'] ?? max(0, (int) $session->question_count)),
            'weak_question_count' => (int) ($smartMeta['weak_question_count'] ?? 0),
            'weak_topic_count' => (int) ($smartMeta['weak_topic_count'] ?? 0),
            'weak_topic_ids' => array_values(array_map('intval', $smartMeta['weak_topic_ids'] ?? [])),
            'coverage_question_count' => (int) ($smartMeta['coverage_question_count'] ?? 0),
            'coverage_topic_count' => (int) ($smartMeta['coverage_topic_count'] ?? 0),
            'coverage_topic_ids' => array_values(array_map('intval', $smartMeta['coverage_topic_ids'] ?? [])),
            'discovery_question_count' => (int) ($smartMeta['discovery_question_count'] ?? 0),
            'discovery_topic_count' => (int) ($smartMeta['discovery_topic_count'] ?? 0),
            'discovery_topic_ids' => array_values(array_map('intval', $smartMeta['discovery_topic_ids'] ?? [])),
            'hero_impact' => [
                'status' => $status,
                'hero_topic_id' => $heroTopicId ?: null,
                'hero_topic_name' => $heroTopicId > 0 ? $heroTopicName : null,
                'questions_in_set_for_hero' => $heroQuestions->count(),
                'questions_answered_on_hero' => $heroAnsweredCount,
                'correct_answers_on_hero' => $heroCorrect,
                'subset_accuracy' => $heroAccuracy,
                'subset_avg_time_seconds' => $heroAverageSeconds,
                'subset_skip_streak' => $heroSkipStreak,
                'subset_qualified' => $status === 'qualified',
                'progress_earned' => null,
                'new_hero_state' => null,
            ],
            'next_action' => [
                'type' => $heroTopicId > 0 ? 'mini_mock' : 'continue_practice',
                'topic_id' => $heroTopicId ?: null,
                'label' => $nextActionLabel,
            ],
            'summary_text' => $summaryText,
        ];
    }

    public function progressContextForMasterTopic(User $user, int $masterTopicId): array
    {
        $row = TaxonomyUserMasterTopicWeakness::query()
            ->with(['masterTopic.subject', 'subject'])
            ->where('user_id', $user->id)
            ->where('taxonomy_master_topic_id', $masterTopicId)
            ->first();

        if (! $row) {
            return [
                'state' => 'identified',
                'progress' => 0,
                'progress_display' => '0%',
                'caption' => 'Start your recovery',
            ];
        }

        return $this->progressContextForMaster($user, $row, $this->latestTrustedValidationAt($user));
    }

    protected function buildPremiumSmartSet(
        User $user,
        ?int $subjectId,
        Collection $weakMasters,
        Collection $coverage,
        Collection $discovery,
        int $heroTopicId
    ): array {
        $selectedQuestionIds = [];
        $selectedCategoryIds = [];
        $selectedMasterIds = [];

        $weakLane = $this->buildWeakLane(
            $user,
            $weakMasters->take(4)->values(),
            self::SMART_PREMIUM_WEAK_TARGET,
            $heroTopicId,
            $selectedQuestionIds,
        );
        $selectedQuestionIds = array_values(array_merge($selectedQuestionIds, $weakLane['question_ids']));
        $selectedCategoryIds = array_values(array_merge($selectedCategoryIds, $weakLane['category_ids']));
        $selectedMasterIds = array_values(array_merge($selectedMasterIds, $weakLane['master_ids']));

        $coverageLane = $this->buildCoverageLane(
            $user,
            $coverage,
            self::SMART_PREMIUM_COVERAGE_TARGET,
            $subjectId,
            $selectedQuestionIds,
            self::SMART_PREMIUM_COVERAGE_PER_TOPIC_CAP
        );
        $selectedQuestionIds = array_values(array_merge($selectedQuestionIds, $coverageLane['question_ids']));
        $selectedCategoryIds = array_values(array_merge($selectedCategoryIds, $coverageLane['category_ids']));
        $selectedMasterIds = array_values(array_merge($selectedMasterIds, $coverageLane['master_ids']));

        $discoveryTarget = $coverageLane['distinct_topic_count'] < 2
            ? min(self::SMART_DISCOVERY_FALLBACK_LIMIT, self::SMART_PREMIUM_COVERAGE_TARGET - $coverageLane['question_count'])
            : 0;

        $discoveryLane = $this->buildDiscoveryLane(
            $user,
            $discovery,
            $discoveryTarget,
            $subjectId,
            $selectedQuestionIds
        );
        $selectedQuestionIds = array_values(array_merge($selectedQuestionIds, $discoveryLane['question_ids']));
        $selectedCategoryIds = array_values(array_merge($selectedCategoryIds, $discoveryLane['category_ids']));
        $selectedMasterIds = array_values(array_merge($selectedMasterIds, $discoveryLane['master_ids']));

        $remaining = self::SMART_PREMIUM_TOTAL - count($selectedQuestionIds);
        if ($remaining > 0) {
            $weakBackfill = $this->buildWeakLane(
                $user,
                $weakMasters->take(4)->values(),
                $remaining,
                $heroTopicId,
                $selectedQuestionIds,
                false
            );
            $selectedQuestionIds = array_values(array_merge($selectedQuestionIds, $weakBackfill['question_ids']));
            $selectedCategoryIds = array_values(array_merge($selectedCategoryIds, $weakBackfill['category_ids']));
            $selectedMasterIds = array_values(array_merge($selectedMasterIds, $weakBackfill['master_ids']));
            $weakLane['question_ids'] = array_values(array_merge($weakLane['question_ids'], $weakBackfill['question_ids']));
            $weakLane['category_ids'] = array_values(array_unique(array_merge($weakLane['category_ids'], $weakBackfill['category_ids'])));
            $weakLane['master_ids'] = array_values(array_unique(array_merge($weakLane['master_ids'], $weakBackfill['master_ids'])));
            $weakLane['question_count'] += $weakBackfill['question_count'];
        }

        return $this->smartPayloadResponse(
            $user,
            $subjectId,
            'smart_improvement',
            'normal',
            'Focused mix of weak and stale topics.',
            '~20 min | 20 questions',
            'Start Practice',
            array_slice($selectedQuestionIds, 0, self::SMART_PREMIUM_TOTAL),
            $selectedCategoryIds,
            $selectedMasterIds,
            $heroTopicId,
            $weakLane,
            $coverageLane,
            $discoveryLane
        );
    }

    protected function buildWeakOnlySmartSet(
        User $user,
        ?int $subjectId,
        Collection $weakMasters,
        int $heroTopicId,
        string $variant,
        int $targetQuestions,
        int $maxMasters,
        string $description,
        string $metaLabel
    ): array {
        $weakLane = $this->buildWeakLane(
            $user,
            $weakMasters->take($maxMasters)->values(),
            $targetQuestions,
            $heroTopicId,
            []
        );

        return $this->smartPayloadResponse(
            $user,
            $subjectId,
            $variant,
            $variant === 'practice_strengthen' ? 'low' : 'normal',
            $description,
            $metaLabel,
            'Start Practice',
            $weakLane['question_ids'],
            $weakLane['category_ids'],
            $weakLane['master_ids'],
            $heroTopicId,
            $weakLane,
            ['topics' => [], 'category_ids' => [], 'master_ids' => [], 'question_count' => 0, 'distinct_topic_count' => 0],
            ['topics' => [], 'category_ids' => [], 'master_ids' => [], 'question_count' => 0, 'distinct_topic_count' => 0]
        );
    }

    protected function buildKeepSharpSet(
        User $user,
        ?int $subjectId,
        Collection $coverage,
        Collection $discovery
    ): array {
        $selectedQuestionIds = [];
        $selectedCategoryIds = [];
        $selectedMasterIds = [];

        $coverageLane = $this->buildCoverageLane(
            $user,
            $coverage,
            self::KEEP_SHARP_COVERAGE_TARGET,
            $subjectId,
            $selectedQuestionIds,
            self::KEEP_SHARP_COVERAGE_PER_TOPIC_CAP
        );
        $selectedQuestionIds = array_values(array_merge($selectedQuestionIds, $coverageLane['question_ids']));
        $selectedCategoryIds = array_values(array_merge($selectedCategoryIds, $coverageLane['category_ids']));
        $selectedMasterIds = array_values(array_merge($selectedMasterIds, $coverageLane['master_ids']));

        $discoveryLane = $this->buildDiscoveryLane(
            $user,
            $discovery,
            self::KEEP_SHARP_DISCOVERY_TARGET,
            $subjectId,
            $selectedQuestionIds
        );
        $selectedQuestionIds = array_values(array_merge($selectedQuestionIds, $discoveryLane['question_ids']));
        $selectedCategoryIds = array_values(array_merge($selectedCategoryIds, $discoveryLane['category_ids']));
        $selectedMasterIds = array_values(array_merge($selectedMasterIds, $discoveryLane['master_ids']));

        return $this->smartPayloadResponse(
            $user,
            $subjectId,
            'keep_sharp',
            'normal',
            'Practice to stay sharp across recent topics.',
            '~20 min | 20 questions',
            'Start Practice',
            array_slice($selectedQuestionIds, 0, self::KEEP_SHARP_TOTAL),
            $selectedCategoryIds,
            $selectedMasterIds,
            0,
            ['topics' => [], 'category_ids' => [], 'master_ids' => [], 'question_count' => 0, 'distinct_topic_count' => 0],
            $coverageLane,
            $discoveryLane
        );
    }

    protected function smartPayloadResponse(
        User $user,
        ?int $subjectId,
        string $variant,
        string $confidenceLevel,
        string $description,
        string $metaLabel,
        string $cta,
        array $questionIds,
        array $categoryIds,
        array $masterIds,
        int $heroTopicId,
        array $weakLane,
        array $coverageLane,
        array $discoveryLane
    ): array {
        $questionIds = array_values(array_unique(array_map('intval', $questionIds)));
        $categoryIds = array_values(array_unique(array_map('intval', $categoryIds)));
        $masterIds = array_values(array_unique(array_map('intval', $masterIds)));
        $weakTopicIds = array_values(array_unique(array_map(
            fn (array $topic) => (int) ($topic['master_topic_id'] ?? 0),
            $weakLane['topics'] ?? []
        )));
        $coverageTopicIds = array_values(array_unique(array_map(
            fn (array $topic) => (int) ($topic['master_topic_id'] ?? 0),
            $coverageLane['topics'] ?? []
        )));
        $discoveryTopicIds = array_values(array_unique(array_map(
            fn (array $topic) => (int) ($topic['master_topic_id'] ?? 0),
            $discoveryLane['topics'] ?? []
        )));
        $smartMeta = [
            'variant' => $variant,
            'confidence_level' => $confidenceLevel,
            'description' => $description,
            'display_meta' => $metaLabel,
            'cta' => $cta,
            'total_questions' => count($questionIds),
            'weak_question_count' => (int) ($weakLane['question_count'] ?? 0),
            'weak_topic_count' => count($weakTopicIds),
            'weak_topic_ids' => $weakTopicIds,
            'coverage_question_count' => (int) ($coverageLane['question_count'] ?? 0),
            'coverage_topic_count' => count($coverageTopicIds),
            'coverage_topic_ids' => $coverageTopicIds,
            'discovery_question_count' => (int) ($discoveryLane['question_count'] ?? 0),
            'discovery_topic_count' => count($discoveryTopicIds),
            'discovery_topic_ids' => $discoveryTopicIds,
            'hero_topic_id' => $heroTopicId ?: null,
            'hero_topic_name' => $heroTopicId > 0
                ? ($this->weakMasterRows($user, $subjectId)->firstWhere('taxonomy_master_topic_id', $heroTopicId)?->masterTopic?->name)
                : null,
            'hero_anchor_final_rank' => $heroTopicId > 0
                ? (float) ($this->weakMasterRows($user, $subjectId)->firstWhere('taxonomy_master_topic_id', $heroTopicId)?->weakness_index ?? 0)
                : null,
            'lane_breakdown_label' => trim(collect([
                ($weakLane['question_count'] ?? 0) > 0 ? (($weakLane['question_count'] ?? 0).' weak') : null,
                ($coverageLane['question_count'] ?? 0) > 0 ? (($coverageLane['question_count'] ?? 0).' coverage') : null,
                ($discoveryLane['question_count'] ?? 0) > 0 ? (($discoveryLane['question_count'] ?? 0).' discovery') : null,
            ])->filter()->implode(' | ')),
        ];

        return [
            'variant' => $variant,
            'confidence_level' => $confidenceLevel,
            'description' => $description,
            'meta' => $metaLabel,
            'cta' => $cta,
            'payload' => empty($questionIds) ? null : [
                'exam_id' => $this->resolveExamId($user, $subjectId),
                'subject_id' => $subjectId,
                'topic_id' => null,
                'mode' => $variant === 'smart_improvement' || $variant === 'keep_sharp'
                    ? 'mentor_full_improvement'
                    : 'mentor_trial_weak_topics',
                'question_count' => count($questionIds),
                'difficulty' => null,
                'timed' => false,
                'language' => $user->preferred_language ?: 'english',
                'explanation_mode' => 'smart',
                'taxonomy_question_ids' => array_values(array_unique($questionIds)),
                'taxonomy_category_topic_ids' => $categoryIds,
                'taxonomy_master_topic_ids' => $masterIds,
                'mentor' => [
                    'kind' => $variant,
                    'coverage_topics' => $coverageLane['topics'] ?? [],
                    'weak_topics' => $weakLane['topics'] ?? [],
                    'discovery_topics' => $discoveryLane['topics'] ?? [],
                ],
                'smart_practice' => $smartMeta,
            ],
            'coverage_topics' => $coverageLane['topics'] ?? [],
            'weak_topics' => $weakLane['topics'] ?? [],
            'discovery_topics' => $discoveryLane['topics'] ?? [],
        ];
    }

    protected function buildWeakLane(
        User $user,
        Collection $masters,
        int $targetQuestions,
        int $heroTopicId,
        array $excludeQuestionIds = [],
        bool $enforceHeroFloor = true
    ): array {
        $masterTopicIds = $masters
            ->pluck('taxonomy_master_topic_id')
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $recentPracticeQuestionIds = $this->recentCompletedPracticeQuestionIds($user, $masterTopicIds);

        $primary = $this->buildWeakLaneAttempt(
            $user,
            $masters,
            $targetQuestions,
            $heroTopicId,
            array_values(array_unique(array_merge($excludeQuestionIds, $recentPracticeQuestionIds))),
            $enforceHeroFloor
        );

        if ($primary['question_count'] >= $targetQuestions || empty($recentPracticeQuestionIds)) {
            return $primary;
        }

        $fallback = $this->buildWeakLaneAttempt(
            $user,
            $masters,
            $targetQuestions,
            $heroTopicId,
            $excludeQuestionIds,
            $enforceHeroFloor
        );

        return $this->mergeWeakLaneResults($user, $primary, $fallback, $targetQuestions);
    }

    protected function buildWeakLaneAttempt(
        User $user,
        Collection $masters,
        int $targetQuestions,
        int $heroTopicId,
        array $excludeQuestionIds = [],
        bool $enforceHeroFloor = true
    ): array {
        $masters = $masters
            ->filter(fn (TaxonomyUserMasterTopicWeakness $row) => count($this->questionIdsForMaster($user, (int) $row->taxonomy_master_topic_id, max(1, $targetQuestions), $excludeQuestionIds)) > 0)
            ->values();

        if ($masters->isEmpty() || $targetQuestions <= 0) {
            return [
                'topics' => [],
                'question_ids' => [],
                'category_ids' => [],
                'master_ids' => [],
                'question_count' => 0,
                'distinct_topic_count' => 0,
            ];
        }

        $weightedMasters = $masters->map(function (TaxonomyUserMasterTopicWeakness $row) use ($user, $targetQuestions, $excludeQuestionIds) {
            $available = count($this->questionIdsForMaster($user, (int) $row->taxonomy_master_topic_id, max(1, $targetQuestions), $excludeQuestionIds));

            return [
                'row' => $row,
                'master_topic_id' => (int) $row->taxonomy_master_topic_id,
                'weight' => max(0.01, (float) $row->weakness_index),
                'available' => $available,
            ];
        })->filter(fn (array $item) => $item['available'] > 0)->values();

        if ($weightedMasters->isEmpty()) {
            return [
                'topics' => [],
                'question_ids' => [],
                'category_ids' => [],
                'master_ids' => [],
                'question_count' => 0,
                'distinct_topic_count' => 0,
            ];
        }

        $floors = [];
        $heroAvailable = 0;
        foreach ($weightedMasters as $item) {
            $masterId = (int) $item['master_topic_id'];
            $floors[$masterId] = 1;
            if ($masterId === $heroTopicId) {
                $heroAvailable = (int) $item['available'];
            }
        }

        if ($enforceHeroFloor && $heroTopicId > 0 && $heroAvailable >= self::SMART_HERO_MIN_QUESTIONS && $targetQuestions >= self::SMART_HERO_MIN_QUESTIONS) {
            $floors[$heroTopicId] = max($floors[$heroTopicId] ?? 0, self::SMART_HERO_MIN_QUESTIONS);
        }

        $allocations = $this->allocateMasterQuestionSlots($weightedMasters, $targetQuestions, $floors);
        $selectedQuestionIds = [];
        $selectedCategoryIds = [];
        $selectedMasterIds = [];
        $selectedTopics = [];

        foreach ($weightedMasters as $item) {
            $masterId = (int) $item['master_topic_id'];
            $take = (int) ($allocations[$masterId] ?? 0);
            if ($take <= 0) {
                continue;
            }

            $plan = $this->weightedQuestionPlanForMaster($user, $masterId, $take, array_merge($excludeQuestionIds, $selectedQuestionIds));
            if (empty($plan['question_ids'])) {
                continue;
            }

            $selectedQuestionIds = array_values(array_merge($selectedQuestionIds, array_slice($plan['question_ids'], 0, $take)));
            $selectedCategoryIds = array_values(array_unique(array_merge(
                $selectedCategoryIds,
                array_map(fn (array $allocation) => (int) ($allocation['category_topic_id'] ?? 0), $plan['allocations'])
            )));
            $selectedMasterIds[] = $masterId;
            $selectedTopics[] = [
                'master_topic_id' => $masterId,
                'master_topic_name' => $item['row']->masterTopic?->name,
                'subject_name' => $item['row']->subject?->name,
                'final_score' => round((float) $item['row']->weakness_index, 2),
                'question_count' => count($plan['question_ids']),
            ];
        }

        return [
            'topics' => $selectedTopics,
            'question_ids' => array_values(array_slice($selectedQuestionIds, 0, $targetQuestions)),
            'category_ids' => $selectedCategoryIds,
            'master_ids' => array_values(array_unique($selectedMasterIds)),
            'question_count' => min($targetQuestions, count($selectedQuestionIds)),
            'distinct_topic_count' => count($selectedTopics),
        ];
    }

    protected function buildCoverageLane(
        User $user,
        Collection $coverageTopics,
        int $targetQuestions,
        ?int $subjectId,
        array $excludeQuestionIds = [],
        int $perTopicCap = 2
    ): array {
        return $this->buildCategoryLane($user, $coverageTopics, $targetQuestions, $subjectId, $excludeQuestionIds, $perTopicCap);
    }

    protected function buildDiscoveryLane(
        User $user,
        Collection $discoveryTopics,
        int $targetQuestions,
        ?int $subjectId,
        array $excludeQuestionIds = []
    ): array {
        return $this->buildCategoryLane(
            $user,
            $discoveryTopics,
            $targetQuestions,
            $subjectId,
            $excludeQuestionIds,
            self::DISCOVERY_PER_TOPIC_CAP
        );
    }

    protected function buildCategoryLane(
        User $user,
        Collection $topics,
        int $targetQuestions,
        ?int $subjectId,
        array $excludeQuestionIds,
        int $perTopicCap
    ): array {
        $categoryIds = $topics
            ->map(fn (array $topic) => (int) ($topic['category_id'] ?? 0))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $recentPracticeQuestionIds = $this->recentCompletedPracticeQuestionIds($user, [], $categoryIds, $subjectId);

        $primary = $this->buildCategoryLaneAttempt(
            $user,
            $topics,
            $targetQuestions,
            $subjectId,
            array_values(array_unique(array_merge($excludeQuestionIds, $recentPracticeQuestionIds))),
            $perTopicCap
        );

        if ($primary['question_count'] >= $targetQuestions || empty($recentPracticeQuestionIds)) {
            return $primary;
        }

        $fallback = $this->buildCategoryLaneAttempt(
            $user,
            $topics,
            $targetQuestions,
            $subjectId,
            $excludeQuestionIds,
            $perTopicCap
        );

        return $this->mergeCategoryLaneResults($user, $primary, $fallback, $targetQuestions);
    }

    protected function buildCategoryLaneAttempt(
        User $user,
        Collection $topics,
        int $targetQuestions,
        ?int $subjectId,
        array $excludeQuestionIds,
        int $perTopicCap
    ): array {
        if ($topics->isEmpty() || $targetQuestions <= 0) {
            return [
                'topics' => [],
                'question_ids' => [],
                'category_ids' => [],
                'master_ids' => [],
                'question_count' => 0,
                'distinct_topic_count' => 0,
            ];
        }

        $eligible = $topics
            ->map(function (array $topic) use ($user, $subjectId, $excludeQuestionIds) {
                $categoryId = (int) ($topic['category_id'] ?? 0);
                $available = count(app(TaxonomyCoverageGapService::class)->questionIdsForCategoryIds(
                    $user,
                    [$categoryId],
                    10,
                    $subjectId,
                    $excludeQuestionIds
                ));

                return [
                    'topic' => $topic,
                    'category_id' => $categoryId,
                    'available' => $available,
                ];
            })
            ->filter(fn (array $item) => $item['category_id'] > 0 && $item['available'] > 0)
            ->values();

        if ($eligible->isEmpty()) {
            return [
                'topics' => [],
                'question_ids' => [],
                'category_ids' => [],
                'master_ids' => [],
                'question_count' => 0,
                'distinct_topic_count' => 0,
            ];
        }

        $selectedQuestionIds = [];
        $selectedCategoryIds = [];
        $selectedMasterIds = [];
        $selectedTopics = [];
        $allocations = [];

        foreach ($eligible as $item) {
            if (count($selectedQuestionIds) >= $targetQuestions) {
                break;
            }

            $categoryId = (int) $item['category_id'];
            $picked = app(TaxonomyCoverageGapService::class)->questionIdsForCategoryIds(
                $user,
                [$categoryId],
                1,
                $subjectId,
                array_merge($excludeQuestionIds, $selectedQuestionIds)
            );
            if (empty($picked)) {
                continue;
            }

            $selectedQuestionIds[] = (int) $picked[0];
            $selectedCategoryIds[] = $categoryId;
            $selectedMasterIds[] = (int) ($item['topic']['master_topic_id'] ?? 0);
            $selectedTopics[$categoryId] = [
                'category_id' => $categoryId,
                'category_name' => $item['topic']['category_name'] ?? 'Category',
                'master_topic_id' => (int) ($item['topic']['master_topic_id'] ?? 0),
                'master_topic_name' => $item['topic']['master_topic_name'] ?? null,
                'subject_name' => $item['topic']['subject_name'] ?? null,
                'final_score' => round((float) ($item['topic']['final_score'] ?? 0), 4),
                'question_count' => 1,
            ];
            $allocations[$categoryId] = 1;
        }

        while (count($selectedQuestionIds) < $targetQuestions) {
            $next = $eligible
                ->filter(function (array $item) use ($allocations, $perTopicCap) {
                    return (int) ($allocations[(int) $item['category_id']] ?? 0) < $perTopicCap;
                })
                ->sortByDesc(fn (array $item) => [$item['topic']['final_score'] ?? 0, $item['available']])
                ->first();

            if (! $next) {
                break;
            }

            $categoryId = (int) $next['category_id'];
            $picked = app(TaxonomyCoverageGapService::class)->questionIdsForCategoryIds(
                $user,
                [$categoryId],
                1,
                $subjectId,
                array_merge($excludeQuestionIds, $selectedQuestionIds)
            );
            if (empty($picked)) {
                $allocations[$categoryId] = $perTopicCap;
                continue;
            }

            $selectedQuestionIds[] = (int) $picked[0];
            $allocations[$categoryId] = (int) ($allocations[$categoryId] ?? 0) + 1;
            $selectedTopics[$categoryId]['question_count'] = (int) ($selectedTopics[$categoryId]['question_count'] ?? 0) + 1;
        }

        return [
            'topics' => array_values($selectedTopics),
            'question_ids' => array_values($selectedQuestionIds),
            'category_ids' => array_values(array_unique($selectedCategoryIds)),
            'master_ids' => array_values(array_unique(array_filter($selectedMasterIds))),
            'question_count' => count($selectedQuestionIds),
            'distinct_topic_count' => count($selectedTopics),
        ];
    }

    protected function allocateMasterQuestionSlots(Collection $masters, int $target, array $floors = []): array
    {
        $allocations = [];
        $availableByMaster = [];
        $weights = [];
        $totalWeight = max(0.01, (float) $masters->sum('weight'));

        foreach ($masters as $master) {
            $masterId = (int) $master['master_topic_id'];
            $availableByMaster[$masterId] = (int) $master['available'];
            $weights[$masterId] = (float) $master['weight'];
            $allocations[$masterId] = min($availableByMaster[$masterId], max(0, (int) ($floors[$masterId] ?? 0)));
        }

        $assigned = array_sum($allocations);

        if ($assigned > $target) {
            $ordered = $masters->sortBy(fn (array $master) => [$master['weight'], $master['available']])->values();
            foreach ($ordered as $master) {
                $masterId = (int) $master['master_topic_id'];
                while ($assigned > $target && ($allocations[$masterId] ?? 0) > 0) {
                    $allocations[$masterId]--;
                    $assigned--;
                }
                if ($assigned <= $target) {
                    break;
                }
            }
        }

        while ($assigned < $target) {
            $fractional = $masters
                ->map(function (array $master) use ($allocations, $availableByMaster, $weights, $totalWeight, $target) {
                    $masterId = (int) $master['master_topic_id'];
                    if (($allocations[$masterId] ?? 0) >= ($availableByMaster[$masterId] ?? 0)) {
                        return null;
                    }

                    $ideal = ($weights[$masterId] / $totalWeight) * $target;

                    return [
                        'master_topic_id' => $masterId,
                        'fractional' => $ideal - ($allocations[$masterId] ?? 0),
                        'weight' => $weights[$masterId],
                    ];
                })
                ->filter()
                ->sortByDesc(fn (array $item) => [$item['fractional'], $item['weight']])
                ->values();

            $next = $fractional->first();
            if (! $next) {
                break;
            }

            $masterId = (int) $next['master_topic_id'];
            $allocations[$masterId] = ($allocations[$masterId] ?? 0) + 1;
            $assigned++;
        }

        return $allocations;
    }

    protected function isLowConfidenceWeakProfile(User $user, ?int $subjectId, Collection $weakMasters): bool
    {
        $masters = $weakMasters->when($subjectId, fn ($rows) => $rows->where('taxonomy_subject_id', $subjectId))->take(3)->values();
        if ($masters->isEmpty()) {
            return false;
        }

        $topMasterQuestions = $this->masterEvidenceQuestionCount($user, (int) $masters->first()->taxonomy_master_topic_id);
        if ($topMasterQuestions < 10) {
            return true;
        }

        return $masters->count() >= 3
            && $masters->every(fn (TaxonomyUserMasterTopicWeakness $row) => $this->masterEvidenceQuestionCount($user, (int) $row->taxonomy_master_topic_id) < 5);
    }

    protected function masterEvidenceQuestionCount(User $user, int $masterTopicId): int
    {
        return (int) TaxonomyUserCategoryGlobalWeakness::query()
            ->where('user_id', $user->id)
            ->whereHas('categoryTopic', fn ($query) => $query->where('taxonomy_master_topic_id', $masterTopicId))
            ->sum('total_questions_seen');
    }

    protected function weakMasterRows(User $user, ?int $subjectId = null): Collection
    {
        $resolvedExamId = $subjectId ? 0 : $this->resolveExamId($user);
        $cacheKey = implode('|', [
            $user->id,
            $subjectId ?: 'all',
            $resolvedExamId > 0 ? $resolvedExamId : 'default',
        ]);

        if (array_key_exists($cacheKey, $this->weakMasterRowsCache)) {
            return $this->weakMasterRowsCache[$cacheKey];
        }

        return $this->weakMasterRowsCache[$cacheKey] = TaxonomyUserMasterTopicWeakness::query()
            ->with(['masterTopic.subject', 'subject'])
            ->where('user_id', $user->id)
            ->when($subjectId, fn ($query) => $query->where('taxonomy_subject_id', $subjectId))
            ->when(
                ! $subjectId && $resolvedExamId > 0,
                fn ($query) => $query->whereHas('masterTopic.subject', fn ($subjectQuery) => $subjectQuery->where('taxonomy_exam_id', $resolvedExamId))
            )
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
        $weighted = $this->weightedQuestionPlanForMasterWithPracticeCooldown($user, $row->taxonomy_master_topic_id, $limit);
        $questionIds = $weighted['question_ids'];
        $questionCount = count($questionIds);
        $anchorName = $anchorMaster->masterTopic?->name ?: 'your top weak area';
        $attemptedAt = $recovery['attempted_at'] ?? null;
        $progressContext = $progressContext ?: $this->progressContextForMaster($user, $row, $this->latestTrustedValidationAt($user));

        return [
            'master' => $row,
            'payload' => empty($questionIds) ? null : [
                'exam_id' => $this->resolveExamId($user, $subjectId ?: $row->taxonomy_subject_id),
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

    protected function weightedQuestionPlanForMaster(User $user, int $masterTopicId, int $limit, array $excludeQuestionIds = []): array
    {
        $fallbackIds = $this->questionIdsForMaster($user, $masterTopicId, $limit, $excludeQuestionIds);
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

        $questionPool = $this->questionPoolForMaster($user, $masterTopicId, $excludeQuestionIds)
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

    protected function weightedQuestionPlanForMasterWithPracticeCooldown(User $user, int $masterTopicId, int $limit, array $excludeQuestionIds = []): array
    {
        $recentPracticeQuestionIds = $this->recentCompletedPracticeQuestionIds($user, [$masterTopicId]);

        $primary = $this->weightedQuestionPlanForMaster(
            $user,
            $masterTopicId,
            $limit,
            array_values(array_unique(array_merge($excludeQuestionIds, $recentPracticeQuestionIds)))
        );

        if (count($primary['question_ids'] ?? []) >= $limit || empty($recentPracticeQuestionIds)) {
            return $primary;
        }

        $fallback = $this->weightedQuestionPlanForMaster($user, $masterTopicId, $limit, $excludeQuestionIds);

        return $this->mergeWeightedPlans($primary, $fallback, $limit);
    }

    protected function questionIdsForMasterWithPracticeCooldown(User $user, int $masterTopicId, int $limit, array $excludeQuestionIds = []): array
    {
        $recentPracticeQuestionIds = $this->recentCompletedPracticeQuestionIds($user, [$masterTopicId]);

        $primary = $this->questionIdsForMaster(
            $user,
            $masterTopicId,
            $limit,
            array_values(array_unique(array_merge($excludeQuestionIds, $recentPracticeQuestionIds)))
        );

        if (count($primary) >= $limit || empty($recentPracticeQuestionIds)) {
            return $primary;
        }

        $fallback = $this->questionIdsForMaster($user, $masterTopicId, $limit, $excludeQuestionIds);

        return $this->mergeOrderedQuestionIds($primary, $fallback, $limit);
    }

    protected function questionIdsForMaster(User $user, int $masterTopicId, int $limit, array $excludeQuestionIds = []): array
    {
        return $this->questionPoolForMaster($user, $masterTopicId, $excludeQuestionIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->take($limit)
            ->values()
            ->all();
    }

    protected function questionPoolForMaster(User $user, int $masterTopicId, array $excludeQuestionIds = []): Collection
    {
        $excludeKey = empty($excludeQuestionIds)
            ? 'none'
            : md5(json_encode(array_values(array_map('intval', $excludeQuestionIds))));
        $cacheKey = $user->id.'|'.$masterTopicId.'|'.$excludeKey;

        if (array_key_exists($cacheKey, $this->questionPoolCache)) {
            return $this->questionPoolCache[$cacheKey];
        }

        return $this->questionPoolCache[$cacheKey] = DB::table('taxonomy_questions as tq')
            ->join('taxonomy_category_topics as tct', 'tct.id', '=', 'tq.taxonomy_category_topic_id')
            ->leftJoinSub(
                DB::table('taxonomy_mock_attempt_answers as tmaa')
                    ->join('taxonomy_mock_attempts as tma', 'tma.id', '=', 'tmaa.taxonomy_mock_attempt_id')
                    ->selectRaw('tmaa.taxonomy_question_id, COUNT(tmaa.id) as seen_count, MAX(tma.submitted_at) as last_seen_at')
                    ->where('tma.user_id', $user->id)
                    ->where('tma.status', 'submitted')
                    ->whereNotNull('tma.submitted_at')
                    ->groupBy('tmaa.taxonomy_question_id'),
                'seen',
                'seen.taxonomy_question_id',
                '=',
                'tq.id'
            )
            ->leftJoinSub(
                DB::table('taxonomy_practice_session_questions as tpsq')
                    ->join('taxonomy_practice_sessions as tps', 'tps.id', '=', 'tpsq.taxonomy_practice_session_id')
                    ->selectRaw('tpsq.taxonomy_question_id, COUNT(tpsq.id) as practice_seen_count, MAX(tps.completed_at) as last_seen_at')
                    ->where('tps.user_id', $user->id)
                    ->where('tps.status', 'completed')
                    ->whereNotNull('tps.completed_at')
                    ->groupBy('tpsq.taxonomy_question_id'),
                'practice_seen',
                'practice_seen.taxonomy_question_id',
                '=',
                'tq.id'
            )
            ->where('tct.taxonomy_master_topic_id', $masterTopicId)
            ->when(! empty($excludeQuestionIds), fn ($query) => $query->whereNotIn('tq.id', array_values(array_map('intval', $excludeQuestionIds))))
            ->where('tq.is_active', true)
            ->selectRaw("tq.id, tq.taxonomy_category_topic_id, COALESCE(seen.seen_count, 0) + COALESCE(practice_seen.practice_seen_count, 0) as seen_count, CASE
                WHEN seen.last_seen_at IS NULL AND practice_seen.last_seen_at IS NULL THEN NULL
                WHEN COALESCE(seen.last_seen_at, '1970-01-01 00:00:00') >= COALESCE(practice_seen.last_seen_at, '1970-01-01 00:00:00')
                    THEN seen.last_seen_at
                ELSE practice_seen.last_seen_at
            END as last_seen_at")
            ->orderByRaw("CASE WHEN seen.last_seen_at IS NULL AND practice_seen.last_seen_at IS NULL THEN 0 ELSE 1 END")
            ->orderByRaw('COALESCE(seen.seen_count, 0) + COALESCE(practice_seen.practice_seen_count, 0)')
            ->orderBy('last_seen_at')
            ->orderBy('tq.id')
            ->get()
            ->values();
    }

    protected function recentCompletedPracticeQuestionIds(
        User $user,
        array $masterTopicIds = [],
        array $categoryTopicIds = [],
        ?int $subjectId = null
    ): array {
        $masterTopicIds = array_values(array_unique(array_map('intval', array_filter($masterTopicIds))));
        $categoryTopicIds = array_values(array_unique(array_map('intval', array_filter($categoryTopicIds))));
        $cacheKey = implode('|', [
            $user->id,
            $subjectId ?: 'all',
            empty($masterTopicIds) ? 'masters:none' : 'masters:'.implode(',', $masterTopicIds),
            empty($categoryTopicIds) ? 'categories:none' : 'categories:'.implode(',', $categoryTopicIds),
        ]);

        if (array_key_exists($cacheKey, $this->recentCompletedPracticeQuestionIdsCache)) {
            return $this->recentCompletedPracticeQuestionIdsCache[$cacheKey];
        }

        $cutoff = now()->subDays(self::RECENT_REPEAT_COOLDOWN_DAYS);

        return $this->recentCompletedPracticeQuestionIdsCache[$cacheKey] = DB::table('taxonomy_practice_session_questions as tpsq')
            ->join('taxonomy_practice_sessions as tps', 'tps.id', '=', 'tpsq.taxonomy_practice_session_id')
            ->join('taxonomy_questions as tq', 'tq.id', '=', 'tpsq.taxonomy_question_id')
            ->join('taxonomy_category_topics as tct', 'tct.id', '=', 'tq.taxonomy_category_topic_id')
            ->join('taxonomy_master_topics as tmt', 'tmt.id', '=', 'tct.taxonomy_master_topic_id')
            ->where('tps.user_id', $user->id)
            ->where('tps.status', 'completed')
            ->whereNotNull('tps.completed_at')
            ->where('tps.completed_at', '>=', $cutoff)
            ->when($subjectId, fn ($query) => $query->where('tmt.taxonomy_subject_id', $subjectId))
            ->when(! empty($masterTopicIds), fn ($query) => $query->whereIn('tct.taxonomy_master_topic_id', $masterTopicIds))
            ->when(! empty($categoryTopicIds), fn ($query) => $query->whereIn('tq.taxonomy_category_topic_id', $categoryTopicIds))
            ->distinct()
            ->pluck('tpsq.taxonomy_question_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    protected function mergeWeightedPlans(array $primary, array $fallback, int $limit): array
    {
        $questionIds = $this->mergeOrderedQuestionIds(
            $primary['question_ids'] ?? [],
            $fallback['question_ids'] ?? [],
            $limit
        );

        if (empty($questionIds)) {
            return [
                'question_ids' => [],
                'allocations' => [],
            ];
        }

        $metadata = collect(array_merge($primary['allocations'] ?? [], $fallback['allocations'] ?? []))
            ->filter(fn (array $allocation) => (int) ($allocation['category_topic_id'] ?? 0) > 0)
            ->keyBy(fn (array $allocation) => (int) $allocation['category_topic_id']);
        $questionCategoryIds = TaxonomyQuestion::query()
            ->whereIn('id', $questionIds)
            ->pluck('taxonomy_category_topic_id', 'id')
            ->mapWithKeys(fn ($categoryId, $questionId) => [(int) $questionId => (int) $categoryId])
            ->all();

        $allocations = [];
        foreach ($questionIds as $questionId) {
            $categoryId = (int) ($questionCategoryIds[$questionId] ?? 0);
            if ($categoryId <= 0) {
                continue;
            }

            if (! isset($allocations[$categoryId])) {
                $seed = (array) ($metadata->get($categoryId) ?? []);
                $allocations[$categoryId] = [
                    'category_topic_id' => $categoryId,
                    'category_name' => $seed['category_name'] ?? 'Category',
                    'planned_questions' => 0,
                    'final_rank' => round((float) ($seed['final_rank'] ?? 0), 2),
                    'global_weakness' => round((float) ($seed['global_weakness'] ?? 0), 2),
                ];
            }

            $allocations[$categoryId]['planned_questions']++;
        }

        return [
            'question_ids' => $questionIds,
            'allocations' => array_values($allocations),
        ];
    }

    protected function mergeWeakLaneResults(User $user, array $primary, array $fallback, int $targetQuestions): array
    {
        $questionIds = $this->mergeOrderedQuestionIds($primary['question_ids'] ?? [], $fallback['question_ids'] ?? [], $targetQuestions);

        return $this->rebuildWeakLaneResult($user, $questionIds, $primary, $fallback, $targetQuestions);
    }

    protected function rebuildWeakLaneResult(User $user, array $questionIds, array $primary, array $fallback, int $targetQuestions): array
    {
        if (empty($questionIds)) {
            return [
                'topics' => [],
                'question_ids' => [],
                'category_ids' => [],
                'master_ids' => [],
                'question_count' => 0,
                'distinct_topic_count' => 0,
            ];
        }

        $questions = TaxonomyQuestion::query()
            ->with('categoryTopic.masterTopic.subject')
            ->whereIn('id', $questionIds)
            ->get()
            ->keyBy('id');
        $topicSeeds = collect(array_merge($primary['topics'] ?? [], $fallback['topics'] ?? []))
            ->filter(fn (array $topic) => (int) ($topic['master_topic_id'] ?? 0) > 0)
            ->keyBy(fn (array $topic) => (int) $topic['master_topic_id']);
        $topics = [];
        $categoryIds = [];
        $masterIds = [];

        foreach ($questionIds as $questionId) {
            /** @var TaxonomyQuestion|null $question */
            $question = $questions->get($questionId);
            if (! $question) {
                continue;
            }

            $categoryId = (int) $question->taxonomy_category_topic_id;
            $masterId = (int) ($question->categoryTopic?->taxonomy_master_topic_id ?? 0);
            if ($categoryId > 0) {
                $categoryIds[] = $categoryId;
            }
            if ($masterId > 0) {
                $masterIds[] = $masterId;
            }

            if ($masterId <= 0) {
                continue;
            }

            if (! isset($topics[$masterId])) {
                $seed = (array) ($topicSeeds->get($masterId) ?? []);
                $topics[$masterId] = [
                    'master_topic_id' => $masterId,
                    'master_topic_name' => $seed['master_topic_name'] ?? $question->categoryTopic?->masterTopic?->name,
                    'subject_name' => $seed['subject_name'] ?? $question->categoryTopic?->masterTopic?->subject?->name,
                    'final_score' => round((float) ($seed['final_score'] ?? 0), 2),
                    'question_count' => 0,
                ];
            }

            $topics[$masterId]['question_count']++;
        }

        return [
            'topics' => array_values($topics),
            'question_ids' => array_values(array_slice($questionIds, 0, $targetQuestions)),
            'category_ids' => array_values(array_unique($categoryIds)),
            'master_ids' => array_values(array_unique($masterIds)),
            'question_count' => min($targetQuestions, count($questionIds)),
            'distinct_topic_count' => count($topics),
        ];
    }

    protected function mergeCategoryLaneResults(User $user, array $primary, array $fallback, int $targetQuestions): array
    {
        $questionIds = $this->mergeOrderedQuestionIds($primary['question_ids'] ?? [], $fallback['question_ids'] ?? [], $targetQuestions);

        if (empty($questionIds)) {
            return [
                'topics' => [],
                'question_ids' => [],
                'category_ids' => [],
                'master_ids' => [],
                'question_count' => 0,
                'distinct_topic_count' => 0,
            ];
        }

        $questions = TaxonomyQuestion::query()
            ->with('categoryTopic.masterTopic.subject')
            ->whereIn('id', $questionIds)
            ->get()
            ->keyBy('id');
        $topicSeeds = collect(array_merge($primary['topics'] ?? [], $fallback['topics'] ?? []))
            ->filter(fn (array $topic) => (int) ($topic['category_id'] ?? 0) > 0)
            ->keyBy(fn (array $topic) => (int) $topic['category_id']);
        $topics = [];
        $categoryIds = [];
        $masterIds = [];

        foreach ($questionIds as $questionId) {
            /** @var TaxonomyQuestion|null $question */
            $question = $questions->get($questionId);
            if (! $question) {
                continue;
            }

            $categoryId = (int) $question->taxonomy_category_topic_id;
            $masterId = (int) ($question->categoryTopic?->taxonomy_master_topic_id ?? 0);
            if ($categoryId > 0) {
                $categoryIds[] = $categoryId;
            }
            if ($masterId > 0) {
                $masterIds[] = $masterId;
            }

            if ($categoryId <= 0) {
                continue;
            }

            if (! isset($topics[$categoryId])) {
                $seed = (array) ($topicSeeds->get($categoryId) ?? []);
                $topics[$categoryId] = [
                    'category_id' => $categoryId,
                    'category_name' => $seed['category_name'] ?? $question->categoryTopic?->name ?? 'Category',
                    'master_topic_id' => $seed['master_topic_id'] ?? $masterId,
                    'master_topic_name' => $seed['master_topic_name'] ?? $question->categoryTopic?->masterTopic?->name,
                    'subject_name' => $seed['subject_name'] ?? $question->categoryTopic?->masterTopic?->subject?->name,
                    'final_score' => round((float) ($seed['final_score'] ?? 0), 4),
                    'question_count' => 0,
                ];
            }

            $topics[$categoryId]['question_count']++;
        }

        return [
            'topics' => array_values($topics),
            'question_ids' => array_values(array_slice($questionIds, 0, $targetQuestions)),
            'category_ids' => array_values(array_unique($categoryIds)),
            'master_ids' => array_values(array_unique(array_filter($masterIds))),
            'question_count' => min($targetQuestions, count($questionIds)),
            'distinct_topic_count' => count($topics),
        ];
    }

    protected function mergeOrderedQuestionIds(array $primaryIds, array $fallbackIds, int $limit): array
    {
        return collect(array_merge($primaryIds, $fallbackIds))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->take(max(0, $limit))
            ->values()
            ->all();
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
            ->whereIn('mode', $this->recoverySessionModes())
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
            ->whereIn('mode', $this->recoverySessionModes())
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

    protected function recoverySessionModes(): array
    {
        return ['mentor_weak_topic', 'mentor_full_improvement', 'mentor_trial_weak_topics'];
    }

    protected function isSmartPracticeMode(?string $mode): bool
    {
        return in_array((string) $mode, ['mentor_full_improvement', 'mentor_trial_weak_topics'], true);
    }

    protected function smartHeroImpactMetrics(TaxonomyPracticeSession $session): array
    {
        $heroImpact = (array) data_get($session->meta, 'practice_impact.hero_impact', []);

        return [
            'status' => (string) ($heroImpact['status'] ?? 'not_applicable'),
            'question_count' => max(0, (int) ($heroImpact['questions_in_set_for_hero'] ?? 0)),
            'answered_count' => max(0, (int) ($heroImpact['questions_answered_on_hero'] ?? 0)),
            'correct_count' => max(0, (int) ($heroImpact['correct_answers_on_hero'] ?? 0)),
            'accuracy' => max(0.0, (float) ($heroImpact['subset_accuracy'] ?? 0)),
            'avg_time_seconds' => max(0.0, (float) ($heroImpact['subset_avg_time_seconds'] ?? 0)),
            'skip_streak' => max(0, (int) ($heroImpact['subset_skip_streak'] ?? 0)),
        ];
    }

    protected function isQualifiedRecoverySession(TaxonomyPracticeSession $session): bool
    {
        if ($this->isSmartPracticeMode($session->mode)) {
            return $this->smartHeroImpactMetrics($session)['status'] === 'qualified';
        }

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
        if ($this->isSmartPracticeMode($session->mode)) {
            return round($this->smartHeroImpactMetrics($session)['accuracy'], 1);
        }

        $answered = max(1, (int) $session->answered_count);

        return round(((int) $session->correct_count / $answered) * 100, 1);
    }

    protected function sessionAverageAnswerSeconds(TaxonomyPracticeSession $session): float
    {
        if ($this->isSmartPracticeMode($session->mode)) {
            return round($this->smartHeroImpactMetrics($session)['avg_time_seconds'], 2);
        }

        $answered = max(1, (int) $session->answered_count);

        return round(max(0, (int) $session->time_spent_seconds) / $answered, 2);
    }

    protected function maxSkipStreak(TaxonomyPracticeSession $session): int
    {
        if ($this->isSmartPracticeMode($session->mode)) {
            return (int) $this->smartHeroImpactMetrics($session)['skip_streak'];
        }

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

    protected function maxSkipStreakForQuestions(Collection $questions): int
    {
        $max = 0;
        $current = 0;

        foreach ($questions->sortBy('position') as $question) {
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
            ->whereIn('mode', $this->recoverySessionModes())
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
            ->whereIn('mode', $this->recoverySessionModes())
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
        $questionCount = $this->isSmartPracticeMode($session->mode)
            ? max(1, (int) $this->smartHeroImpactMetrics($session)['question_count'])
            : max(1, (int) $session->question_count);
        $answeredCount = $this->isSmartPracticeMode($session->mode)
            ? max(0, (int) $this->smartHeroImpactMetrics($session)['answered_count'])
            : max(0, (int) $session->answered_count);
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
        $snapshot = (float) data_get(
            $session->meta,
            'mentor.anchor_final_rank',
            data_get(
                $session->meta,
                'smart_practice.hero_anchor_final_rank',
                data_get($session->meta, 'mentor.final_rank', $row->weakness_index)
            )
        );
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

    protected function resolveExamId(User $user, ?int $subjectId = null): int
    {
        $subjectExamId = $subjectId
            ? (int) (TaxonomySubject::query()->whereKey($subjectId)->value('taxonomy_exam_id') ?? 0)
            : 0;

        if ($subjectExamId > 0) {
            return $subjectExamId;
        }

        return (int) (app(ExamCatalogBridgeService::class)->resolveTaxonomyExamId($user->selected_exam_id) ?? 1);
    }
}
