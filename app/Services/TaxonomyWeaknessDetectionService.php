<?php

namespace App\Services;

use App\Models\TaxonomyMockAttempt;
use App\Models\TaxonomyMockAttemptAnswer;
use App\Models\TaxonomyQuestion;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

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

        $masters = $this->aggregateMasters($categories);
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
            'ui' => $this->buildUiPayload($attempt, $masters, $overallWeakness, $totals, $subjectBreakdown, $config),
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

        $attempted = $answer->selected_option_key !== null;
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

    protected function aggregateMasters(Collection $categories): Collection
    {
        return $categories
            ->groupBy('master_topic_id')
            ->map(function (Collection $rows) {
                $first = $rows->first();
                $avgWeakness = $rows->avg('Weakness');

                return [
                    'master_topic_id' => $first['master_topic_id'],
                    'master_topic_name' => $first['master_topic_name'],
                    'subject_id' => $first['subject_id'],
                    'subject_name' => $first['subject_name'],
                    'weakness_score' => round((float) $avgWeakness, 2),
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
        Collection $masters,
        float $overallWeakness,
        array $totals,
        Collection $subjectBreakdown,
        array $config
    ): array {
        $topMasters = $masters->take((int) Arr::get($config, 'UI.max_weak_topics', 3))->values();
        $biggestWeakness = $topMasters->first();
        $behaviorLine = $this->buildBehaviorLine($masters, $totals);
        $easyMistakeLine = $totals['easy_wrong'] > 0
            ? "Aapne {$totals['easy_wrong']} easy sawal galat kiye."
            : ($totals['easy_skip'] > 0 ? "Aapne {$totals['easy_skip']} easy sawal chhod diye." : 'Aapke basic sawalon me bada gap nahi dikha.');
        $actionLine = $biggestWeakness
            ? $this->buildActionText($biggestWeakness['master_topic_name'], $biggestWeakness['top_flags'])
            : 'Ab roz thoda practice karke weak areas ko cover karo.';
        $attemptedCount = (int) $totals['correct'] + (int) $totals['wrong'];
        $accuracy = $attemptedCount > 0
            ? (($totals['correct'] / $attemptedCount) * 100)
            : 0.0;

        $headline = match (true) {
            $attemptedCount <= 3 => 'Keep building your exam rhythm',
            $accuracy < 35 => 'This attempt needs attention',
            $overallWeakness >= 55 => 'You need improvement',
            $overallWeakness >= 35 => 'You are improving',
            default => 'Good control with a few weak spots',
        };

        return [
            'headline' => $headline,
            'weak_topics' => $topMasters->map(fn (array $row) => [
                'name' => $row['master_topic_name'],
                'subject_name' => $row['subject_name'],
                'weakness' => $row['weakness_score'],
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
            'cutoff' => ['available' => false],
        ];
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
