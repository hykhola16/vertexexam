<?php

namespace App\Services;

use App\Models\PlanAccessRule;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockAttempt;
use App\Models\User;
use App\Support\PlanType;
use Carbon\Carbon;
use Illuminate\Support\Str;

class PlanService
{
    protected const TRIAL_MOCK_LIMITS = [
        'full' => 2,
        'pyq' => 2,
        'subject' => 3,
        'topic' => 6,
    ];

    protected const TRIAL_SAME_SUBJECT_SECTIONAL_LIMIT = 3;

    protected const RULE_GUARDED_PRACTICE_MODES = [
        'subject',
        'topic',
        'weak_subject',
        'mixed',
        'timed',
        'pyq',
    ];

    protected const MENTOR_PRACTICE_MODES = [
        'mentor_weak_topic',
        'mentor_full_improvement',
        'mentor_trial_weak_topics',
        'coverage_gap',
        'discovery',
    ];

    protected const DEFAULT_RULES = [
        PlanType::TRIAL => [
            'daily_mock_limit' => 1,
            'weekly_mock_limit' => 7,
            'daily_random_practice_limit' => 0,
            'daily_subject_practice_limit' => 25,
            'hard_only' => true,
            'ai_enabled' => true,
            'allowed_modes' => ['subject', 'mixed', 'timed', 'pyq'],
            'ui_copy' => ['banner' => 'Trial unlocks real hard questions for 2 days.'],
        ],
        PlanType::FREE => [
            'daily_mock_limit' => 0,
            'weekly_mock_limit' => 1,
            'daily_random_practice_limit' => 10,
            'daily_subject_practice_limit' => 0,
            'hard_only' => false,
            'ai_enabled' => false,
            'allowed_modes' => ['mixed'],
            'ui_copy' => ['banner' => 'Free mode gives 10 daily random questions and one weekly mock.'],
        ],
        PlanType::PREMIUM => [
            'daily_mock_limit' => 20,
            'weekly_mock_limit' => 100,
            'daily_random_practice_limit' => 250,
            'daily_subject_practice_limit' => 250,
            'hard_only' => false,
            'ai_enabled' => true,
            'allowed_modes' => ['subject', 'topic', 'weak_subject', 'mixed', 'timed', 'pyq'],
            'ui_copy' => ['banner' => 'Premium unlocks full AI mentor, revision engine and analytics depth.'],
        ],
    ];

    public function syncUserPlan(User $user): string
    {
        if ($user->premium_ends_at && $user->premium_ends_at->isFuture()) {
            $user->forceFill(['plan_type' => PlanType::PREMIUM])->save();

            return PlanType::PREMIUM;
        }

        if ($user->trial_ends_at && $user->trial_ends_at->isPast()) {
            if ($user->plan_type !== PlanType::FREE) {
                $user->forceFill(['plan_type' => PlanType::FREE])->save();
            }

            return PlanType::FREE;
        }

        if ($user->plan_type === PlanType::TRIAL && ! $user->trial_ends_at) {
            $user->forceFill([
                'trial_started_at' => now(),
                'trial_ends_at' => now()->addDays(2),
            ])->save();
        }

        return $user->plan_type ?: PlanType::TRIAL;
    }

    public function ruleFor(User $user): PlanAccessRule
    {
        $planType = $this->syncUserPlan($user);

        return PlanAccessRule::query()->firstOrCreate(
            ['plan_type' => $planType],
            $this->defaultRuleAttributes($planType)
        );
    }

    public function practiceUsage(User $user): array
    {
        $today = Carbon::today();
        $sessions = $user->taxonomyPracticeSessions()
            ->whereDate('created_at', $today)
            ->get();

        return [
            'today_questions' => $sessions->sum('question_count'),
            'subject_questions' => $sessions->groupBy('taxonomy_subject_id')->map->sum('question_count')->toArray(),
        ];
    }

    public function mockUsage(User $user): array
    {
        $now = Carbon::now();

        return [
            'today' => $user->taxonomyMockAttempts()->whereDate('created_at', $now->toDateString())->count(),
            'week' => $user->taxonomyMockAttempts()->whereBetween('created_at', [
                $now->copy()->startOfWeek(),
                $now->copy()->endOfWeek(),
            ])->count(),
        ];
    }

    public function guardPractice(User $user, ?int $subjectId, int $requestedCount, string $mode): array
    {
        $rule = $this->ruleFor($user);
        $usage = $this->practiceUsage($user);
        $plan = $this->syncUserPlan($user);
        $normalizedMode = Str::lower(trim($mode));
        $allowedModes = $this->allowedPracticeModesForPlan($rule, $plan);

        if ($this->isMentorPracticeMode($normalizedMode)) {
            if (! $this->hasUnlockedMentor($user)) {
                return [
                    'allowed' => false,
                    'count' => 0,
                    'difficulty' => null,
                    'message' => $this->mentorUnlockPracticeMessage(),
                ];
            }

            if ($plan === PlanType::FREE) {
                return [
                    'allowed' => false,
                    'count' => 0,
                    'difficulty' => null,
                    'message' => 'Upgrade your plan to access AI Mentor practice.',
                ];
            }
        }

        if ($this->isRuleGuardedPracticeMode($normalizedMode) && ! in_array($normalizedMode, $allowedModes, true)) {
            return [
                'allowed' => false,
                'count' => 0,
                'difficulty' => null,
                'message' => $this->practiceModeBlockedMessage($plan, $allowedModes),
            ];
        }

        if ($plan === PlanType::FREE) {
            $remaining = max(0, $rule->daily_random_practice_limit - $usage['today_questions']);

            return [
                'allowed' => $remaining > 0,
                'count' => min($remaining, $requestedCount, 10),
                'difficulty' => null,
                'message' => $remaining > 0 ? null : 'Daily free practice limit reached.',
            ];
        }

        if ($plan === PlanType::TRIAL) {
            return [
                'allowed' => true,
                'count' => min($requestedCount, 60),
                'difficulty' => $rule->hard_only ? 'hard' : null,
                'message' => null,
            ];
        }

        return [
            'allowed' => true,
            'count' => min($requestedCount, 60),
            'difficulty' => null,
            'message' => null,
        ];
    }

    public function hasUnlockedMentor(User $user): bool
    {
        return $this->mentorUnlockingAttempt($user) !== null;
    }

    public function guardMock(User $user, mixed $mockTest = null): array
    {
        $rule = $this->ruleFor($user);
        $usage = $this->mockUsage($user);
        $plan = $this->syncUserPlan($user);

        if ($plan === PlanType::FREE) {
            if ($mockTest && app(FreeModeExperienceService::class)->appliesTo($user, $plan)) {
                $classification = $this->classifyTrialMock($mockTest);

                if (($classification['kind'] ?? null) !== 'full') {
                    return [
                        'allowed' => false,
                        'message' => 'Free mode currently unlocks only one weekly full mock. Upgrade to access subject, topic, and PYQ tests.',
                    ];
                }
            }

            $remaining = max(0, $rule->weekly_mock_limit - $usage['week']);

            return [
                'allowed' => $remaining > 0,
                'message' => $remaining > 0 ? null : 'Weekly mock limit reached for the free plan.',
            ];
        }

        if ($plan === PlanType::TRIAL) {
            if (! $mockTest) {
                return [
                    'allowed' => true,
                    'message' => null,
                ];
            }

            $classification = $this->classifyTrialMock($mockTest);
            if (($classification['kind'] ?? null) === 'diagnostic') {
                return [
                    'allowed' => true,
                    'message' => null,
                ];
            }

            $kind = $classification['kind'] ?? null;
            if (! $kind || ! array_key_exists($kind, self::TRIAL_MOCK_LIMITS)) {
                return [
                    'allowed' => true,
                    'message' => null,
                ];
            }

            $usageSnapshot = $this->trialMockUsage($user);
            $kindLimit = self::TRIAL_MOCK_LIMITS[$kind];
            $kindUsage = (int) ($usageSnapshot['by_kind'][$kind] ?? 0);

            if ($kindUsage >= $kindLimit) {
                return [
                    'allowed' => false,
                    'message' => $this->trialMockLimitMessage($kind, $kindLimit),
                ];
            }

            $subjectId = $classification['subject_id'] ?? null;
            if (
                in_array($kind, ['subject', 'topic'], true)
                && $subjectId
                && (int) ($usageSnapshot['by_subject'][$subjectId] ?? 0) >= self::TRIAL_SAME_SUBJECT_SECTIONAL_LIMIT
            ) {
                return [
                    'allowed' => false,
                    'message' => sprintf(
                        'Trial limit reached. You can attempt at most %d subject or topic tests from the same subject during your 2-day trial.',
                        self::TRIAL_SAME_SUBJECT_SECTIONAL_LIMIT
                    ),
                ];
            }

            return [
                'allowed' => true,
                'message' => null,
            ];
        }

        return [
            'allowed' => true,
            'message' => null,
        ];
    }

    protected function trialMockUsage(User $user): array
    {
        $startsAt = $user->trial_started_at ?: $user->created_at ?: now()->subDays(2);
        $endsAt = $user->trial_ends_at ?: $startsAt->copy()->addDays(2);

        $attempts = $user->taxonomyMockAttempts()
            ->with('mockTest')
            ->whereBetween('created_at', [$startsAt, $endsAt])
            ->get();

        $byKind = [];
        $bySubject = [];

        foreach ($attempts as $attempt) {
            $classification = $this->classifyTrialMock($attempt->mockTest);
            $kind = $classification['kind'] ?? null;

            if (! $kind || $kind === 'diagnostic' || ! array_key_exists($kind, self::TRIAL_MOCK_LIMITS)) {
                continue;
            }

            $byKind[$kind] = (int) ($byKind[$kind] ?? 0) + 1;

            $subjectId = $classification['subject_id'] ?? null;
            if ($subjectId && in_array($kind, ['subject', 'topic'], true)) {
                $bySubject[$subjectId] = (int) ($bySubject[$subjectId] ?? 0) + 1;
            }
        }

        return [
            'by_kind' => $byKind,
            'by_subject' => $bySubject,
        ];
    }

    protected function classifyTrialMock(mixed $mockTest): array
    {
        if (! $mockTest) {
            return [
                'kind' => null,
                'subject_id' => null,
            ];
        }

        if ($mockTest instanceof TaxonomyMock) {
            $meta = (array) ($mockTest->meta ?? []);
            $generatedType = Str::lower((string) ($mockTest->mock_type ?? $meta['generated_type'] ?? ''));
            $subjectId = ! empty($meta['subject_id']) ? (int) $meta['subject_id'] : null;
            $topicId = ! empty($meta['topic_id']) ? (int) $meta['topic_id'] : null;

            if (($meta['diagnostic'] ?? false) || $generatedType === 'diagnostic') {
                return ['kind' => 'diagnostic', 'subject_id' => $subjectId];
            }

            if (in_array((string) $mockTest->mock_type, ['full', 'expert'], true)) {
                return ['kind' => 'full', 'subject_id' => $subjectId];
            }

            if ($mockTest->mock_type === 'subject' || $generatedType === 'subject') {
                return ['kind' => 'subject', 'subject_id' => $subjectId];
            }

            if ($mockTest->mock_type === 'topic' || $generatedType === 'topic' || $topicId) {
                return ['kind' => 'topic', 'subject_id' => $subjectId];
            }

            return ['kind' => 'subject', 'subject_id' => $subjectId];
        }

        $meta = (array) ($mockTest->meta ?? []);
        $generatedType = Str::lower((string) ($meta['generated_type'] ?? ''));
        $subjectId = ! empty($meta['subject_id']) ? (int) $meta['subject_id'] : null;
        $topicId = ! empty($meta['topic_id']) ? (int) $meta['topic_id'] : null;
        $labels = collect($mockTest->labels ?? [])->map(fn ($label) => Str::lower((string) $label));
        $title = Str::lower((string) $mockTest->title);
        $description = Str::lower((string) ($meta['description'] ?? ''));

        if (($meta['diagnostic'] ?? false) || $generatedType === 'diagnostic') {
            return ['kind' => 'diagnostic', 'subject_id' => $subjectId];
        }

        if (
            $generatedType === 'pyq'
            || $labels->contains(fn ($label) => Str::contains($label, 'pyq'))
            || Str::contains($title, 'pyq')
            || Str::contains($description, 'pyq')
        ) {
            return ['kind' => 'pyq', 'subject_id' => $subjectId];
        }

        if ($mockTest->category === 'full') {
            return ['kind' => 'full', 'subject_id' => $subjectId];
        }

        if ($topicId || $generatedType === 'topic') {
            return ['kind' => 'topic', 'subject_id' => $subjectId];
        }

        if ($subjectId || $generatedType === 'subject' || $mockTest->category === 'sectional') {
            return ['kind' => 'subject', 'subject_id' => $subjectId];
        }

        return [
            'kind' => null,
            'subject_id' => $subjectId,
        ];
    }

    protected function trialMockLimitMessage(string $kind, int $limit): string
    {
        $labels = [
            'full' => 'full mocks',
            'pyq' => 'PYQ tests',
            'subject' => 'subject tests',
            'topic' => 'topic tests',
        ];

        return sprintf(
            'Trial limit reached. You can attempt up to %d %s during your 2-day trial.',
            $limit,
            $labels[$kind] ?? 'tests'
        );
    }

    protected function defaultRuleAttributes(string $planType): array
    {
        return self::DEFAULT_RULES[$planType] ?? self::DEFAULT_RULES[PlanType::TRIAL];
    }

    protected function mentorUnlockingAttempt(User $user): ?TaxonomyMockAttempt
    {
        return TaxonomyMockAttempt::query()
            ->with('mockTest')
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->where('time_spent_seconds', '>=', 600)
            ->whereHas('mockTest', fn ($query) => $query->whereIn('mock_type', ['full', 'expert', 'pyq']))
            ->latest('submitted_at')
            ->latest('id')
            ->first();
    }

    protected function allowedPracticeModesForPlan(PlanAccessRule $rule, string $plan): array
    {
        $configuredModes = is_array($rule->allowed_modes) ? $rule->allowed_modes : [];
        $defaultModes = self::DEFAULT_RULES[$plan]['allowed_modes'] ?? [];

        return collect($configuredModes !== [] ? $configuredModes : $defaultModes)
            ->map(fn ($entry) => Str::lower(trim((string) $entry)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    protected function isRuleGuardedPracticeMode(string $mode): bool
    {
        return in_array($mode, self::RULE_GUARDED_PRACTICE_MODES, true);
    }

    protected function isMentorPracticeMode(string $mode): bool
    {
        return in_array($mode, self::MENTOR_PRACTICE_MODES, true);
    }

    protected function practiceModeBlockedMessage(string $plan, array $allowedModes): string
    {
        if ($plan === PlanType::FREE && $allowedModes === ['mixed']) {
            return 'Free plan currently allows only mixed practice sessions.';
        }

        $allowedList = implode(', ', array_map(
            fn (string $entry) => Str::title(str_replace('_', ' ', $entry)),
            $allowedModes
        ));

        return $allowedList !== ''
            ? 'This practice mode is not available on your current plan. Allowed modes: '.$allowedList.'.'
            : 'This practice mode is not available on your current plan.';
    }

    protected function mentorUnlockPracticeMessage(): string
    {
        return 'Complete 1 Full, Expert, or PYQ mock with at least 10 minutes spent to unlock Mentor.';
    }
}
