<?php

namespace App\Services;

use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyPracticeSessionQuestion;
use App\Models\TaxonomyRevisionItem;
use App\Models\UserActivityLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class AnalyticsService
{
    protected const SUBJECT_READINESS_MAX = 96.0;

    public function __construct(
        protected ExamCatalogBridgeService $examCatalogBridge,
    ) {
    }

    public function overview(User $user): array
    {
        $taxonomyExamId = $this->resolveSelectedTaxonomyExamId($user);

        $practiceAnswers = TaxonomyPracticeSessionQuestion::query()
            ->whereHas('session', function ($query) use ($user, $taxonomyExamId) {
                $query->where('user_id', $user->id);

                if ($taxonomyExamId) {
                    $query->where('taxonomy_exam_id', $taxonomyExamId);
                }
            })
            ->whereNotNull('is_correct')
            ->get();

        $mockAnswers = TaxonomyMockAttemptAnswer::query()
            ->whereHas('attempt', function ($query) use ($user, $taxonomyExamId) {
                $query
                    ->where('user_id', $user->id)
                    ->where('status', 'submitted')
                    ->whereNotNull('submitted_at');

                if ($taxonomyExamId) {
                    $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $taxonomyExamId));
                }
            })
            ->whereNotNull('is_correct')
            ->get();

        $allAnswers = $practiceAnswers->concat($mockAnswers);
        $attempted = $allAnswers->count();
        $mockAttempted = $mockAnswers->count();
        $mockCorrect = $mockAnswers->where('is_correct', true)->count();
        $studySeconds = (int) TaxonomyPracticeSession::query()
                ->where('user_id', $user->id)
                ->when($taxonomyExamId, fn ($query) => $query->where('taxonomy_exam_id', $taxonomyExamId))
                ->sum('time_spent_seconds')
            + (int) TaxonomyMockAttempt::query()
                ->where('user_id', $user->id)
                ->when($taxonomyExamId, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $taxonomyExamId)))
                ->sum('time_spent_seconds');
        $recentAccuracy = $this->calculateRecentAccuracy($user, $taxonomyExamId);
        $recentMockAverage = $this->calculateRecentMockAverage($user, $taxonomyExamId);
        $performanceTrend = $this->calculatePerformanceTrend($user, $taxonomyExamId);

        return [
            'attempted' => $attempted,
            'accuracy' => $mockAttempted > 0 ? round(($mockCorrect / $mockAttempted) * 100, 1) : 0,
            'study_hours' => round($studySeconds / 3600, 1),
            'streak' => $this->calculateStreak($user, $taxonomyExamId),
            'mock_average' => round((float) TaxonomyMockAttempt::query()
                ->where('user_id', $user->id)
                ->where('status', 'submitted')
                ->when($taxonomyExamId, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $taxonomyExamId)))
                ->avg('accuracy'), 1),
            'recent_accuracy' => $recentAccuracy['score'],
            'recent_accuracy_attempts' => $recentAccuracy['attempts'],
            'recent_mock_average' => $recentMockAverage['score'],
            'recent_mock_count' => $recentMockAverage['count'],
            'performance_trend' => $performanceTrend,
        ];
    }

    public function subjectPerformance(User $user): array
    {
        $taxonomyExamId = $this->resolveSelectedTaxonomyExamId($user);
        $qualifiedPracticeSessions = $this->qualifiedPracticeSessions($user, $taxonomyExamId);
        $submittedMockAttempts = $this->submittedMockAttempts($user, $taxonomyExamId);
        $practiceRows = $this->subjectPracticeRows($qualifiedPracticeSessions);
        $mockRows = $this->subjectMockRows($submittedMockAttempts);
        $practiceEvents = $this->subjectPracticeEvents($qualifiedPracticeSessions);
        $mockEvents = $this->subjectMockEvents($submittedMockAttempts);
        $allRows = $practiceRows->concat($mockRows)
            ->filter(fn (array $row) => ! empty($row['subject_id']))
            ->values();
        $allEvents = $practiceEvents->concat($mockEvents)
            ->filter(fn (array $event) => ! empty($event['subject_id']))
            ->sortByDesc('occurred_at')
            ->values();

        return $allRows
            ->groupBy('subject_id')
            ->map(function (Collection $rows) use ($allEvents, $user) {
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
                $subjectId = (int) $first['subject_id'];
                $subjectEvents = $allEvents
                    ->where('subject_id', $subjectId)
                    ->sortByDesc('occurred_at')
                    ->values();
                $mockEvents = $subjectEvents
                    ->where('source', 'mock')
                    ->sortByDesc('occurred_at')
                    ->values();
                $trend = $this->subjectTrendV2($rows, $subjectEvents, $mockEvents);
                $totalTimeSeconds = (int) round($subjectEvents->sum('allocated_study_seconds'));
                $subjectReadiness = $this->subjectReadinessV2($user, $subjectId, $rows, $subjectEvents, $mockEvents);

                return [
                    'id' => (int) $first['subject_id'],
                    'name' => $first['subject_name'],
                    'icon' => $first['subject_icon'],
                    'attempts' => $attempts,
                    'accuracy' => round($accuracy, 1),
                    'avg_time' => round((float) $rows->avg('time_spent_seconds'), 1),
                    'total_time_seconds' => $totalTimeSeconds,
                    'study_hours' => round($totalTimeSeconds / 3600, 1),
                    'study_time_display' => $this->formatStudyTime($totalTimeSeconds),
                    'recent_accuracy' => round($recentAccuracy, 1),
                    'recent_attempts' => $recentAttempts,
                    'trend' => $trend,
                    'subject_readiness' => (int) ($subjectReadiness['score'] ?? 45),
                    'subject_readiness_meta' => $subjectReadiness['meta'],
                    'subject_readiness_breakdown' => $subjectReadiness['breakdown'],
                    'questions_practiced' => $attempts,
                    'mastery' => $this->masteryLabel($accuracy),
                ];
            })
            ->sortByDesc('attempts')
            ->values()
            ->all();
    }

    public function trends(User $user): array
    {
        $taxonomyExamId = $this->resolveSelectedTaxonomyExamId($user);

        $days = collect(range(6, 0))->map(function (int $offset) use ($user, $taxonomyExamId) {
            $date = Carbon::today()->subDays($offset);

            $practiceAnswers = TaxonomyPracticeSessionQuestion::query()
                ->whereHas('session', function ($query) use ($user, $taxonomyExamId, $date) {
                    $query
                        ->where('user_id', $user->id)
                        ->whereDate('created_at', $date);

                    if ($taxonomyExamId) {
                        $query->where('taxonomy_exam_id', $taxonomyExamId);
                    }
                })
                ->whereNotNull('is_correct')
                ->get();

            $mockAnswers = TaxonomyMockAttemptAnswer::query()
                ->whereHas('attempt', function ($query) use ($user, $taxonomyExamId, $date) {
                    $query
                        ->where('user_id', $user->id)
                        ->whereDate('created_at', $date);

                    if ($taxonomyExamId) {
                        $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $taxonomyExamId));
                    }
                })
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
        $taxonomyExamId = $this->resolveSelectedTaxonomyExamId($user);
        $overview = $this->overview($user);
        $mocks = TaxonomyMockAttempt::query()
            ->where('user_id', $user->id)
            ->when($taxonomyExamId, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $taxonomyExamId)))
            ->count();
        $subjects = collect($this->subjectPerformance($user));

        return collect([
            ['title' => '100 Questions Solved', 'done' => $overview['attempted'] >= 100, 'share_type' => 'progress'],
            ['title' => '7 Day Streak', 'done' => $overview['streak'] >= 7, 'share_type' => 'streak'],
            ['title' => '5 Mocks Completed', 'done' => $mocks >= 5, 'share_type' => 'mock_result'],
            ['title' => 'One Subject Mastered', 'done' => $subjects->contains(fn ($subject) => $subject['accuracy'] >= 75), 'share_type' => 'improvement'],
        ])->toArray();
    }

    protected function calculateStreak(User $user, ?int $taxonomyExamId = null): int
    {
        $activityDateAvailable = Schema::hasColumn('user_activity_logs', 'activity_date');

        $days = UserActivityLog::query()
            ->where('user_id', $user->id)
            ->whereIn('action', ['daily_seen', 'login'])
            ->orderByDesc('created_at')
            ->get($activityDateAvailable ? ['activity_date', 'created_at'] : ['created_at'])
            ->map(function (UserActivityLog $log) {
                if ($log->activity_date) {
                    return $log->activity_date->toDateString();
                }

                return $log->created_at
                    ? Carbon::parse($log->created_at)->toDateString()
                    : null;
            })
            ->filter()
            ->values()
            ->toBase();

        if ($user->last_seen_at) {
            $days->push($user->last_seen_at->toDateString());
        }

        if ($days->isEmpty() && $user->created_at && Carbon::parse($user->created_at)->isToday()) {
            $days->push(Carbon::parse($user->created_at)->toDateString());
        }

        $days = $days->unique()->values();

        if ($days->isEmpty()) {
            return 0;
        }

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

    protected function calculateRecentAccuracy(User $user, ?int $taxonomyExamId = null, int $days = 30, int $limit = 200): array
    {
        $windowStart = Carbon::now()->subDays($days);
        $recentMocks = TaxonomyMockAttempt::query()
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->where('submitted_at', '>=', $windowStart)
            ->when($taxonomyExamId, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $taxonomyExamId)))
            ->latest('submitted_at')
            ->take($limit)
            ->get(['accuracy']);

        return [
            'score' => round((float) $recentMocks->avg('accuracy'), 1),
            'attempts' => $recentMocks->count(),
        ];
    }

    protected function calculateRecentMockAverage(User $user, ?int $taxonomyExamId = null, int $limit = 3): array
    {
        $recentMocks = TaxonomyMockAttempt::query()
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->when($taxonomyExamId, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $taxonomyExamId)))
            ->latest('submitted_at')
            ->take($limit)
            ->get(['accuracy']);

        return [
            'score' => round((float) $recentMocks->avg('accuracy'), 1),
            'count' => $recentMocks->count(),
        ];
    }

    protected function calculatePerformanceTrend(User $user, ?int $taxonomyExamId = null): array
    {
        $submittedMocks = TaxonomyMockAttempt::query()
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->when($taxonomyExamId, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $taxonomyExamId)))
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
        $currentWindow = $this->windowAccuracy($user, $currentStart, Carbon::tomorrow()->startOfDay(), $taxonomyExamId);
        $previousWindow = $this->windowAccuracy($user, $previousStart, $currentStart, $taxonomyExamId);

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

    protected function recentAnswerRows(User $user, Carbon $windowStart, int $limit, ?int $taxonomyExamId = null): Collection
    {
        $practiceRows = TaxonomyPracticeSessionQuestion::query()
            ->whereHas('session', function ($query) use ($user, $taxonomyExamId) {
                $query->where('user_id', $user->id);

                if ($taxonomyExamId) {
                    $query->where('taxonomy_exam_id', $taxonomyExamId);
                }
            })
            ->whereNotNull('is_correct')
            ->where('created_at', '>=', $windowStart)
            ->get(['is_correct', 'created_at'])
            ->map(fn (TaxonomyPracticeSessionQuestion $row) => [
                'is_correct' => (bool) $row->is_correct,
                'created_at' => $row->created_at,
            ]);

        $mockRows = TaxonomyMockAttemptAnswer::query()
            ->whereHas('attempt', function ($query) use ($user, $taxonomyExamId) {
                $query->where('user_id', $user->id);

                if ($taxonomyExamId) {
                    $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $taxonomyExamId));
                }
            })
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

    protected function windowAccuracy(User $user, Carbon $start, Carbon $end, ?int $taxonomyExamId = null): array
    {
        $practiceRows = TaxonomyPracticeSessionQuestion::query()
            ->whereHas('session', function ($query) use ($user, $taxonomyExamId) {
                $query->where('user_id', $user->id);

                if ($taxonomyExamId) {
                    $query->where('taxonomy_exam_id', $taxonomyExamId);
                }
            })
            ->whereNotNull('is_correct')
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->get(['is_correct']);

        $mockRows = TaxonomyMockAttemptAnswer::query()
            ->whereHas('attempt', function ($query) use ($user, $taxonomyExamId) {
                $query->where('user_id', $user->id);

                if ($taxonomyExamId) {
                    $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $taxonomyExamId));
                }
            })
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

    protected function qualifiedPracticeSessions(User $user, ?int $taxonomyExamId = null): Collection
    {
        return TaxonomyPracticeSession::query()
            ->with(['sessionQuestions.question.categoryTopic.masterTopic.subject'])
            ->where('user_id', $user->id)
            ->where('status', 'completed')
            ->where('answered_count', '>=', 5)
            ->when($taxonomyExamId, fn ($query) => $query->where('taxonomy_exam_id', $taxonomyExamId))
            ->get([
                'id',
                'taxonomy_exam_id',
                'answered_count',
                'time_spent_seconds',
                'started_at',
                'completed_at',
                'updated_at',
                'created_at',
            ]);
    }

    protected function submittedMockAttempts(User $user, ?int $taxonomyExamId = null): Collection
    {
        return TaxonomyMockAttempt::query()
            ->with(['answers.question.categoryTopic.masterTopic.subject'])
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->when($taxonomyExamId, fn ($query) => $query->whereHas('mockTest', fn ($mockQuery) => $mockQuery->where('taxonomy_exam_id', $taxonomyExamId)))
            ->get([
                'id',
                'taxonomy_mock_id',
                'time_spent_seconds',
                'submitted_at',
                'updated_at',
                'created_at',
            ]);
    }

    protected function resolveSelectedTaxonomyExamId(User $user): ?int
    {
        if (! $user->selected_exam_id) {
            return TaxonomyExam::query()->where('is_active', true)->value('id');
        }

        return $this->examCatalogBridge->resolveTaxonomyExamId($user->selected_exam_id)
            ?: TaxonomyExam::query()->where('is_active', true)->value('id');
    }

    protected function subjectPracticeRows(Collection $sessions): Collection
    {
        return $sessions->flatMap(function (TaxonomyPracticeSession $session) {
            $eventAt = $session->completed_at ?: $session->updated_at ?: $session->created_at;

            return collect($session->sessionQuestions)
                ->filter(fn (TaxonomyPracticeSessionQuestion $row) => $row->is_correct !== null)
                ->map(function (TaxonomyPracticeSessionQuestion $row) use ($eventAt) {
                    $subject = $row->question?->categoryTopic?->masterTopic?->subject;
                    $masterTopic = $row->question?->categoryTopic?->masterTopic;

                    return [
                        'subject_id' => (int) ($subject?->id ?? 0),
                        'subject_name' => $subject?->name,
                        'subject_icon' => $subject?->icon,
                        'master_topic_id' => (int) ($masterTopic?->id ?? 0),
                        'question_id' => (int) ($row->taxonomy_question_id ?? 0),
                        'is_correct' => (bool) $row->is_correct,
                        'time_spent_seconds' => (int) $row->time_spent_seconds,
                        'created_at' => $eventAt ?: $row->created_at,
                    ];
                });
        })->values();
    }

    protected function subjectMockRows(Collection $attempts): Collection
    {
        return $attempts->flatMap(function (TaxonomyMockAttempt $attempt) {
            $eventAt = $attempt->submitted_at ?: $attempt->updated_at ?: $attempt->created_at;

            return collect($attempt->answers)
                ->filter(fn (TaxonomyMockAttemptAnswer $row) => $row->is_correct !== null)
                ->map(function (TaxonomyMockAttemptAnswer $row) use ($eventAt) {
                    $subject = $row->question?->categoryTopic?->masterTopic?->subject;
                    $masterTopic = $row->question?->categoryTopic?->masterTopic;

                    return [
                        'subject_id' => (int) ($subject?->id ?? 0),
                        'subject_name' => $subject?->name,
                        'subject_icon' => $subject?->icon,
                        'master_topic_id' => (int) ($masterTopic?->id ?? 0),
                        'question_id' => (int) ($row->taxonomy_question_id ?? 0),
                        'is_correct' => (bool) $row->is_correct,
                        'time_spent_seconds' => (int) $row->time_spent_seconds,
                        'created_at' => $eventAt ?: $row->created_at,
                    ];
                });
        })->values();
    }

    protected function subjectPracticeEvents(Collection $sessions): Collection
    {
        return $sessions->flatMap(function (TaxonomyPracticeSession $session) {
            $eventAt = $session->completed_at ?: $session->updated_at ?: $session->created_at;
            $answeredRows = collect($session->sessionQuestions)
                ->filter(fn (TaxonomyPracticeSessionQuestion $row) => $row->is_correct !== null)
                ->values();

            if ($answeredRows->isEmpty()) {
                return collect();
            }

            return $this->buildSubjectEventsFromRows(
                $answeredRows->map(fn (TaxonomyPracticeSessionQuestion $row) => [
                    'subject_id' => (int) ($row->question?->categoryTopic?->masterTopic?->subject?->id ?? 0),
                    'subject_name' => $row->question?->categoryTopic?->masterTopic?->subject?->name,
                    'subject_icon' => $row->question?->categoryTopic?->masterTopic?->subject?->icon,
                    'master_topic_id' => (int) ($row->question?->categoryTopic?->masterTopic?->id ?? 0),
                    'question_id' => (int) ($row->taxonomy_question_id ?? 0),
                    'is_correct' => (bool) $row->is_correct,
                    'time_spent_seconds' => (int) $row->time_spent_seconds,
                ]),
                max(0, (int) $session->time_spent_seconds),
                $eventAt,
                'practice'
            );
        })->values();
    }

    protected function subjectMockEvents(Collection $attempts): Collection
    {
        return $attempts->flatMap(function (TaxonomyMockAttempt $attempt) {
            $eventAt = $attempt->submitted_at ?: $attempt->updated_at ?: $attempt->created_at;
            $answeredRows = collect($attempt->answers)
                ->filter(fn (TaxonomyMockAttemptAnswer $row) => $row->is_correct !== null)
                ->values();

            if ($answeredRows->isEmpty()) {
                return collect();
            }

            return $this->buildSubjectEventsFromRows(
                $answeredRows->map(fn (TaxonomyMockAttemptAnswer $row) => [
                    'subject_id' => (int) ($row->question?->categoryTopic?->masterTopic?->subject?->id ?? 0),
                    'subject_name' => $row->question?->categoryTopic?->masterTopic?->subject?->name,
                    'subject_icon' => $row->question?->categoryTopic?->masterTopic?->subject?->icon,
                    'master_topic_id' => (int) ($row->question?->categoryTopic?->masterTopic?->id ?? 0),
                    'question_id' => (int) ($row->taxonomy_question_id ?? 0),
                    'is_correct' => (bool) $row->is_correct,
                    'time_spent_seconds' => (int) $row->time_spent_seconds,
                ]),
                max(0, (int) $attempt->time_spent_seconds),
                $eventAt,
                'mock'
            );
        })->values();
    }

    protected function buildSubjectEventsFromRows(Collection $rows, int $eventSeconds, $eventAt, string $source): Collection
    {
        $rows = $rows
            ->filter(fn (array $row) => ! empty($row['subject_id']))
            ->values();

        if ($rows->isEmpty()) {
            return collect();
        }

        $totalAnswerTime = max(0, (int) $rows->sum('time_spent_seconds'));
        $totalAnswered = max(1, $rows->count());
        $effectiveSeconds = $eventSeconds > 0 ? $eventSeconds : $totalAnswerTime;

        return $rows
            ->groupBy('subject_id')
            ->map(function (Collection $subjectRows) use ($totalAnswerTime, $totalAnswered, $effectiveSeconds, $eventAt, $source) {
                $first = $subjectRows->first();
                $answeredCount = $subjectRows->count();
                $correctCount = $subjectRows->where('is_correct', true)->count();
                $answerTime = max(0, (int) $subjectRows->sum('time_spent_seconds'));
                $share = $totalAnswerTime > 0
                    ? ($answerTime / max(1, $totalAnswerTime))
                    : ($answeredCount / max(1, $totalAnswered));
                $allocatedSeconds = $effectiveSeconds > 0
                    ? (int) round($effectiveSeconds * $share)
                    : $answerTime;

                return [
                    'subject_id' => (int) ($first['subject_id'] ?? 0),
                    'subject_name' => $first['subject_name'] ?? null,
                    'subject_icon' => $first['subject_icon'] ?? null,
                    'answered_count' => $answeredCount,
                    'correct_count' => $correctCount,
                    'accuracy' => $answeredCount > 0 ? round(($correctCount / $answeredCount) * 100, 1) : 0.0,
                    'allocated_study_seconds' => max(0, $allocatedSeconds),
                    'master_topic_ids' => $subjectRows->pluck('master_topic_id')->filter()->unique()->values()->all(),
                    'question_ids' => $subjectRows->pluck('question_id')->filter()->unique()->values()->all(),
                    'occurred_at' => $eventAt,
                    'source' => $source,
                ];
            })
            ->values();
    }

    protected function subjectTrendV2(Collection $rows, Collection $subjectEvents, Collection $mockEvents): array
    {
        $mockEvents = $mockEvents
            ->filter(fn (array $event) => ($event['answered_count'] ?? 0) >= 3)
            ->sortByDesc('occurred_at')
            ->values();

        if ($mockEvents->count() >= 4) {
            $recentMocks = $mockEvents->take(3)->values();
            $previousMocks = $mockEvents->slice(3, 3)->values();

            if ($recentMocks->count() >= 2 && $previousMocks->count() >= 2) {
                $recentScore = round((float) $recentMocks->avg('accuracy'), 1);
                $previousScore = round((float) $previousMocks->avg('accuracy'), 1);

                return $this->buildTrendPayload($recentScore - $previousScore, 'mock', $recentScore);
            }
        }

        $currentStart = Carbon::today()->subDays(13)->startOfDay();
        $previousStart = Carbon::today()->subDays(27)->startOfDay();
        $currentRows = $rows->filter(fn (array $row) => $row['created_at'] && Carbon::parse($row['created_at'])->gte($currentStart))->values();
        $previousRows = $rows->filter(fn (array $row) => $row['created_at'] && Carbon::parse($row['created_at'])->gte($previousStart) && Carbon::parse($row['created_at'])->lt($currentStart))->values();

        if (($currentRows->count() + $previousRows->count()) < 12 || $currentRows->count() < 4 || $previousRows->count() < 4) {
            return [
                'label' => 'Building',
                'delta' => 0.0,
                'direction' => 'flat',
                'score' => 28,
                'basis' => 'low_data',
            ];
        }

        $currentScore = round(($currentRows->where('is_correct', true)->count() / max(1, $currentRows->count())) * 100, 1);
        $previousScore = round(($previousRows->where('is_correct', true)->count() / max(1, $previousRows->count())) * 100, 1);

        return $this->buildTrendPayload($currentScore - $previousScore, 'practice', $currentScore);
    }

    protected function subjectReadinessV2(User $user, int $subjectId, Collection $rows, Collection $subjectEvents, Collection $mockEvents): array
    {
        $mockPerformance = $this->subjectMockPerformanceScore($mockEvents);
        $mockConsistency = $this->subjectMockConsistencyScore($mockEvents);
        $recentAccuracy = $this->subjectRecentAccuracySnapshot($rows);
        $revisionRetention = $this->subjectRevisionRetentionSnapshot($user, $subjectId, $rows);
        $coverage = $this->subjectCoverageSnapshot($subjectId, $rows);
        $studyConsistency = $this->subjectStudyConsistencySnapshot($user, $subjectEvents);
        $coverageComposite = round(($coverage['score'] * 0.65) + ($studyConsistency['score'] * 0.35), 1);

        $rawReadiness =
            ($mockPerformance * 0.40) +
            ($mockConsistency * 0.12) +
            ($recentAccuracy['score'] * 0.18) +
            ($revisionRetention['score'] * 0.12) +
            ($coverageComposite * 0.18);

        $mockCount = $mockEvents->count();
        $answeredQuestions = $rows->count();
        $coveredTopics = (int) ($coverage['covered_topics'] ?? 0);
        $activeDays = (int) ($studyConsistency['active_days'] ?? 0);
        $totalTopics = max(1, (int) ($coverage['total_topics'] ?? 1));
        $coverageRatio = min(1, $coveredTopics / $totalTopics);
        $studyRatio = min(1, $activeDays / max(1, (int) ($studyConsistency['window_days'] ?? 1)));
        $hasAnyEvidence = $answeredQuestions > 0 || $mockCount > 0 || $coveredTopics > 0 || $activeDays > 0;

        if (! $hasAnyEvidence) {
            return [
                'score' => 0,
                'meta' => 'Starts at 0 until you build evidence in this subject.',
                'breakdown' => [
                    'mock_performance' => round($mockPerformance, 1),
                    'mock_consistency' => round($mockConsistency, 1),
                    'recent_accuracy' => round($recentAccuracy['score'], 1),
                    'revision_retention' => round($revisionRetention['score'], 1),
                    'coverage' => round($coverage['score'], 1),
                    'study_consistency' => round($studyConsistency['score'], 1),
                    'coverage_composite' => round($coverageComposite, 1),
                    'evidence_factor' => 0.0,
                    'hard_cap' => 0,
                    'answered_questions' => $answeredQuestions,
                    'mock_count' => $mockCount,
                    'covered_topics' => $coveredTopics,
                    'active_days' => $activeDays,
                ],
            ];
        }

        $questionEvidence = $this->interpolateScore($answeredQuestions, [
            [0, 0.00],
            [3, 0.04],
            [8, 0.10],
            [15, 0.18],
            [30, 0.30],
            [60, 0.46],
            [120, 0.66],
            [240, 0.85],
            [400, 1.00],
        ]);
        $mockEvidence = $this->interpolateScore($mockCount, [
            [0, 0.00],
            [1, 0.14],
            [2, 0.28],
            [3, 0.42],
            [5, 0.62],
            [8, 0.82],
            [12, 1.00],
        ]);
        $coverageEvidence = $this->interpolateScore($coverageRatio, [
            [0.00, 0.00],
            [0.10, 0.08],
            [0.25, 0.18],
            [0.40, 0.32],
            [0.60, 0.52],
            [0.80, 0.78],
            [1.00, 1.00],
        ]);
        $studyEvidence = $this->interpolateScore($studyRatio, [
            [0.00, 0.00],
            [0.15, 0.08],
            [0.35, 0.18],
            [0.55, 0.32],
            [0.75, 0.52],
            [0.90, 0.72],
            [1.00, 1.00],
        ]);

        $evidenceFactor = min(1.0, max(0.0,
            ($questionEvidence * 0.42) +
            ($mockEvidence * 0.32) +
            ($coverageEvidence * 0.18) +
            ($studyEvidence * 0.08)
        ));

        $questionCap = $this->interpolateScore($answeredQuestions, [
            [0, 0],
            [3, 6],
            [8, 14],
            [15, 22],
            [30, 34],
            [60, 48],
            [120, 64],
            [240, 78],
            [400, 90],
            [700, 96],
        ]);
        $mockCap = $this->interpolateScore($mockCount, [
            [0, 22],
            [1, 42],
            [2, 56],
            [3, 68],
            [5, 80],
            [8, 90],
            [12, 96],
        ]);
        $coverageCap = $this->interpolateScore($coverageRatio, [
            [0.00, 18],
            [0.15, 26],
            [0.35, 40],
            [0.55, 58],
            [0.75, 74],
            [0.90, 88],
            [1.00, 94],
        ]);
        $studyCap = $this->interpolateScore($studyRatio, [
            [0.00, 12],
            [0.20, 22],
            [0.40, 36],
            [0.60, 52],
            [0.80, 70],
            [1.00, 88],
        ]);

        $hardCap = min(
            self::SUBJECT_READINESS_MAX,
            ($questionCap * 0.40) + ($mockCap * 0.30) + ($coverageCap * 0.20) + ($studyCap * 0.10)
        );

        if ($mockCount === 0) {
            $hardCap = min($hardCap, 60);
        } elseif ($mockCount === 1) {
            $hardCap = min($hardCap, 72);
        }

        if ($answeredQuestions < 8) {
            $hardCap = min($hardCap, 18);
        } elseif ($answeredQuestions < 20) {
            $hardCap = min($hardCap, 32);
        } elseif ($answeredQuestions < 40) {
            $hardCap = min($hardCap, 48);
        }

        if ($coveredTopics <= 0) {
            $hardCap = min($hardCap, 42);
        } elseif ($coveredTopics === 1) {
            $hardCap = min($hardCap, 55);
        }

        if ($activeDays <= 1 && $mockCount <= 1) {
            $hardCap = min($hardCap, 38);
        }

        $adjustedReadiness = $rawReadiness * $evidenceFactor;
        $score = (int) round(max(0, min(self::SUBJECT_READINESS_MAX, min($hardCap, $adjustedReadiness))));
        $meta = $mockCount > 0
            ? 'Built from submitted mocks, subject coverage, revision and recent study.'
            : 'Built from subject coverage, revision and recent study while mock evidence grows.';

        return [
            'score' => $score,
            'meta' => $meta,
            'breakdown' => [
                'mock_performance' => round($mockPerformance, 1),
                'mock_consistency' => round($mockConsistency, 1),
                'recent_accuracy' => round($recentAccuracy['score'], 1),
                'revision_retention' => round($revisionRetention['score'], 1),
                'coverage' => round($coverage['score'], 1),
                'study_consistency' => round($studyConsistency['score'], 1),
                'coverage_composite' => round($coverageComposite, 1),
                'evidence_factor' => round($evidenceFactor, 3),
                'hard_cap' => round($hardCap, 1),
                'answered_questions' => $answeredQuestions,
                'mock_count' => $mockCount,
                'covered_topics' => $coveredTopics,
                'active_days' => $activeDays,
            ],
        ];
    }

    protected function subjectMockPerformanceScore(Collection $mockEvents): float
    {
        if ($mockEvents->isEmpty()) {
            return 50.0;
        }

        $accuracies = $mockEvents
            ->take(3)
            ->pluck('accuracy')
            ->map(fn ($value) => (float) $value)
            ->values()
            ->all();
        $weights = match (count($accuracies)) {
            1 => [1.0],
            2 => [0.6, 0.4],
            default => [0.5, 0.3, 0.2],
        };
        $weightedAccuracy = $this->weightedAverage($accuracies, $weights);

        return round($this->interpolateScore($weightedAccuracy, [
            [0, 5],
            [20, 12],
            [30, 20],
            [40, 28],
            [55, 50],
            [65, 66],
            [75, 84],
            [85, 91],
            [95, 96],
            [100, 97],
        ]), 1);
    }

    protected function subjectMockConsistencyScore(Collection $mockEvents): float
    {
        if ($mockEvents->count() < 3) {
            return 50.0;
        }

        $scores = $mockEvents
            ->take(5)
            ->pluck('accuracy')
            ->map(fn ($value) => (float) $value)
            ->values()
            ->all();

        $mean = array_sum($scores) / count($scores);
        if ($mean <= 0) {
            return 20.0;
        }

        $cv = $this->standardDeviation($scores) / max(1, $mean);
        $varianceScore = $this->interpolateScore($cv, [
            [0.00, 96],
            [0.06, 90],
            [0.10, 82],
            [0.16, 68],
            [0.24, 52],
            [0.34, 34],
            [0.50, 20],
        ]);
        $meanCap = $this->interpolateScore($mean, [
            [0, 15],
            [40, 20],
            [50, 30],
            [55, 42],
            [65, 65],
            [75, 84],
            [85, 93],
            [100, 97],
        ]);

        return round(min($varianceScore, $meanCap), 1);
    }

    protected function subjectRecentAccuracySnapshot(Collection $rows): array
    {
        $recentRows = $rows
            ->filter(fn (array $row) => $row['created_at'] && Carbon::parse($row['created_at'])->gte(Carbon::now()->subDays(30)))
            ->sortByDesc('created_at')
            ->take(200)
            ->values();
        $attempts = $recentRows->count();
        $correct = $recentRows->where('is_correct', true)->count();
        $accuracy = $attempts > 0 ? (($correct / $attempts) * 100) : 0.0;
        $mappedScore = $attempts > 0
            ? $this->interpolateScore($accuracy, [
                [0, 5],
                [25, 15],
                [40, 30],
                [55, 50],
                [65, 65],
                [75, 80],
                [85, 90],
                [95, 96],
                [100, 97],
            ])
            : 50.0;
        $confidence = min(1, $attempts / 60);

        return [
            'score' => round($this->neutralizeToward(50.0, $mappedScore, $confidence), 1),
            'accuracy' => round($accuracy, 1),
            'attempts' => $attempts,
        ];
    }

    protected function subjectRevisionRetentionSnapshot(User $user, int $subjectId, Collection $rows): array
    {
        $windowStart = Carbon::now()->subDays(7);
        $revisionItems = TaxonomyRevisionItem::query()
            ->where('user_id', $user->id)
            ->whereNotNull('last_reviewed_at')
            ->where('last_reviewed_at', '>=', $windowStart)
            ->whereHas('question.categoryTopic.masterTopic', fn ($query) => $query->where('taxonomy_subject_id', $subjectId))
            ->get(['taxonomy_question_id']);

        $questionIds = $revisionItems->pluck('taxonomy_question_id')->filter()->unique()->values();
        if ($questionIds->isEmpty()) {
            return [
                'score' => 50.0,
                'accuracy' => 0.0,
                'attempts' => 0,
            ];
        }

        $revisionRows = $rows
            ->filter(fn (array $row) => in_array((int) ($row['question_id'] ?? 0), $questionIds->all(), true))
            ->filter(fn (array $row) => $row['created_at'] && Carbon::parse($row['created_at'])->gte($windowStart))
            ->values();
        $attempts = $revisionRows->count();
        $correct = $revisionRows->where('is_correct', true)->count();
        $accuracy = $attempts > 0 ? (($correct / $attempts) * 100) : 0.0;
        $mappedScore = $attempts > 0
            ? $this->interpolateScore($accuracy, [
                [0, 15],
                [40, 30],
                [50, 45],
                [65, 65],
                [80, 85],
                [90, 94],
                [100, 97],
            ])
            : 50.0;
        $confidence = min(1, $attempts / 18);

        return [
            'score' => round($this->neutralizeToward(50.0, $mappedScore, $confidence), 1),
            'accuracy' => round($accuracy, 1),
            'attempts' => $attempts,
        ];
    }

    protected function subjectCoverageSnapshot(int $subjectId, Collection $rows): array
    {
        $topicStats = $rows
            ->filter(fn (array $row) => (int) ($row['master_topic_id'] ?? 0) > 0)
            ->groupBy('master_topic_id')
            ->map(function (Collection $group) {
                $attempts = $group->count();
                $correct = $group->where('is_correct', true)->count();

                return [
                    'attempts' => $attempts,
                    'correct' => $correct,
                ];
            });

        $coveredTopics = $topicStats->filter(function (array $stats) {
            if (($stats['attempts'] ?? 0) < 5) {
                return false;
            }

            $accuracy = (($stats['correct'] ?? 0) / max(1, $stats['attempts'])) * 100;

            return $accuracy >= 30;
        })->count();

        $totalTopics = max(1, (int) TaxonomyMasterTopic::query()
            ->where('is_active', true)
            ->where('taxonomy_subject_id', $subjectId)
            ->count());

        $ratio = min(1, $coveredTopics / $totalTopics);
        $score = $this->interpolateScore($ratio, [
            [0.00, 10],
            [0.15, 25],
            [0.35, 45],
            [0.55, 65],
            [0.75, 85],
            [0.90, 95],
            [1.00, 97],
        ]);

        return [
            'score' => round($score, 1),
            'ratio' => round($ratio, 4),
            'covered_topics' => $coveredTopics,
            'total_topics' => $totalTopics,
        ];
    }

    protected function subjectStudyConsistencySnapshot(User $user, Collection $subjectEvents): array
    {
        $windowStart = Carbon::today()->subDays(13)->startOfDay();
        $daysSinceJoin = max(1, min(14, Carbon::parse($user->created_at ?? now())->startOfDay()->diffInDays(Carbon::today()) + 1));
        $daily = [];

        foreach ($subjectEvents as $event) {
            $occurredAt = $event['occurred_at'] ?? null;
            if (! $occurredAt) {
                continue;
            }

            $date = Carbon::parse($occurredAt);
            if ($date->lt($windowStart)) {
                continue;
            }

            $day = $date->toDateString();
            $daily[$day] = $daily[$day] ?? ['questions' => 0, 'seconds' => 0, 'mock' => false];
            $daily[$day]['questions'] += max(0, (int) ($event['answered_count'] ?? 0));
            $daily[$day]['seconds'] += max(0, (int) ($event['allocated_study_seconds'] ?? 0));
            $daily[$day]['mock'] = $daily[$day]['mock'] || (($event['source'] ?? '') === 'mock');
        }

        $activeDays = collect($daily)->filter(function (array $stats) {
            return $stats['mock']
                || $stats['questions'] >= 10
                || $stats['seconds'] >= 600;
        })->count();

        $ratio = min(1, $activeDays / $daysSinceJoin);
        $score = $this->interpolateScore($ratio, [
            [0.00, 20],
            [0.35, 35],
            [0.50, 50],
            [0.75, 72],
            [0.90, 88],
            [1.00, 95],
        ]);

        return [
            'score' => round($score, 1),
            'active_days' => $activeDays,
            'window_days' => $daysSinceJoin,
        ];
    }

    protected function weightedAverage(array $values, array $weights): float
    {
        $totalWeight = array_sum($weights);
        if ($totalWeight <= 0) {
            return 0.0;
        }

        $sum = 0.0;
        foreach ($values as $index => $value) {
            $sum += ((float) $value) * ((float) ($weights[$index] ?? 0));
        }

        return $sum / $totalWeight;
    }

    protected function standardDeviation(array $values): float
    {
        $count = count($values);
        if ($count <= 1) {
            return 0.0;
        }

        $mean = array_sum($values) / $count;
        $variance = array_sum(array_map(fn ($value) => (($value - $mean) ** 2), $values)) / $count;

        return sqrt($variance);
    }

    protected function interpolateScore(float $value, array $points): float
    {
        if (empty($points)) {
            return 0.0;
        }

        usort($points, fn ($left, $right) => $left[0] <=> $right[0]);
        if ($value <= $points[0][0]) {
            return (float) $points[0][1];
        }

        $last = end($points);
        if ($value >= $last[0]) {
            return (float) $last[1];
        }

        foreach ($points as $index => $point) {
            if ($index === 0) {
                continue;
            }

            [$x2, $y2] = $point;
            [$x1, $y1] = $points[$index - 1];
            if ($value <= $x2) {
                $ratio = ($value - $x1) / max(0.0001, ($x2 - $x1));

                return (float) ($y1 + (($y2 - $y1) * $ratio));
            }
        }

        return (float) $last[1];
    }

    protected function neutralizeToward(float $baseline, float $score, float $confidence): float
    {
        return $baseline + (($score - $baseline) * max(0.0, min(1.0, $confidence)));
    }

    protected function formatStudyTime(int $seconds): string
    {
        $seconds = max(0, $seconds);
        if ($seconds < 60) {
            return '0 min';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($hours <= 0) {
            return sprintf('%d min', $minutes);
        }

        if ($minutes <= 0) {
            return sprintf('%d hr%s', $hours, $hours === 1 ? '' : 's');
        }

        return sprintf('%d hr%s %d min', $hours, $hours === 1 ? '' : 's', $minutes);
    }
}
