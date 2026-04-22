<?php

namespace App\Services;

use App\Models\MockAttempt;
use App\Models\User;
use Illuminate\Support\Collection;

class CoachWeeklyReviewService
{
    public function build(User $user, array $context = []): array
    {
        $analyticsService = app(AnalyticsService::class);
        $readinessService = app(ReadinessService::class);
        $revisionService = app(RevisionService::class);

        $overview = (array) ($context['overview'] ?? $analyticsService->overview($user));
        $readiness = (array) ($context['readiness'] ?? $readinessService->calculate($user));
        $subjectPerformance = collect($context['subject_performance'] ?? $analyticsService->subjectPerformance($user))->values();
        $revisionQueue = collect($context['revision_queue'] ?? $revisionService->queue($user))->values();
        $trends = (array) ($context['trends'] ?? $analyticsService->trends($user));
        $latestSubmittedMock = $context['latest_submitted_mock']
            ?? $user->mockAttempts()->where('status', 'submitted')->latest('submitted_at')->latest('id')->first();

        $timeline = collect($trends['timeline'] ?? [])
            ->filter(fn ($item) => is_array($item))
            ->values();
        $activeDays = $timeline
            ->filter(fn (array $item) => (int) ($item['volume'] ?? 0) > 0)
            ->values();
        $studyDays = $activeDays->count();
        $weeklyPracticeVolume = (int) $timeline->sum(fn (array $item) => (int) ($item['volume'] ?? 0));
        $bestDay = $activeDays
            ->sortByDesc(fn (array $item) => (((float) ($item['accuracy'] ?? 0)) * 1000) + (int) ($item['volume'] ?? 0))
            ->first();

        $weakestSubject = $subjectPerformance
            ->filter(fn (array $subject) => (int) ($subject['attempts'] ?? 0) > 0)
            ->sortBy('accuracy')
            ->first();

        $daysSinceMock = $this->daysSinceMock($latestSubmittedMock);
        $consistency = $this->consistencyMeta($studyDays);
        $focus = $this->focusMeta($revisionQueue, $weakestSubject, $daysSinceMock, $studyDays);

        $highlights = collect([
            $studyDays === 0
                ? 'No practice activity is visible in the last 7 days yet.'
                : sprintf('Studied on %d of the last 7 days with %d practice questions.', $studyDays, $weeklyPracticeVolume),
            $bestDay
                ? sprintf(
                    'Best visible day: %s at %s%% accuracy on %d questions.',
                    (string) ($bestDay['day'] ?? 'this week'),
                    rtrim(rtrim(number_format((float) ($bestDay['accuracy'] ?? 0), 1), '0'), '.'),
                    (int) ($bestDay['volume'] ?? 0)
                )
                : null,
            $this->hasConfidentWeakSubjectSignal($weakestSubject)
                ? sprintf(
                    'Weakest active subject: %s at %s%% accuracy.',
                    (string) ($weakestSubject['name'] ?? 'this subject'),
                    rtrim(rtrim(number_format((float) ($weakestSubject['accuracy'] ?? 0), 1), '0'), '.')
                )
                : null,
            $revisionQueue->count() > 0
                ? sprintf('Revision due right now: %d items.', $revisionQueue->count())
                : null,
            $daysSinceMock !== null
                ? sprintf('Last submitted mock: %d day%s ago.', $daysSinceMock, $daysSinceMock === 1 ? '' : 's')
                : 'No submitted mock yet, so benchmark freshness is still low.',
        ])
            ->filter(fn ($item) => filled($item))
            ->unique()
            ->take(3)
            ->values()
            ->all();

        return [
            'headline' => 'Weekly review preview',
            'summary' => $this->buildSummary($studyDays, $weeklyPracticeVolume, $focus, $weakestSubject, $revisionQueue, $daysSinceMock),
            'readiness_band' => $readiness['band'] ?? 'Building Momentum',
            'readiness_score' => round((float) ($readiness['score'] ?? 0), 1),
            'study_days' => $studyDays,
            'weekly_practice_volume' => $weeklyPracticeVolume,
            'consistency_code' => $consistency['code'],
            'consistency_label' => $consistency['label'],
            'best_day' => $bestDay ? [
                'day' => $bestDay['day'] ?? null,
                'date' => $bestDay['date'] ?? null,
                'accuracy' => round((float) ($bestDay['accuracy'] ?? 0), 1),
                'volume' => (int) ($bestDay['volume'] ?? 0),
            ] : null,
            'weakest_subject' => $weakestSubject ? [
                'id' => $weakestSubject['id'] ?? null,
                'name' => $weakestSubject['name'] ?? null,
                'accuracy' => round((float) ($weakestSubject['accuracy'] ?? 0), 1),
                'attempts' => (int) ($weakestSubject['attempts'] ?? 0),
                'mastery' => $weakestSubject['mastery'] ?? null,
            ] : null,
            'revision_due_count' => $revisionQueue->count(),
            'days_since_mock' => $daysSinceMock,
            'focus_code' => $focus['code'],
            'focus_label' => $focus['label'],
            'focus_reason' => $focus['reason'],
            'highlights' => $highlights,
            'signals' => [
                'overall_accuracy' => round((float) ($overview['accuracy'] ?? 0), 1),
                'mock_average' => round((float) ($overview['mock_average'] ?? 0), 1),
                'streak' => (int) ($overview['streak'] ?? 0),
            ],
        ];
    }

    protected function consistencyMeta(int $studyDays): array
    {
        return match (true) {
            $studyDays >= 5 => ['code' => 'steady', 'label' => 'Steady week'],
            $studyDays >= 3 => ['code' => 'building', 'label' => 'Building rhythm'],
            $studyDays >= 1 => ['code' => 'light', 'label' => 'Light activity'],
            default => ['code' => 'sparse', 'label' => 'Sparse activity'],
        };
    }

    protected function focusMeta(Collection $revisionQueue, ?array $weakestSubject, ?int $daysSinceMock, int $studyDays): array
    {
        if ($revisionQueue->count() > 0) {
            return [
                'code' => 'due_revision',
                'label' => 'Revision due',
                'reason' => sprintf('%d revision items are already due, so retention work should come first.', $revisionQueue->count()),
            ];
        }

        if ($this->hasConfidentWeakSubjectSignal($weakestSubject)) {
            return [
                'code' => 'weak_subject_recovery',
                'label' => (string) ($weakestSubject['name'] ?? 'Weak subject'),
                'reason' => sprintf(
                    '%s is still your clearest weak area at %s%% accuracy.',
                    (string) ($weakestSubject['name'] ?? 'This subject'),
                    rtrim(rtrim(number_format((float) ($weakestSubject['accuracy'] ?? 0), 1), '0'), '.')
                ),
            ];
        }

        if ($daysSinceMock === null || $daysSinceMock >= 4) {
            return [
                'code' => 'mock_refresh',
                'label' => 'Mock refresh',
                'reason' => $daysSinceMock === null
                    ? 'You still need a submitted mock to sharpen future coach decisions.'
                    : sprintf('Your last mock is %d days old, so a fresh benchmark is due.', $daysSinceMock),
            ];
        }

        if ($studyDays <= 2) {
            return [
                'code' => 'consistency_build',
                'label' => 'Consistency build',
                'reason' => 'One more guided study day will make the weekly pattern much more stable.',
            ];
        }

        return [
            'code' => 'steady_state',
            'label' => 'Keep the rhythm',
            'reason' => 'The weekly pattern looks stable, so the next coach step can stay focused instead of corrective.',
        ];
    }

    protected function buildSummary(
        int $studyDays,
        int $weeklyPracticeVolume,
        array $focus,
        ?array $weakestSubject,
        Collection $revisionQueue,
        ?int $daysSinceMock
    ): string {
        if ($studyDays === 0) {
            return 'No strong weekly pattern yet. One or two more sessions will make the coach sharper and unlock a cleaner review signal.';
        }

        return match ($focus['code']) {
            'due_revision' => sprintf(
                'You studied on %d of the last 7 days with %d practice questions, but %d revision items are already due. Clear revision first, then continue new practice.',
                $studyDays,
                $weeklyPracticeVolume,
                $revisionQueue->count()
            ),
            'weak_subject_recovery' => sprintf(
                'You studied on %d of the last 7 days, and %s is still lagging at %s%% accuracy. The next focused block should recover that subject.',
                $studyDays,
                (string) ($weakestSubject['name'] ?? 'your weakest subject'),
                rtrim(rtrim(number_format((float) ($weakestSubject['accuracy'] ?? 0), 1), '0'), '.')
            ),
            'mock_refresh' => $daysSinceMock === null
                ? sprintf(
                    'You studied on %d of the last 7 days, but you still need a submitted mock so the coach can calibrate the next week properly.',
                    $studyDays
                )
                : sprintf(
                    'You studied on %d of the last 7 days, but your last mock is %d days old. A fresh mock will sharpen the next coach decisions.',
                    $studyDays,
                    $daysSinceMock
                ),
            'consistency_build' => sprintf(
                'You studied on %d of the last 7 days. One more guided session will turn this into a stable weekly pattern.',
                $studyDays
            ),
            default => sprintf(
                'You studied on %d of the last 7 days with %d practice questions, and the weekly pattern looks stable. Keep following the guided coach flow.',
                $studyDays,
                $weeklyPracticeVolume
            ),
        };
    }

    protected function daysSinceMock(?MockAttempt $latestSubmittedMock): ?int
    {
        if (! $latestSubmittedMock?->submitted_at) {
            return null;
        }

        return max(0, (int) floor($latestSubmittedMock->submitted_at->diffInSeconds(now()) / 86400));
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
