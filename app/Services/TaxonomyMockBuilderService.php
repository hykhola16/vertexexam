<?php

namespace App\Services;

use App\Models\TaxonomyExam;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TaxonomyMockBuilderService
{
    public function create(array $input, ?int $userId = null): TaxonomyMock
    {
        return DB::transaction(function () use ($input, $userId) {
            $resolved = $this->resolve($input);

            $mock = TaxonomyMock::query()->create([
                'taxonomy_exam_id' => $resolved['exam']->id,
                'created_by' => $userId,
                'name' => $resolved['name'],
                'slug' => $this->uniqueSlug($resolved['name']),
                'mock_type' => $resolved['mock_type'],
                'total_questions' => $resolved['total_questions'],
                'duration_minutes' => $resolved['duration_minutes'],
                'order_mode' => $resolved['order_mode'],
                'comment' => $resolved['comment'],
                'builder_payload' => $resolved['builder_payload'],
                'summary_payload' => $resolved['summary_payload'],
                'is_active' => true,
            ]);

            $this->syncMockQuestions($mock, $resolved['selected_questions']);

            return $mock->load('exam', 'creator');
        });
    }

    public function update(TaxonomyMock $mock, array $input): TaxonomyMock
    {
        return DB::transaction(function () use ($mock, $input) {
            $resolved = $this->resolve($input, $mock);

            $mock->update([
                'taxonomy_exam_id' => $resolved['exam']->id,
                'name' => $resolved['name'],
                'slug' => $this->uniqueSlug($resolved['name'], $mock->id),
                'mock_type' => $resolved['mock_type'],
                'total_questions' => $resolved['total_questions'],
                'duration_minutes' => $resolved['duration_minutes'],
                'order_mode' => $resolved['order_mode'],
                'comment' => $resolved['comment'],
                'builder_payload' => $resolved['builder_payload'],
                'summary_payload' => $resolved['summary_payload'],
            ]);

            TaxonomyMockQuestion::query()->where('taxonomy_mock_id', $mock->id)->delete();
            $this->syncMockQuestions($mock, $resolved['selected_questions']);

            return $mock->fresh(['exam', 'creator']);
        });
    }

    public function resolve(array $input, ?TaxonomyMock $mock = null): array
    {
        $exam = TaxonomyExam::query()
            ->with([
                'subjects' => fn ($subjectQuery) => $subjectQuery
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->with([
                        'masterTopics' => fn ($masterTopicQuery) => $masterTopicQuery
                            ->where('is_active', true)
                            ->orderBy('sort_order')
                            ->orderBy('name')
                            ->with([
                                'categoryTopics' => fn ($categoryQuery) => $categoryQuery
                                    ->where('is_active', true)
                                    ->orderBy('sort_order')
                                    ->orderBy('name'),
                            ]),
                    ]),
            ])
            ->findOrFail((int) $input['taxonomy_exam_id']);

        $builderState = $this->decodeBuilderState($input['builder_state'] ?? null);
        $resolvedSubjects = $this->resolveSubjects(
            $exam,
            Arr::get($builderState, 'subjects', []),
            (string) $input['mock_type'],
            (int) $input['total_questions']
        );

        $selectedQuestions = $this->buildSelectedQuestions(
            $resolvedSubjects,
            (string) $input['order_mode'],
            collect(Arr::get($builderState, 'exclude_question_ids', []))
                ->map(fn ($id) => (int) $id)
                ->filter(fn (int $id) => $id > 0)
                ->unique()
                ->values()
                ->all()
        );
        $scoring = $this->resolveScoringConfig($exam, $input);
        $resolvedDurationMinutes = max(1, (int) $input['duration_minutes']);

        return [
            'exam' => $exam,
            'name' => trim((string) $input['name']),
            'mock_type' => (string) $input['mock_type'],
            'total_questions' => (int) $input['total_questions'],
            'duration_minutes' => $resolvedDurationMinutes,
            'order_mode' => (string) $input['order_mode'],
            'comment' => filled($input['comment'] ?? null) ? trim((string) $input['comment']) : null,
            'builder_payload' => [
                'exam_id' => $exam->id,
                'exam_name' => $exam->name,
                'mock_type' => (string) $input['mock_type'],
                'total_questions' => (int) $input['total_questions'],
                'duration_minutes' => $resolvedDurationMinutes,
                'order_mode' => (string) $input['order_mode'],
                'mark_per_question' => $scoring['mark_per_question'],
                'negative_mark_enabled' => $scoring['negative_mark_enabled'],
                'negative_mark' => $scoring['negative_mark'],
                'unselected_penalty' => $scoring['unselected_penalty'],
                'scoring_rule' => $scoring['scoring_rule'],
                'comment' => filled($input['comment'] ?? null) ? trim((string) $input['comment']) : null,
                'subjects' => $resolvedSubjects->map(fn (array $subject) => Arr::only($subject, [
                    'subject_id',
                    'subject_name',
                    'question_count',
                    'difficulty_targets',
                    'masters',
                    'segments',
                ]))->values()->all(),
            ],
            'summary_payload' => [
                'subjects' => $resolvedSubjects->map(fn (array $subject) => [
                    'subject_name' => $subject['subject_name'],
                    'question_count' => $subject['question_count'],
                    'difficulty_targets' => $subject['difficulty_targets'],
                    'manual_master_total' => $subject['manual_master_total'],
                    'subject_random_fill_count' => $subject['subject_random_fill_count'],
                ])->values()->all(),
                'question_count' => count($selectedQuestions),
                'mark_per_question' => $scoring['mark_per_question'],
                'negative_mark_enabled' => $scoring['negative_mark_enabled'],
                'negative_mark' => $scoring['negative_mark'],
                'unselected_penalty' => $scoring['unselected_penalty'],
                'scoring_rule' => $scoring['scoring_rule'],
            ],
            'selected_questions' => $selectedQuestions,
        ];
    }

    protected function resolveScoringConfig(TaxonomyExam $exam, array $input): array
    {
        $markPerQuestion = max(0.01, (float) ($input['mark_per_question'] ?? 1));
        $negativeMarkEnabled = filter_var($input['negative_mark_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $negativeMark = $negativeMarkEnabled ? max(0.0, (float) ($input['negative_mark'] ?? 0)) : 0.0;
        $unselectedPenalty = max(0.0, (float) ($input['unselected_penalty'] ?? 0));

        return [
            'mark_per_question' => $markPerQuestion,
            'negative_mark_enabled' => $negativeMarkEnabled,
            'negative_mark' => $negativeMark,
            'unselected_penalty' => $unselectedPenalty,
            'scoring_rule' => 'custom_mock_builder',
        ];
    }

    protected function decodeBuilderState(null|string|array $builderState): array
    {
        if (is_array($builderState)) {
            return $builderState;
        }

        if (! is_string($builderState) || trim($builderState) === '') {
            throw ValidationException::withMessages([
                'builder_state' => 'Builder state is missing.',
            ]);
        }

        $decoded = json_decode($builderState, true);

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'builder_state' => 'Builder state JSON is invalid.',
            ]);
        }

        return $decoded;
    }

    protected function resolveSubjects(TaxonomyExam $exam, array $subjectsInput, string $mockType, int $totalQuestions): Collection
    {
        $subjects = collect($subjectsInput)
            ->map(fn ($row) => is_array($row) ? $row : [])
            ->map(function (array $row) {
                return [
                    'subject_id' => (int) ($row['subject_id'] ?? 0),
                    'question_count' => $this->toInt($row['question_count'] ?? 0),
                    'difficulty' => [
                        'easy' => $this->toInt(data_get($row, 'difficulty.easy', 0)),
                        'medium' => $this->toInt(data_get($row, 'difficulty.medium', 0)),
                        'hard' => $this->toInt(data_get($row, 'difficulty.hard', 0)),
                    ],
                    'masters' => collect($row['masters'] ?? [])
                        ->map(fn ($master) => is_array($master) ? $master : [])
                        ->values()
                        ->all(),
                ];
            })
            ->filter(fn (array $row) => $row['subject_id'] > 0 && $row['question_count'] > 0)
            ->values();

        if ($subjects->isEmpty()) {
            throw ValidationException::withMessages([
                'builder_state' => 'At least one subject with question count is required.',
            ]);
        }

        if (in_array($mockType, ['subject', 'topic'], true) && $subjects->count() !== 1) {
            throw ValidationException::withMessages([
                'builder_state' => ucfirst($mockType).' mock must contain exactly one subject.',
            ]);
        }

        if ($subjects->sum('question_count') !== $totalQuestions) {
            throw ValidationException::withMessages([
                'total_questions' => 'Subject totals must exactly match the mock total questions before final save.',
            ]);
        }

        return $subjects->map(function (array $subjectInput) use ($exam, $mockType) {
            /** @var TaxonomySubject|null $subject */
            $subject = $exam->subjects->firstWhere('id', $subjectInput['subject_id']);

            if (! $subject) {
                throw ValidationException::withMessages([
                    'builder_state' => 'One or more selected subjects do not belong to the selected exam.',
                ]);
            }

            $difficultyTargets = [
                'easy' => $subjectInput['difficulty']['easy'],
                'medium' => $subjectInput['difficulty']['medium'],
                'hard' => $subjectInput['difficulty']['hard'],
                'other' => max(
                    0,
                    $subjectInput['question_count']
                    - $subjectInput['difficulty']['easy']
                    - $subjectInput['difficulty']['medium']
                    - $subjectInput['difficulty']['hard']
                ),
            ];

            if (($difficultyTargets['easy'] + $difficultyTargets['medium'] + $difficultyTargets['hard']) > $subjectInput['question_count']) {
                throw ValidationException::withMessages([
                    'builder_state' => "Difficulty split exceeds total questions for {$subject->name}.",
                ]);
            }

            $resolvedMasters = collect($subjectInput['masters'])
                ->map(function (array $masterInput) use ($subject) {
                    return [
                        'master_topic_id' => (int) ($masterInput['master_topic_id'] ?? 0),
                        'question_count' => $this->toInt($masterInput['question_count'] ?? 0),
                        'categories' => collect($masterInput['categories'] ?? [])
                            ->map(fn ($category) => is_array($category) ? $category : [])
                            ->values()
                            ->all(),
                    ];
                })
                ->filter(fn (array $masterInput) => $masterInput['master_topic_id'] > 0 && $masterInput['question_count'] > 0)
                ->values();

            if ($mockType === 'topic' && $resolvedMasters->count() !== 1) {
                throw ValidationException::withMessages([
                    'builder_state' => 'Topic mock must contain exactly one master topic.',
                ]);
            }

            $manualMasterTotal = $resolvedMasters->sum('question_count');
            if ($manualMasterTotal > $subjectInput['question_count']) {
                throw ValidationException::withMessages([
                    'builder_state' => "Selected master-topic totals exceed subject total for {$subject->name}.",
                ]);
            }

            if ($mockType === 'topic' && $manualMasterTotal !== $subjectInput['question_count']) {
                throw ValidationException::withMessages([
                    'builder_state' => "Topic mock me selected master-topic total {$subjectInput['question_count']} ke subject total ke equal hona chahiye for {$subject->name}.",
                ]);
            }

            $segments = $this->buildSegmentsForSubject($subject, $resolvedMasters, $subjectInput['question_count']);

            return [
                'subject_id' => $subject->id,
                'subject_name' => $subject->name,
                'subject_slug' => $subject->slug,
                'is_math' => Str::contains(strtolower($subject->name.' '.$subject->slug), ['math', 'mathematics']),
                'question_count' => $subjectInput['question_count'],
                'difficulty_targets' => $difficultyTargets,
                'masters' => $segments['resolved_masters'],
                'segments' => $segments['segments'],
                'manual_master_total' => $manualMasterTotal,
                'subject_random_fill_count' => $subjectInput['question_count'] - $manualMasterTotal,
            ];
        });
    }

    protected function buildSegmentsForSubject(TaxonomySubject $subject, Collection $resolvedMasters, int $subjectQuestionCount): array
    {
        $allMasters = $subject->masterTopics->values();
        $allMasterIds = $allMasters->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (empty($allMasterIds)) {
            throw ValidationException::withMessages([
                'builder_state' => "No master topics are available under {$subject->name}.",
            ]);
        }

        $segments = collect();
        $selectedMasterIds = [];
        $resolvedMasterPayloads = [];

        foreach ($resolvedMasters as $masterInput) {
            $master = $allMasters->firstWhere('id', $masterInput['master_topic_id']);

            if (! $master) {
                throw ValidationException::withMessages([
                    'builder_state' => "One or more selected master topics do not belong to {$subject->name}.",
                ]);
            }

            $selectedMasterIds[] = $master->id;
            $categoryTopics = $master->categoryTopics->values();
            $allCategoryIds = $categoryTopics->pluck('id')->map(fn ($id) => (int) $id)->all();

            if (empty($allCategoryIds)) {
                throw ValidationException::withMessages([
                    'builder_state' => "No category topics are available under {$master->name}.",
                ]);
            }

            $resolvedCategories = collect($masterInput['categories'])
                ->map(function (array $categoryInput) use ($categoryTopics, $master) {
                    $categoryId = (int) ($categoryInput['category_topic_id'] ?? 0);
                    $questionCount = $this->toInt($categoryInput['question_count'] ?? 0);

                    if ($categoryId <= 0 || $questionCount <= 0) {
                        return null;
                    }

                    $category = $categoryTopics->firstWhere('id', $categoryId);

                    if (! $category) {
                        throw ValidationException::withMessages([
                            'builder_state' => "One or more selected categories do not belong to {$master->name}.",
                        ]);
                    }

                    return [
                        'category_topic_id' => $category->id,
                        'category_name' => $category->name,
                        'question_count' => $questionCount,
                    ];
                })
                ->filter()
                ->values();

            $manualCategoryTotal = $resolvedCategories->sum('question_count');
            if ($manualCategoryTotal > $masterInput['question_count']) {
                throw ValidationException::withMessages([
                    'builder_state' => "Selected category totals exceed master topic total for {$master->name}.",
                ]);
            }

            foreach ($resolvedCategories as $resolvedCategory) {
                $segments->push([
                    'label' => "{$subject->name} -> {$master->name} -> {$resolvedCategory['category_name']}",
                    'count' => $resolvedCategory['question_count'],
                    'subject_id' => $subject->id,
                    'master_topic_id' => $master->id,
                    'master_topic_name' => $master->name,
                    'category_topic_ids' => [(int) $resolvedCategory['category_topic_id']],
                    'selection_meta' => [
                        'source_type' => 'category_manual',
                        'subject_name' => $subject->name,
                        'master_topic_name' => $master->name,
                        'category_name' => $resolvedCategory['category_name'],
                    ],
                ]);
            }

            $remainingForMaster = $masterInput['question_count'] - $manualCategoryTotal;
            $selectedCategoryIds = $resolvedCategories->pluck('category_topic_id')->map(fn ($id) => (int) $id)->all();
            $unselectedCategoryIds = array_values(array_diff($allCategoryIds, $selectedCategoryIds));

            if ($remainingForMaster > 0) {
                if (empty($unselectedCategoryIds)) {
                    throw ValidationException::withMessages([
                        'builder_state' => "Remaining questions are left under {$master->name}, but no unselected category pool is available.",
                    ]);
                }

                $segments->push([
                    'label' => "{$subject->name} -> {$master->name} -> Random from remaining categories",
                    'count' => $remainingForMaster,
                    'subject_id' => $subject->id,
                    'master_topic_id' => $master->id,
                    'master_topic_name' => $master->name,
                    'category_topic_ids' => $unselectedCategoryIds,
                    'selection_meta' => [
                        'source_type' => 'master_random_remaining_categories',
                        'subject_name' => $subject->name,
                        'master_topic_name' => $master->name,
                    ],
                ]);
            }

            $resolvedMasterPayloads[] = [
                'master_topic_id' => $master->id,
                'master_topic_name' => $master->name,
                'question_count' => $masterInput['question_count'],
                'categories' => $resolvedCategories->values()->all(),
            ];
        }

        $subjectRemaining = $subjectQuestionCount - $resolvedMasters->sum('question_count');
        $unselectedMasters = $allMasters
            ->filter(fn ($master) => ! in_array((int) $master->id, $selectedMasterIds, true))
            ->values();

        if ($subjectRemaining > 0) {
            $randomCategoryIds = $unselectedMasters
                ->flatMap(fn ($master) => $master->categoryTopics->pluck('id'))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (empty($randomCategoryIds)) {
                throw ValidationException::withMessages([
                    'builder_state' => "Remaining subject questions are left under {$subject->name}, but no unselected master-topic question pool is available.",
                ]);
            }

            $segments->push([
                'label' => "{$subject->name} -> Random from remaining master topics",
                'count' => $subjectRemaining,
                'subject_id' => $subject->id,
                'master_topic_id' => null,
                'master_topic_name' => null,
                'category_topic_ids' => $randomCategoryIds,
                'selection_meta' => [
                    'source_type' => 'subject_random_remaining_masters',
                    'subject_name' => $subject->name,
                    'master_topic_names' => $unselectedMasters->pluck('name')->values()->all(),
                ],
            ]);
        }

        if ($resolvedMasters->isEmpty()) {
            $segments = collect([
                [
                    'label' => "{$subject->name} -> Random from all master topics",
                    'count' => $subjectQuestionCount,
                    'subject_id' => $subject->id,
                    'master_topic_id' => null,
                    'master_topic_name' => null,
                    'category_topic_ids' => $allMasters
                        ->flatMap(fn ($master) => $master->categoryTopics->pluck('id'))
                        ->map(fn ($id) => (int) $id)
                        ->unique()
                        ->values()
                        ->all(),
                    'selection_meta' => [
                        'source_type' => 'subject_random_all_masters',
                        'subject_name' => $subject->name,
                        'master_topic_names' => $allMasters->pluck('name')->values()->all(),
                    ],
                ],
            ]);
        }

        return [
            'resolved_masters' => $resolvedMasterPayloads,
            'segments' => $segments->values()->all(),
        ];
    }

    protected function buildSelectedQuestions(Collection $resolvedSubjects, string $orderMode, array $excludeQuestionIds = []): array
    {
        $excludedQuestionIds = array_values(array_unique(array_map('intval', $excludeQuestionIds)));

        $subjectSelections = $resolvedSubjects->values()->map(function (array $subject, int $laneIndex) use ($excludedQuestionIds) {
            $segmentCounts = array_map(fn (array $segment) => (int) $segment['count'], $subject['segments']);
            $remainingTargets = $subject['difficulty_targets'];
            $remainingSlots = $subject['question_count'];
            $laneSelected = [];

            $subjectCategoryIds = collect($subject['segments'])
                ->flatMap(fn (array $segment) => $segment['category_topic_ids'])
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            $pool = TaxonomyQuestion::query()
                ->select(['id', 'taxonomy_category_topic_id', 'difficulty'])
                ->where('is_active', true)
                ->whereIn('taxonomy_category_topic_id', $subjectCategoryIds)
                ->when(! empty($excludedQuestionIds), fn ($query) => $query->whereNotIn('id', $excludedQuestionIds))
                ->get()
                ->map(function (TaxonomyQuestion $question) {
                    return [
                        'id' => $question->id,
                        'taxonomy_category_topic_id' => (int) $question->taxonomy_category_topic_id,
                        'difficulty_key' => $this->normalizeDifficulty($question->difficulty),
                    ];
                });

            if ($pool->count() < $subject['question_count']) {
                throw ValidationException::withMessages([
                    'builder_state' => "Not enough active questions are available in {$subject['subject_name']} to build this mock after recent AI mock cooldown filtering.",
                ]);
            }

            foreach ($subject['segments'] as $segmentIndex => $segment) {
                $segmentTargets = $this->allocateSegmentDifficultyTargets(
                    (int) $segment['count'],
                    $remainingTargets,
                    $remainingSlots
                );

                $segmentCandidates = $pool
                    ->filter(fn (array $question) => in_array($question['taxonomy_category_topic_id'], $segment['category_topic_ids'], true))
                    ->filter(fn (array $question) => ! in_array($question['id'], array_column($laneSelected, 'taxonomy_question_id'), true))
                    ->values();

                $selectedForSegment = $this->pickQuestionsForSegment($segmentCandidates, $segmentTargets, $segment['label']);

                foreach ($selectedForSegment as $selectedQuestion) {
                    $laneSelected[] = [
                        'taxonomy_question_id' => $selectedQuestion['id'],
                        'lane_index' => $laneIndex,
                        'segment_index' => $segmentIndex,
                        'selection_meta' => array_merge($segment['selection_meta'], [
                            'difficulty_bucket' => $selectedQuestion['picked_for'],
                            'subject_name' => $subject['subject_name'],
                        ]),
                    ];
                }

                foreach (['easy', 'medium', 'hard', 'other'] as $difficultyKey) {
                    $remainingTargets[$difficultyKey] -= $segmentTargets[$difficultyKey];
                }
                $remainingSlots -= (int) $segment['count'];
            }

            return [
                'subject_name' => $subject['subject_name'],
                'lane_index' => $laneIndex,
                'questions' => $laneSelected,
            ];
        })->values();

        $ordered = [];

        if ($orderMode === 'subject_ordered') {
            foreach ($subjectSelections as $subjectSelection) {
                $shuffled = collect($subjectSelection['questions'])->shuffle()->values();

                foreach ($shuffled as $question) {
                    $ordered[] = $question;
                }
            }
        } else {
            $ordered = $subjectSelections
                ->flatMap(fn (array $subjectSelection) => $subjectSelection['questions'])
                ->shuffle()
                ->values()
                ->all();
        }

        return collect($ordered)->values()->map(function (array $question, int $index) {
            return [
                'taxonomy_question_id' => $question['taxonomy_question_id'],
                'position' => $index + 1,
                'selection_meta' => array_merge($question['selection_meta'], [
                    'lane_index' => $question['lane_index'],
                    'segment_index' => $question['segment_index'],
                ]),
            ];
        })->all();
    }

    protected function allocateSegmentDifficultyTargets(int $segmentCount, array $remainingTargets, int $remainingSlots): array
    {
        $keys = ['easy', 'medium', 'hard', 'other'];
        $allocated = array_fill_keys($keys, 0);
        $remainders = [];

        if ($segmentCount <= 0 || $remainingSlots <= 0) {
            return $allocated;
        }

        $allocatedTotal = 0;

        foreach ($keys as $key) {
            if (($remainingTargets[$key] ?? 0) <= 0) {
                $remainders[$key] = 0;
                continue;
            }

            $raw = $segmentCount * (($remainingTargets[$key] ?? 0) / $remainingSlots);
            $allocated[$key] = min((int) floor($raw), (int) ($remainingTargets[$key] ?? 0));
            $allocatedTotal += $allocated[$key];
            $remainders[$key] = $raw - floor($raw);
        }

        $leftover = $segmentCount - $allocatedTotal;

        while ($leftover > 0) {
            $nextKey = collect($keys)
                ->filter(fn ($key) => ($remainingTargets[$key] ?? 0) > ($allocated[$key] ?? 0))
                ->sortByDesc(fn ($key) => $remainders[$key] ?? 0)
                ->first();

            if (! $nextKey) {
                $nextKey = collect($keys)
                    ->filter(fn ($key) => ($remainingTargets[$key] ?? 0) > ($allocated[$key] ?? 0))
                    ->first();
            }

            if (! $nextKey) {
                break;
            }

            $allocated[$nextKey]++;
            $leftover--;
        }

        return $allocated;
    }

    protected function pickQuestionsForSegment(Collection $candidates, array $targets, string $label): array
    {
        $selected = collect();
        $grouped = [
            'easy' => $candidates->where('difficulty_key', 'easy')->shuffle()->values(),
            'medium' => $candidates->where('difficulty_key', 'medium')->shuffle()->values(),
            'hard' => $candidates->where('difficulty_key', 'hard')->shuffle()->values(),
            'other' => $candidates->where('difficulty_key', 'other')->shuffle()->values(),
        ];

        foreach (['easy', 'medium', 'hard'] as $difficultyKey) {
            $required = (int) ($targets[$difficultyKey] ?? 0);

            if ($required === 0) {
                continue;
            }

            if ($grouped[$difficultyKey]->count() < $required) {
                throw ValidationException::withMessages([
                    'builder_state' => "Not enough {$difficultyKey} questions are available for {$label}.",
                ]);
            }

            $picked = $grouped[$difficultyKey]->take($required)->map(function (array $row) use ($difficultyKey) {
                $row['picked_for'] = $difficultyKey;

                return $row;
            });

            $selected = $selected->merge($picked);
        }

        $remainingPool = $candidates
            ->reject(fn (array $question) => $selected->contains('id', $question['id']))
            ->shuffle()
            ->values();

        $otherRequired = (int) ($targets['other'] ?? 0);
        if ($remainingPool->count() < $otherRequired) {
            throw ValidationException::withMessages([
                'builder_state' => "Not enough remaining questions are available for {$label}.",
            ]);
        }

        return $selected
            ->merge(
                $remainingPool->take($otherRequired)->map(function (array $row) {
                    $row['picked_for'] = 'other';

                    return $row;
                })
            )
            ->values()
            ->all();
    }

    protected function syncMockQuestions(TaxonomyMock $mock, array $selectedQuestions): void
    {
        foreach ($selectedQuestions as $row) {
            TaxonomyMockQuestion::query()->create([
                'taxonomy_mock_id' => $mock->id,
                'taxonomy_question_id' => (int) $row['taxonomy_question_id'],
                'position' => (int) $row['position'],
                'selection_meta' => $row['selection_meta'],
            ]);
        }
    }

    protected function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'taxonomy-mock';
        $slug = $base;
        $counter = 2;

        while (
            TaxonomyMock::query()
                ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    protected function normalizeDifficulty(?string $difficulty): string
    {
        return match (strtolower(trim((string) $difficulty))) {
            'easy' => 'easy',
            'medium' => 'medium',
            'hard' => 'hard',
            default => 'other',
        };
    }

    protected function toInt(mixed $value): int
    {
        $int = (int) $value;

        return $int > 0 ? $int : 0;
    }
}
