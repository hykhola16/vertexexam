<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ReadinessSnapshot;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyPracticeSession;
use App\Models\TaxonomyPracticeSessionQuestion;
use App\Models\TaxonomyRevisionItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReadinessService
{
    protected const UR_BENCHMARK = 75.0;

    protected const NEUTRAL_BASELINE = 45.0;

    protected const MAX_READINESS = 97.0;

    protected const SHRINK_FACTOR = 3.5;

    public function calculate(User $user): array
    {
        $selectedTaxonomyExamId = $this->resolveSelectedTaxonomyExamId($user);
        $submittedFullMocks = $this->submittedFullMocks($user, $selectedTaxonomyExamId, 5);
        $mockCount = $submittedFullMocks->count();

        $mockPerformanceScore = $this->mockPerformanceScore($submittedFullMocks->take(3));
        $mockConsistencyScore = $this->mockConsistencyScore($submittedFullMocks);
        $weakestSubjectSnapshot = $this->weakestSubjectSnapshot($submittedFullMocks->take(3));
        $recentAccuracySnapshot = $this->recentAccuracySnapshot($user, $selectedTaxonomyExamId);
        $revisionSnapshot = $this->revisionRetentionSnapshot($user, $selectedTaxonomyExamId);
        $coverageSnapshot = $this->coverageSnapshot($user, $selectedTaxonomyExamId);
        $studyConsistencySnapshot = $this->studyConsistencySnapshot($user, $selectedTaxonomyExamId);
        $coverageComposite = round(($coverageSnapshot['score'] * 0.6) + ($studyConsistencySnapshot['score'] * 0.4), 1);
        $totalPracticeQuestions = $this->totalPracticeQuestions($user, $selectedTaxonomyExamId);

        $rawReadiness =
            ($mockPerformanceScore * 0.40) +
            ($mockConsistencyScore * 0.12) +
            ($weakestSubjectSnapshot['score'] * 0.15) +
            ($recentAccuracySnapshot['score'] * 0.12) +
            ($revisionSnapshot['score'] * 0.11) +
            ($coverageComposite * 0.10);

        $evidenceScore = ($mockCount * 2.0) + min(2.0, $totalPracticeQuestions / 200);
        $shrinkWeight = $evidenceScore / ($evidenceScore + self::SHRINK_FACTOR);
        $adjustedReadiness = self::NEUTRAL_BASELINE + (($rawReadiness - self::NEUTRAL_BASELINE) * $shrinkWeight);
        $readiness = round($this->clamp($adjustedReadiness, 0, self::MAX_READINESS), 1);

        $confidence = $this->confidencePayload(
            $mockCount,
            $totalPracticeQuestions,
            $coverageSnapshot['ratio'],
            $recentAccuracySnapshot['attempts'],
            $revisionSnapshot['attempts'],
            $weakestSubjectSnapshot['subject_count']
        );

        $payload = [
            'score' => $readiness,
            'band' => $this->readinessBand($readiness),
            'confidence' => $confidence['label'],
            'confidence_reasons' => $confidence['reasons'],
            'breakdown' => [
                'mock' => round($mockPerformanceScore, 1),
                'consistency' => round($mockConsistencyScore, 1),
                'weakest_subject' => round($weakestSubjectSnapshot['score'], 1),
                'practice' => round($recentAccuracySnapshot['score'], 1),
                'revision' => round($revisionSnapshot['score'], 1),
                'coverage' => round($coverageComposite, 1),
                'study_consistency' => round($studyConsistencySnapshot['score'], 1),
                'coverage_breadth' => round($coverageSnapshot['score'], 1),
                'evidence' => round($evidenceScore, 2),
            ],
            'components' => [
                'mock_performance' => [
                    'score' => round($mockPerformanceScore, 1),
                    'mock_count' => $mockCount,
                    'weighted_mock_accuracy' => round($this->weightedMockAccuracy($submittedFullMocks->take(3)), 1),
                ],
                'mock_consistency' => [
                    'score' => round($mockConsistencyScore, 1),
                    'mock_count' => $mockCount,
                ],
                'weakest_subject' => [
                    'score' => round($weakestSubjectSnapshot['score'], 1),
                    'subject_count' => $weakestSubjectSnapshot['subject_count'],
                    'weakest_accuracy' => round($weakestSubjectSnapshot['accuracy'], 1),
                ],
                'recent_accuracy' => [
                    'score' => round($recentAccuracySnapshot['score'], 1),
                    'accuracy' => round($recentAccuracySnapshot['accuracy'], 1),
                    'attempts' => $recentAccuracySnapshot['attempts'],
                ],
                'revision_retention' => [
                    'score' => round($revisionSnapshot['score'], 1),
                    'accuracy' => round($revisionSnapshot['accuracy'], 1),
                    'attempts' => $revisionSnapshot['attempts'],
                    'revised_questions' => $revisionSnapshot['revised_questions'],
                ],
                'coverage_and_consistency' => [
                    'score' => round($coverageComposite, 1),
                    'coverage_score' => round($coverageSnapshot['score'], 1),
                    'coverage_ratio' => round($coverageSnapshot['ratio'], 4),
                    'covered_topics' => $coverageSnapshot['covered_topics'],
                    'total_topics' => $coverageSnapshot['total_topics'],
                    'study_consistency_score' => round($studyConsistencySnapshot['score'], 1),
                    'active_days' => $studyConsistencySnapshot['active_days'],
                    'window_days' => $studyConsistencySnapshot['window_days'],
                ],
            ],
            'meta' => [
                'benchmark' => self::UR_BENCHMARK,
                'baseline' => self::NEUTRAL_BASELINE,
                'max' => self::MAX_READINESS,
                'raw_score' => round($rawReadiness, 1),
                'exam_id' => $selectedTaxonomyExamId,
            ],
        ];

        ReadinessSnapshot::updateOrCreate(
            [
                'user_id' => $user->id,
                'exam_id' => $user->selected_exam_id,
            ],
            [
                'readiness_score' => $readiness,
                'breakdown' => $payload['breakdown'],
            ]
        );

        return $payload;
    }

    protected function submittedFullMocks(User $user, ?int $taxonomyExamId, int $limit): Collection
    {
        return TaxonomyMockAttempt::query()
            ->with('mockTest:id,taxonomy_exam_id,mock_type')
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->whereHas('mockTest', function ($query) use ($taxonomyExamId) {
                $query->where('mock_type', 'full');

                if ($taxonomyExamId) {
                    $query->where('taxonomy_exam_id', $taxonomyExamId);
                }
            })
            ->latest('submitted_at')
            ->take($limit)
            ->get(['id', 'taxonomy_mock_id', 'accuracy', 'submitted_at', 'time_spent_seconds']);
    }

    protected function mockPerformanceScore(Collection $mocks): float
    {
        if ($mocks->isEmpty()) {
            return 50.0;
        }

        $weightedAccuracy = $this->weightedMockAccuracy($mocks);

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

    protected function weightedMockAccuracy(Collection $mocks): float
    {
        if ($mocks->isEmpty()) {
            return 0.0;
        }

        $accuracies = $mocks->pluck('accuracy')->map(fn ($value) => (float) $value)->values()->all();
        $weights = match (count($accuracies)) {
            1 => [1.0],
            2 => [0.6, 0.4],
            default => [0.5, 0.3, 0.2],
        };

        return $this->weightedAverage($accuracies, $weights);
    }

    protected function mockConsistencyScore(Collection $mocks): float
    {
        if ($mocks->count() < 3) {
            return 50.0;
        }

        $scores = $mocks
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

    protected function weakestSubjectSnapshot(Collection $mocks): array
    {
        if ($mocks->isEmpty()) {
            return [
                'score' => 50.0,
                'accuracy' => 0.0,
                'subject_count' => 0,
            ];
        }

        $subjectRows = DB::table('taxonomy_mock_attempt_answers as answer')
            ->join('taxonomy_questions as question', 'question.id', '=', 'answer.taxonomy_question_id')
            ->join('taxonomy_category_topics as category', 'category.id', '=', 'question.taxonomy_category_topic_id')
            ->join('taxonomy_master_topics as master', 'master.id', '=', 'category.taxonomy_master_topic_id')
            ->selectRaw('master.taxonomy_subject_id as subject_id, COUNT(*) as attempts, SUM(CASE WHEN answer.is_correct = 1 THEN 1 ELSE 0 END) as correct')
            ->whereIn('answer.taxonomy_mock_attempt_id', $mocks->pluck('id'))
            ->whereNotNull('answer.is_correct')
            ->groupBy('master.taxonomy_subject_id')
            ->get();

        if ($subjectRows->isEmpty()) {
            return [
                'score' => 50.0,
                'accuracy' => 0.0,
                'subject_count' => 0,
            ];
        }

        $subjectAccuracies = $subjectRows
            ->map(fn ($row) => $row->attempts > 0 ? (((int) $row->correct / (int) $row->attempts) * 100) : 0.0)
            ->values();

        $weakestAccuracy = (float) $subjectAccuracies->min();
        $relativeFloor = ($weakestAccuracy / self::UR_BENCHMARK) * 100;
        $score = $this->interpolateScore($relativeFloor, [
            [0, 0],
            [40, 12],
            [55, 25],
            [70, 45],
            [80, 58],
            [90, 76],
            [100, 90],
            [110, 96],
            [130, 97],
        ]);

        return [
            'score' => round($score, 1),
            'accuracy' => round($weakestAccuracy, 1),
            'subject_count' => $subjectRows->count(),
        ];
    }

    protected function recentAccuracySnapshot(User $user, ?int $taxonomyExamId): array
    {
        $rows = $this->recentAnswerRows($user, $taxonomyExamId, Carbon::now()->subDays(30), 200);
        $attempts = $rows->count();
        $correct = $rows->where('is_correct', true)->count();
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

    protected function revisionRetentionSnapshot(User $user, ?int $taxonomyExamId): array
    {
        $windowStart = Carbon::now()->subDays(7);
        $revisionItems = TaxonomyRevisionItem::query()
            ->where('user_id', $user->id)
            ->whereNotNull('last_reviewed_at')
            ->where('last_reviewed_at', '>=', $windowStart)
            ->when($taxonomyExamId, fn ($query) => $query->whereHas('question.categoryTopic.masterTopic.subject', fn ($subjectQuery) => $subjectQuery->where('taxonomy_exam_id', $taxonomyExamId)))
            ->get(['taxonomy_question_id']);

        $questionIds = $revisionItems->pluck('taxonomy_question_id')->filter()->unique()->values();
        if ($questionIds->isEmpty()) {
            return [
                'score' => 50.0,
                'accuracy' => 0.0,
                'attempts' => 0,
                'revised_questions' => 0,
            ];
        }

        $rows = $this->recentAnswerRows($user, $taxonomyExamId, $windowStart, 200, $questionIds->all());
        $attempts = $rows->count();
        $correct = $rows->where('is_correct', true)->count();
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
            'revised_questions' => $questionIds->count(),
        ];
    }

    protected function coverageSnapshot(User $user, ?int $taxonomyExamId): array
    {
        $topicStats = [];

        $practiceRows = DB::table('taxonomy_practice_session_questions as question')
            ->join('taxonomy_practice_sessions as session', 'session.id', '=', 'question.taxonomy_practice_session_id')
            ->join('taxonomy_questions as bank_question', 'bank_question.id', '=', 'question.taxonomy_question_id')
            ->join('taxonomy_category_topics as category', 'category.id', '=', 'bank_question.taxonomy_category_topic_id')
            ->selectRaw('category.taxonomy_master_topic_id as master_topic_id, COUNT(*) as attempts, SUM(CASE WHEN question.is_correct = 1 THEN 1 ELSE 0 END) as correct')
            ->where('session.user_id', $user->id)
            ->whereNotNull('question.is_correct')
            ->when($taxonomyExamId, fn ($query) => $query->where('session.taxonomy_exam_id', $taxonomyExamId))
            ->groupBy('category.taxonomy_master_topic_id')
            ->get();

        foreach ($practiceRows as $row) {
            $topicStats[(int) $row->master_topic_id] = [
                'attempts' => (int) $row->attempts,
                'correct' => (int) $row->correct,
            ];
        }

        $mockRows = DB::table('taxonomy_mock_attempt_answers as answer')
            ->join('taxonomy_mock_attempts as attempt', 'attempt.id', '=', 'answer.taxonomy_mock_attempt_id')
            ->join('taxonomy_mocks as mock', 'mock.id', '=', 'attempt.taxonomy_mock_id')
            ->join('taxonomy_questions as question', 'question.id', '=', 'answer.taxonomy_question_id')
            ->join('taxonomy_category_topics as category', 'category.id', '=', 'question.taxonomy_category_topic_id')
            ->selectRaw('category.taxonomy_master_topic_id as master_topic_id, COUNT(*) as attempts, SUM(CASE WHEN answer.is_correct = 1 THEN 1 ELSE 0 END) as correct')
            ->where('attempt.user_id', $user->id)
            ->whereNotNull('answer.is_correct')
            ->when($taxonomyExamId, fn ($query) => $query->where('mock.taxonomy_exam_id', $taxonomyExamId))
            ->groupBy('category.taxonomy_master_topic_id')
            ->get();

        foreach ($mockRows as $row) {
            $masterTopicId = (int) $row->master_topic_id;
            $current = $topicStats[$masterTopicId] ?? ['attempts' => 0, 'correct' => 0];
            $topicStats[$masterTopicId] = [
                'attempts' => $current['attempts'] + (int) $row->attempts,
                'correct' => $current['correct'] + (int) $row->correct,
            ];
        }

        $coveredTopics = collect($topicStats)->filter(function (array $stats) {
            if ($stats['attempts'] < 5) {
                return false;
            }

            $accuracy = ($stats['correct'] / max(1, $stats['attempts'])) * 100;

            return $accuracy >= 30;
        })->count();

        $totalTopics = max(1, (int) TaxonomyMasterTopic::query()
            ->where('is_active', true)
            ->when($taxonomyExamId, fn ($query) => $query->whereHas('subject', fn ($subjectQuery) => $subjectQuery->where('taxonomy_exam_id', $taxonomyExamId)))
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

    protected function studyConsistencySnapshot(User $user, ?int $taxonomyExamId): array
    {
        $windowStart = Carbon::today()->subDays(13)->startOfDay();
        $today = Carbon::today()->endOfDay();
        $daysSinceJoin = max(1, min(14, Carbon::parse($user->created_at ?? now())->startOfDay()->diffInDays(Carbon::today()) + 1));
        $daily = [];

        $practiceSessions = TaxonomyPracticeSession::query()
            ->where('user_id', $user->id)
            ->whereBetween('created_at', [$windowStart, $today])
            ->when($taxonomyExamId, fn ($query) => $query->where('taxonomy_exam_id', $taxonomyExamId))
            ->get(['created_at', 'answered_count', 'time_spent_seconds']);

        foreach ($practiceSessions as $session) {
            $day = optional($session->created_at)->toDateString();
            if (! $day) {
                continue;
            }

            $daily[$day] = $daily[$day] ?? ['questions' => 0, 'seconds' => 0, 'mock' => false];
            $daily[$day]['questions'] += max(0, (int) $session->answered_count);
            $daily[$day]['seconds'] += max(0, (int) $session->time_spent_seconds);
        }

        $mockAttempts = TaxonomyMockAttempt::query()
            ->with('mockTest:id,taxonomy_exam_id,mock_type')
            ->where('user_id', $user->id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->whereBetween('submitted_at', [$windowStart, $today])
            ->whereHas('mockTest', function ($query) use ($taxonomyExamId) {
                $query->where('mock_type', 'full');

                if ($taxonomyExamId) {
                    $query->where('taxonomy_exam_id', $taxonomyExamId);
                }
            })
            ->get(['submitted_at', 'correct_count', 'wrong_count', 'skipped_count', 'time_spent_seconds']);

        foreach ($mockAttempts as $attempt) {
            $day = optional($attempt->submitted_at)->toDateString();
            if (! $day) {
                continue;
            }

            $daily[$day] = $daily[$day] ?? ['questions' => 0, 'seconds' => 0, 'mock' => false];
            $daily[$day]['questions'] += max(0, (int) $attempt->correct_count + (int) $attempt->wrong_count + (int) $attempt->skipped_count);
            $daily[$day]['seconds'] += max(0, (int) $attempt->time_spent_seconds);
            $daily[$day]['mock'] = true;
        }

        $activeDays = collect($daily)->filter(function (array $stats) {
            return $stats['mock']
                || $stats['questions'] >= 20
                || $stats['seconds'] >= 900;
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

    protected function totalPracticeQuestions(User $user, ?int $taxonomyExamId): int
    {
        return (int) TaxonomyPracticeSessionQuestion::query()
            ->whereNotNull('is_correct')
            ->whereHas('session', function ($query) use ($user, $taxonomyExamId) {
                $query->where('user_id', $user->id);

                if ($taxonomyExamId) {
                    $query->where('taxonomy_exam_id', $taxonomyExamId);
                }
            })
            ->count();
    }

    protected function recentAnswerRows(User $user, ?int $taxonomyExamId, Carbon $windowStart, int $limit, array $questionIds = []): Collection
    {
        $practiceRows = TaxonomyPracticeSessionQuestion::query()
            ->select('is_correct', 'created_at', 'taxonomy_question_id')
            ->whereNotNull('is_correct')
            ->where('created_at', '>=', $windowStart)
            ->whereHas('session', function ($query) use ($user, $taxonomyExamId) {
                $query->where('user_id', $user->id);

                if ($taxonomyExamId) {
                    $query->where('taxonomy_exam_id', $taxonomyExamId);
                }
            })
            ->when($questionIds !== [], fn ($query) => $query->whereIn('taxonomy_question_id', $questionIds))
            ->latest('created_at')
            ->take($limit)
            ->get();

        $mockRows = TaxonomyMockAttemptAnswer::query()
            ->select('is_correct', 'created_at', 'taxonomy_question_id')
            ->whereNotNull('is_correct')
            ->where('created_at', '>=', $windowStart)
            ->whereHas('attempt', function ($query) use ($user, $taxonomyExamId) {
                $query->where('user_id', $user->id)
                    ->where('status', 'submitted')
                    ->whereNotNull('submitted_at')
                    ->whereHas('mockTest', function ($mockQuery) use ($taxonomyExamId) {
                        if ($taxonomyExamId) {
                            $mockQuery->where('taxonomy_exam_id', $taxonomyExamId);
                        }
                    });
            })
            ->when($questionIds !== [], fn ($query) => $query->whereIn('taxonomy_question_id', $questionIds))
            ->latest('created_at')
            ->take($limit)
            ->get();

        return $practiceRows
            ->concat($mockRows)
            ->sortByDesc('created_at')
            ->take($limit)
            ->values();
    }

    protected function confidencePayload(
        int $mockCount,
        int $totalPracticeQuestions,
        float $coverageRatio,
        int $recentAccuracyAttempts,
        int $revisionAttempts,
        int $subjectCount
    ): array {
        $reasons = [];

        if ($mockCount === 0) {
            $reasons[] = 'no_full_mock';
        } elseif ($mockCount < 3) {
            $reasons[] = 'low_full_mock_count';
        }

        if ($totalPracticeQuestions < 120) {
            $reasons[] = 'low_practice_volume';
        }

        if ($coverageRatio < 0.35) {
            $reasons[] = 'low_coverage';
        }

        if ($recentAccuracyAttempts < 40) {
            $reasons[] = 'low_recent_accuracy_evidence';
        }

        if ($revisionAttempts > 0 && $revisionAttempts < 10) {
            $reasons[] = 'thin_revision_evidence';
        }

        if ($subjectCount > 0 && $subjectCount < 2) {
            $reasons[] = 'thin_subject_mix';
        }

        $label = match (true) {
            $mockCount === 0 && $totalPracticeQuestions < 120 => 'Insufficient Data',
            $mockCount < 3 || $totalPracticeQuestions < 120 => 'Low',
            $mockCount >= 6 && $totalPracticeQuestions >= 800 && $coverageRatio >= 0.55 && $recentAccuracyAttempts >= 80 => 'High',
            default => 'Medium',
        };

        return [
            'label' => $label,
            'reasons' => $reasons,
        ];
    }

    protected function resolveSelectedTaxonomyExamId(User $user): ?int
    {
        if (! $user->selected_exam_id) {
            return TaxonomyExam::query()->where('is_active', true)->value('id');
        }

        $legacyExam = Exam::query()->find((int) $user->selected_exam_id);
        if ($legacyExam) {
            $slugMatch = TaxonomyExam::query()
                ->where('is_active', true)
                ->where('slug', $legacyExam->slug)
                ->value('id');
            if ($slugMatch) {
                return (int) $slugMatch;
            }

            $nameMatch = TaxonomyExam::query()
                ->where('is_active', true)
                ->get(['id', 'name'])
                ->first(fn (TaxonomyExam $exam) => strcasecmp(trim($exam->name), trim((string) $legacyExam->name)) === 0);
            if ($nameMatch) {
                return (int) $nameMatch->id;
            }
        }

        $taxonomyExam = TaxonomyExam::query()
            ->where('is_active', true)
            ->find((int) $user->selected_exam_id);

        return $taxonomyExam?->id ?: TaxonomyExam::query()->where('is_active', true)->value('id');
    }

    protected function readinessBand(float $score): string
    {
        return match (true) {
            $score >= 93 => 'Exceptional',
            $score >= 85 => 'Near Exam-Ready',
            $score >= 71 => 'Strong Readiness',
            $score >= 56 => 'Competitive Build',
            $score >= 40 => 'Developing',
            default => 'Foundation Mode',
        };
    }

    protected function interpolateScore(float $value, array $points): float
    {
        if ($points === []) {
            return 0.0;
        }

        usort($points, fn (array $left, array $right) => $left[0] <=> $right[0]);

        if ($value <= $points[0][0]) {
            return (float) $points[0][1];
        }

        $last = $points[array_key_last($points)];
        if ($value >= $last[0]) {
            return (float) $last[1];
        }

        for ($index = 1; $index < count($points); $index++) {
            [$rightX, $rightY] = $points[$index];
            [$leftX, $leftY] = $points[$index - 1];

            if ($value <= $rightX) {
                $span = max(0.0001, $rightX - $leftX);
                $progress = ($value - $leftX) / $span;

                return (float) $leftY + (($rightY - $leftY) * $progress);
            }
        }

        return (float) $last[1];
    }

    protected function weightedAverage(array $values, array $weights): float
    {
        if ($values === [] || $weights === []) {
            return 0.0;
        }

        $weighted = 0.0;
        $weightSum = 0.0;
        foreach ($values as $index => $value) {
            $weight = (float) ($weights[$index] ?? 0.0);
            $weighted += ((float) $value) * $weight;
            $weightSum += $weight;
        }

        return $weightSum > 0 ? ($weighted / $weightSum) : 0.0;
    }

    protected function standardDeviation(array $values): float
    {
        if ($values === []) {
            return 0.0;
        }

        $mean = array_sum($values) / count($values);
        $variance = array_sum(array_map(
            fn ($value) => (((float) $value) - $mean) ** 2,
            $values
        )) / count($values);

        return sqrt(max(0.0, $variance));
    }

    protected function neutralizeToward(float $neutral, float $actual, float $confidence): float
    {
        return $neutral + (($actual - $neutral) * $this->clamp($confidence, 0, 1));
    }

    protected function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }
}
