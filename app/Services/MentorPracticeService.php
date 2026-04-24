<?php

namespace App\Services;

use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use App\Models\UserTopicGlobalWeakness;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MentorPracticeService
{
    public function weakestTopicRecommendation(User $user, ?int $subjectId = null): array
    {
        $row = $this->weakTopicRows($user, $subjectId)->first();
        if (! $row) {
            return [
                'topic' => null,
                'payload' => null,
                'label' => null,
                'meta' => '4 Questions | Focused topic',
            ];
        }

        $questionIds = $this->questionIdsForTopicSlots(
            $user,
            collect([['topic_id' => $row->topic_id, 'source' => 'weak']]),
            4,
            $subjectId
        );

        return [
            'topic' => $row,
            'payload' => empty($questionIds) ? null : [
                'exam_id' => $user->selected_exam_id,
                'subject_id' => $subjectId ?: $row->topic?->subject_id,
                'topic_id' => $row->topic_id,
                'mode' => 'mentor_weak_topic',
                'question_count' => count($questionIds),
                'difficulty' => null,
                'timed' => false,
                'language' => $user->preferred_language ?: 'english',
                'explanation_mode' => 'smart',
                'question_ids' => $questionIds,
                'topic_ids' => [$row->topic_id],
                'mentor' => [
                    'kind' => 'weakest_topic',
                    'topic_name' => $row->topic?->name,
                    'subject_name' => $row->topic?->subject?->name,
                    'final_rank' => $row->final_rank,
                ],
            ],
            'label' => $row->topic?->name,
            'meta' => sprintf('%d Questions | Weakest topic focus', max(1, count($questionIds))),
        ];
    }

    public function fullImprovementSet(User $user, ?int $subjectId = null): array
    {
        $coverageTopics = collect(app(CoverageGapService::class)->getCoverageGap($user, $subjectId)['ranked_topics'] ?? []);
        $discoveryTopics = collect(app(CoverageGapService::class)->getDiscoveryLane($user, $subjectId)['ranked_topics'] ?? []);
        $weakTopics = $this->weakTopicRows($user, $subjectId)->values();

        $coverageSlots = $this->topicSlots($coverageTopics, 4, 'coverage');
        if ($coverageSlots->count() < 4) {
            $coverageSlots = $coverageSlots->concat(
                $this->topicSlots(
                    $discoveryTopics->reject(fn (array $item) => $coverageSlots->pluck('topic_id')->contains($item['topic_id'])),
                    4 - $coverageSlots->count(),
                    'coverage_fallback'
                )
            );
        }

        if ($coverageSlots->count() < 4) {
            $coverageSlots = $coverageSlots->concat(
                $this->topicSlots(
                    $weakTopics
                        ->reject(fn (UserTopicGlobalWeakness $row) => $coverageSlots->pluck('topic_id')->contains($row->topic_id))
                        ->map(fn (UserTopicGlobalWeakness $row) => [
                            'topic_id' => $row->topic_id,
                            'topic_name' => $row->topic?->name,
                            'subject_name' => $row->topic?->subject?->name,
                            'final_score' => (float) $row->final_rank,
                        ]),
                    4 - $coverageSlots->count(),
                    'coverage_fallback'
                )
            );
        }

        $weakSlots = $this->topicSlots(
            $weakTopics->map(fn (UserTopicGlobalWeakness $row) => [
                'topic_id' => $row->topic_id,
                'topic_name' => $row->topic?->name,
                'subject_name' => $row->topic?->subject?->name,
                'final_score' => (float) $row->final_rank,
            ]),
            6,
            'weak'
        );

        if ($weakSlots->count() < 6) {
            $usedWeakTopicIds = $weakSlots->pluck('topic_id');
            $weakSlots = $weakSlots->concat(
                $this->topicSlots(
                    $coverageTopics
                        ->reject(fn (array $item) => $usedWeakTopicIds->contains($item['topic_id']))
                        ->values(),
                    6 - $weakSlots->count(),
                    'weak_fallback'
                )
            );
        }

        if ($weakSlots->count() < 6) {
            $usedWeakTopicIds = $weakSlots->pluck('topic_id');
            $weakSlots = $weakSlots->concat(
                $this->topicSlots(
                    $discoveryTopics
                        ->reject(fn (array $item) => $usedWeakTopicIds->contains($item['topic_id']))
                        ->values(),
                    6 - $weakSlots->count(),
                    'weak_fallback'
                )
            );
        }

        $slots = $coverageSlots->concat($weakSlots)->values();
        $questionIds = $this->questionIdsForTopicSlots($user, $slots, 10, $subjectId);

        return [
            'payload' => empty($questionIds) ? null : [
                'exam_id' => $user->selected_exam_id,
                'subject_id' => $subjectId,
                'topic_id' => null,
                'mode' => 'mentor_full_improvement',
                'question_count' => count($questionIds),
                'difficulty' => null,
                'timed' => false,
                'language' => $user->preferred_language ?: 'english',
                'explanation_mode' => 'smart',
                'question_ids' => $questionIds,
                'topic_ids' => $slots->pluck('topic_id')->unique()->values()->all(),
                'mentor' => [
                    'kind' => 'full_improvement',
                    'coverage_topics' => $coverageSlots->values()->all(),
                    'weak_topics' => $weakSlots->values()->all(),
                ],
            ],
            'coverage_topics' => $coverageSlots->values()->all(),
            'weak_topics' => $weakSlots->values()->all(),
            'meta' => sprintf('%d Questions | 4 coverage + 6 weak topics', max(1, count($questionIds))),
        ];
    }

    public function trialWeakTopicSet(User $user, int $limit = 10, ?int $subjectId = null): array
    {
        $weakTopics = $this->weakTopicRows($user, $subjectId)->values();
        $weakSlots = $this->topicSlots(
            $weakTopics->map(fn (UserTopicGlobalWeakness $row) => [
                'topic_id' => $row->topic_id,
                'topic_name' => $row->topic?->name,
                'subject_name' => $row->topic?->subject?->name,
                'final_score' => (float) $row->final_rank,
            ]),
            max(1, min(4, $limit)),
            'weak'
        );
        $questionIds = $this->questionIdsForTopicSlots($user, $weakSlots, $limit, $subjectId);

        return [
            'payload' => empty($questionIds) ? null : [
                'exam_id' => $user->selected_exam_id,
                'subject_id' => $subjectId,
                'topic_id' => null,
                'mode' => 'mentor_trial_weak_topics',
                'question_count' => count($questionIds),
                'difficulty' => null,
                'timed' => false,
                'language' => $user->preferred_language ?: 'english',
                'explanation_mode' => 'smart',
                'question_ids' => $questionIds,
                'topic_ids' => $weakSlots->pluck('topic_id')->unique()->values()->all(),
                'mentor' => [
                    'kind' => 'trial_weak_topics',
                    'coverage_topics' => [],
                    'weak_topics' => $weakSlots->values()->all(),
                ],
            ],
            'coverage_topics' => [],
            'weak_topics' => $weakSlots->values()->all(),
            'meta' => sprintf('%d Questions | Weak topic recovery', max(1, count($questionIds))),
        ];
    }

    protected function weakTopicRows(User $user, ?int $subjectId = null): Collection
    {
        return UserTopicGlobalWeakness::query()
            ->with('topic.subject')
            ->where('user_id', $user->id)
            ->when(
                $user->selected_exam_id,
                fn ($builder) => $builder->whereHas('topic.subject', fn ($query) => $query->where('exam_id', $user->selected_exam_id))
            )
            ->when($subjectId, fn ($builder) => $builder->whereHas('topic', fn ($query) => $query->where('subject_id', $subjectId)))
            ->orderByDesc('final_rank')
            ->orderByDesc('global_weakness')
            ->orderBy('topic_id')
            ->get();
    }

    protected function topicSlots(Collection $items, int $limit, string $source): Collection
    {
        return $items
            ->take($limit)
            ->map(function ($item) use ($source) {
                if ($item instanceof UserTopicGlobalWeakness) {
                    return [
                        'topic_id' => $item->topic_id,
                        'topic_name' => $item->topic?->name,
                        'subject_name' => $item->topic?->subject?->name,
                        'source' => $source,
                    ];
                }

                return [
                    'topic_id' => $item['topic_id'],
                    'topic_name' => $item['topic_name'] ?? null,
                    'subject_name' => $item['subject_name'] ?? null,
                    'source' => $source,
                ];
            })
            ->values();
    }

    protected function questionIdsForTopicSlots(User $user, Collection $slots, int $limit, ?int $subjectId = null): array
    {
        if (! $user->selected_exam_id || $slots->isEmpty()) {
            return [];
        }

        $topicIds = $slots->pluck('topic_id')->filter()->unique()->values();
        $availableByTopic = $this->availableQuestionsByTopic($user, $topicIds, $subjectId);
        $topicCursor = $topicIds->mapWithKeys(fn (int $topicId) => [$topicId => 0]);
        $selected = [];

        foreach ($slots as $slot) {
            if (count($selected) >= $limit) {
                break;
            }

            $topicId = (int) ($slot['topic_id'] ?? 0);
            if ($topicId <= 0) {
                continue;
            }

            $group = $availableByTopic->get($topicId, collect());
            $cursor = (int) $topicCursor->get($topicId, 0);
            $question = $group->get($cursor);
            if (! $question) {
                continue;
            }

            $selected[] = (int) $question->id;
            $topicCursor[$topicId] = $cursor + 1;
        }

        if (count($selected) < $limit) {
            foreach ($topicIds as $topicId) {
                $group = $availableByTopic->get($topicId, collect());
                $cursor = (int) $topicCursor->get($topicId, 0);

                while (count($selected) < $limit && $group->get($cursor)) {
                    $selected[] = (int) $group->get($cursor)->id;
                    $cursor++;
                }

                $topicCursor[$topicId] = $cursor;

                if (count($selected) >= $limit) {
                    break;
                }
            }
        }

        return array_values(array_unique($selected));
    }

    protected function availableQuestionsByTopic(User $user, Collection $topicIds, ?int $subjectId = null): Collection
    {
        return DB::table('questions as q')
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
                        if ($left->exposure_count !== $right->exposure_count) {
                            return $left->exposure_count <=> $right->exposure_count;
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
    }
}
