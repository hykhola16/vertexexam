<?php

namespace App\Services;

use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\User;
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
        $rule = $context['rule'] ?? $planService->ruleFor($user);
        $overview = (array) ($context['overview'] ?? $analyticsService->overview($user));
        $readiness = (array) ($context['readiness'] ?? $readinessService->calculate($user));
        $subjectPerformance = collect($context['subject_performance'] ?? $analyticsService->subjectPerformance($user))->values();
        $revisionQueue = collect($context['revision_queue'] ?? $revisionService->queue($user))->values();
        $trends = (array) ($context['trends'] ?? $analyticsService->trends($user));
        $ongoingSession = $context['ongoing_session'] ?? $user->taxonomyPracticeSessions()->where('status', 'in_progress')->latest()->first();
        $latestSubmittedMock = $context['latest_submitted_mock']
            ?? $user->taxonomyMockAttempts()->where('status', 'submitted')->latest('submitted_at')->latest('id')->first();

        $topWeakMaster = $context['top_weak_topic']
            ?? TaxonomyUserMasterTopicWeakness::query()
                ->with(['masterTopic.subject', 'subject'])
                ->where('user_id', $user->id)
                ->orderByDesc('weakness_index')
                ->first();

        $weakestSubject = $subjectPerformance
            ->filter(fn (array $subject) => (int) ($subject['attempts'] ?? 0) > 0)
            ->sortBy('accuracy')
            ->first();

        $signals = $this->buildSignals($user, $plan, $overview, $subjectPerformance, $revisionQueue, $ongoingSession, $latestSubmittedMock, $topWeakMaster);

        if (! $rule->ai_enabled) {
            return $this->disabledPayload($user, $plan, $signals);
        }

        if ($signals['trial_ending_soon']) {
            return $this->buildScenarioPayload(
                $user,
                'trial_ending_urgency',
                'Your trial window needs a high-impact session',
                'Use today for the one task most likely to move your score before trial access shrinks.',
                'Trial time is limited, so the coach is pushing the highest-impact action instead of a generic study suggestion.',
                'Protect momentum',
                'high',
                $this->preferredTarget($user, $signals, $weakestSubject, $topWeakMaster),
                $signals
            );
        }

        if ($signals['streak_risk']) {
            return $this->buildScenarioPayload(
                $user,
                'streak_risk_no_study',
                'You are close to losing your study rhythm today',
                'A short guided session now will protect your streak and keep the dashboard signals stable.',
                'You have not studied today, and your active streak makes a quick recovery set more valuable than waiting.',
                'Save the streak',
                'warm',
                $this->streakProtectionTarget($signals, $weakestSubject, $topWeakMaster),
                $signals
            );
        }

        if ($this->hasConfidentWeakSubjectSignal($weakestSubject)) {
            return $this->buildScenarioPayload(
                $user,
                'weak_subject_recovery',
                sprintf('%s needs recovery practice', (string) ($weakestSubject['name'] ?? 'Your weakest subject')),
                sprintf('%s is dragging your readiness most right now, so focused recovery practice should come before broader study.', (string) ($weakestSubject['name'] ?? 'This subject')),
                sprintf('The coach sees %s attempts with %s%% accuracy here, which is the clearest recovery signal in your current data.', (int) ($weakestSubject['attempts'] ?? 0), round((float) ($weakestSubject['accuracy'] ?? 0), 1)),
                'Recover weak subject',
                'steady',
                $this->weakSubjectTarget($weakestSubject, $topWeakMaster),
                $signals
            );
        }

        if ($revisionQueue->isNotEmpty()) {
            return $this->buildScenarioPayload(
                $user,
                'due_revision',
                'Your revision queue needs attention first',
                sprintf('%d revision items are already due, so retention work will pay off faster than opening a new lane.', $revisionQueue->count()),
                'The coach is prioritizing due revision because forgetting risk is already active in your queue.',
                'Stabilize retention',
                'steady',
                $this->revisionTarget($revisionQueue),
                $signals
            );
        }

        if ($ongoingSession) {
            return $this->buildScenarioPayload(
                $user,
                'pending_practice',
                'Finish the practice set you already started',
                'You have an unfinished session open, so completing it is the cleanest next move.',
                'Resuming an in-progress set is usually more valuable than starting over because the same context is still warm.',
                'Convert momentum',
                'steady',
                $this->pendingPracticeTarget($ongoingSession),
                $signals
            );
        }

        if ($signals['mock_due']) {
            return $this->buildScenarioPayload(
                $user,
                'mock_due',
                'A fresh mock is due now',
                'Your dashboard needs a newer assessment signal, and a mock will sharpen all downstream guidance.',
                'Mock freshness is low right now, so the coach is asking for a new benchmark instead of another narrow drill.',
                'Refresh your benchmark',
                'steady',
                $this->mockTarget(),
                $signals
            );
        }

        return $this->buildScenarioPayload(
            $user,
            'steady_state_plan',
            'Keep your study plan moving with a guided set',
            'You do not have an urgent risk signal right now, so the coach is continuing with the best available focused action.',
            'When no urgent trial, streak, revision, or mock signal is active, the coach continues the strongest steady improvement task.',
            'Build momentum',
            'low',
            $this->preferredTarget($user, $signals, $weakestSubject, $topWeakMaster),
            $signals
        );
    }

    protected function disabledPayload(User $user, string $plan, array $signals): array
    {
        return [
            'enabled' => false,
            'version' => '2.0.0',
            'source' => 'taxonomy_v2',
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
            'weekly_review_preview' => [
                'headline' => 'Weekly review preview',
            ],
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
        array $signals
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
            'version' => '2.0.0',
            'source' => 'taxonomy_v2',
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
            'weekly_review_preview' => [
                'headline' => 'Weekly review preview',
            ],
            'locks' => [
                'coach_disabled' => false,
                'selected_exam_missing' => ! $user->selected_exam_id,
                'plan_type' => $user->plan_type,
            ],
        ];
    }

    protected function preferredTarget(User $user, array $signals, ?array $weakestSubject, ?TaxonomyUserMasterTopicWeakness $topWeakMaster): array
    {
        if ($this->hasConfidentWeakSubjectSignal($weakestSubject)) {
            return $this->weakSubjectTarget($weakestSubject, $topWeakMaster);
        }

        if ($signals['revision_due_count'] > 0) {
            return $this->revisionTarget(collect(range(1, (int) $signals['revision_due_count'])));
        }

        if ($signals['mock_due']) {
            return $this->mockTarget();
        }

        return $this->mixedPracticeTarget($topWeakMaster);
    }

    protected function streakProtectionTarget(array $signals, ?array $weakestSubject, ?TaxonomyUserMasterTopicWeakness $topWeakMaster): array
    {
        if ($this->hasConfidentWeakSubjectSignal($weakestSubject)) {
            return $this->weakSubjectTarget($weakestSubject, $topWeakMaster, 8);
        }

        if ($signals['revision_due_count'] > 0) {
            return $this->revisionTarget(collect(range(1, min(8, (int) $signals['revision_due_count']))), 8);
        }

        return $this->mixedPracticeTarget($topWeakMaster, 8);
    }

    protected function weakSubjectTarget(array $weakestSubject, ?TaxonomyUserMasterTopicWeakness $topWeakMaster, int $minutes = 12): array
    {
        $subjectId = (int) ($weakestSubject['id'] ?? 0);
        $masterMatchesSubject = $topWeakMaster && (int) ($topWeakMaster->taxonomy_subject_id ?? 0) === $subjectId;

        return [
            'target_mode' => 'weak_subject',
            'target_subject_id' => $subjectId ?: null,
            'target_subject_name' => $weakestSubject['name'] ?? null,
            'target_topic_id' => $masterMatchesSubject ? $topWeakMaster->taxonomy_master_topic_id : null,
            'target_topic_name' => $masterMatchesSubject ? $topWeakMaster->masterTopic?->name : null,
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

    protected function pendingPracticeTarget(mixed $ongoingSession): array
    {
        return [
            'target_mode' => 'practice_resume',
            'target_subject_id' => $ongoingSession->taxonomy_subject_id ?? null,
            'target_subject_name' => $ongoingSession->subject?->name ?? null,
            'target_topic_id' => $ongoingSession->taxonomy_master_topic_id ?? null,
            'target_topic_name' => $ongoingSession->topic?->name ?? null,
            'estimated_minutes' => 8,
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
                'label' => 'Take a Mock',
                'action_type' => 'mock',
                'payload' => [],
            ],
        ];
    }

    protected function mixedPracticeTarget(?TaxonomyUserMasterTopicWeakness $topWeakMaster, int $minutes = 10): array
    {
        return [
            'target_mode' => 'mixed_practice',
            'target_subject_id' => $topWeakMaster?->taxonomy_subject_id,
            'target_subject_name' => $topWeakMaster?->subject?->name,
            'target_topic_id' => $topWeakMaster?->taxonomy_master_topic_id,
            'target_topic_name' => $topWeakMaster?->masterTopic?->name,
            'estimated_minutes' => $minutes,
            'primary_cta' => [
                'label' => 'Start Practice',
                'action_type' => 'practice',
                'payload' => [],
            ],
        ];
    }

    protected function defaultSecondaryCta(?string $primaryActionType): array
    {
        if ($primaryActionType === 'mock') {
            return ['label' => 'Open Mentor', 'action_type' => 'practice', 'payload' => []];
        }

        return ['label' => 'Open Mocks', 'action_type' => 'mock', 'payload' => []];
    }

    protected function listenPrompt(string $reasonCode, array $target): string
    {
        return match ($reasonCode) {
            'weak_subject_recovery' => sprintf('%s ko recover karna abhi sabse useful hai.', (string) ($target['target_subject_name'] ?? 'Is subject')),
            'due_revision' => 'Revision queue ko clear karne se retention strong hogi.',
            'mock_due' => 'Naya mock tumhare latest benchmark ko refresh karega.',
            default => 'Aaj ka guided step ready hai.',
        };
    }

    protected function buildSignals(
        User $user,
        string $plan,
        array $overview,
        Collection $subjectPerformance,
        Collection $revisionQueue,
        mixed $ongoingSession,
        mixed $latestSubmittedMock,
        ?TaxonomyUserMasterTopicWeakness $topWeakMaster
    ): array {
        $studiedToday = $user->taxonomyPracticeSessions()->whereDate('created_at', today())->exists()
            || $user->taxonomyMockAttempts()->whereDate('created_at', today())->exists();
        $daysSinceMock = $latestSubmittedMock?->submitted_at
            ? max(0, (int) floor($latestSubmittedMock->submitted_at->diffInSeconds(now()) / 86400))
            : null;

        return [
            'plan' => $plan,
            'trial_ending_soon' => (bool) $user->trial_ends_at && $user->trial_ends_at->isFuture() && now()->diffInHours($user->trial_ends_at, false) <= 18,
            'streak_risk' => ! $studiedToday && (int) ($overview['streak'] ?? 0) >= 2,
            'studied_today' => $studiedToday,
            'revision_due_count' => $revisionQueue->count(),
            'ongoing_session' => (bool) $ongoingSession,
            'mock_due' => $daysSinceMock === null || $daysSinceMock >= 3,
            'days_since_mock' => $daysSinceMock,
            'lowest_subject_accuracy' => $subjectPerformance->min('accuracy'),
            'top_weak_topic_name' => $topWeakMaster?->masterTopic?->name,
            'top_weak_topic_final_rank' => $topWeakMaster?->weakness_index,
        ];
    }

    protected function hasConfidentWeakSubjectSignal(?array $weakestSubject): bool
    {
        return $weakestSubject
            && (int) ($weakestSubject['attempts'] ?? 0) >= 5
            && (float) ($weakestSubject['accuracy'] ?? 100) < 65;
    }
}
