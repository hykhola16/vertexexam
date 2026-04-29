<?php

namespace App\Services;

use App\Models\TaxonomyQuestion;
use App\Models\TaxonomyUserCategoryGlobalWeakness;
use App\Models\TaxonomyUserMasterTopicWeakness;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TaxonomyMentorPracticeService
{
    public function weakestMasterRecommendation(User $user, ?int $subjectId = null): array
    {
        $row = $this->weakMasterRows($user, $subjectId)->first();
        if (! $row) {
            return [
                'master' => null,
                'payload' => null,
                'label' => null,
                'meta' => '4 Questions | Focused master topic',
            ];
        }

        $questionIds = $this->questionIdsForMaster($user, $row->taxonomy_master_topic_id, 4);

        return [
            'master' => $row,
            'payload' => empty($questionIds) ? null : [
                'exam_id' => 1,
                'subject_id' => $subjectId ?: $row->taxonomy_subject_id,
                'topic_id' => $row->taxonomy_master_topic_id,
                'mode' => 'mentor_weak_topic',
                'question_count' => count($questionIds),
                'difficulty' => null,
                'timed' => false,
                'language' => $user->preferred_language ?: 'english',
                'explanation_mode' => 'smart',
                'taxonomy_question_ids' => $questionIds,
                'taxonomy_master_topic_ids' => [$row->taxonomy_master_topic_id],
                'mentor' => [
                    'kind' => 'weakest_master_topic',
                    'master_topic_name' => $row->masterTopic?->name,
                    'subject_name' => $row->subject?->name,
                    'final_rank' => $row->weakness_index,
                ],
            ],
            'label' => $row->masterTopic?->name,
            'meta' => sprintf('%d Questions | Weakest master topic focus', max(1, count($questionIds))),
        ];
    }

    public function fullImprovementSet(User $user, ?int $subjectId = null): array
    {
        $coverage = collect(app(TaxonomyCoverageGapService::class)->getCoverageGap($user, $subjectId)['top_categories'] ?? []);
        $discovery = collect(app(TaxonomyCoverageGapService::class)->getDiscoveryLane($user, $subjectId)['top_categories'] ?? []);
        $weakMasters = $this->weakMasterRows($user, $subjectId)->take(5)->values();

        $categoryIds = $coverage->pluck('category_id')
            ->merge($discovery->take(2)->pluck('category_id'))
            ->unique()
            ->values();

        foreach ($weakMasters as $master) {
            $topCategoryIds = TaxonomyUserCategoryGlobalWeakness::query()
                ->where('user_id', $user->id)
                ->whereHas('categoryTopic', fn ($query) => $query->where('taxonomy_master_topic_id', $master->taxonomy_master_topic_id))
                ->orderByDesc('final_rank')
                ->limit(2)
                ->pluck('taxonomy_category_topic_id');

            $categoryIds = $categoryIds->merge($topCategoryIds)->unique()->values();
        }

        $questionIds = app(TaxonomyCoverageGapService::class)->buildPracticePayload($user, [
            'top_categories' => $categoryIds->map(fn ($id) => [
                'category_id' => $id,
                'master_topic_id' => null,
            ])->all(),
        ], $subjectId)['taxonomy_question_ids'] ?? [];

        return [
            'payload' => empty($questionIds) ? null : [
                'exam_id' => 1,
                'subject_id' => $subjectId,
                'topic_id' => null,
                'mode' => 'mentor_full_improvement',
                'question_count' => count($questionIds),
                'difficulty' => null,
                'timed' => false,
                'language' => $user->preferred_language ?: 'english',
                'explanation_mode' => 'smart',
                'taxonomy_question_ids' => $questionIds,
                'taxonomy_category_topic_ids' => $categoryIds->all(),
                'taxonomy_master_topic_ids' => $weakMasters->pluck('taxonomy_master_topic_id')->values()->all(),
                'mentor' => [
                    'kind' => 'full_improvement',
                    'coverage_topics' => $coverage->values()->all(),
                    'weak_topics' => $weakMasters->map(fn ($row) => [
                        'master_topic_id' => $row->taxonomy_master_topic_id,
                        'master_topic_name' => $row->masterTopic?->name,
                        'subject_name' => $row->subject?->name,
                        'final_score' => $row->weakness_index,
                    ])->values()->all(),
                ],
            ],
            'coverage_topics' => $coverage->values()->all(),
            'weak_topics' => $weakMasters->map(fn ($row) => [
                'master_topic_id' => $row->taxonomy_master_topic_id,
                'master_topic_name' => $row->masterTopic?->name,
                'subject_name' => $row->subject?->name,
                'final_score' => $row->weakness_index,
            ])->values()->all(),
            'meta' => sprintf('%d Questions | 4 coverage + 6 weak topics', max(1, count($questionIds))),
        ];
    }

    public function trialWeakTopicSet(User $user, int $limit = 10, ?int $subjectId = null): array
    {
        $weakMasters = $this->weakMasterRows($user, $subjectId)->take(3)->values();
        $categoryIds = collect();

        foreach ($weakMasters as $master) {
            $topCategoryIds = TaxonomyUserCategoryGlobalWeakness::query()
                ->where('user_id', $user->id)
                ->whereHas('categoryTopic', fn ($query) => $query->where('taxonomy_master_topic_id', $master->taxonomy_master_topic_id))
                ->orderByDesc('final_rank')
                ->limit(2)
                ->pluck('taxonomy_category_topic_id');
            $categoryIds = $categoryIds->merge($topCategoryIds)->unique()->values();
        }

        $questionIds = app(TaxonomyCoverageGapService::class)->buildPracticePayload($user, [
            'top_categories' => $categoryIds->map(fn ($id) => ['category_id' => $id, 'master_topic_id' => null])->all(),
        ], $subjectId)['taxonomy_question_ids'] ?? [];

        return [
            'payload' => empty($questionIds) ? null : [
                'exam_id' => 1,
                'subject_id' => $subjectId,
                'topic_id' => null,
                'mode' => 'mentor_trial_weak_topics',
                'question_count' => min($limit, count($questionIds)),
                'difficulty' => null,
                'timed' => false,
                'language' => $user->preferred_language ?: 'english',
                'explanation_mode' => 'smart',
                'taxonomy_question_ids' => array_slice($questionIds, 0, $limit),
                'taxonomy_category_topic_ids' => $categoryIds->all(),
                'taxonomy_master_topic_ids' => $weakMasters->pluck('taxonomy_master_topic_id')->values()->all(),
                'mentor' => [
                    'kind' => 'trial_weak_topics',
                    'coverage_topics' => [],
                    'weak_topics' => $weakMasters->map(fn ($row) => [
                        'master_topic_name' => $row->masterTopic?->name,
                        'subject_name' => $row->subject?->name,
                        'final_score' => $row->weakness_index,
                    ])->values()->all(),
                ],
            ],
            'coverage_topics' => [],
            'weak_topics' => $weakMasters->map(fn ($row) => [
                'master_topic_name' => $row->masterTopic?->name,
                'subject_name' => $row->subject?->name,
                'final_score' => $row->weakness_index,
            ])->values()->all(),
            'meta' => sprintf('%d Questions | Weak master topic recovery', min($limit, count($questionIds))),
        ];
    }

    protected function weakMasterRows(User $user, ?int $subjectId = null): Collection
    {
        return TaxonomyUserMasterTopicWeakness::query()
            ->with(['masterTopic.subject', 'subject'])
            ->where('user_id', $user->id)
            ->when($subjectId, fn ($query) => $query->where('taxonomy_subject_id', $subjectId))
            ->where('weakness_index', '>', 0)
            ->orderByDesc('weakness_index')
            ->get();
    }

    protected function questionIdsForMaster(User $user, int $masterTopicId, int $limit): array
    {
        return DB::table('taxonomy_questions as tq')
            ->join('taxonomy_category_topics as tct', 'tct.id', '=', 'tq.taxonomy_category_topic_id')
            ->leftJoinSub(
                DB::table('taxonomy_mock_attempt_answers as tmaa')
                    ->join('taxonomy_mock_attempts as tma', 'tma.id', '=', 'tmaa.taxonomy_mock_attempt_id')
                    ->selectRaw('tmaa.taxonomy_question_id, COUNT(tmaa.id) as seen_count')
                    ->where('tma.user_id', $user->id)
                    ->groupBy('tmaa.taxonomy_question_id'),
                'seen',
                'seen.taxonomy_question_id',
                '=',
                'tq.id'
            )
            ->where('tct.taxonomy_master_topic_id', $masterTopicId)
            ->where('tq.is_active', true)
            ->orderByRaw('COALESCE(seen.seen_count, 0)')
            ->orderBy('tq.id')
            ->limit($limit)
            ->pluck('tq.id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }
}
