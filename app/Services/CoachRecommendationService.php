<?php

namespace App\Services;

use App\Models\MockAttempt;
use App\Models\PlanAccessRule;
use App\Models\User;
use App\Models\UserTopicGlobalWeakness;
use Illuminate\Support\Collection;

class CoachRecommendationService
{
    public function build(User $user, array $context = []): array
    {
        $planService = app(PlanService::class);
        $analyticsService = app(AnalyticsService::class);
        $readinessService = app(ReadinessService::class);
        $revisionService = app(RevisionService::class);

        $plan = (string) ($context['plan'] ?? $planService->syncUserPlan($user));
        /** @var PlanAccessRule $rule */
        $rule = $context['rule'] ?? $planService->ruleFor($user);
        $overview = (array) ($context['overview'] ?? $analyticsService->overview($user));
        $readiness = (array) ($context['readiness'] ?? $readinessService->calculate($user));
        $subjectPerformance = collect($context['subject_performance'] ?? $analyticsService->subjectPerformance($user))->values();
        $revisionQueue = collect($context['revision_queue'] ?? $revisionService->queue($user))->values();
        $trends = (array) ($context['trends'] ?? $analyticsService->trends($user));
        $ongoingSession = $context['ongoing_session'] ?? $user->practiceSessions()->where('status', 'in_progress')->latest()->first();
        $latestSubmittedMock = $context['latest_submitted_mock']
            ?? $user->mockAttempts()->where('status', 'submitted')->latest('submitted_at')->latest('id')->first();
        $weeklyReviewPreview = app(CoachWeeklyReviewService::class)->build($user, [
            'overview' => $overview,
            'readiness' => $readiness,
            'subject_performance' => $subjectPerformance,
            'revision_queue' => $revisionQueue,
            'trends' => $trends,
            'latest_submitted_mock' => $latestSubmittedMock,
        ]);

        $topWeakTopic = $context['top_weak_topic']
            ?? UserTopicGlobalWeakness::query()
                ->with('topic.subject')
                ->where('user_id', $user->id)
                ->when(
                    $user->selected_exam_id,
                    fn ($builder) => $builder->whereHas('topic.subject', fn ($query) => $query->where('exam_id', $user->selected_exam_id))
                )
                ->orderByDesc('final_rank')
                ->orderByDesc('global_weakness')
                ->first();

        $weakestSubject = $subjectPerformance
            ->filter(fn (array $subject) => (int) ($subject['attempts'] ?? 0) > 0)
            ->sortBy('accuracy')
            ->first();

        $signals = $this->buildSignals($user, $plan, $overview, $subjectPerformance, $revisionQueue, $ongoingSession, $latestSubmittedMock, $topWeakTopic);

        if (! $rule->ai_enabled) {
            return $this->disabledPayload($user, $plan, $signals, $weeklyReviewPreview);
        }

        if ($signals['trial_ending_soon']) {
            return $this->buildScenarioPayload(
                user: $user,
                reasonCode: 'trial_ending_urgency',
                headline: 'Your trial window needs a high-impact session',
                summary: 'Use today for the one task most likely to move your score before trial access shrinks.',
                whySummary: 'Trial time is limited, so the coach is pushing the highest-impact action instead of a generic study suggestion.',
                impactLabel: 'Protect momentum',
                urgencyTone: 'high',
                target: $this->preferredTarget($user, $signals, $weakestSubject, $topWeakTopic),
                signals: $signals,
                weeklyReviewPreview: $weeklyReviewPreview
            );
        }

        if ($signals['streak_risk']) {
            return $this->buildScenarioPayload(
                user: $user,
                reasonCode: 'streak_risk_no_study',
                headline: 'You are close to losing your study rhythm today',
                summary: 'A short guided session now will protect your streak and keep the dashboard signals stable.',
                whySummary: 'You have not studied today, and your active streak makes a quick recovery set more valuable than waiting.',
                impactLabel: 'Save the streak',
                urgencyTone: 'warm',
                target: $this->streakProtectionTarget($user, $signals, $weakestSubject, $topWeakTopic),
                signals: $signals,
                weeklyReviewPreview: $weeklyReviewPreview
            );
        }

        if ($this->hasConfidentWeakSubjectSignal($weakestSubject)) {
            return $this->buildScenarioPayload(
                user: $user,
                reasonCode: 'weak_subject_recovery',
                headline: sprintf('%s needs recovery practice', (string) ($weakestSubject['name'] ?? 'Your weakest subject')),
                summary: sprintf(
                    '%s is dragging your readiness most right now, so focused recovery practice should come before broader study.',
                    (string) ($weakestSubject['name'] ?? 'This subject')
                ),
                whySummary: sprintf(
                    'The coach sees %s attempts with %s%% accuracy here, which is the clearest recovery signal in your current data.',
                    (int) ($weakestSubject['attempts'] ?? 0),
                    round((float) ($weakestSubject['accuracy'] ?? 0), 1)
                ),
                impactLabel: 'Recover weak subject',
                urgencyTone: 'steady',
                target: $this->weakSubjectTarget($user, $weakestSubject, $topWeakTopic),
                signals: $signals,
                weeklyReviewPreview: $weeklyReviewPreview
            );
        }

        if ($revisionQueue->isNotEmpty()) {
            return $this->buildScenarioPayload(
                user: $user,
                reasonCode: 'due_revision',
                headline: 'Your revision queue needs attention first',
                summary: sprintf('%d revision items are already due, so retention work will pay off faster than opening a new lane.', $revisionQueue->count()),
                whySummary: 'The coach is prioritizing due revision because forgetting risk is already active in your queue.',
                impactLabel: 'Stabilize retention',
                urgencyTone: 'steady',
                target: $this->revisionTarget($revisionQueue),
                signals: $signals,
                weeklyReviewPreview: $weeklyReviewPreview
            );
        }

        if ($ongoingSession) {
            return $this->buildScenarioPayload(
                user: $user,
                reasonCode: 'pending_practice',
                headline: 'Finish the practice set you already started',
                summary: 'You have an unfinished session open, so completing it is the cleanest next move.',
                whySummary: 'Resuming an in-progress set is usually more valuable than starting over because the same context is still warm.',
                impactLabel: 'Convert momentum',
                urgencyTone: 'steady',
                target: $this->pendingPracticeTarget($ongoingSession),
                signals: $signals,
                weeklyReviewPreview: $weeklyReviewPreview
            );
        }

        if ($signals['mock_due']) {
            return $this->buildScenarioPayload(
                user: $user,
                reasonCode: 'mock_due',
                headline: 'A fresh mock is due now',
                summary: 'Your dashboard needs a newer assessment signal, and a mock will sharpen all downstream guidance.',
                whySummary: 'Mock freshness is low right now, so the coach is asking for a new benchmark instead of another narrow drill.',
                impactLabel: 'Refresh your benchmark',
                urgencyTone: 'steady',
                target: $this->mockTarget(),
                signals: $signals,
                weeklyReviewPreview: $weeklyReviewPreview
            );
        }

        return $this->buildScenarioPayload(
            user: $user,
            reasonCode: 'steady_state_plan',
            headline: 'Keep your study plan moving with a guided set',
            summary: 'You do not have an urgent risk signal right now, so the coach is continuing with the best available focused action.',
            whySummary: 'When no urgent trial, streak, revision, or mock signal is active, the coach continues the strongest steady improvement task.',
            impactLabel: 'Build momentum',
            urgencyTone: 'low',
            target: $this->preferredTarget($user, $signals, $weakestSubject, $topWeakTopic),
            signals: $signals,
            weeklyReviewPreview: $weeklyReviewPreview
        );
    }

    protected function disabledPayload(User $user, string $plan, array $signals, array $weeklyReviewPreview): array
    {
        return [
            'enabled' => false,
            'version' => '1.1.0',
            'source' => 'backend_canonical',
            'reason_code' => 'coach_disabled',
            'headline' => null,
            'summary' => null,
            'why_summary' => null,
            'impact_label' => null,
            'urgency_tone' => null,
            'estimated_minutes' => null,
            'target_mode' => null,
            'target_subject_id' => null,
            'target_subject_name' => null,
            'target_topic_id' => null,
            'target_topic_name' => null,
            'primary_cta' => null,
            'secondary_cta' => null,
            'tertiary_cta' => null,
            'listen_prompt' => null,
            'signals' => $signals,
            'weekly_review_preview' => $weeklyReviewPreview,
            'locks' => [
                'coach_disabled' => true,
                'plan_type' => $plan,
                'selected_exam_missing' => ! $user->selected_exam_id,
            ],
        ];
    }

    protected function buildScenarioPayload(
        User $user,
        string $reasonCode,
        string $headline,
        string $summary,
        string $whySummary,
        string $impactLabel,
        string $urgencyTone,
        array $target,
        array $signals,
        array $weeklyReviewPreview
    ): array {
        $primary = $target['primary_cta'];
        $secondary = $target['secondary_cta'] ?? $this->defaultSecondaryCta($primary['action_type'] ?? null);
        $tertiary = $target['tertiary_cta'] ?? [
            'label' => 'Review Progress',
            'action_type' => 'practice',
            'payload' => [],
        ];

        return [
            'enabled' => true,
            'version' => '1.1.0',
            'source' => 'backend_canonical',
            'reason_code' => $reasonCode,
            'headline' => $headline,
            'summary' => $summary,
            'why_summary' => $whySummary,
            'impact_label' => $impactLabel,
            'urgency_tone' => $urgencyTone,
            'estimated_minutes' => $target['estimated_minutes'] ?? 10,
            'target_mode' => $target['target_mode'] ?? 'mixed_practice',
            'target_subject_id' => $target['target_subject_id'] ?? null,
            'target_subject_name' => $target['target_subject_name'] ?? null,
            'target_topic_id' => $target['target_topic_id'] ?? null,
            'target_topic_name' => $target['target_topic_name'] ?? null,
            'primary_cta' => $primary,
            'secondary_cta' => $secondary,
            'tertiary_cta' => $tertiary,
            'listen_prompt' => $this->listenPrompt($reasonCode, $target),
            'signals' => $signals,
            'weekly_review_preview' => $weeklyReviewPreview,
            'locks' => [
                'coach_disabled' => false,
                'selected_exam_missing' => ! $user->selected_exam_id,
                'plan_type' => $user->plan_type,
            ],
        ];
    }

    protected function preferredTarget(User $user, array $signals, ?array $weakestSubject, ?UserTopicGlobalWeakness $topWeakTopic): array
    {
        if ($this->hasConfidentWeakSubjectSignal($weakestSubject)) {
            return $this->weakSubjectTarget($user, $weakestSubject, $topWeakTopic);
        }

        if ($signals['revision_due_count'] > 0) {
            return $this->revisionTarget(collect(range(1, (int) $signals['revision_due_count'])));
        }

        if ($signals['mock_due']) {
            return $this->mockTarget();
        }

        return $this->mixedPracticeTarget($topWeakTopic);
    }

    protected function streakProtectionTarget(User $user, array $signals, ?array $weakestSubject, ?UserTopicGlobalWeakness $topWeakTopic): array
    {
        if ($this->hasConfidentWeakSubjectSignal($weakestSubject)) {
            return $this->weakSubjectTarget($user, $weakestSubject, $topWeakTopic, 8);
        }

        if ($signals['revision_due_count'] > 0) {
            return $this->revisionTarget(collect(range(1, min(8, (int) $signals['revision_due_count']))), 8);
        }

        return $this->mixedPracticeTarget($topWeakTopic, 8);
    }

    protected function weakSubjectTarget(User $user, array $weakestSubject, ?UserTopicGlobalWeakness $topWeakTopic, int $minutes = 12): array
    {
        $subjectId = (int) ($weakestSubject['id'] ?? 0);
        $topWeakTopicMatchesSubject = $topWeakTopic && (int) ($topWeakTopic->topic?->subject_id ?? 0) === $subjectId;

        return [
            'target_mode' => 'weak_subject',
            'target_subject_id' => $subjectId ?: null,
            'target_subject_name' => $weakestSubject['name'] ?? null,
            'target_topic_id' => $topWeakTopicMatchesSubject ? $topWeakTopic->topic_id : null,
            'target_topic_name' => $topWeakTopicMatchesSubject ? $topWeakTopic->topic?->name : null,
            'estimated_minutes' => $minutes,
            'primary_cta' => [
                'label' => 'Recover This Subject',
                'action_type' => 'weak_subject',
                'payload' => ['subject_id' => $subjectId ?: null],
            ],
        ];
    }

    protected function revisionTarget(Collection $revisionQueue, int $minutes = 10): array
    {
        return [
            'target_mode' => 'revision_due',
            'target_subject_id' => null,
            'target_subject_name' => null,
            'target_topic_id' => null,
            'target_topic_name' => $revisionQueue->count() > 0 ? 'Due revision' : null,
            'estimated_minutes' => $minutes,
            'primary_cta' => [
                'label' => 'Start Revision',
                'action_type' => 'revision_due',
                'payload' => ['count' => $revisionQueue->count()],
            ],
        ];
    }

    protected function pendingPracticeTarget(object $ongoingSession): array
    {
        return [
            'target_mode' => 'practice_resume',
            'target_subject_id' => $ongoingSession->subject_id ?? null,
            'target_subject_name' => $ongoingSession->subject?->name ?? null,
            'target_topic_id' => $ongoingSession->topic_id ?? null,
            'target_topic_name' => $ongoingSession->topic?->name ?? null,
            'estimated_minutes' => 10,
            'primary_cta' => [
                'label' => 'Resume Practice',
                'action_type' => 'practice_resume',
                'payload' => ['session_id' => $ongoingSession->id],
            ],
        ];
    }

    protected function mockTarget(): array
    {
        return [
            'target_mode' => 'mock_due',
            'target_subject_id' => null,
            'target_subject_name' => null,
            'target_topic_id' => null,
            'target_topic_name' => null,
            'estimated_minutes' => 20,
            'primary_cta' => [
                'label' => 'Take Full Mock',
                'action_type' => 'mock_due',
                'payload' => [],
            ],
        ];
    }

    protected function mixedPracticeTarget(?UserTopicGlobalWeakness $topWeakTopic, int $minutes = 10): array
    {
        return [
            'target_mode' => 'mixed_practice',
            'target_subject_id' => $topWeakTopic?->topic?->subject_id,
            'target_subject_name' => $topWeakTopic?->topic?->subject?->name,
            'target_topic_id' => $topWeakTopic?->topic_id,
            'target_topic_name' => $topWeakTopic?->topic?->name,
            'estimated_minutes' => $minutes,
            'primary_cta' => [
                'label' => 'Start Guided Practice',
                'action_type' => 'mixed_practice',
                'payload' => [],
            ],
        ];
    }

    protected function defaultSecondaryCta(?string $primaryActionType): array
    {
        if (str_contains((string) $primaryActionType, 'mock')) {
            return [
                'label' => 'Open Mentor',
                'action_type' => 'mixed_practice',
                'payload' => [],
            ];
        }

        return [
            'label' => 'Open Mock Center',
            'action_type' => 'mock_center',
            'payload' => [],
        ];
    }

    protected function listenPrompt(string $reasonCode, array $target): string
    {
        return match ($reasonCode) {
            'trial_ending_urgency' => 'Aaj ka sabse high-impact session yahi hai.',
            'streak_risk_no_study' => 'Bas ek short session se aaj ki momentum bach sakti hai.',
            'weak_subject_recovery' => sprintf('%s ko recover karna abhi sabse useful hai.', (string) ($target['target_subject_name'] ?? 'Is subject')),
            'due_revision' => 'Revision due hai, isliye retention ko abhi stable karna better rahega.',
            'pending_practice' => 'Jo set start kiya tha, wahi complete karna sabse clean move hai.',
            'mock_due' => 'Naya mock aapke dashboard ko fresh signal dega.',
            default => 'Aaj ka next best guided action ready hai.',
        };
    }

    protected function buildSignals(
        User $user,
        string $plan,
        array $overview,
        Collection $subjectPerformance,
        Collection $revisionQueue,
        mixed $ongoingSession,
        ?MockAttempt $latestSubmittedMock,
        ?UserTopicGlobalWeakness $topWeakTopic
    ): array {
        $studiedToday = $user->practiceSessions()->whereDate('created_at', today())->exists()
            || $user->mockAttempts()->whereDate('created_at', today())->exists();
        $trialEndsAt = $user->trial_ends_at;
        $trialDaysRemaining = $trialEndsAt ? max(0, (int) ceil(now()->diffInSeconds($trialEndsAt, false) / 86400)) : null;
        $daysSinceMock = $latestSubmittedMock?->submitted_at
            ? max(0.0, $latestSubmittedMock->submitted_at->diffInSeconds(now()) / 86400)
            : null;

        return [
            'plan_type' => $plan,
            'selected_exam_id' => $user->selected_exam_id,
            'selected_exam_missing' => ! $user->selected_exam_id,
            'study_today' => $studiedToday,
            'streak' => (int) ($overview['streak'] ?? 0),
            'streak_risk' => ! $studiedToday && (int) ($overview['streak'] ?? 0) >= 2,
            'trial_ending_soon' => $plan === 'trial' && $trialDaysRemaining !== null && $trialDaysRemaining <= 1,
            'trial_days_remaining' => $trialDaysRemaining,
            'revision_due_count' => $revisionQueue->count(),
            'has_ongoing_session' => (bool) $ongoingSession,
            'subject_signal_count' => $subjectPerformance->count(),
            'weakest_subject_name' => $subjectPerformance->sortBy('accuracy')->first()['name'] ?? null,
            'weakest_subject_accuracy' => $subjectPerformance->sortBy('accuracy')->first()['accuracy'] ?? null,
            'top_weak_topic_name' => $topWeakTopic?->topic?->name,
            'top_weak_topic_final_rank' => $topWeakTopic?->final_rank,
            'days_since_mock' => $daysSinceMock !== null ? round($daysSinceMock, 2) : null,
            'mock_due' => $daysSinceMock === null || $daysSinceMock >= 4,
        ];
    }

    protected function hasConfidentWeakSubjectSignal(?array $weakestSubject): bool
    {
        if (! $weakestSubject) {
            return false;
        }

        $attempts = (int) ($weakestSubject['attempts'] ?? 0);
        $accuracy = (float) ($weakestSubject['accuracy'] ?? 0);

        return $attempts >= 5 || ($attempts >= 3 && $accuracy <= 60);
    }
}
