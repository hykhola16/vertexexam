<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\MockAttempt;
use App\Models\MockAttemptAnswer;
use App\Models\MockTest;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MockBuilderService
{
    public function defaultConfig(): array
    {
        return [
            'name' => '',
            'code' => '',
            'exam_id' => '',
            'type' => 'full',
            'subject_id' => '',
            'visibility' => 'all',
            'status' => 'draft',
            'release_at' => null,
            'max_attempts' => 0,
            'description' => '',
            'total_questions' => 30,
            'duration_minutes' => 30,
            'negative_mark' => 1,
            'mark_per_question' => 4,
            'cooldown_minutes' => 0,
            'auto_submit_enabled' => true,
            'pause_allowed' => false,
            'resume_allowed' => true,
            'randomize_questions' => false,
            'subject_distribution' => [],
            'difficulty_distribution' => [
                'easy' => 0,
                'medium' => 0,
                'hard' => 0,
            ],
            'topic_ids' => [],
            'fixed_question_ids' => [],
            'adaptive_enabled' => false,
            'adaptive_high_accuracy_threshold' => 75,
            'adaptive_low_accuracy_threshold' => 45,
            'adaptive_harder_push_weight' => 1,
            'adaptive_easier_fallback_weight' => 1,
            'adaptive_previous_mock_influence' => 1,
            'adaptive_practice_accuracy_influence' => 1,
            'adaptive_topic_mastery_influence' => 1,
        ];
    }

    public function configFromMock(?MockTest $mock): array
    {
        $defaults = $this->defaultConfig();
        if (! $mock) {
            return $defaults;
        }

        $mock->loadMissing('questions');
        $meta = $mock->meta ?? [];
        $questions = $mock->questions ?? collect();
        $derivedSubjectDistribution = $questions
            ->groupBy('subject_id')
            ->map(fn ($items) => $items->count())
            ->filter(fn ($count) => $count > 0)
            ->mapWithKeys(fn ($count, $subjectId) => [(int) $subjectId => (int) $count])
            ->all();
        $derivedDifficultyDistribution = array_merge(
            $defaults['difficulty_distribution'],
            $questions
                ->groupBy('difficulty')
                ->map(fn ($items) => $items->count())
                ->filter(fn ($count) => $count > 0)
                ->mapWithKeys(fn ($count, $difficulty) => [(string) $difficulty => (int) $count])
                ->all()
        );
        $derivedTopicIds = $questions
            ->pluck('topic_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $storedTopicIds = collect($meta['topic_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();
        $storedFixedQuestionIds = collect($meta['fixed_question_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();

        return array_merge($defaults, [
            'name' => $mock->title,
            'code' => $meta['code'] ?? '',
            'exam_id' => (string) $mock->exam_id,
            'type' => $mock->category,
            'subject_id' => (string) ($meta['subject_id'] ?? ''),
            'visibility' => $mock->visibility_plan,
            'status' => $mock->status,
            'release_at' => $meta['release_at'] ?? null,
            'max_attempts' => (int) ($meta['max_attempts'] ?? 0),
            'description' => $meta['description'] ?? '',
            'total_questions' => $mock->question_count,
            'duration_minutes' => $mock->duration_minutes,
            'negative_mark' => $meta['negative_mark'] ?? 1,
            'mark_per_question' => $meta['mark_per_question'] ?? 4,
            'cooldown_minutes' => $meta['cooldown_minutes'] ?? 0,
            'auto_submit_enabled' => (bool) ($meta['auto_submit_enabled'] ?? true),
            'pause_allowed' => (bool) ($meta['pause_allowed'] ?? false),
            'resume_allowed' => (bool) ($meta['resume_allowed'] ?? true),
            'randomize_questions' => (bool) ($meta['randomize_questions'] ?? false),
            'subject_distribution' => $meta['subject_distribution'] ?? $derivedSubjectDistribution,
            'difficulty_distribution' => array_merge(
                $defaults['difficulty_distribution'],
                $meta['difficulty_distribution'] ?? $derivedDifficultyDistribution
            ),
            'topic_ids' => $storedTopicIds
                ?: (! empty($meta['topic_id']) ? [(int) $meta['topic_id']] : $derivedTopicIds),
            'fixed_question_ids' => $storedFixedQuestionIds
                ?: ($meta['generated'] ?? false ? $questions->pluck('id')->map(fn ($id) => (int) $id)->values()->all() : []),
            'adaptive_enabled' => (bool) ($meta['adaptive_enabled'] ?? false),
            'adaptive_high_accuracy_threshold' => $meta['adaptive_high_accuracy_threshold'] ?? 75,
            'adaptive_low_accuracy_threshold' => $meta['adaptive_low_accuracy_threshold'] ?? 45,
            'adaptive_harder_push_weight' => $meta['adaptive_harder_push_weight'] ?? 1,
            'adaptive_easier_fallback_weight' => $meta['adaptive_easier_fallback_weight'] ?? 1,
            'adaptive_previous_mock_influence' => $meta['adaptive_previous_mock_influence'] ?? 1,
            'adaptive_practice_accuracy_influence' => $meta['adaptive_practice_accuracy_influence'] ?? 1,
            'adaptive_topic_mastery_influence' => $meta['adaptive_topic_mastery_influence'] ?? 1,
        ]);
    }

    public function configFromRequest(Request $request, ?MockTest $mock = null): array
    {
        $config = $this->configFromMock($mock);

        $config['name'] = (string) $request->input('name', $config['name']);
        $config['code'] = (string) $request->input('code', $config['code']);
        $config['exam_id'] = (string) $request->input('exam_id', $config['exam_id']);
        $config['type'] = (string) $request->input('type', $config['type']);
        $config['subject_id'] = (string) $request->input('subject_id', $config['subject_id']);
        $config['visibility'] = (string) $request->input('visibility', $config['visibility']);
        $config['status'] = (string) $request->input('status', $config['status']);
        $config['release_at'] = $request->input('release_at', $config['release_at']);
        $config['max_attempts'] = (int) $request->input('max_attempts', $config['max_attempts']);
        $config['description'] = (string) $request->input('description', $config['description']);
        $config['total_questions'] = (int) $request->input('total_questions', $config['total_questions']);
        $config['duration_minutes'] = (int) $request->input('duration_minutes', $config['duration_minutes']);
        $config['negative_mark'] = (float) $request->input('negative_mark', $config['negative_mark']);
        $config['mark_per_question'] = (float) $request->input('mark_per_question', $config['mark_per_question']);
        $config['cooldown_minutes'] = (int) $request->input('cooldown_minutes', $config['cooldown_minutes']);
        $config['auto_submit_enabled'] = $request->boolean('auto_submit_enabled', $config['auto_submit_enabled']);
        $config['pause_allowed'] = $request->boolean('pause_allowed', $config['pause_allowed']);
        $config['resume_allowed'] = $request->boolean('resume_allowed', $config['resume_allowed']);
        $config['randomize_questions'] = $request->boolean('randomize_questions', $config['randomize_questions']);
        $config['subject_distribution'] = collect($request->input('subject_distribution', $config['subject_distribution']))
            ->mapWithKeys(fn ($value, $key) => [(int) $key => max(0, (int) $value)])
            ->all();
        $config['difficulty_distribution'] = collect($request->input('difficulty_distribution', $config['difficulty_distribution']))
            ->mapWithKeys(fn ($value, $key) => [$key => max(0, (int) $value)])
            ->all();
        $config['topic_ids'] = collect($request->input('topic_ids', $config['topic_ids']))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values()
            ->all();
        $config['fixed_question_ids'] = $this->parseQuestionIds($request->input('fixed_question_ids', $config['fixed_question_ids']));
        $config['adaptive_enabled'] = $request->boolean('adaptive_enabled', $config['adaptive_enabled']);
        $config['adaptive_high_accuracy_threshold'] = (int) $request->input('adaptive_high_accuracy_threshold', $config['adaptive_high_accuracy_threshold']);
        $config['adaptive_low_accuracy_threshold'] = (int) $request->input('adaptive_low_accuracy_threshold', $config['adaptive_low_accuracy_threshold']);
        $config['adaptive_harder_push_weight'] = (float) $request->input('adaptive_harder_push_weight', $config['adaptive_harder_push_weight']);
        $config['adaptive_easier_fallback_weight'] = (float) $request->input('adaptive_easier_fallback_weight', $config['adaptive_easier_fallback_weight']);
        $config['adaptive_previous_mock_influence'] = (float) $request->input('adaptive_previous_mock_influence', $config['adaptive_previous_mock_influence']);
        $config['adaptive_practice_accuracy_influence'] = (float) $request->input('adaptive_practice_accuracy_influence', $config['adaptive_practice_accuracy_influence']);
        $config['adaptive_topic_mastery_influence'] = (float) $request->input('adaptive_topic_mastery_influence', $config['adaptive_topic_mastery_influence']);

        return $config;
    }

    public function options(?string $examId = null): array
    {
        $exams = Exam::query()->orderBy('name')->get();

        $allSubjects = Subject::query()
            ->with('exam')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $subjects = $allSubjects
            ->when(filled($examId), fn ($query) => $query->where('exam_id', (int) $examId))
            ->values();

        $allTopics = Topic::query()
            ->with('subject')
            ->orderBy('display_order')
            ->orderBy('name')
            ->get();

        $topics = $allTopics
            ->when(filled($examId), fn ($query) => $query->filter(fn (Topic $topic) => $topic->subject?->exam_id === (int) $examId))
            ->values();

        return [
            'exams' => $exams,
            'subjects' => $subjects,
            'topics' => $topics,
            'subjects_by_exam' => $allSubjects
                ->map(fn (Subject $subject) => [
                    'id' => $subject->id,
                    'exam_id' => $subject->exam_id,
                    'name' => $subject->name,
                ])
                ->values()
                ->all(),
            'topics_by_subject' => $topics
                ->groupBy('subject_id')
                ->map(fn (Collection $subjectTopics) => $subjectTopics->map(fn (Topic $topic) => [
                    'id' => $topic->id,
                    'name' => $topic->name,
                ])->values())
                ->all(),
            'all_topics_by_subject' => $allTopics
                ->groupBy('subject_id')
                ->map(fn (Collection $subjectTopics) => $subjectTopics->map(fn (Topic $topic) => [
                    'id' => $topic->id,
                    'name' => $topic->name,
                ])->values()->all())
                ->all(),
        ];
    }

    public function preview(array $config): array
    {
        $messages = [];
        $selectedQuestionIds = collect();
        $selectedQuestions = collect();

        $examId = (int) ($config['exam_id'] ?? 0);
        if (! $examId) {
            return [
                'state' => 'incomplete',
                'pool_total' => 0,
                'subject_breakdown' => [],
                'difficulty_breakdown' => [],
                'selected_total' => 0,
                'selected_subject_breakdown' => [],
                'selected_difficulty_breakdown' => [],
                'selected_question_ids' => [],
                'selected_questions' => [],
                'messages' => ['Select an exam first to build the mock pool.'],
            ];
        }

        $questionTotal = max(0, (int) ($config['total_questions'] ?? 0));
        if ($questionTotal <= 0) {
            $messages[] = 'Total questions should be greater than 0.';
        }

        $candidateQuery = Question::query()
            ->with(['subject', 'topic'])
            ->where('exam_id', $examId)
            ->where('is_active', true);

        if (($config['type'] ?? 'full') === 'sectional') {
            $subjectId = (int) ($config['subject_id'] ?? 0);
            if (! $subjectId) {
                $messages[] = 'Sectional mock ke liye section subject select karna required hai.';
            } else {
                $candidateQuery->where('subject_id', $subjectId);
            }
        }

        $topicIds = collect($config['topic_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->values();
        if ($topicIds->isNotEmpty()) {
            $candidateQuery->whereIn('topic_id', $topicIds);
        }

        $candidateQuestions = $candidateQuery->get();

        $fixedQuestionIds = collect($config['fixed_question_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $fixedQuestions = Question::query()
            ->with(['subject', 'topic'])
            ->whereIn('id', $fixedQuestionIds)
            ->where('exam_id', $examId)
            ->where('is_active', true)
            ->get()
            ->sortBy(fn (Question $question) => $fixedQuestionIds->search($question->id))
            ->values();

        $invalidFixedIds = $fixedQuestionIds->diff($fixedQuestions->pluck('id'))->values();
        if ($invalidFixedIds->isNotEmpty()) {
            $messages[] = 'Some fixed question IDs are invalid for this exam or inactive: '.$invalidFixedIds->join(', ');
        }

        $selectedQuestionIds = $fixedQuestions->pluck('id')->values();
        $selectedQuestions = $fixedQuestions->values();

        if ($selectedQuestions->count() > $questionTotal && $questionTotal > 0) {
            $messages[] = 'Fixed question IDs exceed total question count. Trim the fixed set or increase total questions.';
        }

        $remainingCount = max(0, $questionTotal - $selectedQuestions->count());
        $subjectTargets = collect($config['subject_distribution'] ?? [])->map(fn ($value) => (int) $value)->filter(fn ($value) => $value > 0);
        $difficultyTargets = collect($config['difficulty_distribution'] ?? [])->map(fn ($value) => (int) $value)->filter(fn ($value) => $value > 0);

        if ($subjectTargets->sum() > 0 && $subjectTargets->sum() !== $questionTotal) {
            $messages[] = 'Subject distribution total does not match total questions.';
        }

        if ($difficultyTargets->sum() > 0 && $difficultyTargets->sum() !== $questionTotal) {
            $messages[] = 'Difficulty distribution total does not match total questions.';
        }

        $remainingCandidates = $candidateQuestions
            ->reject(fn (Question $question) => $selectedQuestionIds->contains($question->id))
            ->values();

        if (($config['randomize_questions'] ?? false) === true) {
            $remainingCandidates = $remainingCandidates->shuffle()->values();
        }

        $currentSubjectCounts = $selectedQuestions->groupBy('subject_id')->map->count();
        $currentDifficultyCounts = $selectedQuestions->groupBy('difficulty')->map->count();

        $remainingCandidates = $this->prioritizeCandidates($remainingCandidates, $subjectTargets, $difficultyTargets, $currentSubjectCounts, $currentDifficultyCounts);

        foreach ($remainingCandidates as $candidate) {
            if ($selectedQuestions->count() >= $questionTotal) {
                break;
            }

            $selectedQuestions->push($candidate);
            $selectedQuestionIds->push($candidate->id);
            $currentSubjectCounts[$candidate->subject_id] = ($currentSubjectCounts[$candidate->subject_id] ?? 0) + 1;
            $currentDifficultyCounts[$candidate->difficulty] = ($currentDifficultyCounts[$candidate->difficulty] ?? 0) + 1;
        }

        if ($selectedQuestions->count() < $questionTotal) {
            $messages[] = 'Pool does not have enough questions for the requested total. Add more questions or relax filters.';
        }

        $poolSubjectBreakdown = $candidateQuestions->groupBy(fn (Question $question) => $question->subject?->name ?? 'Unknown')->map->count()->toArray();
        $poolDifficultyBreakdown = $candidateQuestions->groupBy('difficulty')->map->count()->toArray();
        $selectedSubjectBreakdown = $selectedQuestions->groupBy(fn (Question $question) => $question->subject?->name ?? 'Unknown')->map->count()->toArray();
        $selectedDifficultyBreakdown = $selectedQuestions->groupBy('difficulty')->map->count()->toArray();

        $state = 'ready';
        if ($selectedQuestions->count() < $questionTotal || $invalidFixedIds->isNotEmpty()) {
            $state = 'gap';
        }
        if ($questionTotal <= 0 || ! $examId) {
            $state = 'incomplete';
        }

        return [
            'state' => $state,
            'pool_total' => $candidateQuestions->count(),
            'subject_breakdown' => $poolSubjectBreakdown,
            'difficulty_breakdown' => $poolDifficultyBreakdown,
            'selected_total' => $selectedQuestions->count(),
            'selected_subject_breakdown' => $selectedSubjectBreakdown,
            'selected_difficulty_breakdown' => $selectedDifficultyBreakdown,
            'selected_question_ids' => $selectedQuestionIds->unique()->values()->all(),
            'selected_questions' => $selectedQuestions
                ->values()
                ->map(fn (Question $question, int $index) => [
                    'position' => $index + 1,
                    'id' => $question->id,
                    'question_text' => $question->question_text,
                    'subject_name' => $question->subject?->name,
                    'topic_name' => $question->topic?->name,
                    'difficulty' => $question->difficulty,
                ])
                ->all(),
            'messages' => $messages,
        ];
    }

    public function persist(MockTest $mock, array $config, array $preview, string $action): MockTest
    {
        if ($action === 'publish' && $preview['state'] !== 'ready') {
            throw ValidationException::withMessages([
                'preview' => 'Mock preview is not ready for publish. Fix the pool gaps and preview again.',
            ]);
        }

        $status = match ($action) {
            'publish' => 'active',
            'archive' => 'archived',
            default => 'draft',
        };

        $difficulty = $this->resolveMockDifficulty($config['difficulty_distribution'] ?? []);

        $mock->fill([
            'exam_id' => (int) $config['exam_id'],
            'title' => trim((string) $config['name']),
            'slug' => $mock->exists ? $mock->slug : $this->uniqueMockSlug((string) $config['name']),
            'category' => (string) $config['type'],
            'difficulty' => $difficulty,
            'duration_minutes' => (int) $config['duration_minutes'],
            'question_count' => (int) $config['total_questions'],
            'visibility_plan' => (string) $config['visibility'],
            'status' => $status,
            'meta' => [
                'code' => trim((string) ($config['code'] ?? '')),
                'subject_id' => filled($config['subject_id']) ? (int) $config['subject_id'] : null,
                'release_at' => $config['release_at'] ?: null,
                'max_attempts' => (int) ($config['max_attempts'] ?? 0),
                'description' => trim((string) ($config['description'] ?? '')),
                'negative_mark' => (float) ($config['negative_mark'] ?? 1),
                'mark_per_question' => (float) ($config['mark_per_question'] ?? 4),
                'cooldown_minutes' => (int) ($config['cooldown_minutes'] ?? 0),
                'auto_submit_enabled' => (bool) ($config['auto_submit_enabled'] ?? true),
                'pause_allowed' => (bool) ($config['pause_allowed'] ?? false),
                'resume_allowed' => (bool) ($config['resume_allowed'] ?? true),
                'randomize_questions' => (bool) ($config['randomize_questions'] ?? false),
                'subject_distribution' => $config['subject_distribution'] ?? [],
                'difficulty_distribution' => $config['difficulty_distribution'] ?? [],
                'topic_ids' => $config['topic_ids'] ?? [],
                'fixed_question_ids' => $config['fixed_question_ids'] ?? [],
                'adaptive_enabled' => (bool) ($config['adaptive_enabled'] ?? false),
                'adaptive_high_accuracy_threshold' => (int) ($config['adaptive_high_accuracy_threshold'] ?? 75),
                'adaptive_low_accuracy_threshold' => (int) ($config['adaptive_low_accuracy_threshold'] ?? 45),
                'adaptive_harder_push_weight' => (float) ($config['adaptive_harder_push_weight'] ?? 1),
                'adaptive_easier_fallback_weight' => (float) ($config['adaptive_easier_fallback_weight'] ?? 1),
                'adaptive_previous_mock_influence' => (float) ($config['adaptive_previous_mock_influence'] ?? 1),
                'adaptive_practice_accuracy_influence' => (float) ($config['adaptive_practice_accuracy_influence'] ?? 1),
                'adaptive_topic_mastery_influence' => (float) ($config['adaptive_topic_mastery_influence'] ?? 1),
                'preview_generated_at' => now()->toDateTimeString(),
            ],
        ]);
        $mock->save();

        $syncData = collect($preview['selected_question_ids'] ?? [])
            ->values()
            ->mapWithKeys(fn ($questionId, $index) => [$questionId => ['position' => $index + 1]])
            ->all();

        $mock->questions()->sync($syncData);

        return $mock->fresh(['exam', 'questions']);
    }

    public function previewSignature(array $config): string
    {
        $normalized = [
            'name' => trim((string) ($config['name'] ?? '')),
            'code' => trim((string) ($config['code'] ?? '')),
            'exam_id' => (int) ($config['exam_id'] ?? 0),
            'type' => (string) ($config['type'] ?? 'full'),
            'subject_id' => (int) ($config['subject_id'] ?? 0),
            'visibility' => (string) ($config['visibility'] ?? 'all'),
            'total_questions' => (int) ($config['total_questions'] ?? 0),
            'duration_minutes' => (int) ($config['duration_minutes'] ?? 0),
            'negative_mark' => (float) ($config['negative_mark'] ?? 0),
            'mark_per_question' => (float) ($config['mark_per_question'] ?? 0),
            'cooldown_minutes' => (int) ($config['cooldown_minutes'] ?? 0),
            'auto_submit_enabled' => (bool) ($config['auto_submit_enabled'] ?? false),
            'pause_allowed' => (bool) ($config['pause_allowed'] ?? false),
            'resume_allowed' => (bool) ($config['resume_allowed'] ?? false),
            'randomize_questions' => (bool) ($config['randomize_questions'] ?? false),
            'subject_distribution' => collect($config['subject_distribution'] ?? [])
                ->mapWithKeys(fn ($value, $key) => [(int) $key => (int) $value])
                ->sortKeys()
                ->all(),
            'difficulty_distribution' => collect($config['difficulty_distribution'] ?? [])
                ->mapWithKeys(fn ($value, $key) => [(string) $key => (int) $value])
                ->sortKeys()
                ->all(),
            'topic_ids' => collect($config['topic_ids'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->filter()
                ->unique()
                ->sort()
                ->values()
                ->all(),
            'fixed_question_ids' => collect($config['fixed_question_ids'] ?? [])
                ->map(fn ($id) => (int) $id)
                ->filter()
                ->unique()
                ->sort()
                ->values()
                ->all(),
            'adaptive_enabled' => (bool) ($config['adaptive_enabled'] ?? false),
            'adaptive_high_accuracy_threshold' => (int) ($config['adaptive_high_accuracy_threshold'] ?? 0),
            'adaptive_low_accuracy_threshold' => (int) ($config['adaptive_low_accuracy_threshold'] ?? 0),
            'adaptive_harder_push_weight' => (float) ($config['adaptive_harder_push_weight'] ?? 0),
            'adaptive_easier_fallback_weight' => (float) ($config['adaptive_easier_fallback_weight'] ?? 0),
            'adaptive_previous_mock_influence' => (float) ($config['adaptive_previous_mock_influence'] ?? 0),
            'adaptive_practice_accuracy_influence' => (float) ($config['adaptive_practice_accuracy_influence'] ?? 0),
            'adaptive_topic_mastery_influence' => (float) ($config['adaptive_topic_mastery_influence'] ?? 0),
        ];

        return sha1(json_encode($normalized));
    }

    public function duplicate(MockTest $mock): MockTest
    {
        $copy = $mock->replicate();
        $copy->title = $mock->title.' Copy';
        $copy->slug = $this->uniqueMockSlug($copy->title);
        $meta = $mock->meta ?? [];
        $meta['code'] = filled($meta['code'] ?? null) ? ($meta['code'].'-COPY') : null;
        $copy->meta = $meta;
        $copy->status = 'draft';
        $copy->save();

        $syncData = $mock->questions
            ->mapWithKeys(fn (Question $question) => [$question->id => ['position' => $question->pivot->position]])
            ->all();

        $copy->questions()->sync($syncData);

        return $copy;
    }

    public function managerCards(): array
    {
        $totalMocks = MockTest::query()->count();
        $activeMocks = MockTest::query()->where('status', 'active')->count();
        $draftMocks = MockTest::query()->where('status', 'draft')->count();
        $attempts = MockAttempt::query()->count();

        return [
            ['title' => 'Total Mocks', 'value' => $totalMocks, 'tone' => 'sky'],
            ['title' => 'Active Mocks', 'value' => $activeMocks, 'tone' => 'emerald'],
            ['title' => 'Draft Queue', 'value' => $draftMocks, 'tone' => 'violet'],
            ['title' => 'Attempts Logged', 'value' => $attempts, 'tone' => 'orange'],
        ];
    }

    public function attemptsForMock(?MockTest $mock): EloquentCollection
    {
        if (! $mock) {
            return new EloquentCollection();
        }

        return $mock->attempts()
            ->with('user')
            ->latest()
            ->limit(10)
            ->get()
            ->map(function (MockAttempt $attempt) {
                $attempt->name = $attempt->user?->name ?? 'Unknown user';
                $attempt->email = $attempt->user?->email ?? 'No email';
                return $attempt;
            });
    }

    public function subjectAnalysisForMock(?MockTest $mock): Collection
    {
        if (! $mock) {
            return collect();
        }

        return DB::table('mock_attempt_answers')
            ->join('mock_attempts', 'mock_attempts.id', '=', 'mock_attempt_answers.mock_attempt_id')
            ->join('questions', 'questions.id', '=', 'mock_attempt_answers.question_id')
            ->join('subjects', 'subjects.id', '=', 'questions.subject_id')
            ->where('mock_attempts.mock_test_id', $mock->id)
            ->selectRaw('subjects.name as name, COUNT(mock_attempt_answers.id) as total_attempted, ROUND(AVG(CASE WHEN mock_attempt_answers.is_correct = 1 THEN 100 ELSE 0 END), 1) as avg_accuracy')
            ->groupBy('subjects.id', 'subjects.name')
            ->orderByDesc('total_attempted')
            ->get();
    }

    protected function prioritizeCandidates(Collection $candidates, Collection $subjectTargets, Collection $difficultyTargets, Collection $currentSubjectCounts, Collection $currentDifficultyCounts): Collection
    {
        return $candidates
            ->sortByDesc(function (Question $question) use ($subjectTargets, $difficultyTargets, $currentSubjectCounts, $currentDifficultyCounts) {
                $score = 0;

                $subjectTarget = (int) ($subjectTargets[$question->subject_id] ?? 0);
                $subjectCurrent = (int) ($currentSubjectCounts[$question->subject_id] ?? 0);
                if ($subjectTarget > $subjectCurrent) {
                    $score += 50 + ($subjectTarget - $subjectCurrent);
                }

                $difficultyTarget = (int) ($difficultyTargets[$question->difficulty] ?? 0);
                $difficultyCurrent = (int) ($currentDifficultyCounts[$question->difficulty] ?? 0);
                if ($difficultyTarget > $difficultyCurrent) {
                    $score += 20 + ($difficultyTarget - $difficultyCurrent);
                }

                return $score;
            })
            ->values();
    }

    protected function resolveMockDifficulty(array $distribution): string
    {
        $distribution = collect($distribution)->map(fn ($value) => (int) $value);

        if ($distribution->sum() === 0) {
            return 'medium';
        }

        return (string) $distribution->sortDesc()->keys()->first();
    }

    protected function uniqueMockSlug(string $base): string
    {
        $slug = Str::slug($base);
        $candidate = $slug;
        $index = 1;

        while (MockTest::query()->where('slug', $candidate)->exists()) {
            $candidate = "{$slug}-{$index}";
            $index++;
        }

        return $candidate;
    }

    protected function parseQuestionIds(string|array|null $value): array
    {
        if (is_array($value)) {
            return collect($value)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        }

        return collect(preg_split('/[\s,]+/', (string) $value))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
