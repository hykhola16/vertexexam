<?php

namespace App\Services;

use App\Jobs\RebuildStudentDashboardSnapshot;
use App\Models\StudentDashboardSnapshot;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyPracticeSession;
use App\Models\User;
use Illuminate\Support\Collection;

class StudentDashboardSnapshotService
{
    public function __construct(
        protected ExamCatalogBridgeService $examCatalogBridge,
        protected StudentDashboardService $dashboardService,
    ) {
    }

    public function summaryPayload(User $user): array
    {
        $examId = $this->selectedExamIdFor($user);
        $snapshot = $this->findSnapshot($user->id, $examId);

        if (! $snapshot || $snapshot->calculation_status !== 'ready') {
            $this->scheduleRebuild($user, $examId);
        }

        $defaults = $this->defaultSummaryPayload();
        $source = $snapshot && $snapshot->calculation_status === 'ready'
            ? $snapshot
            : null;
        $basePayload = [
            'overview' => $source?->overview ?: $defaults['overview'],
            'readiness' => $source?->readiness ?: $defaults['readiness'],
            'subjects' => $source?->subject_performance ?: $defaults['subjects'],
            'trends' => $source?->trends ?: $defaults['trends'],
            'revision_summary' => $source?->revision_summary ?: $defaults['revision_summary'],
            'coach' => $source?->coach ?: $defaults['coach'],
            'recommendation' => $source?->recommendation ?: $defaults['recommendation'],
            'today_target' => $source?->today_target ?: $defaults['today_target'],
            'ongoing_session' => $this->compactOngoingPractice($user),
            'active_mock_attempt' => $this->compactActiveMockAttempt($user),
            'meta' => [
                'calculation_status' => $source?->calculation_status ?? 'pending',
                'computed_at' => optional($source?->computed_at)->toIso8601String(),
                'calculation_version' => (int) ($source?->calculation_version ?? 1),
                'exam_id' => $examId,
            ],
        ];

        return array_replace_recursive(
            $basePayload,
            $this->dashboardService->homeSummarySupplement($user, $basePayload)
        );
    }

    public function scheduleRebuild(User $user, ?int $examId = null): void
    {
        $resolvedExamId = $examId ?? $this->selectedExamIdFor($user);

        $snapshot = StudentDashboardSnapshot::query()->firstOrNew([
            'user_id' => $user->id,
            'exam_id' => $resolvedExamId,
        ]);

        $snapshot->fill([
            'overview' => $snapshot->overview ?: [],
            'readiness' => $snapshot->readiness ?: [],
            'subject_performance' => $snapshot->subject_performance ?: [],
            'trends' => $snapshot->trends ?: [],
            'revision_summary' => $snapshot->revision_summary ?: [],
            'coach' => $snapshot->coach ?: [],
            'recommendation' => $snapshot->recommendation ?: [],
            'today_target' => $snapshot->today_target ?: [],
            'calculation_status' => 'pending',
            'calculation_version' => (int) ($snapshot->calculation_version ?: 1),
            'last_error_code' => null,
        ]);
        $snapshot->save();

        RebuildStudentDashboardSnapshot::dispatch($user->id, $resolvedExamId)->afterCommit();
    }

    public function rebuildByIds(int $userId, ?int $examId = null): ?StudentDashboardSnapshot
    {
        $user = User::query()->find($userId);

        if (! $user) {
            return null;
        }

        return $this->rebuildForUser($user, $examId);
    }

    public function markFailed(int $userId, ?int $examId, string $errorCode): void
    {
        $snapshot = StudentDashboardSnapshot::query()->firstOrNew([
            'user_id' => $userId,
            'exam_id' => $examId,
        ]);

        $snapshot->fill([
            'calculation_status' => 'failed',
            'last_error_code' => $errorCode,
            'calculation_version' => (int) ($snapshot->calculation_version ?: 1),
        ]);
        $snapshot->save();
    }

    public function rebuildForUser(User $user, ?int $examId = null): StudentDashboardSnapshot
    {
        $resolvedExamId = $examId ?? $this->selectedExamIdFor($user);
        $planService = app(PlanService::class);
        $analyticsService = app(AnalyticsService::class);
        $readinessService = app(ReadinessService::class);
        $recommendationService = app(RecommendationService::class);
        $coachRecommendationService = app(CoachRecommendationService::class);
        $revisionService = app(RevisionService::class);

        $plan = $planService->syncUserPlan($user);
        $rule = $planService->ruleFor($user);
        $overview = $analyticsService->overview($user);
        $readiness = $readinessService->calculate($user);
        $subjectPerformance = collect($analyticsService->subjectPerformance($user))->values()->all();
        $trends = $analyticsService->trends($user);
        $revisionQueue = collect($revisionService->queue($user));
        $ongoingSession = $user->taxonomyPracticeSessions()->where('status', 'in_progress')->latest()->first();
        $coach = $coachRecommendationService->build($user, [
            'plan' => $plan,
            'rule' => $rule,
            'overview' => $overview,
            'readiness' => $readiness,
            'subject_performance' => collect($subjectPerformance),
            'revision_queue' => $revisionQueue,
            'trends' => $trends,
            'ongoing_session' => $ongoingSession,
        ]);
        $recommendation = $coach['enabled']
            ? $recommendationService->fromCoach($user, $coach)
            : $recommendationService->nextStep($user);
        $todayTarget = $coach['enabled']
            ? $recommendationService->todayTargetFromCoach($coach, $overview)
            : $recommendationService->todayTarget($user);

        $snapshot = StudentDashboardSnapshot::query()->firstOrNew([
            'user_id' => $user->id,
            'exam_id' => $resolvedExamId,
        ]);

        $snapshot->fill([
            'overview' => $overview,
            'readiness' => $readiness,
            'subject_performance' => $subjectPerformance,
            'trends' => $trends,
            'revision_summary' => $this->buildRevisionSummary($revisionQueue),
            'coach' => $coach,
            'recommendation' => $recommendation,
            'today_target' => $todayTarget,
            'computed_at' => now(),
            'calculation_status' => 'ready',
            'calculation_version' => 1,
            'last_error_code' => null,
        ]);
        $snapshot->save();

        return $snapshot;
    }

    public function selectedExamIdFor(User $user): ?int
    {
        return $this->examCatalogBridge->resolveTaxonomyExamId($user->selected_exam_id);
    }

    protected function findSnapshot(int $userId, ?int $examId): ?StudentDashboardSnapshot
    {
        return StudentDashboardSnapshot::query()
            ->where('user_id', $userId)
            ->where('exam_id', $examId)
            ->latest('computed_at')
            ->latest('id')
            ->first();
    }

    protected function buildRevisionSummary(Collection $revisionQueue): array
    {
        return [
            'count' => $revisionQueue->count(),
            'items' => $revisionQueue->take(5)->values()->all(),
            'next_item' => $revisionQueue->first(),
        ];
    }

    protected function compactOngoingPractice(User $user): ?array
    {
        $session = TaxonomyPracticeSession::query()
            ->with('exam')
            ->where('user_id', $user->id)
            ->where('status', 'in_progress')
            ->latest('updated_at')
            ->latest('id')
            ->first();

        if (! $session) {
            return null;
        }

        return [
            'id' => $session->id,
            'status' => $session->status,
            'mode' => $session->mode,
            'exam_id' => $session->taxonomy_exam_id,
            'exam_name' => $session->exam?->name,
            'answered_count' => (int) $session->answered_count,
            'correct_count' => (int) $session->correct_count,
            'wrong_count' => (int) $session->wrong_count,
            'started_at' => optional($session->started_at)->toIso8601String(),
            'updated_at' => optional($session->updated_at)->toIso8601String(),
        ];
    }

    protected function compactActiveMockAttempt(User $user): ?array
    {
        $attempt = TaxonomyMockAttempt::query()
            ->with('mockTest')
            ->where('user_id', $user->id)
            ->whereIn('status', ['in_progress', 'paused'])
            ->latest('updated_at')
            ->latest('id')
            ->first();

        if (! $attempt) {
            return null;
        }

        return [
            'id' => $attempt->id,
            'status' => $attempt->status,
            'mock_id' => $attempt->taxonomy_mock_id,
            'title' => $attempt->mockTest?->title,
            'elapsed_seconds' => (int) $attempt->elapsed_seconds,
            'time_remaining_seconds' => (int) $attempt->time_remaining_seconds,
            'started_at' => optional($attempt->started_at)->toIso8601String(),
            'updated_at' => optional($attempt->updated_at)->toIso8601String(),
        ];
    }

    protected function defaultSummaryPayload(): array
    {
        return [
            'overview' => [
                'accuracy' => 0,
                'attempted' => 0,
                'correct' => 0,
                'wrong' => 0,
                'study_streak' => 0,
                'recent_mock_average' => 0,
            ],
            'readiness' => [
                'score' => 0,
                'band' => 'Starting',
                'label' => 'Starting',
            ],
            'subjects' => [],
            'trends' => [],
            'revision_summary' => [
                'count' => 0,
                'items' => [],
                'next_item' => null,
            ],
            'coach' => [
                'enabled' => false,
                'headline' => 'Dashboard summary is being prepared.',
                'summary' => 'Your latest analytics snapshot will appear shortly.',
            ],
            'recommendation' => [
                'title' => 'Keep practising',
                'summary' => 'Your updated recommendation will appear shortly.',
            ],
            'today_target' => [
                'title' => 'Continue learning',
                'summary' => 'Fresh targets will appear after the dashboard snapshot rebuild completes.',
            ],
        ];
    }
}
