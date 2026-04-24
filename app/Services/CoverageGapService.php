<?php

namespace App\Services;

use App\Models\Topic;
use App\Models\User;
use App\Models\UserTopicGlobalWeakness;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CoverageGapService
{
    public function getDiscoveryLane(User $user, ?int $subjectId = null): array
    {
        $config = (array) config('coverage_gap.discovery', []);
        $topics = $this->discoveryTopics($user, $subjectId);

        if ($topics->isEmpty()) {
            return [
                'today_pack' => [],
                'more_to_review' => [],
                'ranked_topics' => [],
                'top_topics' => [],
                'message' => (string) Arr::get($config, 'empty_message'),
            ];
        }

        $stateRows = UserTopicGlobalWeakness::query()
            ->with('topic.subject')
            ->where('user_id', $user->id)
            ->whereIn('topic_id', $topics->pluck('id'))
            ->get()
            ->keyBy('topic_id');

        $subjectCoverage = $topics
            ->groupBy('subject_id')
            ->map(function (Collection $group) use ($stateRows) {
                $total = max(1, $group->count());
                $practiced = $group
                    ->filter(function (Topic $topic) use ($stateRows) {
                        $row = $stateRows->get($topic->id);

                        return $this->isRevisionReady($topic, $row);
                    })
                    ->count();

                return [
                    'total' => $total,
                    'practiced' => $practiced,
                    'subject_gap' => max(0.0, 1 - ($practiced / $total)),
                ];
            });

        $eligible = $topics
            ->map(function (Topic $topic) use ($stateRows, $subjectCoverage, $config) {
                $row = $stateRows->get($topic->id);
                if ($this->isRevisionReady($topic, $row)) {
                    return null;
                }

                $subjectData = $subjectCoverage->get($topic->subject_id, ['subject_gap' => 1.0]);
                $weaknessValue = (float) ($row?->global_weakness ?? Arr::get($config, 'default_weakness', 50.0));
                $weaknessFactor = 0.5 + (0.5 * ($weaknessValue / 100));
                $questionBankFactor = min(1.0, $this->safeDivide(
                    (int) ($topic->questions_count ?? 0),
                    max(1, (int) ($topic->ideal_question_count ?: config('global_weakness.density.ideal_question_fallback', 5)))
                ));
                $finalScore = (
                    ((float) Arr::get($config, 'subject_gap_weight', 0.5) * (float) ($subjectData['subject_gap'] ?? 1.0))
                    + ((float) Arr::get($config, 'weakness_weight', 0.3) * $weaknessFactor)
                    + ((float) Arr::get($config, 'question_bank_weight', 0.2) * $questionBankFactor)
                );

                return [
                    'topic_id' => $topic->id,
                    'topic_name' => $topic->name,
                    'subject_id' => $topic->subject_id,
                    'subject_name' => $topic->subject?->name,
                    'questions_available' => (int) ($topic->questions_count ?? 0),
                    'questions_practiced' => (int) ($row?->total_questions_practiced ?? 0),
                    'coverage_state' => $row && (int) ($row->total_questions_practiced ?? 0) > 0 ? 'under_covered' : 'new',
                    'weakness' => round($weaknessValue, 2),
                    'final_score' => round($finalScore, 4),
                ];
            })
            ->filter()
            ->sort(function (array $left, array $right) {
                $score = ($right['final_score'] <=> $left['final_score']);

                return $score !== 0 ? $score : ($left['topic_id'] <=> $right['topic_id']);
            })
            ->values();

        if ($eligible->isEmpty()) {
            return [
                'today_pack' => [],
                'more_to_review' => [],
                'ranked_topics' => [],
                'top_topics' => [],
                'message' => (string) Arr::get($config, 'empty_message'),
            ];
        }

        $candidateLimit = max(1, (int) Arr::get($config, 'candidates_limit', 15));
        $candidates = $eligible->take($candidateLimit)->values();
        $diversified = $candidates
            ->groupBy('subject_id')
            ->flatMap(fn (Collection $group) => $group->take(max(1, (int) Arr::get($config, 'max_per_subject', 2))))
            ->sort(function (array $left, array $right) {
                $score = ($right['final_score'] <=> $left['final_score']);

                return $score !== 0 ? $score : ($left['topic_id'] <=> $right['topic_id']);
            })
            ->values();

        $maxPack = max(1, (int) Arr::get($config, 'today_pack.max', 7));
        $packSize = min($maxPack, $diversified->count());
        $todayPack = $diversified->take($packSize)->values();
        $moreToReview = $diversified->slice($packSize)->values();
        $topTopics = $eligible
            ->take(max(1, (int) Arr::get($config, 'question_pack.topic_limit', 5)))
            ->values();

        return [
            'today_pack' => $todayPack->all(),
            'more_to_review' => $moreToReview->all(),
            'ranked_topics' => $eligible->all(),
            'top_topics' => $topTopics->all(),
            'message' => null,
        ];
    }

    public function getCoverageGap(User $user, ?int $subjectId = null): array
    {
        $config = config('coverage_gap');
        $rows = $this->stateRows($user, $subjectId);
        $topWeakTopicIds = $this->topWeakTopicIds($user, (int) Arr::get($config, 'weak_overlap.limit', 5));

        $eligible = $rows
            ->map(fn (UserTopicGlobalWeakness $row) => $this->transformRow($row, $topWeakTopicIds, $config))
            ->filter()
            ->sort(function (array $left, array $right) {
                $score = ($right['final_score'] <=> $left['final_score']);

                return $score !== 0 ? $score : ($left['topic_id'] <=> $right['topic_id']);
            })
            ->values();

        if ($eligible->isEmpty()) {
            return [
                'today_pack' => [],
                'more_to_review' => [],
                'ranked_topics' => [],
                'top_topics' => [],
                'message' => (string) Arr::get($config, 'empty_message'),
            ];
        }

        $candidateLimit = max(1, (int) Arr::get($config, 'candidates_limit', 15));
        $candidates = $eligible->take($candidateLimit)->values();
        $diversified = $candidates
            ->groupBy('subject_id')
            ->flatMap(fn (Collection $group) => $group->take(max(1, (int) Arr::get($config, 'max_per_subject', 2))))
            ->sort(function (array $left, array $right) {
                $score = ($right['final_score'] <=> $left['final_score']);

                return $score !== 0 ? $score : ($left['topic_id'] <=> $right['topic_id']);
            })
            ->values();

        $maxPack = max(1, (int) Arr::get($config, 'today_pack.max', 7));
        $packSize = min($maxPack, $diversified->count());
        $todayPack = $diversified->take($packSize)->values();
        $moreToReview = $diversified->slice($packSize)->values();
        $topTopics = $eligible
            ->take(max(1, (int) Arr::get($config, 'question_pack.topic_limit', 5)))
            ->values();

        return [
            'today_pack' => $todayPack->all(),
            'more_to_review' => $moreToReview->all(),
            'ranked_topics' => $eligible->all(),
            'top_topics' => $topTopics->all(),
            'message' => null,
        ];
    }

    public function buildDiscoveryPayload(User $user, array $discoveryLane, ?int $subjectId = null): ?array
    {
        $topTopics = collect($discoveryLane['top_topics'] ?? [])->values();
        if ($topTopics->isEmpty()) {
            return null;
        }

        $questionCount = max(1, (int) data_get(config('coverage_gap'), 'discovery.question_pack.question_count', 20));
        $questionIds = $this->questionIdsForTopics(
            $user,
            $topTopics->pluck('topic_id')->map(fn ($id) => (int) $id)->filter()->values(),
            $questionCount,
            $subjectId
        );

        if (empty($questionIds)) {
            return null;
        }

        $topicNames = $topTopics
            ->pluck('topic_name')
            ->filter()
            ->take(3)
            ->values()
            ->all();

        return [
            'exam_id' => $user->selected_exam_id,
            'subject_id' => $subjectId,
            'topic_id' => null,
            'mode' => 'discovery',
            'question_count' => count($questionIds),
            'difficulty' => null,
            'timed' => false,
            'language' => $user->preferred_language ?: 'english',
            'explanation_mode' => 'smart',
            'question_ids' => $questionIds,
            'topic_ids' => $topTopics->pluck('topic_id')->values()->all(),
            'discovery' => [
                'scope' => $subjectId ? 'subject' : 'global',
                'topics' => $topTopics->all(),
                'topic_preview' => $topicNames,
            ],
        ];
    }

    public function buildPracticePayload(User $user, array $coverageGap, ?int $subjectId = null): ?array
    {
        $topTopics = collect($coverageGap['top_topics'] ?? [])->values();
        if ($topTopics->isEmpty()) {
            return null;
        }

        $questionCount = max(1, (int) data_get(config('coverage_gap'), 'question_pack.question_count', 20));
        $questionIds = $this->questionIdsForTopics(
            $user,
            $topTopics->pluck('topic_id')->map(fn ($id) => (int) $id)->filter()->values(),
            $questionCount,
            $subjectId
        );

        if (empty($questionIds)) {
            return null;
        }

        $topicNames = $topTopics
            ->pluck('topic_name')
            ->filter()
            ->take(3)
            ->values()
            ->all();

        return [
            'exam_id' => $user->selected_exam_id,
            'subject_id' => $subjectId,
            'topic_id' => null,
            'mode' => 'coverage_gap',
            'question_count' => count($questionIds),
            'difficulty' => null,
            'timed' => false,
            'language' => $user->preferred_language ?: 'english',
            'explanation_mode' => 'smart',
            'question_ids' => $questionIds,
            'topic_ids' => $topTopics->pluck('topic_id')->values()->all(),
            'coverage_gap' => [
                'scope' => $subjectId ? 'subject' : 'global',
                'topics' => $topTopics->all(),
                'topic_preview' => $topicNames,
            ],
        ];
    }

    public function syncUserTopicActivity(User $user): void
    {
        $topicIds = UserTopicGlobalWeakness::query()
            ->where('user_id', $user->id)
            ->pluck('topic_id')
            ->unique()
            ->values();

        if ($topicIds->isEmpty()) {
            return;
        }

        $mockStats = DB::table('topic_performances')
            ->selectRaw('topic_id, SUM(num_questions) as total_questions, MAX(created_at) as last_seen_at')
            ->where('user_id', $user->id)
            ->whereIn('topic_id', $topicIds)
            ->groupBy('topic_id')
            ->get()
            ->keyBy('topic_id');

        $practiceStats = DB::table('practice_session_questions as psq')
            ->join('practice_sessions as ps', 'ps.id', '=', 'psq.practice_session_id')
            ->join('questions as q', 'q.id', '=', 'psq.question_id')
            ->selectRaw('q.topic_id, COUNT(psq.id) as total_questions, MAX(COALESCE(ps.completed_at, ps.updated_at, ps.started_at)) as last_seen_at')
            ->where('ps.user_id', $user->id)
            ->where('ps.status', 'completed')
            ->whereIn('q.topic_id', $topicIds)
            ->groupBy('q.topic_id')
            ->get()
            ->keyBy('topic_id');

        UserTopicGlobalWeakness::query()
            ->where('user_id', $user->id)
            ->get()
            ->each(function (UserTopicGlobalWeakness $row) use ($mockStats, $practiceStats) {
                $mock = $mockStats->get($row->topic_id);
                $practice = $practiceStats->get($row->topic_id);
                $totalQuestions = (int) ($mock->total_questions ?? 0) + (int) ($practice->total_questions ?? 0);
                $lastPracticeDate = collect([
                    $mock->last_seen_at ?? null,
                    $practice->last_seen_at ?? null,
                ])->filter()->map(fn ($value) => CarbonImmutable::parse($value, 'UTC'))->sortByDesc(fn ($value) => $value->timestamp)->first();

                $row->forceFill([
                    'total_questions_practiced' => $totalQuestions,
                    'last_practice_date' => $lastPracticeDate,
                ])->save();
            });
    }

    protected function stateRows(User $user, ?int $subjectId = null): Collection
    {
        return UserTopicGlobalWeakness::query()
            ->with('topic.subject')
            ->where('user_id', $user->id)
            ->when(
                $user->selected_exam_id,
                fn ($builder) => $builder->whereHas('topic.subject', fn ($query) => $query->where('exam_id', $user->selected_exam_id))
            )
            ->when($subjectId, fn ($builder) => $builder->whereHas('topic', fn ($query) => $query->where('subject_id', $subjectId)))
            ->get();
    }

    protected function discoveryTopics(User $user, ?int $subjectId = null): Collection
    {
        if (! $user->selected_exam_id) {
            return collect();
        }

        return Topic::query()
            ->with('subject')
            ->withCount(['questions' => fn ($query) => $query->where('is_active', true)])
            ->where('is_active', true)
            ->where('practice_enabled', true)
            ->whereHas('subject', fn ($query) => $query->where('exam_id', $user->selected_exam_id))
            ->when($subjectId, fn ($builder) => $builder->where('subject_id', $subjectId))
            ->orderBy('subject_id')
            ->orderBy('display_order')
            ->orderBy('name')
            ->get()
            ->filter(fn (Topic $topic) => (int) ($topic->questions_count ?? 0) > 0)
            ->values();
    }

    protected function topWeakTopicIds(User $user, int $limit): Collection
    {
        return UserTopicGlobalWeakness::query()
            ->where('user_id', $user->id)
            ->whereNotNull('global_weakness')
            ->when(
                $user->selected_exam_id,
                fn ($builder) => $builder->whereHas('topic.subject', fn ($query) => $query->where('exam_id', $user->selected_exam_id))
            )
            ->orderByDesc('global_weakness')
            ->orderBy('topic_id')
            ->limit($limit)
            ->pluck('topic_id');
    }

    protected function transformRow(UserTopicGlobalWeakness $row, Collection $topWeakTopicIds, array $config): ?array
    {
        if (! $row->last_practice_date) {
            return null;
        }

        $topic = $row->topic;
        if (! $topic || ! $this->isRevisionReady($topic, $row)) {
            return null;
        }

        $nowUtc = now('UTC');
        $lastPractice = $row->last_practice_date->copy()->utc();
        $diffSeconds = max(0, $lastPractice->diffInSeconds($nowUtc, false));
        $daysSince = (int) floor($diffSeconds / 86400);
        $daysSince = max(0, $daysSince);
        $days = min($daysSince, (int) Arr::get($config, 'days_cap', 60));
        $cooldownDays = max(0, (int) Arr::get($config, 'cooldown_days', 0));
        if ($days < $cooldownDays) {
            return null;
        }

        $graceDays = max(1, (int) Arr::get($config, 'grace_days', 3));
        $graceFactor = $days >= $graceDays ? 1.0 : $this->safeDivide($days, $graceDays);

        $timeFactor = 1 - exp(-($days / max(0.0001, (float) Arr::get($config, 'time_decay_days', 5.0))));
        $weaknessValue = $row->global_weakness ?? (float) Arr::get($config, 'default_weakness', 50.0);
        $weaknessFactor = (float) Arr::get($config, 'weakness_base', 0.7)
            + ((float) Arr::get($config, 'weakness_weight', 0.3) * ($weaknessValue / 100));
        $practiced = max(0, (int) ($row->total_questions_practiced ?? 0));
        $practiceFactor = max(
            (float) Arr::get($config, 'practice_floor', 0.4),
            1 / (1 + ($practiced / max(0.0001, (float) Arr::get($config, 'practice_divisor', 40.0))))
        );

        $gapScore = $graceFactor * $timeFactor * $weaknessFactor * $practiceFactor;

        if (
            $weaknessValue < (float) Arr::get($config, 'strong_topic.weakness_lt', 30.0)
            && $days > (int) Arr::get($config, 'strong_topic.days_gt', 10)
            && $practiced >= (int) Arr::get($config, 'strong_topic.min_questions', 8)
        ) {
            $gapScore *= (float) Arr::get($config, 'strong_topic.boost', 1.1);
        }

        if (
            $topWeakTopicIds->contains($row->topic_id)
            && $days <= (int) Arr::get($config, 'weak_overlap.recent_days_gate', 10)
        ) {
            $gapScore *= (float) Arr::get($config, 'weak_overlap.penalty', 0.9);
        }

        $finalScore = pow($gapScore, (float) Arr::get($config, 'spread_exponent', 1.3));
        if ($finalScore <= (float) Arr::get($config, 'threshold', 0.1)) {
            return null;
        }

        return [
            'topic_id' => $row->topic_id,
            'topic_name' => $row->topic?->name ?? ('Topic '.$row->topic_id),
            'subject_id' => $row->topic?->subject_id,
            'subject_name' => $row->topic?->subject?->name,
            'days_since' => $days,
            'weakness' => round((float) $weaknessValue, 2),
            'questions_practiced' => $practiced,
            'final_score' => round((float) $finalScore, 4),
        ];
    }

    protected function questionIdsForTopics(User $user, Collection $topicIds, int $questionCount, ?int $subjectId = null): array
    {
        if ($topicIds->isEmpty() || ! $user->selected_exam_id) {
            return [];
        }

        $topicOrder = $topicIds->values()->all();
        $seenStats = DB::table('questions as q')
            ->leftJoinSub(
                DB::table('mock_attempt_answers as maa')
                    ->join('mock_attempts as ma', 'ma.id', '=', 'maa.mock_attempt_id')
                    ->selectRaw('maa.question_id, COUNT(maa.id) as seen_count, MAX(COALESCE(ma.submitted_at, ma.updated_at, ma.created_at)) as last_seen_at')
                    ->where('ma.user_id', $user->id)
                    ->where('ma.status', 'submitted')
                    ->groupBy('maa.question_id'),
                'mock_seen',
                'mock_seen.question_id',
                '=',
                'q.id'
            )
            ->leftJoinSub(
                DB::table('practice_session_questions as psq')
                    ->join('practice_sessions as ps', 'ps.id', '=', 'psq.practice_session_id')
                    ->selectRaw('psq.question_id, COUNT(psq.id) as seen_count, MAX(COALESCE(ps.completed_at, ps.updated_at, ps.started_at)) as last_seen_at')
                    ->where('ps.user_id', $user->id)
                    ->where('ps.status', 'completed')
                    ->groupBy('psq.question_id'),
                'practice_seen',
                'practice_seen.question_id',
                '=',
                'q.id'
            )
            ->where('q.exam_id', $user->selected_exam_id)
            ->where('q.is_active', true)
            ->whereIn('q.topic_id', $topicIds)
            ->when($subjectId, fn ($builder) => $builder->where('q.subject_id', $subjectId))
            ->select([
                'q.id',
                'q.topic_id',
                DB::raw('COALESCE(mock_seen.seen_count, 0) as mock_seen_count'),
                DB::raw('COALESCE(practice_seen.seen_count, 0) as practice_seen_count'),
                'mock_seen.last_seen_at as mock_last_seen_at',
                'practice_seen.last_seen_at as practice_last_seen_at',
            ])
            ->get()
            ->groupBy('topic_id')
            ->map(function (Collection $group) {
                return $group
                    ->map(function ($row) {
                        $exposureCount = (int) ($row->mock_seen_count ?? 0) + (int) ($row->practice_seen_count ?? 0);
                        $lastSeenAt = collect([
                            $row->mock_last_seen_at ?? null,
                            $row->practice_last_seen_at ?? null,
                        ])->filter()->sort()->last();

                        return (object) [
                            'id' => (int) $row->id,
                            'topic_id' => (int) $row->topic_id,
                            'exposure_count' => $exposureCount,
                            'last_seen_at' => $lastSeenAt,
                        ];
                    })
                    ->sort(function ($left, $right) {
                        $leftExposure = (int) $left->exposure_count;
                        $rightExposure = (int) $right->exposure_count;
                        if ($leftExposure !== $rightExposure) {
                            return $leftExposure <=> $rightExposure;
                        }

                        $leftSeen = (string) ($left->last_seen_at ?? '');
                        $rightSeen = (string) ($right->last_seen_at ?? '');
                        if ($leftSeen !== $rightSeen) {
                            return strcmp($leftSeen, $rightSeen);
                        }

                        return $left->id <=> $right->id;
                    })
                    ->values();
            });

        $selected = [];
        $cursorByTopic = collect($topicOrder)->mapWithKeys(fn (int $topicId) => [$topicId => 0]);

        while (count($selected) < $questionCount) {
            $pickedInRound = false;

            foreach ($topicOrder as $topicId) {
                $group = $seenStats->get($topicId, collect());
                $cursor = (int) $cursorByTopic->get($topicId, 0);
                $question = $group->get($cursor);
                if (! $question) {
                    continue;
                }

                $selected[] = (int) $question->id;
                $cursorByTopic[$topicId] = $cursor + 1;
                $pickedInRound = true;

                if (count($selected) >= $questionCount) {
                    break;
                }
            }

            if (! $pickedInRound) {
                break;
            }
        }

        return array_values(array_unique($selected));
    }

    protected function isRevisionReady(Topic $topic, ?UserTopicGlobalWeakness $row): bool
    {
        if (! $row || ! $row->last_practice_date) {
            return false;
        }

        $practiced = max(0, (int) ($row->total_questions_practiced ?? 0));
        $minQuestions = max(1, (int) config('coverage_gap.revision_readiness.min_questions', 3));
        $idealCount = max(
            1,
            (int) ($topic->ideal_question_count ?: config('global_weakness.density.ideal_question_fallback', 5))
        );
        $ratioThreshold = max(0.0, (float) config('coverage_gap.revision_readiness.ideal_ratio', 0.4));
        $requiredQuestions = max($minQuestions, (int) ceil($idealCount * $ratioThreshold));

        return $practiced >= $requiredQuestions;
    }

    protected function safeDivide(float|int $numerator, float|int $denominator): float
    {
        return $denominator == 0 ? 0.0 : ($numerator / $denominator);
    }
}
