<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class ExamController extends Controller
{
    public function index(Request $request): View
    {
        $exams = Exam::query()
            ->withCount(['subjects', 'questions', 'mockTests', 'pricingPlans'])
            ->latest()
            ->get();

        $selectedExam = null;
        $selectedExamId = $request->integer('exam');

        if ($selectedExamId) {
            $selectedExam = Exam::query()
                ->with([
                    'subjects' => fn ($query) => $query->withCount(['topics', 'questions'])->orderBy('sort_order')->orderBy('name'),
                ])
                ->withCount(['subjects', 'questions', 'mockTests', 'pricingPlans'])
                ->find($selectedExamId);
        }

        if (! $selectedExam && $exams->isNotEmpty()) {
            $selectedExam = Exam::query()
                ->with([
                    'subjects' => fn ($query) => $query->withCount(['topics', 'questions'])->orderBy('sort_order')->orderBy('name'),
                ])
                ->withCount(['subjects', 'questions', 'mockTests', 'pricingPlans'])
                ->find($exams->first()->id);
        }

        return view('admin.exams.index', [
            'exams' => $exams,
            'selectedExam' => $selectedExam,
            'iconOptions' => [
                'BookOpen' => 'General Book',
                'Brain' => 'Reasoning Brain',
                'Calculator' => 'Maths Calculator',
                'Map' => 'GK Map',
                'FlaskConical' => 'Science Flask',
                'Globe' => 'Awareness Globe',
                'BookText' => 'Language Book',
                'Target' => 'Target Focus',
                'Layers3' => 'Topic Layers',
                'History' => 'History Badge',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:exams,slug'],
            'code' => ['nullable', 'string', 'max:30', 'unique:exams,code'],
            'description' => ['nullable', 'string'],
            'theme_color' => ['nullable', 'string', 'max:20'],
            'accent_color' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'in:active,draft,archived'],
            'highlights' => ['nullable', 'string'],
            'question_option_count' => ['required', 'integer', 'in:4,5'],
        ]);

        $exam = Exam::create([
            'name' => $data['name'],
            'slug' => $data['slug'] ?: Str::slug($data['name']),
            'code' => $data['code'] ?: null,
            'description' => $data['description'] ?: null,
            'theme_color' => $data['theme_color'] ?: '#f97316',
            'accent_color' => $data['accent_color'] ?: '#22c55e',
            'status' => $data['status'] ?? 'active',
            'highlights' => $this->normalizeLines($data['highlights'] ?? null),
            'settings' => [
                'question_option_count' => (int) $data['question_option_count'],
            ],
        ]);

        return redirect()
            ->route('admin.exams.index', ['exam' => $exam->id])
            ->with('status', 'Exam created.');
    }

    public function update(Request $request, Exam $exam): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('exams', 'slug')->ignore($exam->id)],
            'code' => ['nullable', 'string', 'max:30', Rule::unique('exams', 'code')->ignore($exam->id)],
            'description' => ['nullable', 'string'],
            'status' => ['required', 'in:active,draft,archived'],
            'theme_color' => ['nullable', 'string', 'max:20'],
            'accent_color' => ['nullable', 'string', 'max:20'],
            'highlights' => ['nullable', 'string'],
            'question_option_count' => ['required', 'integer', 'in:4,5'],
        ]);

        $exam->update([
            'name' => $data['name'],
            'slug' => $data['slug'] ?: Str::slug($data['name']),
            'code' => $data['code'] ?: null,
            'description' => $data['description'] ?: null,
            'status' => $data['status'],
            'theme_color' => $data['theme_color'] ?: '#f97316',
            'accent_color' => $data['accent_color'] ?: '#22c55e',
            'highlights' => $this->normalizeLines($data['highlights'] ?? null),
            'settings' => array_merge($exam->settings ?? [], [
                'question_option_count' => (int) $data['question_option_count'],
            ]),
        ]);

        return redirect()
            ->route('admin.exams.index', ['exam' => $exam->id])
            ->with('status', 'Exam updated.');
    }

    public function destroy(Exam $exam): RedirectResponse
    {
        $exam->delete();

        return redirect()
            ->route('admin.exams.index')
            ->with('status', 'Exam removed.');
    }

    public function storeSubject(Request $request, Exam $exam): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:255'],
        ]);

        Subject::create([
            'exam_id' => $exam->id,
            'name' => $data['name'],
            'slug' => $this->uniqueSubjectSlug($exam, $data['slug'] ?: $data['name']),
            'icon' => $data['icon'] ?: 'BookOpen',
            'sort_order' => $data['sort_order'] ?? (($exam->subjects()->max('sort_order') ?? 0) + 1),
        ]);

        return redirect()
            ->route('admin.exams.index', ['exam' => $exam->id])
            ->with('status', 'Subject added.');
    }

    public function updateSubject(Request $request, Subject $subject): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:255'],
        ]);

        $subject->update([
            'name' => $data['name'],
            'slug' => $this->uniqueSubjectSlug($subject->exam, $data['slug'] ?: $data['name'], $subject->id),
            'icon' => $data['icon'] ?: 'BookOpen',
            'sort_order' => $data['sort_order'] ?? $subject->sort_order,
        ]);

        return redirect()
            ->route('admin.exams.index', ['exam' => $subject->exam_id])
            ->with('status', 'Subject updated.');
    }

    public function destroySubject(Subject $subject): RedirectResponse
    {
        $examId = $subject->exam_id;
        $subject->delete();

        return redirect()
            ->route('admin.exams.index', ['exam' => $examId])
            ->with('status', 'Subject removed.');
    }

    public function storeTopic(Request $request, Subject $subject): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'parent_id' => ['nullable', Rule::exists('topics', 'id')->where('subject_id', $subject->id)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:255'],
        ]);

        Topic::create([
            'subject_id' => $subject->id,
            'parent_id' => $data['parent_id'] ?: null,
            'name' => $data['name'],
            'slug' => $this->uniqueTopicSlug($subject, $data['slug'] ?: $data['name']),
            'sort_order' => $data['sort_order'] ?? (($subject->topics()->max('sort_order') ?? 0) + 1),
        ]);

        return redirect()
            ->route('admin.exams.index', ['exam' => $subject->exam_id])
            ->with('status', 'Topic added.');
    }

    public function updateTopic(Request $request, Topic $topic): RedirectResponse
    {
        $subject = $topic->subject;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'parent_id' => ['nullable', Rule::exists('topics', 'id')->where('subject_id', $subject->id), Rule::notIn([$topic->id])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:255'],
        ]);

        $topic->update([
            'name' => $data['name'],
            'slug' => $this->uniqueTopicSlug($subject, $data['slug'] ?: $data['name'], $topic->id),
            'parent_id' => $data['parent_id'] ?: null,
            'sort_order' => $data['sort_order'] ?? $topic->sort_order,
        ]);

        return redirect()
            ->route('admin.exams.index', ['exam' => $subject->exam_id])
            ->with('status', 'Topic updated.');
    }

    public function destroyTopic(Topic $topic): RedirectResponse
    {
        $examId = $topic->subject->exam_id;
        $topic->delete();

        return redirect()
            ->route('admin.exams.index', ['exam' => $examId])
            ->with('status', 'Topic removed.');
    }

    protected function normalizeLines(?string $value): array
    {
        return collect(preg_split('/\r\n|\r|\n/', (string) $value))
            ->map(fn ($line) => trim($line))
            ->filter()
            ->values()
            ->take(6)
            ->all();
    }

    protected function uniqueSubjectSlug(Exam $exam, string $base, ?int $ignoreId = null): string
    {
        $slug = Str::slug($base);
        $candidate = $slug;
        $index = 1;

        while (
            Subject::query()
                ->where('exam_id', $exam->id)
                ->where('slug', $candidate)
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $candidate = "{$slug}-{$index}";
            $index++;
        }

        return $candidate;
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
}
