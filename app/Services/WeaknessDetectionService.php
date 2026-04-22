<?php

namespace App\Services;

use App\Exceptions\WeaknessAnalysisException;
use App\Models\MockAttempt;
use App\Models\MockAttemptAnswer;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Support\MockTypeResolver;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class WeaknessDetectionService
{
    public function analyze(MockAttempt $attempt): array
    {
        $config = config('weakness_detection');
        $this->validateConfig($config);

        $attempt->loadMissing([
            'mockTest',
            'answers.selectedOption',
            'answers.question.topic.subject',
            'answers.question.options',
        ]);

        $mockType = MockTypeResolver::resolveFromMockTest($attempt->mockTest);
        if (! $mockType) {
            throw new WeaknessAnalysisException(
                'weakness_analysis.mock_type_missing',
                'Weakness analysis could not resolve mock type for this attempt.',
                ['attempt_id' => $attempt->id, 'mock_test_id' => $attempt->mock_test_id]
            );
        }

        $observedAt = $attempt->submitted_at ?: $attempt->updated_at ?: now();

        $topicBuckets = [];
        $subjectBuckets = [];
        $questionFlags = [];
        $totals = [
            'easy_wrong' => 0,
            'easy_skip' => 0,
            'fast_wrong' => 0,
            'slow_correct' => 0,
            'high_switch' => 0,
            'skip' => 0,
        ];

        foreach ($attempt->answers as $answer) {
            $normalized = $this->normalizeAnswer($attempt, $answer, $config);
            $topicKey = (string) $normalized['topic_id'];
            $subjectKey = (string) $normalized['subject_id'];

            if (! array_key_exists($topicKey, $topicBuckets)) {
                $topicBuckets[$topicKey] = [
                    'topic_id' => $normalized['topic_id'],
                    'topic_name' => $normalized['topic_name'],
                    'subject_id' => $normalized['subject_id'],
                    'subject_name' => $normalized['subject_name'],
                    'mock_test_id' => (int) $attempt->mock_test_id,
                    'mock_type' => $mockType,
                    'observed_at' => $observedAt,
                    'N' => 0,
                    'difficulty_counts' => ['easy' => 0, 'medium' => 0, 'hard' => 0],
                    'wrong_counts' => ['easy' => 0, 'medium' => 0, 'hard' => 0],
                    'skip_counts' => ['easy' => 0, 'medium' => 0, 'hard' => 0],
                    'attempted_time_total' => 0,
                    'attempted_time_count' => 0,
                    'time_scores' => [],
                    'indecision_scores' => [],
                    'indecision_data_points' => 0,
                    'flag_counts' => [
                        'fast_wrong' => 0,
                        'slow_correct' => 0,
                        'high_switch' => 0,
                        'indecision' => 0,
                        'skip' => 0,
                        'revisit' => 0,
                        'easy_wrong' => 0,
                    ],
                ];
            }

            if (! array_key_exists($subjectKey, $subjectBuckets)) {
                $subjectBuckets[$subjectKey] = [
                    'subject_id' => $normalized['subject_id'],
                    'subject_name' => $normalized['subject_name'],
                    'correct' => 0,
                    'wrong' => 0,
                    'unattempted' => 0,
                    'total' => 0,
                ];
            }

            $bucket = &$topicBuckets[$topicKey];
            $bucket['N']++;
            $bucket['difficulty_counts'][$normalized['difficulty']]++;

            if ($normalized['is_wrong']) {
                $bucket['wrong_counts'][$normalized['difficulty']]++;
            }

            if (! $normalized['is_attempted']) {
                $bucket['skip_counts'][$normalized['difficulty']]++;
            }

            if ($normalized['time_score'] !== null) {
                $bucket['time_scores'][] = $normalized['time_score'];
            }

            if ($normalized['is_attempted'] && $normalized['user_time'] !== null) {
                $bucket['attempted_time_total'] += $normalized['user_time'];
                $bucket['attempted_time_count']++;
            }

            $bucket['indecision_scores'][] = $normalized['indecision_score'];
            if ($normalized['has_indecision_data']) {
                $bucket['indecision_data_points']++;
            }

            foreach ($normalized['flags'] as $flag => $value) {
                if ($value) {
                    $bucket['flag_counts'][$flag]++;
                }
            }

            if ($normalized['flags']['easy_wrong']) {
                $totals['easy_wrong']++;
            }

            if ($normalized['difficulty'] === 'easy' && ! $normalized['is_attempted']) {
                $totals['easy_skip']++;
            }

            if ($normalized['flags']['fast_wrong']) {
                $totals['fast_wrong']++;
            }

            if ($normalized['flags']['slow_correct']) {
                $totals['slow_correct']++;
            }

            if ($normalized['flags']['high_switch']) {
                $totals['high_switch']++;
            }

            if ($normalized['flags']['skip']) {
                $totals['skip']++;
            }

            $subjectBuckets[$subjectKey]['total']++;
            if ($normalized['is_correct']) {
                $subjectBuckets[$subjectKey]['correct']++;
            } elseif ($normalized['is_wrong']) {
                $subjectBuckets[$subjectKey]['wrong']++;
            } else {
                $subjectBuckets[$subjectKey]['unattempted']++;
            }

            $questionFlags[] = [
                'question_id' => $normalized['question_id'],
                'topic_id' => $normalized['topic_id'],
                'fast_wrong_flag' => $normalized['flags']['fast_wrong'],
                'slow_correct_flag' => $normalized['flags']['slow_correct'],
                'high_switch_flag' => $normalized['flags']['high_switch'],
                'skip_flag' => $normalized['flags']['skip'],
                'revisit_flag' => $normalized['flags']['revisit'],
            ];

            unset($bucket);
        }

        $topics = collect($topicBuckets)
            ->map(fn (array $bucket) => $this->scoreTopic($bucket, $config))
            ->filter()
            ->sortBy([
                ['Weakness', 'desc'],
                ['question_count', 'desc'],
                ['topic_name', 'asc'],
            ])
            ->values();

        if ($topics->isEmpty()) {
            throw new WeaknessAnalysisException(
                'weakness_analysis.no_topics',
                'Weakness analysis could not be generated because no topic data was available for this attempt.',
                ['attempt_id' => $attempt->id]
            );
        }

        $overallWeakness = $this->calculateOverallWeakness($topics);
        $subjectBreakdown = collect($subjectBuckets)
            ->map(function (array $bucket) {
                return [
                    'subject_id' => $bucket['subject_id'],
                    'subject_name' => $bucket['subject_name'],
                    'total' => $bucket['total'],
                    'correct' => $bucket['correct'],
                    'wrong' => $bucket['wrong'],
                    'unattempted' => $bucket['unattempted'],
                ];
            })
            ->sortBy([
                ['subject_name', 'asc'],
            ])
            ->values();

        $ui = $this->buildUiPayload($attempt, $topics, $overallWeakness, $totals, $subjectBreakdown, $config);

        return [
            'version' => 1,
            'mock_type' => $mockType,
            'overall_mock_weakness' => round($overallWeakness, 2),
            'topics' => $topics->all(),
            'subject_breakdown' => $subjectBreakdown->all(),
            'question_flags' => $questionFlags,
            'weak_areas' => $topics
                ->take((int) Arr::get($config, 'UI.max_weak_topics', 3))
                ->mapWithKeys(fn (array $topic) => [$topic['topic_name'] => $topic['Weakness']])
                ->all(),
            'ui' => $ui,
        ];
    }

    protected function validateConfig(array $config): void
    {
        $requiredKeys = [
            'ERROR_WEIGHTS',
            'SKIP_WEIGHTS',
            'BEHAVIOR_WEIGHTS',
            'BEHAVIOR_CAP',
            'CONFIDENCE_K',
            'HARD_ESCALATION_GAIN',
            'SKIP_ESCALATION_GAIN',
            'TIME_CONFIG',
            'DEFAULT_EXPECTED_TIME',
        ];

        foreach ($requiredKeys as $key) {
            if (! array_key_exists($key, $config)) {
                throw new WeaknessAnalysisException(
                    'weakness_analysis.config_missing',
                    'Weakness analysis configuration is incomplete.',
                    ['missing_key' => $key]
                );
            }
        }
    }

    protected function normalizeAnswer(MockAttempt $attempt, MockAttemptAnswer $answer, array $config): array
    {
        $question = $answer->question;
        if (! $question instanceof Question) {
            throw new WeaknessAnalysisException(
                'weakness_analysis.question_missing',
                'Mock attempt answer is missing question data.',
                ['attempt_id' => $attempt->id, 'answer_id' => $answer->id]
            );
        }

        $topic = $question->topic;
        $subject = $topic?->subject;
        if (! $question->topic_id || ! $topic || ! $subject) {
            throw new WeaknessAnalysisException(
                'weakness_analysis.topic_mapping_missing',
                'Question metadata is missing topic to subject mapping.',
                ['attempt_id' => $attempt->id, 'question_id' => $question->id, 'topic_id' => $question->topic_id]
            );
        }

        $difficulty = strtolower(trim((string) $question->difficulty));
        if (! in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            throw new WeaknessAnalysisException(
                'weakness_analysis.invalid_difficulty',
                'Question difficulty is missing or invalid for weakness analysis.',
                ['attempt_id' => $attempt->id, 'question_id' => $question->id, 'difficulty' => $question->difficulty]
            );
        }

        $selectedOption = $answer->selectedOption
            ?: $question->options->firstWhere('id', $answer->selected_option_id);
        $isAttempted = $answer->selected_option_id !== null && ! $this->isSkipSelection($selectedOption, $config);
        $isCorrect = $isAttempted && (bool) $answer->is_correct;
        $isWrong = $isAttempted && ! $isCorrect;
        $expectedTime = $this->resolveExpectedTime($question, $difficulty, $config);
        $userTime = $answer->time_spent_seconds !== null ? max(0, (int) $answer->time_spent_seconds) : null;
        $timeScore = $this->calculateTimeScore($userTime, $expectedTime, $isCorrect, $isWrong, $config);
        $indecision = $this->calculateIndecisionScore($answer);

        return [
            'question_id' => (int) $question->id,
            'topic_id' => (int) $topic->id,
            'topic_name' => (string) $topic->name,
            'subject_id' => (int) $subject->id,
            'subject_name' => (string) $subject->name,
            'difficulty' => $difficulty,
            'is_attempted' => $isAttempted,
            'is_correct' => $isCorrect,
            'is_wrong' => $isWrong,
            'expected_time' => $expectedTime,
            'user_time' => $userTime,
            'time_score' => $timeScore,
            'indecision_score' => $indecision['score'],
            'has_indecision_data' => $indecision['has_data'],
            'flags' => [
                'fast_wrong' => $isWrong && $expectedTime > 0 && $userTime !== null && ($userTime / $expectedTime) < 0.4,
                'slow_correct' => $isCorrect && $expectedTime > 0 && $userTime !== null && ($userTime / $expectedTime) > 1.0,
                'high_switch' => ((int) ($answer->option_switch_count ?? 0)) > 3,
                'indecision' => $indecision['score'] > 0,
                'skip' => ! $isAttempted,
                'revisit' => (bool) ($answer->was_revisited ?? false),
                'easy_wrong' => $difficulty === 'easy' && $isWrong,
            ],
        ];
    }

    protected function resolveExpectedTime(Question $question, string $difficulty, array $config): int
    {
        $metadataKey = (string) Arr::get($config, 'EXPECTED_TIME_METADATA_KEY', 'expected_time');
        $questionExpected = data_get($question->metadata, $metadataKey);

        if (is_numeric($questionExpected) && (int) $questionExpected > 0) {
            return (int) $questionExpected;
        }

        return (int) Arr::get($config, "DEFAULT_EXPECTED_TIME.{$difficulty}", 0);
    }

    protected function calculateTimeScore(?int $userTime, int $expectedTime, bool $isCorrect, bool $isWrong, array $config): ?float
    {
        if ($userTime === null || $expectedTime <= 0) {
            return null;
        }

        $ratio = $expectedTime > 0 ? ($userTime / $expectedTime) : 0;
        $center = (float) Arr::get($config, 'TIME_CONFIG.center', 0.6);
        $slope = (float) Arr::get($config, 'TIME_CONFIG.slope', 1.4);
        $base = $this->clamp(($ratio - $center) / max($slope, 0.0001));

        if ($isWrong && $ratio < 0.4) {
            return round(max((float) Arr::get($config, 'TIME_CONFIG.fast_wrong_floor', 0.1), $base), 4);
        }

        if ($isCorrect) {
            return round($base * (float) Arr::get($config, 'TIME_CONFIG.correct_time_scale', 0.5), 4);
        }

        return round($base, 4);
    }

    protected function calculateIndecisionScore(MockAttemptAnswer $answer): array
    {
        if ($answer->option_switch_count === null) {
            return ['score' => 0.0, 'has_data' => false];
        }

        $switches = (int) $answer->option_switch_count;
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

    protected function scoreTopic(array $bucket, array $config): ?array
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
            'topic_id' => $bucket['topic_id'],
            'topic_name' => $bucket['topic_name'],
            'subject_id' => $bucket['subject_id'],
            'subject_name' => $bucket['subject_name'],
            'mock_id' => $bucket['mock_test_id'],
            'mock_test_id' => $bucket['mock_test_id'],
            'mock_type' => $bucket['mock_type'],
            'weakness_score' => round($weakness, 2),
            'num_questions' => $questionCount,
            'difficulty_distribution' => [
                'easy' => $bucket['difficulty_counts']['easy'],
                'medium' => $bucket['difficulty_counts']['medium'],
                'hard' => $bucket['difficulty_counts']['hard'],
            ],
            'avg_time' => $avgTime !== null ? round($avgTime, 2) : null,
            'behavior_flags' => [
                'skip' => $bucket['flag_counts']['skip'],
                'indecision' => $bucket['flag_counts']['indecision'],
                'fast_wrong' => $bucket['flag_counts']['fast_wrong'],
            ],
            'created_at' => optional($bucket['observed_at'])->toISOString(),
            'question_count' => $questionCount,
            'P' => round($performance, 4),
            'B' => round($behavior, 4),
            'Raw' => round($raw, 4),
            'Confidence' => round($confidence, 4),
            'Weakness' => round($weakness, 2),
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
            'flags' => $bucket['flag_counts'],
        ];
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

    protected function calculateOverallWeakness(Collection $topics): float
    {
        $totalWeight = 0.0;
        $weightedWeakness = 0.0;

        foreach ($topics as $topic) {
            $weight = ((int) $topic['question_count']) * (float) $topic['Confidence'];
            $totalWeight += $weight;
            $weightedWeakness += ((float) $topic['Weakness']) * $weight;
        }

        return $totalWeight > 0 ? ($weightedWeakness / $totalWeight) : 0.0;
    }

    protected function buildUiPayload(
        MockAttempt $attempt,
        Collection $topics,
        float $overallWeakness,
        array $totals,
        Collection $subjectBreakdown,
        array $config
    ): array {
        $topTopics = $topics->take((int) Arr::get($config, 'UI.max_weak_topics', 3))->values();
        $biggestWeakness = $topTopics->first();
        $behaviorLine = $this->buildBehaviorLine($topics, $totals);
        $easyMistakeLine = $totals['easy_wrong'] > 0
            ? "Aapne {$totals['easy_wrong']} easy sawal galat kiye."
            : ($totals['easy_skip'] > 0 ? "Aapne {$totals['easy_skip']} easy sawal chhod diye." : 'Aapke basic sawalon me bada gap nahi dikha.');
        $actionLine = $biggestWeakness
            ? $this->buildActionText($biggestWeakness['topic_name'], $biggestWeakness['flags'])
            : 'Ab roz thoda practice karke weak topics ko cover karo.';

        $totalQuestions = max(1, (int) $subjectBreakdown->sum('total'));
        $cutoff = $this->buildCutoffSummary($attempt, $overallWeakness, $totals, $totalQuestions, $config);
        $headline = $cutoff['headline'];

        $insights = collect([
            $totals['easy_wrong'] > 0 ? [
                'type' => 'easy_mistake',
                'tone' => 'warning',
                'text' => "Aapne {$totals['easy_wrong']} easy sawal galat kiye",
            ] : null,
            $this->buildTimeInsight($topics),
            $this->buildGuessingInsight($totals),
        ])
            ->filter()
            ->take((int) Arr::get($config, 'UI.max_insights', 3))
            ->values();

        $nextSteps = $topTopics
            ->take((int) Arr::get($config, 'UI.max_next_steps', 2))
            ->map(fn (array $topic) => [
                'topic_id' => $topic['topic_id'],
                'topic_name' => $topic['topic_name'],
                'text' => $this->buildActionText($topic['topic_name'], $topic['flags']),
            ])
            ->values();

        return [
            'headline' => $headline,
            'cutoff' => $cutoff,
            'weak_topics' => $topTopics->map(fn (array $topic) => [
                'topic_id' => $topic['topic_id'],
                'topic_name' => $topic['topic_name'],
                'subject_name' => $topic['subject_name'],
                'weakness' => $topic['Weakness'],
            ])->all(),
            'insights' => $insights->all(),
            'next_steps' => $nextSteps->all(),
            'ask_ai_lines' => array_values(array_filter([
                $biggestWeakness
                    ? "Aapka performance theek hai, lekin {$biggestWeakness['topic_name']} me sudhar chahiye."
                    : 'Aapka result taiyar hai aur weak area analysis ho gaya hai.',
                $biggestWeakness
                    ? "{$biggestWeakness['topic_name']} aapka sabse weak topic dikh raha hai."
                    : null,
                $behaviorLine,
                $easyMistakeLine,
                $actionLine,
            ])),
            'subject_sections' => $subjectBreakdown->map(fn (array $subject) => [
                'subject_id' => $subject['subject_id'],
                'subject_name' => $subject['subject_name'],
                'correct' => $subject['correct'],
                'wrong' => $subject['wrong'],
                'unattempted' => $subject['unattempted'],
                'total' => $subject['total'],
            ])->all(),
        ];
    }

    protected function buildBehaviorLine(Collection $topics, array $totals): string
    {
        $timeTopic = $topics
            ->filter(fn (array $topic) => (float) $topic['behavior_breakdown']['T'] > 0)
            ->sortByDesc(fn (array $topic) => (float) $topic['behavior_breakdown']['T'])
            ->first();

        if ($totals['fast_wrong'] > 0) {
            return 'Aap kuch sawal bahut jaldi kar rahe ho, isliye galti ho rahi hai.';
        }

        if ($totals['skip'] > 0) {
            return 'Aap kuch sawal chhod rahe ho, isliye score ruk raha hai.';
        }

        if ($timeTopic) {
            return "Aap {$timeTopic['topic_name']} me zyada time le rahe ho.";
        }

        if ($totals['high_switch'] > 0) {
            return 'Aap kuch sawalon me confuse ho kar answer badal rahe ho.';
        }

        return 'Aapka attempt pattern stable hai, ab weak topic par focus karo.';
    }

    protected function buildTimeInsight(Collection $topics): ?array
    {
        $timeTopic = $topics
            ->filter(fn (array $topic) => (float) $topic['behavior_breakdown']['T'] > 0)
            ->sortByDesc(fn (array $topic) => (float) $topic['behavior_breakdown']['T'])
            ->first();

        if (! $timeTopic) {
            return null;
        }

        return [
            'type' => 'time_issue',
            'tone' => 'warning',
            'text' => "Aap {$timeTopic['topic_name']} me zyada time le rahe ho",
        ];
    }

    protected function buildGuessingInsight(array $totals): ?array
    {
        if ($totals['fast_wrong'] > 0) {
            return [
                'type' => 'guessing',
                'tone' => 'warning',
                'text' => 'Aap kuch sawal jaldi kar rahe ho',
            ];
        }

        if ($totals['skip'] > 0) {
            return [
                'type' => 'skipping',
                'tone' => 'warning',
                'text' => 'Aap kuch sawal chhod rahe ho',
            ];
        }

        return null;
    }

    protected function buildActionText(string $topicName, array $flags): string
    {
        if (($flags['easy_wrong'] ?? 0) > 0) {
            return "{$topicName} -> basic concepts aur easy sawal revise karo";
        }

        if (($flags['skip'] ?? 0) > 0) {
            return "{$topicName} -> pehle short practice karke confidence banao";
        }

        if (($flags['fast_wrong'] ?? 0) > 0) {
            return "{$topicName} -> sawal dhyan se padho aur jaldi mat karo";
        }

        if (($flags['slow_correct'] ?? 0) > 0) {
            return "{$topicName} -> timer ke saath daily practice karo";
        }

        return "{$topicName} -> daily 10 sawal practice karo";
    }

    protected function buildCutoffSummary(MockAttempt $attempt, float $overallWeakness, array $totals, int $totalQuestions, array $config): array
    {
        $score = (float) $attempt->score;
        $meta = $attempt->mockTest?->meta ?? [];
        $singleCutoff = $this->firstNumericValue($meta, (array) Arr::get($config, 'CUTOFF_META_KEYS', []));
        $rangeMin = $this->firstNumericValue($meta, (array) Arr::get($config, 'CUTOFF_RANGE_META_KEYS.min', []));
        $rangeMax = $this->firstNumericValue($meta, (array) Arr::get($config, 'CUTOFF_RANGE_META_KEYS.max', []));
        $closeGap = (float) Arr::get($config, 'UI.close_gap', 10);

        if ($singleCutoff !== null) {
            $gap = max(0.0, $singleCutoff - $score);
            $headline = $score >= $singleCutoff
                ? 'You are likely to clear'
                : ($gap <= $closeGap ? 'Close, but needs improvement' : 'You need improvement');

            return [
                'available' => true,
                'score' => $score,
                'cutoff' => $singleCutoff,
                'gap' => round($gap, 2),
                'headline' => $headline,
                'range_min' => $rangeMin,
                'range_max' => $rangeMax,
            ];
        }

        if ($rangeMin !== null || $rangeMax !== null) {
            $resolvedMin = $rangeMin ?? $rangeMax;
            $resolvedMax = $rangeMax ?? $rangeMin;
            $reference = $resolvedMin ?? 0;
            $gap = max(0.0, $reference - $score);
            $headline = $score >= $reference
                ? 'You are likely to clear'
                : ($gap <= $closeGap ? 'Close, but needs improvement' : 'You need improvement');

            return [
                'available' => true,
                'score' => $score,
                'cutoff' => $reference,
                'gap' => round($gap, 2),
                'headline' => $headline,
                'range_min' => $resolvedMin,
                'range_max' => $resolvedMax,
            ];
        }

        if (($totals['skip'] ?? 0) >= (int) ceil($totalQuestions / 2)) {
            $headline = 'You need improvement';
        } elseif ($overallWeakness <= (float) Arr::get($config, 'UI.strong_weakness_max', 25)) {
            $headline = 'Performance looks strong';
        } elseif ($overallWeakness <= (float) Arr::get($config, 'UI.close_weakness_max', 55)) {
            $headline = 'Close, but needs improvement';
        } else {
            $headline = 'You need improvement';
        }

        return [
            'available' => false,
            'score' => $score,
            'cutoff' => null,
            'gap' => null,
            'headline' => $headline,
            'range_min' => null,
            'range_max' => null,
        ];
    }

    protected function firstNumericValue(array $source, array $keys): ?float
    {
        foreach ($keys as $key) {
            $value = data_get($source, $key);
            if (is_numeric($value)) {
                return (float) $value;
            }
        }

        return null;
    }

    protected function isSkipSelection(?QuestionOption $selectedOption, array $config): bool
    {
        if (! $selectedOption) {
            return false;
        }

        return in_array((string) $selectedOption->option_key, (array) Arr::get($config, 'SKIP_OPTION_KEYS', ['E']), true);
    }

    protected function clamp(float $value): float
    {
        return max(0.0, min(1.0, $value));
    }
}
