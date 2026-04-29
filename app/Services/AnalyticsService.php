<?php

namespace App\Services;

use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyPracticeSessionQuestion;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AnalyticsService
{
    public function overview(User $user): array
    {
        $practiceAnswers = TaxonomyPracticeSessionQuestion::query()
            ->whereHas('session', fn ($query) => $query->where('user_id', $user->id))
            ->whereNotNull('is_correct')
            ->get();

        $mockAnswers = TaxonomyMockAttemptAnswer::query()
            ->whereHas('attempt', fn ($query) => $query->where('user_id', $user->id))
            ->whereNotNull('is_correct')
            ->get();

        $allAnswers = $practiceAnswers->concat($mockAnswers);
        $attempted = $allAnswers->count();
        $correct = $allAnswers->where('is_correct', true)->count();
        $studySeconds = (int) TaxonomyPracticeSession::query()->where('user_id', $user->id)->sum('time_spent_seconds')
            + (int) TaxonomyMockAttempt::query()->where('user_id', $user->id)->sum('time_spent_seconds');
        $recentAccuracy = $this->calculateRecentAccuracy($user);
        $recentMockAverage = $this->calculateRecentMockAverage($user);
        $performanceTrend = $this->calculatePerformanceTrend($user);

        return [
            'attempted' => $attempted,
            'accuracy' => $attempted > 0 ? round(($correct / $attempted) * 100, 1) : 0,
            'study_hours' => round($studySeconds / 3600, 1),
            'streak' => $this->calculateStreak($user),
            'mock_average' => round((float) TaxonomyMockAttempt::query()->where('user_id', $user->id)->where('status', 'submitted')->avg('accuracy'), 1),
            'recent_accuracy' => $recentAccuracy['score'],
            'recent_accuracy_attempts' => $recentAccuracy['attempts'],
            'recent_mock_average' => $recentMockAverage['score'],
            'recent_mock_count' => $recentMockAverage['count'],
            'performance_trend' => $performanceTrend,
        ];
    }

    public function subjectPerformance(User $user): array
    {
        $practice = TaxonomyPracticeSessionQuestion::query()
            ->with('question.categoryTopic.masterTopic.subject')
            ->whereHas('session', fn ($query) => $query->where('user_id', $user->id))
            ->whereNotNull('is_correct')
            ->get()
            ->map(function (TaxonomyPracticeSessionQuestion $row) {
                $subject = $row->question?->categoryTopic?->masterTopic?->subject;

                return [
                    'subject_id' => $subject?->id,
                    'subject_name' => $subject?->name,
                    'subject_icon' => $subject?->icon,
                    'is_correct' => (bool) $row->is_correct,
                    'time_spent_seconds' => (int) $row->time_spent_seconds,
                    'created_at' => $row->created_at,
                ];
            });

        $mock = TaxonomyMockAttemptAnswer::query()
            ->with('question.categoryTopic.masterTopic.subject')
            ->whereHas('attempt', fn ($query) => $query->where('user_id', $user->id))
            ->whereNotNull('is_correct')
            ->get()
            ->map(function (TaxonomyMockAttemptAnswer $row) {
                $subject = $row->question?->categoryTopic?->masterTopic?->subject;

                return [
                    'subject_id' => $subject?->id,
                    'subject_name' => $subject?->name,
                    'subject_icon' => $subject?->icon,
                    'is_correct' => (bool) $row->is_correct,
                    'time_spent_seconds' => (int) $row->time_spent_seconds,
                    'created_at' => $row->created_at,
                ];
            });

        return $practice->concat($mock)
            ->filter(fn (array $row) => ! empty($row['subject_id']))
            ->groupBy('subject_id')
            ->map(function (Collection $rows) {
                $first = $rows->first();
                $rows = $rows->sortByDesc('created_at')->values();
                $attempts = $rows->count();
                $correct = $rows->where('is_correct', true)->count();
                $accuracy = $attempts > 0 ? (($correct / $attempts) * 100) : 0;
                $recentRows = $rows
                    ->filter(fn (array $row) => $row['created_at'] && Carbon::parse($row['created_at'])->gte(Carbon::now()->subDays(30)))
                    ->take(200)
                    ->values();
                $recentAttempts = $recentRows->count();
                $recentCorrect = $recentRows->where('is_correct', true)->count();
                $recentAccuracy = $recentAttempts > 0 ? (($recentCorrect / $recentAttempts) * 100) : 0;
                $trend = $this->subjectTrend($rows);
                $totalTimeSeconds = (int) $rows->sum('time_spent_seconds');
                $subjectReadiness = $this->subjectReadiness($accuracy, $recentAccuracy, $attempts, $recentAttempts);

                return [
                    'id' => (int) $first['subject_id'],
                    'name' => $first['subject_name'],
                    'icon' => $first['subject_icon'],
                    'attempts' => $attempts,
                    'accuracy' => round($accuracy, 1),
                    'avg_time' => round((float) $rows->avg('time_spent_seconds'), 1),
                    'total_time_seconds' => $totalTimeSeconds,
                    'study_hours' => round($totalTimeSeconds / 3600, 1),
                    'recent_accuracy' => round($recentAccuracy, 1),
                    'recent_attempts' => $recentAttempts,
                    'trend' => $trend,
                    'subject_readiness' => $subjectReadiness,
                    'mastery' => $this->masteryLabel($accuracy),
                ];
            })
            ->sortByDesc('attempts')
            ->values()
            ->all();
    }

    public function trends(User $user): array
    {
        $days = collect(range(6, 0))->map(function (int $offset) use ($user) {
            $date = Carbon::today()->subDays($offset);

            $practiceAnswers = TaxonomyPracticeSessionQuestion::query()
                ->whereHas('session', fn ($query) => $query
                    ->where('user_id', $user->id)
                    ->whereDate('created_at', $date))
                ->whereNotNull('is_correct')
                ->get();

            $mockAnswers = TaxonomyMockAttemptAnswer::query()
                ->whereHas('attempt', fn ($query) => $query
                    ->where('user_id', $user->id)
                    ->whereDate('created_at', $date))
                ->whereNotNull('is_correct')
                ->get();

            $answers = $practiceAnswers->concat($mockAnswers);
            $attempts = $answers->count();
            $accuracy = $attempts ? round(($answers->where('is_correct', true)->count() / $attempts) * 100, 1) : 0;

            return [
                'day' => $date->format('D'),
                'date' => $date->toDateString(),
                'accuracy' => $accuracy,
                'volume' => $attempts,
            ];
        });

        return [
            'accuracy' => $days->pluck('accuracy'),
            'study_volume' => $days->pluck('volume'),
            'timeline' => $days->toArray(),
        ];
    }

    public function milestones(User $user): array
    {
        $overview = $this->overview($user);
        $mocks = TaxonomyMockAttempt::query()->where('user_id', $user->id)->count();
        $subjects = collect($this->subjectPerformance($user));

        return collect([
            ['title' => '100 Questions Solved', 'done' => $overview['attempted'] >= 100, 'share_type' => 'progress'],
            ['title' => '7 Day Streak', 'done' => $overview['streak'] >= 7, 'share_type' => 'streak'],
            ['title' => '5 Mocks Completed', 'done' => $mocks >= 5, 'share_type' => 'mock_result'],
            ['title' => 'One Subject Mastered', 'done' => $subjects->contains(fn ($subject) => $subject['accuracy'] >= 75), 'share_type' => 'improvement'],
        ])->toArray();
    }

    protected function calculateStreak(User $user): int
    {
        $practiceDays = collect(
            TaxonomyPracticeSession::query()
                ->where('user_id', $user->id)
                ->selectRaw('DATE(created_at) as study_day')
                ->groupBy('study_day')
                ->pluck('study_day')
        );

        $mockDays = collect(
            TaxonomyMockAttempt::query()
                ->where('user_id', $user->id)
                ->selectRaw('DATE(created_at) as study_day')
                ->groupBy('study_day')
                ->pluck('study_day')
        );

        $days = $practiceDays
            ->concat($mockDays)
            ->filter()
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->unique()
            ->values();

        $streak = 0;
        $cursor = Carbon::today();

        while ($days->contains($cursor->toDateString())) {
            $streak++;
            $cursor->subDay();
        }

        return $streak;
    }

    protected function masteryLabel(float $accuracy): string
    {
        return match (true) {
            $accuracy >= 80 => 'Mastering',
            $accuracy >= 65 => 'Improving',
            $accuracy >= 45 => 'Recovering',
            default => 'Weak',
        };
    }

    protected function subjectTrend(Collection $rows): array
    {
        if ($rows->count() < 6) {
            return [
                'label' => 'Building',
                'delta' => 0.0,
                'direction' => 'flat',
                'score' => 28,
                'basis' => 'low_data',
            ];
        }

        $currentStart = Carbon::today()->subDays(6)->startOfDay();
        $previousStart = Carbon::today()->subDays(13)->startOfDay();

        $currentRows = $rows->filter(fn (array $row) => $row['created_at'] && Carbon::parse($row['created_at'])->gte($currentStart));
        $previousRows = $rows->filter(fn (array $row) => $row['created_at'] && Carbon::parse($row['created_at'])->gte($previousStart) && Carbon::parse($row['created_at'])->lt($currentStart));

        $currentScore = $currentRows->count() > 0 ? (($currentRows->where('is_correct', true)->count() / $currentRows->count()) * 100) : 0;
        $previousScore = $previousRows->count() > 0 ? (($previousRows->where('is_correct', true)->count() / $previousRows->count()) * 100) : 0;
        $delta = round($currentScore - $previousScore, 1);

        return $this->buildTrendPayload($delta, 'accuracy', $currentScore);
    }

    protected function subjectReadiness(float $accuracy, float $recentAccuracy, int $attempts, int $recentAttempts): int
    {
        $baseline = 48;
        $signal = $recentAttempts > 0
            ? (($recentAccuracy * 0.7) + ($accuracy * 0.3))
            : $accuracy;
        $confidence = min(1, $attempts / 24);
        $score = $baseline + (($signal - $baseline) * $confidence);

        return (int) round(max(25, min(98, $score)));
    }

    protected function calculateRecentAccuracy(User $user, int $days = 30, int $limit = 200): array
    {
        $windowStart = Carbon::now()->subDays($days);
        $rows = $this->recentAnswerRows($user, $windowStart, $limit);
        $attempts = $rows->count();
        $correct = $rows->where('is_correct', true)->count();

        return [
            'score' => $attempts > 0 ? round(($correct / $attempts) * 100, 1) : 0.0,
            'attempts' => $attempts,
        ];
    }

    protected function calculateRecentMockAverage(User $user, int $limit = 3): array
    {
        $recentMocks = TaxonomyMockAttempt::query()
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->latest('submitted_at')
            ->take($limit)
            ->get(['accuracy']);

        return [
            'score' => round((float) $recentMocks->avg('accuracy'), 1),
            'count' => $recentMocks->count(),
        ];
    }

    protected function calculatePerformanceTrend(User $user): array
    {
        $submittedMocks = TaxonomyMockAttempt::query()
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->latest('submitted_at')
            ->take(6)
            ->get(['score', 'accuracy', 'submitted_at']);

        if ($submittedMocks->count() >= 2) {
            $recentGroup = $submittedMocks->take(3);
            $previousGroup = $submittedMocks->slice(3, 3);

            if ($previousGroup->isNotEmpty()) {
                $delta = round(((float) $recentGroup->avg('accuracy')) - ((float) $previousGroup->avg('accuracy')), 1);

                return $this->buildTrendPayload($delta, 'mock', (float) $recentGroup->avg('accuracy'));
            }
        }

        $currentStart = Carbon::today()->subDays(6)->startOfDay();
        $previousStart = Carbon::today()->subDays(13)->startOfDay();
        $currentWindow = $this->windowAccuracy($user, $currentStart, Carbon::tomorrow()->startOfDay());
        $previousWindow = $this->windowAccuracy($user, $previousStart, $currentStart);

        if (($currentWindow['attempts'] + $previousWindow['attempts']) < 10) {
            return [
                'label' => 'Building',
                'delta' => 0.0,
                'direction' => 'flat',
                'score' => 28,
                'basis' => 'low_data',
            ];
        }

        if ($currentWindow['attempts'] > 0 || $previousWindow['attempts'] > 0) {
            $delta = round($currentWindow['score'] - $previousWindow['score'], 1);

            return $this->buildTrendPayload($delta, 'accuracy', $currentWindow['score']);
        }

        return [
            'label' => 'Building',
            'delta' => 0.0,
            'direction' => 'flat',
            'score' => 28,
            'basis' => 'none',
        ];
    }

    protected function recentAnswerRows(User $user, Carbon $windowStart, int $limit): Collection
    {
        $practiceRows = TaxonomyPracticeSessionQuestion::query()
            ->whereHas('session', fn ($query) => $query->where('user_id', $user->id))
            ->whereNotNull('is_correct')
            ->where('created_at', '>=', $windowStart)
            ->get(['is_correct', 'created_at'])
            ->map(fn (TaxonomyPracticeSessionQuestion $row) => [
                'is_correct' => (bool) $row->is_correct,
                'created_at' => $row->created_at,
            ]);

        $mockRows = TaxonomyMockAttemptAnswer::query()
            ->whereHas('attempt', fn ($query) => $query->where('user_id', $user->id))
            ->whereNotNull('is_correct')
            ->where('created_at', '>=', $windowStart)
            ->get(['is_correct', 'created_at'])
            ->map(fn (TaxonomyMockAttemptAnswer $row) => [
                'is_correct' => (bool) $row->is_correct,
                'created_at' => $row->created_at,
            ]);

        return $practiceRows
            ->concat($mockRows)
            ->sortByDesc('created_at')
            ->values()
            ->take($limit)
            ->values();
    }

    protected function windowAccuracy(User $user, Carbon $start, Carbon $end): array
    {
        $practiceRows = TaxonomyPracticeSessionQuestion::query()
            ->whereHas('session', fn ($query) => $query->where('user_id', $user->id))
            ->whereNotNull('is_correct')
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->get(['is_correct']);

        $mockRows = TaxonomyMockAttemptAnswer::query()
            ->whereHas('attempt', fn ($query) => $query->where('user_id', $user->id))
            ->whereNotNull('is_correct')
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->get(['is_correct']);

        $rows = $practiceRows->concat($mockRows);
        $attempts = $rows->count();
        $correct = $rows->where('is_correct', true)->count();

        return [
            'score' => $attempts > 0 ? round(($correct / $attempts) * 100, 1) : 0.0,
            'attempts' => $attempts,
        ];
    }

    protected function buildTrendPayload(float $delta, string $basis, ?float $currentScore = null): array
    {
        [$label, $direction, $score] = match (true) {
            $currentScore !== null && $currentScore < 25 && $delta >= 5 => ['Recovering', 'up', 40],
            $currentScore !== null && $currentScore < 25 => ['Building', 'flat', 26],
            $currentScore !== null && $currentScore < 45 && $delta >= 5 => ['Recovering', 'up', 48],
            $delta >= 5 => ['Improving', 'up', 82],
            $delta <= -5 => ['Needs Focus', 'down', 36],
            default => ['Stable', 'flat', 58],
        };

        return [
            'label' => $label,
            'delta' => $delta,
            'direction' => $direction,
            'score' => $score,
            'basis' => $basis,
        ];
    }
}
