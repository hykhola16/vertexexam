<?php

namespace App\Services;

use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyQuestion;
use App\Support\Taxonomy\StrongTopicIndex;
use App\Support\Mocks\MockExamRules;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class TaxonomyWeaknessDetectionService
{
    public function analyze(TaxonomyMockAttempt $attempt): array
    {
        $config = config('weakness_detection');
        $answers = $attempt->answers()->with('question.categoryTopic.masterTopic.subject')->get();

        $totals = [
            'correct' => 0,
            'wrong' => 0,
            'skipped' => 0,
            'easy_wrong' => 0,
            'easy_skip' => 0,
        ];

        $categoryBuckets = [];
        $subjectBuckets = [];
        $questionFlags = [];

        foreach ($answers as $answer) {
            $normalized = $this->normalizeAnswer($attempt, $answer);
            $categoryKey = (string) $normalized['category_topic_id'];
            $subjectKey = (string) $normalized['subject_id'];

            if (! isset($categoryBuckets[$categoryKey])) {
                $categoryBuckets[$categoryKey] = $this->makeBucket($normalized);
            }

            $this->pushIntoBucket($categoryBuckets[$categoryKey], $normalized);

            if (! isset($subjectBuckets[$subjectKey])) {
                $subjectBuckets[$subjectKey] = [
                    'subject_id' => $normalized['subject_id'],
                    'subject_name' => $normalized['subject_name'],
                    'total' => 0,
                    'correct' => 0,
                    'wrong' => 0,
                    'unattempted' => 0,
                ];
            }

            $subjectBuckets[$subjectKey]['total']++;

            if ($normalized['attempted']) {
                if ($normalized['is_correct']) {
                    $totals['correct']++;
                    $subjectBuckets[$subjectKey]['correct']++;
                } else {
                    $totals['wrong']++;
                    $subjectBuckets[$subjectKey]['wrong']++;
                    if ($normalized['difficulty'] === 'easy') {
                        $totals['easy_wrong']++;
                    }
                }
            } else {
                $totals['skipped']++;
                $subjectBuckets[$subjectKey]['unattempted']++;
                if ($normalized['difficulty'] === 'easy') {
                    $totals['easy_skip']++;
                }
            }

            if ($normalized['flag_counts']['skip'] > 0 || $normalized['flag_counts']['indecision'] > 0 || $normalized['flag_counts']['fast_wrong'] > 0) {
                $questionFlags[] = [
                    'question_id' => $normalized['question_id'],
                    'category_topic_id' => $normalized['category_topic_id'],
                    'category_topic_name' => $normalized['category_topic_name'],
                    'master_topic_id' => $normalized['master_topic_id'],
                    'master_topic_name' => $normalized['master_topic_name'],
                    'flags' => $normalized['flag_counts'],
                ];
            }
        }

        $categories = collect($categoryBuckets)
            ->map(fn (array $bucket) => $this->scoreCategory($bucket, $config))
            ->filter()
            ->sortByDesc('Weakness')
            ->values();

        $masters = $this->aggregateMasters($categories, $config);
        $overallWeakness = $this->calculateOverallWeakness($categories);
        $subjectBreakdown = collect($subjectBuckets)
            ->sortBy('subject_name')
            ->values();

        return [
            'overall_mock_weakness' => round($overallWeakness, 2),
            'categories' => $categories->all(),
            'masters' => $masters->all(),
            'subject_breakdown' => $subjectBreakdown->all(),
            'question_flags' => $questionFlags,
            'weak_areas' => $masters
                ->take(5)
                ->mapWithKeys(fn (array $row) => [$row['master_topic_name'] => $row['touched_categories_count']])
                ->all(),
            'ui' => $this->buildUiPayload($attempt, $answers, $masters, $overallWeakness, $totals, $subjectBreakdown, $config),
        ];
    }

    protected function normalizeAnswer(TaxonomyMockAttempt $attempt, TaxonomyMockAttemptAnswer $answer): array
    {
        /** @var TaxonomyQuestion $question */
        $question = $answer->question;
        $category = $question->categoryTopic;
        $master = $category?->masterTopic;
        $subject = $master?->subject;
        $difficulty = strtolower((string) ($question->difficulty ?: 'medium'));
        if (! in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            $difficulty = 'medium';
        }

        $attempted = $answer->selected_option_key !== null
            && $answer->selected_option_key !== MockExamRules::NOT_ATTEMPTED_OPTION_KEY;
        $isCorrect = $attempted ? (bool) $answer->is_correct : false;
        $expectedTime = (int) data_get($question->payload, config('weakness_detection.EXPECTED_TIME_METADATA_KEY', 'expected_time'))
            ?: (int) Arr::get(config('weakness_detection.DEFAULT_EXPECTED_TIME'), $difficulty, 90);
        $timeScore = $this->calculateTimeScore((int) $answer->time_spent_seconds, $expectedTime, $attempted, $isCorrect);
        $indecision = $this->calculateIndecisionScore($answer);

        return [
            'attempt_id' => $attempt->id,
            'question_id' => (int) $question->id,
            'category_topic_id' => (int) $category?->id,
            'category_topic_name' => (string) $category?->name,
            'master_topic_id' => (int) $master?->id,
            'master_topic_name' => (string) $master?->name,
            'subject_id' => (int) $subject?->id,
            'subject_name' => (string) $subject?->name,
            'mock_test_id' => (int) $attempt->taxonomy_mock_id,
            'mock_type' => (string) ($attempt->mockTest?->mock_type ?? 'full'),
            'difficulty' => $difficulty,
            'attempted' => $attempted,
            'is_correct' => $isCorrect,
            'time_spent_seconds' => (int) $answer->time_spent_seconds,
            'time_score' => $timeScore,
            'indecision_score' => $indecision['score'],
            'flag_counts' => [
                'skip' => $attempted ? 0 : 1,
                'indecision' => $indecision['score'] > 0 ? 1 : 0,
                'fast_wrong' => $attempted && ! $isCorrect && $timeScore > 0 ? 1 : 0,
            ],
            'observed_at' => $attempt->submitted_at ?: now(),
        ];
    }

    protected function makeBucket(array $normalized): array
    {
        return [
            'category_topic_id' => $normalized['category_topic_id'],
            'category_topic_name' => $normalized['category_topic_name'],
            'master_topic_id' => $normalized['master_topic_id'],
            'master_topic_name' => $normalized['master_topic_name'],
            'subject_id' => $normalized['subject_id'],
            'subject_name' => $normalized['subject_name'],
            'mock_test_id' => $normalized['mock_test_id'],
            'mock_type' => $normalized['mock_type'],
            'N' => 0,
            'difficulty_counts' => ['easy' => 0, 'medium' => 0, 'hard' => 0],
            'wrong_counts' => ['easy' => 0, 'medium' => 0, 'hard' => 0],
            'skip_counts' => ['easy' => 0, 'medium' => 0, 'hard' => 0],
            'time_scores' => [],
            'indecision_scores' => [],
            'attempted_time_total' => 0,
            'attempted_time_count' => 0,
            'flag_counts' => ['skip' => 0, 'indecision' => 0, 'fast_wrong' => 0],
            'observed_at' => $normalized['observed_at'],
        ];
    }

    protected function pushIntoBucket(array &$bucket, array $normalized): void
    {
        $difficulty = $normalized['difficulty'];
        $bucket['N']++;
        $bucket['difficulty_counts'][$difficulty]++;
        if (! $normalized['attempted']) {
            $bucket['skip_counts'][$difficulty]++;
        } elseif (! $normalized['is_correct']) {
            $bucket['wrong_counts'][$difficulty]++;
        }

        $bucket['time_scores'][] = $normalized['time_score'];
        $bucket['indecision_scores'][] = $normalized['indecision_score'];
        if ($normalized['attempted']) {
            $bucket['attempted_time_total'] += $normalized['time_spent_seconds'];
            $bucket['attempted_time_count']++;
        }

        foreach (['skip', 'indecision', 'fast_wrong'] as $flag) {
            $bucket['flag_counts'][$flag] += (int) ($normalized['flag_counts'][$flag] ?? 0);
        }
    }

    protected function scoreCategory(array $bucket, array $config): ?array
    {
        $questionCount = (int) $bucket['N'];
        if ($questionCount <= 0) {
            return null;
        }

        $performanceBase = $this->calculatePerformanceBase($bucket, $config);
        $hardEscalation = 0.0;
        $hardCount = (int) $bucket['difficulty_counts']['hard'];
        if ($hardCount > 0) {
            $hardEscalation = (float) Arr::get($config, 'HARD_ESCALATION_GAIN', 0.2)
                * $this->clamp($bucket['wrong_counts']['hard'] / $hardCount);
        }

        $easyCount = (int) $bucket['difficulty_counts']['easy'];
        $skipEscalation = 0.0;
        if ($easyCount > 0) {
            $skipRatio = $bucket['skip_counts']['easy'] / $easyCount;
            if ($skipRatio >= 0.5) {
                $skipEscalation = (float) Arr::get($config, 'SKIP_ESCALATION_GAIN', 0.2);
            }
        }

        $performance = min(1.0, $performanceBase + $hardEscalation + $skipEscalation);
        $skipScore = $this->calculateSkipScore($bucket, $questionCount, $config);
        $timeScore = ! empty($bucket['time_scores'])
            ? array_sum($bucket['time_scores']) / count($bucket['time_scores'])
            : 0.0;
        $indecisionScore = array_sum($bucket['indecision_scores']) / $questionCount;
        $behaviorRaw = ($skipScore * (float) Arr::get($config, 'BEHAVIOR_WEIGHTS.skip', 0.5))
            + ($timeScore * (float) Arr::get($config, 'BEHAVIOR_WEIGHTS.time', 0.3))
            + ($indecisionScore * (float) Arr::get($config, 'BEHAVIOR_WEIGHTS.indecision', 0.2));
        $behavior = min((float) Arr::get($config, 'BEHAVIOR_CAP', 0.15), $behaviorRaw);
        $raw = $performance + ($behavior * (1 - $performance));
        $confidence = $questionCount / ($questionCount + max(0.0001, (float) Arr::get($config, 'CONFIDENCE_K', 2)));
        $weakness = $raw * 100 * $confidence;
        $avgTime = $bucket['attempted_time_count'] > 0
            ? ($bucket['attempted_time_total'] / $bucket['attempted_time_count'])
            : null;

        return [
            'category_topic_id' => $bucket['category_topic_id'],
            'category_topic_name' => $bucket['category_topic_name'],
            'master_topic_id' => $bucket['master_topic_id'],
            'master_topic_name' => $bucket['master_topic_name'],
            'subject_id' => $bucket['subject_id'],
            'subject_name' => $bucket['subject_name'],
            'mock_id' => $bucket['mock_test_id'],
            'mock_type' => $bucket['mock_type'],
            'weakness_score' => round($weakness, 2),
            'question_count' => $questionCount,
            'avg_time' => $avgTime !== null ? round($avgTime, 2) : null,
            'behavior_flags' => [
                'skip' => $bucket['flag_counts']['skip'],
                'indecision' => $bucket['flag_counts']['indecision'],
                'fast_wrong' => $bucket['flag_counts']['fast_wrong'],
            ],
            'P' => round($performance, 4),
            'B' => round($behavior, 4),
            'Raw' => round($raw, 4),
            'Confidence' => round($confidence, 4),
            'Weakness' => round($weakness, 2),
            'flags' => $bucket['flag_counts'],
            'metrics' => [
                'N' => $questionCount,
                'Ne' => $bucket['difficulty_counts']['easy'],
                'Nm' => $bucket['difficulty_counts']['medium'],
                'Nh' => $bucket['difficulty_counts']['hard'],
                'We' => $bucket['wrong_counts']['easy'],
                'Wm' => $bucket['wrong_counts']['medium'],
                'Wh' => $bucket['wrong_counts']['hard'],
                'Ue' => $bucket['skip_counts']['easy'],
                'Um' => $bucket['skip_counts']['medium'],
                'Uh' => $bucket['skip_counts']['hard'],
            ],
            'behavior_breakdown' => [
                'S' => round($skipScore, 4),
                'T' => round($timeScore, 4),
                'I' => round($indecisionScore, 4),
            ],
        ];
    }

    protected function aggregateMasters(Collection $categories, array $config): Collection
    {
        return $categories
            ->groupBy('master_topic_id')
            ->map(function (Collection $rows) use ($config) {
                $first = $rows->first();
                $avgWeakness = $rows->avg('Weakness');
                $questionCount = (int) $rows->sum('question_count');
                $wrongCount = (int) $rows->sum(fn (array $row) => (int) data_get($row, 'metrics.We', 0) + (int) data_get($row, 'metrics.Wm', 0) + (int) data_get($row, 'metrics.Wh', 0));
                $skippedCount = (int) $rows->sum(fn (array $row) => (int) data_get($row, 'metrics.Ue', 0) + (int) data_get($row, 'metrics.Um', 0) + (int) data_get($row, 'metrics.Uh', 0));
                $attemptedCount = max(0, $questionCount - $skippedCount);
                $correctCount = max(0, $questionCount - $wrongCount - $skippedCount);
                $confidence = $questionCount > 0
                    ? (float) $rows->sum(fn (array $row) => ((float) ($row['Confidence'] ?? 0)) * (int) ($row['question_count'] ?? 0)) / $questionCount
                    : 0.0;
                $skipRatio = $questionCount > 0 ? ($skippedCount / $questionCount) : 1.0;
                $behaviorNumerator = (int) $rows->sum(fn (array $row) => (int) data_get($row, 'flags.fast_wrong', 0) + (int) data_get($row, 'flags.indecision', 0));
                $behaviorRatio = $attemptedCount > 0 ? ($behaviorNumerator / $attemptedCount) : 1.0;
                $strongInput = [
                    'question_count' => $questionCount,
                    'attempted_count' => $attemptedCount,
                    'accuracy' => $attemptedCount > 0 ? (($correctCount / $attemptedCount) * 100) : 0.0,
                    'skip_ratio' => $skipRatio,
                    'behavior_ratio' => $behaviorRatio,
                    'weakness_index' => (float) $avgWeakness,
                    'confidence' => $confidence,
                    'coverage_ratio' => 1.0,
                ];
                $strong = StrongTopicIndex::compute($strongInput, (array) Arr::get($config, 'STRONG_SIGNAL', []));
                $emergingStrong = StrongTopicIndex::compute($strongInput, (array) Arr::get($config, 'EMERGING_STRONG_SIGNAL', []));

                return [
                    'master_topic_id' => $first['master_topic_id'],
                    'master_topic_name' => $first['master_topic_name'],
                    'subject_id' => $first['subject_id'],
                    'subject_name' => $first['subject_name'],
                    'weakness_score' => round((float) $avgWeakness, 2),
                    'strong_index' => round((float) $strong['index'], 4),
                    'strong_signal' => (bool) $strong['eligible'],
                    'strong_reasons' => $strong['reasons'],
                    'strong_components' => $strong['components'],
                    'emerging_strong_index' => round((float) $emergingStrong['index'], 4),
                    'emerging_strong_signal' => (bool) $emergingStrong['eligible'],
                    'emerging_strong_reasons' => $emergingStrong['reasons'],
                    'emerging_strong_components' => $emergingStrong['components'],
                    'question_count' => $questionCount,
                    'attempted_count' => $attemptedCount,
                    'correct_count' => $correctCount,
                    'wrong_count' => $wrongCount,
                    'skipped_count' => $skippedCount,
                    'accuracy' => round($attemptedCount > 0 ? (($correctCount / $attemptedCount) * 100) : 0.0, 2),
                    'confidence' => round($confidence, 4),
                    'touched_categories_count' => $rows->count(),
                    'category_names' => $rows->pluck('category_topic_name')->values()->all(),
                    'top_flags' => [
                        'skip' => (int) $rows->sum(fn (array $row) => $row['flags']['skip'] ?? 0),
                        'indecision' => (int) $rows->sum(fn (array $row) => $row['flags']['indecision'] ?? 0),
                        'fast_wrong' => (int) $rows->sum(fn (array $row) => $row['flags']['fast_wrong'] ?? 0),
                    ],
                ];
            })
            ->sortByDesc('weakness_score')
            ->values();
    }

    protected function calculateTimeScore(int $timeSpentSeconds, int $expectedTime, bool $attempted, bool $isCorrect): float
    {
        if ($expectedTime <= 0 || $timeSpentSeconds <= 0) {
            return 0.0;
        }

        $cfg = (array) config('weakness_detection.TIME_CONFIG', []);
        $ratio = $timeSpentSeconds / max(1, $expectedTime);
        $center = (float) ($cfg['center'] ?? 0.6);
        $slope = (float) ($cfg['slope'] ?? 1.4);
        $score = max(0.0, min(1.0, ($ratio - $center) / $slope));

        if ($attempted && ! $isCorrect) {
            return max((float) ($cfg['fast_wrong_floor'] ?? 0.1), round($score, 4));
        }

        return round($score * (float) ($cfg['correct_time_scale'] ?? 0.5), 4);
    }

    protected function calculateIndecisionScore(TaxonomyMockAttemptAnswer $answer): array
    {
        $switches = (int) ($answer->option_switch_count ?? 0);
        $score = 0.0;

        if ($switches >= 2 && $switches <= 3) {
            $score = 0.5;
        } elseif ($switches > 3) {
            $score = 1.0;
        }

        if ((bool) ($answer->changed_answer_corrected ?? false)) {
            $score = max(0.0, $score - 0.2);
        }

        return ['score' => round($score, 4), 'has_data' => true];
    }

    protected function calculatePerformanceBase(array $bucket, array $config): float
    {
        $numerator = 0.0;
        $denominator = 0.0;

        foreach (['easy', 'medium', 'hard'] as $difficulty) {
            $count = (int) $bucket['difficulty_counts'][$difficulty];
            if ($count <= 0) {
                continue;
            }

            $weight = (float) Arr::get($config, "ERROR_WEIGHTS.{$difficulty}", 0);
            $ratio = $bucket['wrong_counts'][$difficulty] / $count;
            $numerator += ($ratio * $weight);
            $denominator += $weight;
        }

        return $denominator > 0 ? ($numerator / $denominator) : 0.0;
    }

    protected function calculateSkipScore(array $bucket, int $questionCount, array $config): float
    {
        if ($questionCount <= 0) {
            return 0.0;
        }

        $weightedSkips = 0.0;
        foreach (['easy', 'medium', 'hard'] as $difficulty) {
            $weightedSkips += ((int) $bucket['skip_counts'][$difficulty]) * (float) Arr::get($config, "SKIP_WEIGHTS.{$difficulty}", 0);
        }

        return $weightedSkips / $questionCount;
    }

    protected function calculateOverallWeakness(Collection $categories): float
    {
        $totalWeight = 0.0;
        $weightedWeakness = 0.0;

        foreach ($categories as $category) {
            $weight = ((int) $category['question_count']) * (float) $category['Confidence'];
            $totalWeight += $weight;
            $weightedWeakness += ((float) $category['Weakness']) * $weight;
        }

        return $totalWeight > 0 ? ($weightedWeakness / $totalWeight) : 0.0;
    }

    protected function buildUiPayload(
        TaxonomyMockAttempt $attempt,
        Collection $answers,
        Collection $masters,
        float $overallWeakness,
        array $totals,
        Collection $subjectBreakdown,
        array $config
    ): array {
        $topMasters = $masters->take((int) Arr::get($config, 'UI.max_weak_topics', 3))->values();
        $confirmedStrongMasters = $masters
            ->filter(fn (array $row) => (float) ($row['strong_index'] ?? 0) > 0)
            ->sortByDesc('strong_index')
            ->take((int) Arr::get($config, 'UI.max_strong_topics', 3))
            ->values();
        $strongMasters = $confirmedStrongMasters->isNotEmpty()
            ? $confirmedStrongMasters
            : $masters
                ->filter(fn (array $row) => (float) ($row['emerging_strong_index'] ?? 0) > 0)
                ->sortByDesc('emerging_strong_index')
                ->take((int) Arr::get($config, 'UI.max_strong_topics', 3))
                ->values();
        $biggestWeakness = $topMasters->first();
        $behaviorLine = $this->buildBehaviorLine($masters, $totals);
        $easyMistakeLine = $totals['easy_wrong'] > 0
            ? "Aapne {$totals['easy_wrong']} easy sawal galat kiye."
            : ($totals['easy_skip'] > 0 ? "Aapne {$totals['easy_skip']} easy sawal chhod diye." : 'Aapke basic sawalon me bada gap nahi dikha.');
        $actionLine = $biggestWeakness
            ? $this->buildActionText($biggestWeakness['master_topic_name'], $biggestWeakness['top_flags'])
            : 'Ab roz thoda practice karke weak areas ko cover karo.';
        $attemptedCount = (int) $totals['correct'] + (int) $totals['wrong'];
        $totalQuestions = max(1, $attemptedCount + (int) ($totals['skipped'] ?? 0));
        $accuracy = $attemptedCount > 0
            ? (($totals['correct'] / $attemptedCount) * 100)
            : 0.0;
        $headline = $this->resolveMockHeroHeadline(
            $attempt,
            $accuracy,
            $attemptedCount,
            $totalQuestions,
            $overallWeakness,
            $totals,
            $subjectBreakdown
        );
        $smartInsights = $this->isSmartInsightsEligible($attempt)
            ? $this->buildSmartInsightsPayload($attempt, $answers, $subjectBreakdown)
            : [];

        return [
            'headline' => $headline,
            'weak_topics' => $topMasters->map(fn (array $row) => [
                'name' => $row['master_topic_name'],
                'subject_name' => $row['subject_name'],
                'weakness' => $row['weakness_score'],
                'master_topic_id' => $row['master_topic_id'],
            ])->all(),
            'strong_topics' => $strongMasters->map(fn (array $row) => [
                'name' => $row['master_topic_name'],
                'subject_name' => $row['subject_name'],
                'strong_index' => (float) (($row['strong_index'] ?? 0) > 0 ? $row['strong_index'] : ($row['emerging_strong_index'] ?? 0)),
                'accuracy' => $row['accuracy'],
                'master_topic_id' => $row['master_topic_id'],
                'strength_tier' => (float) ($row['strong_index'] ?? 0) > 0 ? 'confirmed' : 'emerging',
            ])->all(),
            'next_steps' => [
                ['title' => 'Target weak master topics', 'subtitle' => $actionLine],
                ['title' => 'Reduce basic mistakes', 'subtitle' => $easyMistakeLine],
            ],
            'ask_ai_lines' => [$behaviorLine, $actionLine],
            'subject_sections' => $subjectBreakdown->map(fn (array $section) => [
                'subject_name' => $section['subject_name'],
                'correct' => $section['correct'],
                'wrong' => $section['wrong'],
                'unattempted' => $section['unattempted'],
                'total' => $section['total'],
                'score' => $section['correct'],
            ])->all(),
            'insights' => [
                ['type' => 'easy_mistake', 'text' => $easyMistakeLine],
                ['type' => 'time_issue', 'text' => $behaviorLine],
                ['type' => 'guessing', 'text' => $actionLine],
            ],
            'smart_insights' => $smartInsights,
            'cutoff' => ['available' => false],
        ];
    }

    protected function isSmartInsightsEligible(TaxonomyMockAttempt $attempt): bool
    {
        return in_array((string) ($attempt->mockTest?->mock_type ?? ''), ['full', 'expert', 'pyq'], true);
    }

    protected function buildSmartInsightsPayload(
        TaxonomyMockAttempt $attempt,
        Collection $answers,
        Collection $subjectBreakdown
    ): array {
        $orderedAnswers = $answers->sortBy('position')->values();
        $settings = $this->resolveInsightSettings();

        return collect([
            $this->buildPaceInsight($attempt, $orderedAnswers, $settings),
            $this->buildSubjectPercentileInsight($attempt, $orderedAnswers, $subjectBreakdown, $settings),
            $this->buildMarkedQuestionInsight($orderedAnswers),
            $this->buildHardQuestionTimeInsight($orderedAnswers, $settings),
            $this->buildEasyQuestionLossInsight($orderedAnswers),
        ])
            ->filter(fn ($section) => is_array($section) && ! empty($section['lines']))
            ->values()
            ->all();
    }

    protected function buildPaceInsight(TaxonomyMockAttempt $attempt, Collection $answers, array $settings): array
    {
        $durationMinutes = max(1, (int) ($attempt->mockTest?->duration_minutes ?? 1));
        $durationSeconds = $durationMinutes * 60;
        $totalQuestions = max(1, $answers->count());
        $finalElapsed = max(0, min(
            $durationSeconds,
            (int) ($attempt->time_spent_seconds ?: $attempt->elapsed_seconds)
        ));
        $expectedByAnswer = $answers
            ->map(fn (TaxonomyMockAttemptAnswer $answer) => $this->resolveExpectedInsightTimeForAnswer($answer, $settings))
            ->values();
        $expectedCoverageByElapsed = function (int $elapsedLimit) use ($expectedByAnswer): int {
            $running = 0;
            $covered = 0;

            foreach ($expectedByAnswer as $expectedSeconds) {
                $running += max(1, (int) $expectedSeconds);
                if ($running <= $elapsedLimit) {
                    $covered++;
                    continue;
                }

                break;
            }

            return $covered;
        };
        $expectedTimeForCount = function (int $count) use ($expectedByAnswer): int {
            if ($count <= 0) {
                return 0;
            }

            return (int) $expectedByAnswer->take($count)->sum();
        };
        $trackingAnswers = (array) data_get($attempt->insight_tracking, 'answers', []);
        $interactedAnswers = $answers->filter(fn (TaxonomyMockAttemptAnswer $answer) => max(0, (int) $answer->time_spent_seconds) > 0
            || $answer->selected_option_key !== null
            || (bool) $answer->is_marked_for_review);
        $useTrackedTimeline = $this->hasReliableInsightTracking($trackingAnswers, $interactedAnswers);

        $resolveCoveredAt = function (int $checkpointElapsed) use ($answers, $trackingAnswers, $useTrackedTimeline, $finalElapsed) {
            $effectiveElapsed = min($checkpointElapsed, $finalElapsed);

            if (! $useTrackedTimeline) {
                $cumulative = 0;

                return $answers
                    ->map(function (TaxonomyMockAttemptAnswer $answer) use (&$cumulative) {
                        $timeSpent = max(0, (int) $answer->time_spent_seconds);
                        $touched = $timeSpent > 0 || $answer->selected_option_key !== null || (bool) $answer->is_marked_for_review;
                        $cumulative += $timeSpent;

                        return [
                            'elapsed' => $cumulative,
                            'touched' => $touched,
                        ];
                    })
                    ->filter(fn (array $row) => $row['touched'] && (int) $row['elapsed'] <= $effectiveElapsed)
                    ->count();
            }

            return $answers
                ->filter(function (TaxonomyMockAttemptAnswer $answer) use ($trackingAnswers, $effectiveElapsed) {
                    $entry = (array) ($trackingAnswers[(string) $answer->id] ?? []);

                    return (int) ($entry['first_saved_elapsed'] ?? PHP_INT_MAX) <= $effectiveElapsed;
                })
                ->count();
        };
        $resolvePendingAt = function (int $checkpointElapsed) use ($answers, $trackingAnswers, $useTrackedTimeline, $finalElapsed) {
            $effectiveElapsed = min($checkpointElapsed, $finalElapsed);

            if (! $useTrackedTimeline) {
                $cumulative = 0;

                return $answers
                    ->map(function (TaxonomyMockAttemptAnswer $answer) use (&$cumulative) {
                        $cumulative += max(0, (int) $answer->time_spent_seconds);

                        return [
                            'elapsed' => $cumulative,
                            'selected_option_key' => $answer->selected_option_key,
                        ];
                    })
                    ->filter(fn (array $row) => (int) $row['elapsed'] > $effectiveElapsed || $row['selected_option_key'] === null)
                    ->count();
            }

            return $answers
                ->filter(function (TaxonomyMockAttemptAnswer $answer) use ($trackingAnswers, $effectiveElapsed) {
                    $entry = (array) ($trackingAnswers[(string) $answer->id] ?? []);
                    $event = $this->latestInsightEventBefore($entry, $effectiveElapsed);

                    return ! $event || ($event['selected_option_key'] ?? null) === null;
                })
                ->count();
        };

        $firstTwentyLimit = min(20 * 60, $durationSeconds);
        $firstSixtyLimit = min(60 * 60, $durationSeconds);
        $lastTenReference = max(0, $durationSeconds - (10 * 60));

        $firstTwentyExpected = $expectedCoverageByElapsed($firstTwentyLimit);
        $firstSixtyExpected = $expectedCoverageByElapsed($firstSixtyLimit);
        $lastTenExpectedPending = max(0, $totalQuestions - $expectedCoverageByElapsed($lastTenReference));

        $firstTwentyCovered = $resolveCoveredAt($firstTwentyLimit);
        $firstSixtyCovered = $resolveCoveredAt($firstSixtyLimit);
        $pendingBeforeLastTen = $resolvePendingAt($lastTenReference);

        $firstTwentyStatus = $this->resolveProgressStatus($firstTwentyCovered, max(1, $firstTwentyExpected));
        $firstSixtyStatus = $this->resolveProgressStatus($firstSixtyCovered, max(1, $firstSixtyExpected));
        $lastTenStatus = $this->resolvePendingStatus($pendingBeforeLastTen, max(1, $lastTenExpectedPending));
        $firstTwentyActualSeconds = min($firstTwentyLimit, $finalElapsed);
        $firstSixtyActualSeconds = min($firstSixtyLimit, $finalElapsed);
        $lastTenActualRemainingSeconds = max(0, $durationSeconds - min($lastTenReference, $finalElapsed));
        $firstTwentyExpectedSeconds = $expectedTimeForCount($firstTwentyCovered);
        $firstSixtyExpectedSeconds = $expectedTimeForCount($firstSixtyCovered);
        $lastTenExpectedRemainingSeconds = min(10 * 60, $durationSeconds);

        if ($this->shouldUseSingleCheckpointPaceTimeline($attempt)) {
            return $this->buildSingleCheckpointPaceInsight($finalElapsed, $durationSeconds, $resolveCoveredAt);
        }

        return [
            'key' => 'pace_timeline',
            'title' => 'Pace Timeline',
            'items' => [
                [
                    'checkpoint' => 'first_20_min',
                    'label' => 'First 20 min',
                    'actual_questions' => $firstTwentyCovered,
                    'expected_questions' => max(1, $firstTwentyExpected),
                    'expected_time_seconds' => $firstTwentyExpectedSeconds,
                    'actual_time_seconds' => $firstTwentyActualSeconds,
                    'status' => $firstTwentyStatus,
                    'line' => "First 20 min me tumne {$firstTwentyCovered} questions cover kiye. Ideal pace par {$firstTwentyExpected} hone chahiye the. In {$firstTwentyCovered} questions ka expected time {$this->formatInsightDuration($firstTwentyExpectedSeconds)} tha, tumne {$this->formatInsightDuration($firstTwentyActualSeconds)} liye. Status: {$firstTwentyStatus}.",
                ],
                [
                    'checkpoint' => 'first_60_min',
                    'label' => '60 min mark',
                    'actual_questions' => $firstSixtyCovered,
                    'expected_questions' => max(1, $firstSixtyExpected),
                    'expected_time_seconds' => $firstSixtyExpectedSeconds,
                    'actual_time_seconds' => $firstSixtyActualSeconds,
                    'status' => $firstSixtyStatus,
                    'line' => "60 min tak tum {$firstSixtyCovered} questions tak pahuche. Ideal pace par {$firstSixtyExpected} hone chahiye the. In {$firstSixtyCovered} questions ka expected time {$this->formatInsightDuration($firstSixtyExpectedSeconds)} tha, tumne {$this->formatInsightDuration($firstSixtyActualSeconds)} liye. Status: {$firstSixtyStatus}.",
                ],
                [
                    'checkpoint' => 'last_10_min_remaining',
                    'label' => 'Last 10 min',
                    'actual_pending_questions' => $pendingBeforeLastTen,
                    'expected_pending_questions' => max(1, $lastTenExpectedPending),
                    'expected_time_seconds' => $lastTenExpectedRemainingSeconds,
                    'actual_time_seconds' => $lastTenActualRemainingSeconds,
                    'status' => $lastTenStatus,
                    'line' => "Last phase me {$pendingBeforeLastTen} questions unattempted the. Ideal pace par {$lastTenExpectedPending} pending hone chahiye the. Expected remaining time {$this->formatInsightDuration($lastTenExpectedRemainingSeconds)} tha, actual remaining {$this->formatInsightDuration($lastTenActualRemainingSeconds)} tha. Status: {$lastTenStatus}.",
                ],
            ],
            'lines' => [
                "First 20 min me tumne {$firstTwentyCovered} questions cover kiye. Ideal pace par {$firstTwentyExpected} hone chahiye the. In {$firstTwentyCovered} questions ka expected time {$this->formatInsightDuration($firstTwentyExpectedSeconds)} tha, tumne {$this->formatInsightDuration($firstTwentyActualSeconds)} liye. Status: {$firstTwentyStatus}.",
                "60 min tak tum {$firstSixtyCovered} questions tak pahuche. Ideal pace par {$firstSixtyExpected} hone chahiye the. In {$firstSixtyCovered} questions ka expected time {$this->formatInsightDuration($firstSixtyExpectedSeconds)} tha, tumne {$this->formatInsightDuration($firstSixtyActualSeconds)} liye. Status: {$firstSixtyStatus}.",
                "Last phase me {$pendingBeforeLastTen} questions unattempted the. Ideal pace par {$lastTenExpectedPending} pending hone chahiye the. Expected remaining time {$this->formatInsightDuration($lastTenExpectedRemainingSeconds)} tha, actual remaining {$this->formatInsightDuration($lastTenActualRemainingSeconds)} tha. Status: {$lastTenStatus}.",
            ],
        ];
    }

    protected function shouldUseSingleCheckpointPaceTimeline(TaxonomyMockAttempt $attempt): bool
    {
        return $this->shouldUseExpandedResultInsightShowcase($attempt);
    }

    protected function shouldUseExpandedResultInsightShowcase(TaxonomyMockAttempt $attempt): bool
    {
        return in_array((string) ($attempt->mockTest?->mock_type ?? ''), ['full', 'expert', 'pyq'], true);
    }

    protected function buildSingleCheckpointPaceInsight(int $finalElapsed, int $durationSeconds, callable $resolveCoveredAt): array
    {
        $standardCheckpoints = [20 * 60, 60 * 60, 105 * 60];
        $effectiveElapsed = max(0, min($durationSeconds, $finalElapsed));
        $checkpoints = collect($standardCheckpoints)
            ->filter(fn (int $checkpoint) => $checkpoint < $effectiveElapsed)
            ->values()
            ->all();

        if ($effectiveElapsed > 0 && ! in_array($effectiveElapsed, $checkpoints, true)) {
            $checkpoints[] = $effectiveElapsed;
        }

        if ($effectiveElapsed <= 0 && empty($checkpoints)) {
            $checkpoints[] = 0;
        }

        $items = collect($checkpoints)
            ->map(function (int $checkpoint, int $index) use ($resolveCoveredAt) {
                $questionCount = (int) $resolveCoveredAt($checkpoint);
                $label = $this->formatPaceTimelineMinuteLabel($checkpoint);

                return [
                    'checkpoint' => 'summary_'.($index + 1),
                    'label' => $label,
                    'checkpoint_seconds' => $checkpoint,
                    'actual_questions' => $questionCount,
                    'line' => "{$label} tak {$questionCount} questions hue.",
                ];
            })
            ->all();

        return [
            'key' => 'pace_timeline',
            'title' => 'Pace Timeline',
            'variant' => 'single_summary',
            'total_duration_seconds' => $durationSeconds,
            'items' => $items,
            'lines' => collect($items)->pluck('line')->all(),
        ];
    }

    protected function buildSubjectPercentileInsight(
        TaxonomyMockAttempt $attempt,
        Collection $answers,
        Collection $subjectBreakdown,
        array $settings
    ): array {
        $attemptNumber = $this->resolveAttemptNumberForCohort($attempt);
        $cohortAttempts = $this->resolveAttemptCohort($attempt, $attemptNumber);
        $percentileMinSample = max(1, (int) ($settings['subject_percentile_min_sample'] ?? 50));
        $markPerQuestion = (float) data_get($attempt->mockTest?->meta ?? [], 'mark_per_question', MockExamRules::MARK_PER_QUESTION);
        $negativeMark = (float) data_get($attempt->mockTest?->meta ?? [], 'negative_mark', MockExamRules::NEGATIVE_MARK);
        $unselectedPenalty = (float) data_get($attempt->mockTest?->meta ?? [], 'unselected_penalty', MockExamRules::UNSELECTED_PENALTY);
        $scoringRule = (string) data_get($attempt->mockTest?->meta ?? [], 'scoring_rule', MockExamRules::SCORING_RULE);
        $currentSubjectScores = $this->compileSubjectScores($answers, $markPerQuestion, $negativeMark, $unselectedPenalty, $scoringRule);

        $items = $subjectBreakdown
            ->map(function (array $section) use ($cohortAttempts, $currentSubjectScores, $attempt, $markPerQuestion, $negativeMark, $unselectedPenalty, $scoringRule, $attemptNumber, $percentileMinSample) {
                $subjectId = (int) ($section['subject_id'] ?? 0);
                $subjectName = (string) ($section['subject_name'] ?? 'Subject');
                $candidateRows = [];

                foreach ($cohortAttempts as $cohortAttempt) {
                    if ((int) $cohortAttempt->id === (int) $attempt->id) {
                        $stats = $currentSubjectScores[$subjectId] ?? null;
                    } else {
                        $stats = $this->compileSubjectScores(
                            $cohortAttempt->answers,
                            $markPerQuestion,
                            $negativeMark,
                            $unselectedPenalty,
                            $scoringRule
                        )[$subjectId] ?? null;
                    }

                    if (! $stats) {
                        continue;
                    }

                    $candidateRows[] = [
                        'attempt_id' => (int) $cohortAttempt->id,
                        'subject_score' => (float) ($stats['score'] ?? 0),
                    ];
                }

                $cohortSize = count($candidateRows);
                if ($cohortSize <= 0) {
                    return null;
                }

                usort($candidateRows, fn (array $left, array $right) => $right['subject_score'] <=> $left['subject_score']);

                $rankMap = [];
                $previousScore = null;
                $displayRank = 0;
                foreach ($candidateRows as $index => $row) {
                    if ($previousScore === null || abs($row['subject_score'] - $previousScore) > 0.0001) {
                        $displayRank = $index + 1;
                        $previousScore = $row['subject_score'];
                    }

                    $rankMap[(int) $row['attempt_id']] = $displayRank;
                }

                $rank = (int) ($rankMap[(int) $attempt->id] ?? $cohortSize);
                $topPercent = max(1, (int) round(($rank / max(1, $cohortSize)) * 100));
                $usePercentile = $cohortSize >= $percentileMinSample;

                return [
                    'subject_id' => $subjectId,
                    'subject_name' => $subjectName,
                    'correct_questions' => (int) ($currentSubjectScores[$subjectId]['correct'] ?? ($section['correct'] ?? 0)),
                    'total_questions' => (int) ($section['total'] ?? ($currentSubjectScores[$subjectId]['total_questions'] ?? 0)),
                    'correct_marks' => round(((float) ($currentSubjectScores[$subjectId]['correct'] ?? ($section['correct'] ?? 0))) * $markPerQuestion, 2),
                    'total_marks' => round(((float) ($section['total'] ?? ($currentSubjectScores[$subjectId]['total_questions'] ?? 0))) * $markPerQuestion, 2),
                    'time_spent_seconds' => (int) ($currentSubjectScores[$subjectId]['time_spent_seconds'] ?? 0),
                    'cohort_size' => $cohortSize,
                    'attempt_number' => $attemptNumber,
                    'rank' => $rank,
                    'top_percent' => $topPercent,
                    'display_mode' => $usePercentile ? 'percentile' : 'rank',
                    'line' => $usePercentile
                        ? "{$subjectName} me tum top {$topPercent}% aspirants me ho."
                        : "{$subjectName} me tum currently {$this->formatOrdinalRank($rank)} ho.",
                ];
            })
            ->filter()
            ->values();

        if ($this->shouldUseExpandedResultInsightShowcase($attempt)) {
            $readyCount = $items->count();
            $firstPlaceCount = $items->where('rank', 1)->count();
            $summaryTitle = $firstPlaceCount > 0 ? 'Excellent!' : 'Keep going!';
            $summaryText = $firstPlaceCount > 0
                ? "You are currently 1st in {$firstPlaceCount} ".Str::plural('subject', $firstPlaceCount).'. Keep it up and aim for a perfect score!'
                : 'You are not 1st in any subject yet. Keep pushing for a stronger finish!';

            return [
                'key' => 'subject_percentiles',
                'title' => 'Subject Standing',
                'variant' => 'trial_showcase',
                'subtitle' => 'Your performance by subject in this mock',
                'badge_text' => "{$readyCount}/{$readyCount} ready",
                'summary' => [
                    'title' => $summaryTitle,
                    'text' => $summaryText,
                    'first_place_count' => $firstPlaceCount,
                ],
                'items' => $items->all(),
                'lines' => $items->pluck('line')->all(),
            ];
        }

        return [
            'key' => 'subject_percentiles',
            'title' => 'Subject Standing',
            'items' => $items->all(),
            'lines' => $items->pluck('line')->all(),
        ];
    }

    protected function buildMarkedQuestionInsight(Collection $answers): ?array
    {
        $marked = $answers
            ->filter(fn (TaxonomyMockAttemptAnswer $answer) => (bool) $answer->is_marked_for_review)
            ->values();

        $markedCount = $marked->count();
        if ($markedCount <= 0) {
            return null;
        }

        $correctCount = $marked->filter(fn (TaxonomyMockAttemptAnswer $answer) => $answer->selected_option_key !== null
            && $answer->selected_option_key !== MockExamRules::NOT_ATTEMPTED_OPTION_KEY
            && (bool) $answer->is_correct)->count();
        $wrongCount = $marked->filter(fn (TaxonomyMockAttemptAnswer $answer) => $answer->selected_option_key !== null
            && $answer->selected_option_key !== MockExamRules::NOT_ATTEMPTED_OPTION_KEY
            && ! (bool) $answer->is_correct)->count();

        $line = "Tumne {$markedCount} questions mark kiye the. Unme {$correctCount} sahi aur {$wrongCount} galat hue.";
        $followUp = $correctCount >= $wrongCount
            ? 'Marked questions ka conversion theek raha; review tumhare liye helpful tha.'
            : 'Marked questions abhi score save nahi kar pa rahe; review ko aur selective rakhna hoga.';

        return [
            'key' => 'marked_questions',
            'title' => 'Marked Questions',
            'items' => [[
                'marked_count' => $markedCount,
                'correct_count' => $correctCount,
                'wrong_count' => $wrongCount,
                'line' => $line,
                'follow_up' => $followUp,
            ]],
            'lines' => [$line, $followUp],
        ];
    }

    protected function buildHardQuestionTimeInsight(Collection $answers, array $settings): ?array
    {
        $slowHardQuestions = $answers
            ->filter(function (TaxonomyMockAttemptAnswer $answer) use ($settings) {
                $question = $answer->question;
                $difficulty = strtolower((string) ($question?->difficulty ?? 'medium'));
                if ($difficulty !== 'hard') {
                    return false;
                }

                $expectedTime = $this->resolveExpectedInsightTimeForAnswer($answer, $settings);

                return max(0, (int) $answer->time_spent_seconds) > $expectedTime;
            })
            ->values();

        $questionLabels = $slowHardQuestions
            ->map(fn (TaxonomyMockAttemptAnswer $answer) => 'Q'.(int) ($answer->position ?? 0))
            ->all();
        $correctCount = $slowHardQuestions->filter(fn (TaxonomyMockAttemptAnswer $answer) => (bool) $answer->is_correct)->count();
        $wrongCount = $slowHardQuestions->filter(fn (TaxonomyMockAttemptAnswer $answer) => $answer->selected_option_key !== null
            && $answer->selected_option_key !== MockExamRules::NOT_ATTEMPTED_OPTION_KEY
            && ! (bool) $answer->is_correct)->count();

        if ($slowHardQuestions->isEmpty()) {
            return null;
        }

        $labels = implode(', ', $questionLabels);
        $worthLine = $correctCount > 0 && $wrongCount === 0
            ? 'In hard questions par extra time worthwhile raha, kyunki sab sahi hue.'
            : ($correctCount > 0
                ? "Inme {$correctCount} sahi aur {$wrongCount} galat hue, isliye extra time sirf partial worth tha."
                : 'Extra time worthwhile nahi raha, kyunki ye hard questions sahi convert nahi hue.');
        $lines = [
            "Hard questions {$labels} par tumne expected time se zyada time diya.",
            $worthLine,
        ];

        return [
            'key' => 'hard_question_time',
            'title' => 'Hard Question Time',
            'items' => [[
                'question_labels' => $questionLabels,
                'correct_count' => $correctCount,
                'wrong_count' => $wrongCount,
            ]],
            'lines' => $lines,
        ];
    }

    protected function buildEasyQuestionLossInsight(Collection $answers): array
    {
        $easyWrongQuestions = $answers
            ->filter(function (TaxonomyMockAttemptAnswer $answer) {
                $difficulty = strtolower((string) ($answer->question?->difficulty ?? 'medium'));

                return $difficulty === 'easy'
                    && $answer->selected_option_key !== null
                    && $answer->selected_option_key !== MockExamRules::NOT_ATTEMPTED_OPTION_KEY
                    && ! (bool) $answer->is_correct;
            })
            ->values();

        $questionLabels = $easyWrongQuestions
            ->map(fn (TaxonomyMockAttemptAnswer $answer) => 'Q'.(int) ($answer->position ?? 0))
            ->all();
        $weakTopics = $easyWrongQuestions
            ->map(fn (TaxonomyMockAttemptAnswer $answer) => (string) ($answer->question?->categoryTopic?->masterTopic?->name ?? ''))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($easyWrongQuestions->isEmpty()) {
            $lines = ['Is attempt me koi easy scoring question galat nahi hua.'];
        } else {
            $lines = [
                'Easy scoring questions '.implode(', ', $questionLabels).' galat hue. You can’t leave scoring questions.',
                $weakTopics
                    ? 'Ye pattern dikhata hai ki '.implode(', ', $weakTopics).' me tayari weak ho sakti hai.'
                    : 'Ye pattern dikhata hai ki kuch basic scoring areas me tayari weak ho sakti hai.',
            ];
        }

        return [
            'key' => 'easy_question_loss',
            'title' => 'Easy Questions Lost',
            'items' => [[
                'question_labels' => $questionLabels,
                'topics' => $weakTopics,
            ]],
            'lines' => $lines,
        ];
    }

    protected function resolveInsightSettings(): array
    {
        return app(PlatformSettingsService::class)->section('vini');
    }

    protected function resolveExpectedInsightTimeForAnswer(TaxonomyMockAttemptAnswer $answer, array $settings): int
    {
        $question = $answer->question;
        $payloadExpected = (int) data_get($question?->payload, config('weakness_detection.EXPECTED_TIME_METADATA_KEY', 'expected_time'));
        if ($payloadExpected > 0) {
            return $payloadExpected;
        }

        $difficulty = strtolower((string) ($question?->difficulty ?? 'medium'));
        if (! in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            $difficulty = 'medium';
        }

        $subjectSlug = mb_strtolower(trim((string) ($question?->categoryTopic?->masterTopic?->subject?->slug ?? '')), 'UTF-8');
        $overrides = (array) ($settings['mock_subject_time_overrides'] ?? []);
        $defaults = (array) ($settings['mock_subject_time_defaults'] ?? []);
        $defaultKey = match (true) {
            $subjectSlug === 'mathematics' => 'mathematics',
            in_array($subjectSlug, ['logical-reasoning', 'reasoning'], true) => 'logical-reasoning',
            default => 'general',
        };
        $profile = array_merge(
            (array) ($defaults[$defaultKey] ?? []),
            (array) ($overrides[$subjectSlug] ?? [])
        );

        return max(1, (int) ($profile[$difficulty] ?? Arr::get(config('weakness_detection.DEFAULT_EXPECTED_TIME'), $difficulty, 90)));
    }

    protected function hasReliableInsightTracking(array $trackingAnswers, Collection $interactedAnswers): bool
    {
        if (empty($trackingAnswers)) {
            return false;
        }

        $interactedCount = $interactedAnswers->count();
        if ($interactedCount <= 0) {
            return false;
        }

        $trackedCount = $interactedAnswers
            ->filter(fn (TaxonomyMockAttemptAnswer $answer) => ! empty($trackingAnswers[(string) $answer->id]['events'] ?? []))
            ->count();

        return $trackedCount >= max(1, (int) ceil($interactedCount * 0.8));
    }

    protected function latestInsightEventBefore(array $entry, int $elapsedSeconds): ?array
    {
        $events = collect($entry['events'] ?? [])
            ->filter(fn ($event) => is_array($event) && (int) ($event['elapsed'] ?? PHP_INT_MAX) <= $elapsedSeconds)
            ->sortBy('elapsed')
            ->values();

        return $events->isEmpty() ? null : $events->last();
    }

    protected function formatInsightDuration(int $seconds): string
    {
        $safeSeconds = max(0, $seconds);
        $minutes = intdiv($safeSeconds, 60);
        $remainingSeconds = $safeSeconds % 60;

        return sprintf('%d:%02d', $minutes, $remainingSeconds);
    }

    protected function formatPaceTimelineMinuteLabel(int $seconds): string
    {
        $safeSeconds = max(0, $seconds);
        $minutes = $safeSeconds > 0 ? (int) ceil($safeSeconds / 60) : 0;

        return $minutes.' min';
    }

    protected function formatOrdinalRank(int $rank): string
    {
        $safeRank = max(1, $rank);
        $modHundred = $safeRank % 100;

        if ($modHundred >= 11 && $modHundred <= 13) {
            return $safeRank.'th';
        }

        return match ($safeRank % 10) {
            1 => $safeRank.'st',
            2 => $safeRank.'nd',
            3 => $safeRank.'rd',
            default => $safeRank.'th',
        };
    }

    protected function resolveProgressStatus(int $actual, int $expected): string
    {
        $ratio = $expected > 0 ? ($actual / $expected) : 1.0;

        return match (true) {
            $ratio >= 1.25 => 'super fast',
            $ratio >= 1.05 => 'fast',
            $ratio >= 0.9 => 'on time',
            $ratio >= 0.75 => 'late',
            default => 'very late',
        };
    }

    protected function resolvePendingStatus(int $actualPending, int $expectedPending): string
    {
        $ratio = $expectedPending > 0 ? ($actualPending / $expectedPending) : 1.0;

        return match (true) {
            $ratio <= 0.7 => 'super fast',
            $ratio <= 0.95 => 'fast',
            $ratio <= 1.1 => 'on time',
            $ratio <= 1.35 => 'late',
            default => 'very late',
        };
    }

    protected function resolveAttemptNumberForCohort(TaxonomyMockAttempt $attempt): int
    {
        $publishedAttemptNumber = (int) data_get($attempt->analysis, 'ui.published_attempt_number', 0);
        if ($publishedAttemptNumber > 0) {
            return $publishedAttemptNumber;
        }

        $submittedAttempts = TaxonomyMockAttempt::query()
            ->where('user_id', $attempt->user_id)
            ->where('taxonomy_mock_id', $attempt->taxonomy_mock_id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get()
            ->values();

        $currentIndex = $submittedAttempts->search(fn (TaxonomyMockAttempt $candidate) => (int) $candidate->id === (int) $attempt->id);
        if ($currentIndex !== false) {
            return $currentIndex + 1;
        }

        return $submittedAttempts->count() + 1;
    }

    protected function resolveAttemptCohort(TaxonomyMockAttempt $attempt, int $attemptNumber): Collection
    {
        $submittedAttempts = TaxonomyMockAttempt::query()
            ->where('taxonomy_mock_id', $attempt->taxonomy_mock_id)
            ->where('status', 'submitted')
            ->whereNotNull('submitted_at')
            ->with('answers.question.categoryTopic.masterTopic.subject')
            ->orderBy('user_id')
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get();

        $attemptNumbers = [];
        foreach ($submittedAttempts->groupBy('user_id') as $group) {
            foreach ($group->values() as $index => $submittedAttempt) {
                $attemptNumbers[(int) $submittedAttempt->id] = $index + 1;
            }
        }

        $cohort = $submittedAttempts
            ->filter(fn (TaxonomyMockAttempt $submittedAttempt) => ($attemptNumbers[(int) $submittedAttempt->id] ?? null) === $attemptNumber)
            ->values();

        if (! $cohort->contains(fn (TaxonomyMockAttempt $submittedAttempt) => (int) $submittedAttempt->id === (int) $attempt->id)) {
            $attempt->loadMissing('answers.question.categoryTopic.masterTopic.subject');
            $cohort->push($attempt);
        }

        return $cohort->values();
    }

    protected function compileSubjectScores(
        Collection $answers,
        float $markPerQuestion,
        float $negativeMark,
        float $unselectedPenalty,
        string $scoringRule
    ): array {
        $subjectScores = [];

        foreach ($answers as $answer) {
            $subject = $answer->question?->categoryTopic?->masterTopic?->subject;
            $subjectId = (int) ($subject?->id ?? 0);
            if ($subjectId <= 0) {
                continue;
            }

            if (! isset($subjectScores[$subjectId])) {
                $subjectScores[$subjectId] = [
                    'subject_id' => $subjectId,
                    'subject_name' => (string) ($subject?->name ?? 'Subject'),
                    'total_questions' => 0,
                    'correct' => 0,
                    'wrong' => 0,
                    'blank' => 0,
                    'score' => 0.0,
                    'time_spent_seconds' => 0,
                ];
            }

            $subjectScores[$subjectId]['total_questions']++;
            $subjectScores[$subjectId]['time_spent_seconds'] += max(0, (int) $answer->time_spent_seconds);

            if ($answer->selected_option_key === null) {
                $subjectScores[$subjectId]['blank']++;
                continue;
            }

            if ($answer->selected_option_key === MockExamRules::NOT_ATTEMPTED_OPTION_KEY) {
                continue;
            }

            if ((bool) $answer->is_correct) {
                $subjectScores[$subjectId]['correct']++;
            } else {
                $subjectScores[$subjectId]['wrong']++;
            }
        }

        foreach ($subjectScores as $subjectId => $row) {
            $score = ($row['correct'] * $markPerQuestion) - ($row['blank'] * $unselectedPenalty);
            if ($scoringRule !== MockExamRules::SCORING_RULE) {
                $score -= ($row['wrong'] * $negativeMark);
            }

            $subjectScores[$subjectId]['score'] = round($score, 2);
        }

        return $subjectScores;
    }

    protected function buildBehaviorLine(Collection $masters, array $totals): string
    {
        $top = $masters->first();
        if (! $top) {
            return 'Behavior signals stable the.';
        }

        if (($top['top_flags']['skip'] ?? 0) > 0) {
            return $top['master_topic_name'].' me skips zyada the.';
        }

        if (($top['top_flags']['indecision'] ?? 0) > 0) {
            return $top['master_topic_name'].' me indecision dikha.';
        }

        if (($top['top_flags']['fast_wrong'] ?? 0) > 0) {
            return $top['master_topic_name'].' me jaldi galat attempts hue.';
        }

        return 'Performance signal mostly accuracy driven tha.';
    }

    protected function resolveMockHeroHeadline(
        TaxonomyMockAttempt $attempt,
        float $accuracy,
        int $attemptedCount,
        int $totalQuestions,
        float $overallWeakness,
        array $totals,
        Collection $subjectBreakdown
    ): string {
        $attemptRatio = $totalQuestions > 0 ? ($attemptedCount / $totalQuestions) : 0.0;
        $easyDamage = (int) ($totals['easy_wrong'] ?? 0) + (int) ($totals['easy_skip'] ?? 0);
        $easyDamageRatio = $totalQuestions > 0 ? ($easyDamage / $totalQuestions) : 0.0;
        $skippedRatio = $totalQuestions > 0 ? (((int) ($totals['skipped'] ?? 0)) / $totalQuestions) : 0.0;
        $sectionAccuracies = $subjectBreakdown
            ->map(function (array $section) {
                $attempted = (int) ($section['correct'] ?? 0) + (int) ($section['wrong'] ?? 0);

                return $attempted > 0
                    ? (((int) ($section['correct'] ?? 0)) / $attempted) * 100
                    : null;
            })
            ->filter(fn ($value) => $value !== null)
            ->values();
        $accuracyGap = $sectionAccuracies->count() >= 2
            ? ((float) $sectionAccuracies->max() - (float) $sectionAccuracies->min())
            : 0.0;
        $isPaceDominated = in_array((string) ($attempt->mockTest?->mock_type ?? ''), ['full', 'expert', 'pyq'], true)
            && $attemptRatio >= 0.35
            && $skippedRatio >= 0.25
            && $accuracy >= 50;

        return match (true) {
            $attemptedCount <= 3 => 'Abhi attempt se clear picture nahi bani',
            $attemptRatio < 0.25 => 'Paper ko aur open karke attempt karna hoga',
            $accuracy >= 78 && $attemptRatio >= 0.70 && $easyDamageRatio <= 0.05 && $overallWeakness < 30 => 'Bahut badhiya attempt tha',
            $accuracy >= 68 && $attemptRatio >= 0.60 && $easyDamageRatio <= 0.10 && $overallWeakness < 38 => 'Paper overall strong gaya',
            $accuracy >= 58 && $attemptRatio >= 0.55 && ($easyDamage >= 4 || $easyDamageRatio >= 0.10) => 'Paper sahi gaya, but score aur nikal sakta tha',
            $isPaceDominated => 'Paper me pace end tak maintain nahi raha',
            $accuracyGap >= 30 => 'Paper me performance uneven rahi',
            $accuracy >= 55 && $attemptRatio < 0.55 => 'Mehnat hui, but paper me convert nahi ho paya',
            $accuracy >= 40 && $accuracy < 60 && $overallWeakness >= 35 && $overallWeakness < 55 => 'Paper me execution weak raha',
            $accuracy < 35 || $overallWeakness >= 60 => 'Is attempt par focused kaam chahiye',
            $accuracy < 50 || $attemptRatio < 0.45 => 'Is mock me improvement ki clear need hai',
            $accuracy >= 55 => 'Paper overall theek raha',
            default => 'Agla attempt aur better ho sakta hai',
        };
    }

    protected function buildActionText(string $masterTopicName, array $flags): string
    {
        if (($flags['skip'] ?? 0) > 0) {
            return $masterTopicName.' par pehle confidence build karo aur skip kam karo.';
        }

        if (($flags['indecision'] ?? 0) > 0) {
            return $masterTopicName.' me decision speed aur clarity dono improve karo.';
        }

        return $masterTopicName.' ke core patterns ko dubara revise karo.';
    }

    protected function clamp(float $value): float
    {
        return max(0.0, min(1.0, $value));
    }
}
