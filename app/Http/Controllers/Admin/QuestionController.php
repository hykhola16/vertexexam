<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuestionController extends Controller
{
    public function index(Request $request): View
    {
        $exams = Exam::query()->orderBy('name')->get();
        $selectedExam = $request->filled('exam_id') ? $exams->firstWhere('id', $request->integer('exam_id')) : null;

        $subjects = Subject::query()
            ->when($selectedExam, fn ($query) => $query->where('exam_id', $selectedExam->id))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $topics = Topic::query()
            ->when($selectedExam, fn ($query) => $query->whereHas('subject', fn ($subjectQuery) => $subjectQuery->where('exam_id', $selectedExam->id)))
            ->when($request->filled('subject_id'), fn ($query) => $query->where('subject_id', $request->integer('subject_id')))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $filters = [
            'q' => (string) $request->input('q', ''),
            'exam_id' => $request->input('exam_id'),
            'subject_id' => $request->input('subject_id'),
            'topic_id' => $request->input('topic_id'),
            'difficulty' => (string) $request->input('difficulty', ''),
            'status' => (string) $request->input('status', ''),
            'view' => (string) $request->input('view', 'all'),
            'sort' => (string) $request->input('sort', 'latest'),
        ];

        $questions = $this->questionListingQuery($request)
            ->paginate(20)
            ->withQueryString();

        $metricsQuery = $this->questionListingQuery($request, applyView: false, applySort: false);

        $counts = [
            'missing_explanations' => (clone $metricsQuery)
                ->where(function ($query) {
                    $query->whereNull('questions.explanation')
                        ->orWhereRaw('TRIM(COALESCE(questions.explanation, "")) = ""');
                })
                ->count(),
        ];

        $editQuestion = null;
        if ($request->filled('edit')) {
            $editQuestion = Question::query()
                ->with(['options', 'exam', 'subject', 'topic'])
                ->findOrFail($request->integer('edit'));
        }

        return view('admin.questions.index', [
            'showCreateForm' => $request->boolean('create') || $editQuestion !== null,
            'editQuestion' => $editQuestion,
            'questions' => $questions,
            'counts' => $counts,
            'filters' => $filters,
            'exams' => $exams,
            'subjects' => $subjects,
            'topics' => $topics,
            'selectedExam' => $selectedExam,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $exam = Exam::query()->findOrFail($request->integer('exam_id'));
        $data = $this->validateQuestionPayload($request, $exam);

        $question = Question::create([
            'exam_id' => $exam->id,
            'subject_id' => $data['subject_id'],
            'topic_id' => $data['topic_id'] ?? null,
            'question_text' => $data['question_text'],
            'difficulty' => $data['difficulty'],
            'language' => $data['language'],
            'question_type' => $data['question_type'],
            'source_name' => $data['source_name'] ?? null,
            'explanation' => $data['explanation'] ?? null,
            'is_pyq' => (bool) ($data['is_pyq'] ?? false),
            'pyq_year' => $data['pyq_year'] ?? null,
            'is_active' => true,
        ]);

        $this->syncOptions($question, $data);

        return redirect()
            ->route('admin.questions.index', ['exam_id' => $exam->id])
            ->with('status', 'Question created.');
    }

    public function update(Request $request, Question $question): RedirectResponse
    {
        $exam = Exam::query()->findOrFail($request->integer('exam_id'));
        $data = $this->validateQuestionPayload($request, $exam, $question);

        $question->update([
            'exam_id' => $exam->id,
            'subject_id' => $data['subject_id'],
            'topic_id' => $data['topic_id'] ?? null,
            'question_text' => $data['question_text'],
            'difficulty' => $data['difficulty'],
            'language' => $data['language'],
            'question_type' => $data['question_type'],
            'source_name' => $data['source_name'] ?? null,
            'explanation' => $data['explanation'] ?? null,
            'is_pyq' => (bool) ($data['is_pyq'] ?? false),
            'pyq_year' => $data['pyq_year'] ?? null,
            'is_active' => $request->boolean('is_active', $question->is_active),
        ]);

        $question->options()->delete();
        $this->syncOptions($question, $data);

        return redirect()
            ->route('admin.questions.index', ['exam_id' => $exam->id])
            ->with('status', 'Question updated.');
    }

    public function destroy(Question $question): RedirectResponse
    {
        $examId = $question->exam_id;
        $question->delete();

        return redirect()
            ->route('admin.questions.index', ['exam_id' => $examId])
            ->with('status', 'Question deleted.');
    }

    public function bulkStatus(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:questions,id'],
            'is_active' => ['required', 'in:0,1'],
        ]);

        Question::query()
            ->whereIn('id', $data['ids'])
            ->update(['is_active' => $data['is_active'] === '1']);

        return back()->with('status', 'Selected questions updated.');
    }

    public function export(Request $request): StreamedResponse|\Illuminate\Http\Response
    {
        $questions = $this->questionListingQuery($request)->get();
        $format = (string) $request->input('format', 'csv');

        if ($format === 'excel') {
            return response()->streamDownload(function () use ($questions) {
                echo '<table border="1"><thead><tr>';
                foreach (['ID', 'Question', 'Exam', 'Subject', 'Topic', 'Difficulty', 'Status', 'Usage', 'Attempts', 'Accuracy'] as $heading) {
                    echo '<th>'.e($heading).'</th>';
                }
                echo '</tr></thead><tbody>';
                foreach ($questions as $question) {
                    echo '<tr>';
                    foreach ($this->exportRow($question) as $value) {
                        echo '<td>'.e((string) $value).'</td>';
                    }
                    echo '</tr>';
                }
                echo '</tbody></table>';
            }, 'question-bank-export.xls', [
                'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            ]);
        }

        if ($format === 'pdf') {
            return response()->view('admin.questions.export-pdf', [
                'questions' => $questions,
                'generatedAt' => now(),
            ]);
        }

        return response()->streamDownload(function () use ($questions) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ID', 'Question', 'Exam', 'Subject', 'Topic', 'Difficulty', 'Status', 'Usage', 'Attempts', 'Accuracy']);
            foreach ($questions as $question) {
                fputcsv($handle, $this->exportRow($question));
            }
            fclose($handle);
        }, 'question-bank-export.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    protected function questionListingQuery(Request $request, bool $applyView = true, bool $applySort = true): Builder
    {
        $practiceUsageSql = '(select count(*) from practice_session_questions where practice_session_questions.question_id = questions.id)';
        $mockUsageSql = '(select count(*) from mock_attempt_answers where mock_attempt_answers.question_id = questions.id)';
        $practiceCorrectSql = '(select count(*) from practice_session_questions where practice_session_questions.question_id = questions.id and practice_session_questions.is_correct = 1)';
        $mockCorrectSql = '(select count(*) from mock_attempt_answers where mock_attempt_answers.question_id = questions.id and mock_attempt_answers.is_correct = 1)';

        $query = Question::query()
            ->select('questions.*')
            ->with(['exam', 'subject', 'topic.parent', 'options'])
            ->withCount([
                'options',
                'options as correct_options_count' => fn ($query) => $query->where('is_correct', true),
            ])
            ->selectRaw("({$practiceUsageSql} + {$mockUsageSql}) as usage_count")
            ->selectRaw("({$practiceUsageSql} + {$mockUsageSql}) as attempt_count")
            ->selectRaw("
                CASE
                    WHEN (({$practiceUsageSql}) + ({$mockUsageSql})) > 0
                    THEN ROUND(((({$practiceCorrectSql}) + ({$mockCorrectSql})) / (({$practiceUsageSql}) + ({$mockUsageSql}))) * 100, 1)
                    ELSE NULL
                END as accuracy_pct
            ");

        if ($request->filled('q')) {
            $search = trim((string) $request->input('q'));
            $query->where(function (Builder $builder) use ($search) {
                $builder->where('questions.question_text', 'like', '%'.$search.'%')
                    ->orWhere('questions.source_name', 'like', '%'.$search.'%');

                if (is_numeric($search)) {
                    $builder->orWhere('questions.id', (int) $search);
                }

                $builder->orWhereHas('exam', fn (Builder $relation) => $relation->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('subject', fn (Builder $relation) => $relation->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('topic', fn (Builder $relation) => $relation->where('name', 'like', '%'.$search.'%'));
            });
        }

        if ($request->filled('exam_id')) {
            $query->where('questions.exam_id', $request->integer('exam_id'));
        }

        if ($request->filled('subject_id')) {
            $query->where('questions.subject_id', $request->integer('subject_id'));
        }

        if ($request->filled('topic_id')) {
            $query->where('questions.topic_id', $request->integer('topic_id'));
        }

        if ($request->filled('difficulty')) {
            $query->where('questions.difficulty', $request->input('difficulty'));
        }

        if ($request->filled('status')) {
            $query->where('questions.is_active', $request->input('status') === 'active');
        }

        if ($applyView) {
            match ((string) $request->input('view', 'all')) {
                'missing_explanations' => $query->where(function ($builder) {
                    $builder->whereNull('questions.explanation')
                        ->orWhereRaw('TRIM(COALESCE(questions.explanation, "")) = ""');
                }),
                'overused' => $query->having('usage_count', '>=', 10),
                'underused' => $query->having('usage_count', '<', 3),
                'low_accuracy' => $query->havingRaw('attempt_count > 0 AND accuracy_pct < 45'),
                'broken' => $query->havingRaw('options_count < 4 OR correct_options_count <> 1'),
                default => null,
            };
        }

        if ($applySort) {
            match ((string) $request->input('sort', 'latest')) {
                'oldest' => $query->oldest('questions.id'),
                'most_used' => $query->orderByDesc('usage_count')->orderByDesc('questions.id'),
                'least_used' => $query->orderBy('usage_count')->orderByDesc('questions.id'),
                'low_accuracy' => $query->orderByRaw('CASE WHEN accuracy_pct IS NULL THEN 101 ELSE accuracy_pct END asc')->orderByDesc('attempt_count'),
                default => $query->latest('questions.id'),
            };
        }

        return $query;
    }

    protected function validateQuestionPayload(Request $request, Exam $exam, ?Question $ignoreQuestion = null): array
    {
        $data = $request->validate([
            'exam_id' => ['required', 'exists:exams,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'topic_id' => ['nullable', 'exists:topics,id'],
            'question_text' => ['required', 'string'],
            'question_type' => ['nullable', 'string'],
            'difficulty' => ['required', 'string'],
            'language' => ['required', 'string'],
            'source_name' => ['nullable', 'string'],
            'explanation' => ['nullable', 'string'],
            'option_a' => ['required', 'string'],
            'option_b' => ['required', 'string'],
            'option_c' => ['required', 'string'],
            'option_d' => ['required', 'string'],
            'option_e' => ['nullable', 'string'],
            'correct_option' => ['required', 'in:A,B,C,D,E'],
            'is_pyq' => ['nullable', 'boolean'],
            'pyq_year' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($data['correct_option'] === 'E' && blank($data['option_e'] ?? null)) {
            throw ValidationException::withMessages([
                'correct_option' => 'Option E must be filled if it is marked as the correct answer.',
            ]);
        }

        abort_unless(
            Subject::query()->whereKey($data['subject_id'])->where('exam_id', $exam->id)->exists(),
            422,
            'Selected subject does not belong to this exam.'
        );

        if (! empty($data['topic_id'])) {
            abort_unless(
                Topic::query()
                    ->whereKey($data['topic_id'])
                    ->whereHas('subject', fn ($query) => $query->where('exam_id', $exam->id))
                    ->exists(),
                422,
                'Selected topic does not belong to this exam.'
            );
        }

        $data['question_type'] = $data['question_type'] ?? 'mcq';
        $data['question_text'] = trim(preg_replace('/\s+/', ' ', $data['question_text']) ?? $data['question_text']);

        $duplicateQuery = Question::query()
            ->where('exam_id', $exam->id)
            ->where('subject_id', $data['subject_id'])
            ->whereRaw('LOWER(TRIM(question_text)) = ?', [mb_strtolower($data['question_text'])]);

        if ($ignoreQuestion) {
            $duplicateQuery->whereKeyNot($ignoreQuestion->id);
        }

        if ($duplicateQuery->exists()) {
            throw ValidationException::withMessages([
                'question_text' => 'This question already exists in the selected exam and subject, so it was not added again.',
            ]);
        }

        return $data;
    }

    protected function syncOptions(Question $question, array $data): void
    {
        $optionKeys = ['A', 'B', 'C', 'D'];
        if (filled($data['option_e'] ?? null)) {
            $optionKeys[] = 'E';
        }

        foreach ($optionKeys as $key) {
            $question->options()->create([
                'option_key' => $key,
                'option_text' => $data['option_'.strtolower($key)],
                'is_correct' => $data['correct_option'] === $key,
            ]);
        }
    }

    protected function exportRow(Question $question): array
    {
        return [
            $question->id,
            $question->question_text,
            $question->exam?->name,
            $question->subject?->name,
            $question->topic?->name,
            ucfirst((string) $question->difficulty),
            $question->is_active ? 'Active' : 'Inactive',
            $question->usage_count,
            $question->attempt_count,
            $question->accuracy_pct ?? 'N/A',
        ];
    }
}
