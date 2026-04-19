<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class QuestionController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.questions.index', [
            'questions' => Question::query()
                ->with(['exam', 'subject', 'topic', 'options'])
                ->when($request->filled('exam_id'), fn ($query) => $query->where('exam_id', $request->integer('exam_id')))
                ->latest()
                ->paginate(20),
            'exams' => Exam::all(),
            'subjects' => Subject::all(),
            'topics' => Topic::all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'exam_id' => ['required', 'exists:exams,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'topic_id' => ['nullable', 'exists:topics,id'],
            'question_text' => ['required', 'string'],
            'difficulty' => ['required', 'string'],
            'language' => ['required', 'string'],
            'explanation' => ['nullable', 'string'],
            'option_a' => ['required', 'string'],
            'option_b' => ['required', 'string'],
            'option_c' => ['required', 'string'],
            'option_d' => ['required', 'string'],
            'correct_option' => ['required', 'in:A,B,C,D'],
            'is_pyq' => ['nullable', 'boolean'],
            'pyq_year' => ['nullable', 'integer'],
        ]);

        $question = Question::create([
            'exam_id' => $data['exam_id'],
            'subject_id' => $data['subject_id'],
            'topic_id' => $data['topic_id'] ?? null,
            'question_text' => $data['question_text'],
            'difficulty' => $data['difficulty'],
            'language' => $data['language'],
            'explanation' => $data['explanation'] ?? null,
            'is_pyq' => (bool) ($data['is_pyq'] ?? false),
            'pyq_year' => $data['pyq_year'] ?? null,
        ]);

        foreach (['A', 'B', 'C', 'D'] as $key) {
            $question->options()->create([
                'option_key' => $key,
                'option_text' => $data['option_'.strtolower($key)],
                'is_correct' => $data['correct_option'] === $key,
            ]);
        }

        return back()->with('status', 'Question created.');
    }
}
