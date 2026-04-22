<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\MockAttemptAnswer;
use App\Models\PracticeSessionQuestion;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TopicController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => (string) $request->input('q', ''),
            'exam_id' => (string) $request->input('exam_id', ''),
            'subject_id' => (string) $request->input('subject_id', ''),
            'status' => (string) $request->input('status', ''),
            'difficulty_baseline' => (string) $request->input('difficulty_baseline', ''),
        ];

        $exams = Exam::query()->orderBy('name')->get();
        $subjects = Subject::query()
            ->with('exam')
            ->when($request->filled('exam_id'), fn ($query) => $query->where('exam_id', $request->integer('exam_id')))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $topicQuery = Topic::query()
            ->whereNull('parent_id')
            ->with([
                'subject.exam',
                'children' => fn ($query) => $query->orderBy('display_order')->orderBy('name'),
            ])
            ->withCount([
                'children as total_subtopics',
                'questions as direct_questions_count',
                'childQuestions as child_questions_count',
            ]);

        if ($request->filled('q')) {
            $search = trim((string) $request->input('q'));
            $topicQuery->where(function (Builder $builder) use ($search) {
                $builder->where('topics.name', 'like', '%'.$search.'%')
                    ->orWhereHas('children', fn (Builder $childQuery) => $childQuery->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('subject', fn (Builder $subjectQuery) => $subjectQuery->where('name', 'like', '%'.$search.'%'));
            });
        }

        if ($request->filled('exam_id')) {
            $topicQuery->whereHas('subject', fn (Builder $query) => $query->where('exam_id', $request->integer('exam_id')));
        }

        if ($request->filled('subject_id')) {
            $topicQuery->where('subject_id', $request->integer('subject_id'));
        }

        if ($request->filled('status')) {
            $topicQuery->where('is_active', $request->input('status') === 'active');
        }

        if ($request->filled('difficulty_baseline')) {
            $topicQuery->where('difficulty_baseline', $request->input('difficulty_baseline'));
        }

        $topics = $topicQuery
            ->orderBy('display_order')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $this->hydrateTopicMetrics($topics);

        $editingTopic = null;
        if ($request->filled('edit')) {
            $editingTopic = Topic::query()->with(['subject.exam', 'children'])->findOrFail($request->integer('edit'));
        }

        return view('admin.topics.index', [
            'filters' => $filters,
            'topics' => $topics,
            'editingTopic' => $editingTopic,
            'subtopicsByTopic' => $topics->getCollection()
                ->mapWithKeys(fn (Topic $topic) => [$topic->id => $topic->children->sortBy('display_order')->values()]),
            'options' => [
                'exams' => $exams,
                'subjects' => $subjects,
                'subjects_by_exam' => Subject::query()
                    ->with('exam')
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get()
                    ->map(fn (Subject $subject) => [
                        'exam_id' => $subject->exam_id,
                        'subject_id' => $subject->id,
                        'subject_name' => $subject->name,
                    ])
                    ->values(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $subject = $this->resolveSubjectFromRequest($request);
        $data = $this->validateTopicPayload($request, $subject);

        $topic = Topic::create([
            'subject_id' => $subject->id,
            'parent_id' => null,
            'name' => $data['name'],
            'slug' => $this->uniqueTopicSlug($subject, $data['slug'] ?: $data['name']),
            'sort_order' => $data['display_order'],
            'display_order' => $data['display_order'],
            'difficulty_baseline' => $data['difficulty_baseline'],
            'priority_score' => $data['priority_score'],
            'ideal_question_count' => $data['ideal_question_count'],
            'notes' => $data['notes'] ?: null,
            'is_active' => $request->boolean('is_active'),
            'planner_enabled' => $request->boolean('planner_enabled'),
            'practice_enabled' => $request->boolean('practice_enabled'),
            'revision_enabled' => $request->boolean('revision_enabled'),
            'mock_enabled' => $request->boolean('mock_enabled'),
        ]);

        if (filled($data['subtopic_name'] ?? null)) {
            Topic::create([
                'subject_id' => $subject->id,
                'parent_id' => $topic->id,
                'name' => trim((string) $data['subtopic_name']),
                'slug' => $this->uniqueTopicSlug($subject, (string) $data['subtopic_name']),
                'sort_order' => $data['display_order'],
                'display_order' => $data['display_order'],
                'difficulty_baseline' => $data['difficulty_baseline'],
                'priority_score' => $data['priority_score'],
                'ideal_question_count' => $data['ideal_question_count'],
                'notes' => null,
                'is_active' => $request->boolean('is_active'),
                'planner_enabled' => $request->boolean('planner_enabled'),
                'practice_enabled' => $request->boolean('practice_enabled'),
                'revision_enabled' => $request->boolean('revision_enabled'),
                'mock_enabled' => $request->boolean('mock_enabled'),
            ]);
        }

        return redirect()
            ->route('admin.topics.index', ['exam_id' => $subject->exam_id, 'subject_id' => $subject->id])
            ->with('status', 'Topic created.');
    }

    public function storeForSubject(Request $request, Subject $subject): RedirectResponse
    {
        $request->merge([
            'exam_id' => $subject->exam_id,
            'subject_id' => $subject->id,
            'display_order' => $request->input('sort_order', ($subject->topics()->max('display_order') ?? 0) + 1),
        ]);

        return $this->store($request);
    }

    public function update(Request $request, Topic $topic): RedirectResponse
    {
        $subject = $this->resolveSubjectFromRequest($request, $topic->subject);
        $data = $this->validateTopicPayload($request, $subject, $topic);

        $topic->update([
            'subject_id' => $subject->id,
            'name' => $data['name'],
            'slug' => $this->uniqueTopicSlug($subject, $data['slug'] ?: $data['name'], $topic->id),
            'sort_order' => $data['display_order'],
            'display_order' => $data['display_order'],
            'difficulty_baseline' => $data['difficulty_baseline'],
            'priority_score' => $data['priority_score'],
            'ideal_question_count' => $data['ideal_question_count'],
            'notes' => $data['notes'] ?: null,
            'is_active' => $request->boolean('is_active'),
            'planner_enabled' => $request->boolean('planner_enabled'),
            'practice_enabled' => $request->boolean('practice_enabled'),
            'revision_enabled' => $request->boolean('revision_enabled'),
            'mock_enabled' => $request->boolean('mock_enabled'),
        ]);

        $this->syncTopicSubjectMappings($topic, $subject);

        if (filled($data['subtopic_name'] ?? null)) {
            Topic::create([
                'subject_id' => $subject->id,
                'parent_id' => $topic->parent_id ?: $topic->id,
                'name' => trim((string) $data['subtopic_name']),
                'slug' => $this->uniqueTopicSlug($subject, (string) $data['subtopic_name']),
                'sort_order' => $data['display_order'],
                'display_order' => $data['display_order'],
                'difficulty_baseline' => $data['difficulty_baseline'],
                'priority_score' => $data['priority_score'],
                'ideal_question_count' => $data['ideal_question_count'],
                'is_active' => $request->boolean('is_active'),
                'planner_enabled' => $request->boolean('planner_enabled'),
                'practice_enabled' => $request->boolean('practice_enabled'),
                'revision_enabled' => $request->boolean('revision_enabled'),
                'mock_enabled' => $request->boolean('mock_enabled'),
            ]);
        }

        return redirect()
            ->route('admin.topics.index', ['exam_id' => $subject->exam_id])
            ->with('status', 'Topic updated.');
    }

    public function destroy(Topic $topic): RedirectResponse
    {
        $examId = $topic->subject->exam_id;
        $topic->children()->delete();
        $topic->delete();

        return redirect()
            ->route('admin.topics.index', ['exam_id' => $examId])
            ->with('status', 'Topic removed.');
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'topic_ids' => ['required', 'array', 'min:1'],
            'topic_ids.*' => ['integer', 'exists:topics,id'],
            'bulk_action' => ['required', 'in:activate,deactivate,move_subject'],
            'target_subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
        ]);

        $topics = Topic::query()->with('subject')->whereIn('id', $data['topic_ids'])->get();

        if ($data['bulk_action'] === 'move_subject') {
            if (empty($data['target_subject_id'])) {
                throw ValidationException::withMessages([
                    'target_subject_id' => 'Target subject is required for move subject bulk action.',
                ]);
            }

            $targetSubject = Subject::query()->findOrFail($data['target_subject_id']);

            foreach ($topics as $topic) {
                if ($topic->subject->exam_id !== $targetSubject->exam_id) {
                    throw ValidationException::withMessages([
                        'target_subject_id' => 'Topics can only be moved to a subject inside the same exam.',
                    ]);
                }
            }

            $topics->each(fn (Topic $topic) => $this->syncTopicSubjectMappings($topic, $targetSubject, true));

            return back()->with('status', 'Selected topics moved to the target subject.');
        }

        Topic::query()
            ->whereIn('id', $data['topic_ids'])
            ->update(['is_active' => $data['bulk_action'] === 'activate']);

        return back()->with('status', 'Selected topics updated.');
    }

    protected function resolveSubjectFromRequest(Request $request, ?Subject $fallbackSubject = null): Subject
    {
        $subject = Subject::query()->findOrFail($request->integer('subject_id', $fallbackSubject?->id));

        if ($request->filled('exam_id') && $subject->exam_id !== $request->integer('exam_id')) {
            throw ValidationException::withMessages([
                'subject_id' => 'Selected subject does not belong to the selected exam.',
            ]);
        }

        return $subject;
    }

    protected function validateTopicPayload(Request $request, Subject $subject, ?Topic $ignoreTopic = null): array
    {
        $data = $request->validate([
            'exam_id' => ['nullable', 'integer', 'exists:exams,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'difficulty_baseline' => ['required', 'in:easy,medium,hard'],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'priority_score' => ['nullable', 'numeric', 'min:0'],
            'ideal_question_count' => ['nullable', 'integer', 'min:1'],
            'subtopic_name' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'planner_enabled' => ['nullable', 'boolean'],
            'practice_enabled' => ['nullable', 'boolean'],
            'revision_enabled' => ['nullable', 'boolean'],
            'mock_enabled' => ['nullable', 'boolean'],
        ]);

        $data['display_order'] = $data['display_order'] ?? (($subject->topics()->max('display_order') ?? $subject->topics()->max('sort_order') ?? 0) + 1);
        $data['priority_score'] = $data['priority_score'] ?? 0;
        $data['ideal_question_count'] = $data['ideal_question_count'] ?? (int) config('global_weakness.density.ideal_question_fallback', 5);

        $duplicateQuery = Topic::query()
            ->where('subject_id', $subject->id)
            ->whereNull('parent_id')
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($data['name']))]);

        if ($ignoreTopic) {
            $duplicateQuery->whereKeyNot($ignoreTopic->id);
        }

        if ($duplicateQuery->exists()) {
            throw ValidationException::withMessages([
                'name' => 'This topic already exists in the selected subject.',
            ]);
        }

        return $data;
    }

    protected function uniqueTopicSlug(Subject $subject, string $base, ?int $ignoreId = null): string
    {
        $slug = Str::slug($base);
        $candidate = $slug;
        $index = 1;

        while (
            Topic::query()
                ->where('subject_id', $subject->id)
                ->where('slug', $candidate)
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $candidate = "{$slug}-{$index}";
            $index++;
        }

        return $candidate;
    }

    protected function hydrateTopicMetrics($paginator): void
    {
        /** @var \Illuminate\Support\Collection<int, Topic> $collection */
        $collection = $paginator->getCollection();

        $allTopicIds = $collection
            ->flatMap(fn (Topic $topic) => collect([$topic->id])->merge($topic->children->pluck('id')))
            ->unique()
            ->values();

        $questions = Question::query()
            ->whereIn('topic_id', $allTopicIds)
            ->get(['id', 'topic_id']);

        $questionIdsByTopic = $questions->groupBy('topic_id')->map->pluck('id');
        $allQuestionIds = $questions->pluck('id')->unique()->values();

        $practiceStats = PracticeSessionQuestion::query()
            ->selectRaw('question_id, COUNT(*) as attempts, SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct')
            ->whereIn('question_id', $allQuestionIds)
            ->groupBy('question_id')
            ->get()
            ->keyBy('question_id');

        $mockStats = MockAttemptAnswer::query()
            ->selectRaw('question_id, COUNT(*) as attempts, SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) as correct')
            ->whereIn('question_id', $allQuestionIds)
            ->groupBy('question_id')
            ->get()
            ->keyBy('question_id');

        $collection->transform(function (Topic $topic) use ($questionIdsByTopic, $practiceStats, $mockStats) {
            $topicIds = collect([$topic->id])->merge($topic->children->pluck('id'));
            $questionIds = $topicIds
                ->flatMap(fn ($topicId) => $questionIdsByTopic->get($topicId, collect()))
                ->unique()
                ->values();

            $attempts = 0;
            $correct = 0;

            foreach ($questionIds as $questionId) {
                $practice = $practiceStats->get($questionId);
                $mock = $mockStats->get($questionId);

                $attempts += (int) ($practice->attempts ?? 0) + (int) ($mock->attempts ?? 0);
                $correct += (int) ($practice->correct ?? 0) + (int) ($mock->correct ?? 0);
            }

            $topic->total_questions = $questionIds->count();
            $topic->avg_accuracy = $attempts > 0 ? round(($correct / $attempts) * 100, 1) : null;

            return $topic;
        });

        $paginator->setCollection($collection);
    }

    protected function syncTopicSubjectMappings(Topic $topic, Subject $subject, bool $includeTopic = false): void
    {
        if ($includeTopic) {
            $topic->update([
                'subject_id' => $subject->id,
                'slug' => $this->uniqueTopicSlug($subject, $topic->slug ?: $topic->name, $topic->id),
            ]);
        }

        $children = $topic->children()->get();
        foreach ($children as $child) {
            $child->update([
                'subject_id' => $subject->id,
                'slug' => $this->uniqueTopicSlug($subject, $child->slug ?: $child->name, $child->id),
            ]);
        }

        $topicIds = $children->pluck('id')->prepend($topic->id);

        Question::query()
            ->whereIn('topic_id', $topicIds)
            ->update([
                'subject_id' => $subject->id,
                'exam_id' => $subject->exam_id,
            ]);
    }
}
