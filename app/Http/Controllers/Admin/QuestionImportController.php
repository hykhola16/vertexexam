<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\QuestionImportBatch;
use App\Models\Subject;
use App\Services\QuestionBulkImportService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class QuestionImportController extends Controller
{
    public function __construct(
        protected QuestionBulkImportService $importService
    ) {
    }

    public function index(Request $request): View
    {
        $exams = Exam::query()->orderBy('name')->get();
        $selectedExam = null;
        $selectedSubject = null;

        if ($request->filled('exam_id')) {
            $selectedExam = $exams->firstWhere('id', $request->integer('exam_id'));
        }

        if (! $selectedExam && $exams->isNotEmpty()) {
            $selectedExam = $exams->first();
        }

        if ($selectedExam && $request->filled('subject_id')) {
            $selectedSubject = Subject::query()
                ->where('exam_id', $selectedExam->id)
                ->find($request->integer('subject_id'));
        }

        $previewBatch = null;
        if ($request->filled('batch')) {
            $previewBatch = QuestionImportBatch::query()
                ->with(['exam', 'subject', 'admin'])
                ->find($request->integer('batch'));
        }

        return view('admin.question-imports.index', [
            'exams' => $exams,
            'selectedExam' => $selectedExam,
            'selectedSubject' => $selectedSubject,
            'subjects' => Subject::query()
                ->when($selectedExam, fn ($query) => $query->where('exam_id', $selectedExam->id))
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'previewBatch' => $previewBatch,
            'recentImports' => QuestionImportBatch::query()
                ->with(['exam', 'subject', 'admin'])
                ->latest()
                ->limit(5)
                ->get(),
            'jsonExample' => $this->jsonExample(),
            'csvExample' => 'exam,subject,topic,sub_topic,tags,question,option_a,option_b,option_c,option_d,option_e,answer_key,difficulty,explanation',
        ]);
    }

    public function preview(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'source_name' => ['nullable', 'string', 'max:120'],
            'exam_id' => ['nullable', 'exists:exams,id'],
            'subject_id' => ['nullable', 'exists:subjects,id'],
            'payload_text' => ['nullable', 'string'],
            'payload_file' => ['nullable', 'file', 'mimes:json,csv,xlsx'],
        ]);

        if (blank($data['payload_text'] ?? null) && ! $request->hasFile('payload_file')) {
            return back()
                ->withErrors(['payload_text' => 'Paste JSON/CSV payload or upload a JSON, CSV, or Excel file before previewing.'])
                ->withInput();
        }

        try {
            $batch = $this->importService->preview(
                admin: $request->user(),
                data: $data,
                file: $request->file('payload_file')
            );
        } catch (RuntimeException $exception) {
            return back()
                ->withErrors(['payload_text' => $exception->getMessage()])
                ->withInput();
        }

        return redirect()
            ->route('admin.question-imports.index', [
                'batch' => $batch->id,
                'exam_id' => $data['exam_id'] ?? null,
                'subject_id' => $data['subject_id'] ?? null,
            ])
            ->with('status', 'Import preview ready. Review summary and then commit the valid rows.');
    }

    public function commit(QuestionImportBatch $questionImportBatch): RedirectResponse
    {
        if ($questionImportBatch->status !== 'previewed') {
            return redirect()
                ->route('admin.question-imports.index', ['batch' => $questionImportBatch->id])
                ->withErrors(['payload_text' => 'This import batch is no longer in preview mode.']);
        }

        $batch = $this->importService->importPreviewBatch($questionImportBatch);

        return redirect()
            ->route('admin.question-imports.index', [
                'batch' => $batch->id,
                'exam_id' => $batch->exam_id,
                'subject_id' => $batch->subject_id,
            ])
            ->with('status', 'Bulk import completed. Review the summary card for imported and failed rows.');
    }

    protected function jsonExample(): string
    {
        return <<<'JSON'
{
  "questions": [
    {
      "exam": "HSSC CET Group D",
      "subject": "Mathematics",
      "topic": "Speed & Distance",
      "sub_topic": "Trains",
      "tags": ["timed", "concept"],
      "question": "A train covers 120 km in 2 hours. What is the speed?",
      "options": ["40 km/h", "50 km/h", "60 km/h", "70 km/h", "80 km/h"],
      "answer_key": "C",
      "difficulty": "easy",
      "explanation": "Speed = distance / time, so 120 / 2 = 60 km/h."
    }
  ]
}
JSON;
    }
}
