<?php

namespace App\Http\Controllers\Admin;

use App\Jobs\ProcessAiQuestionGenerationJob;
use App\Http\Controllers\Controller;
use App\Models\AiGeneratedQuestion;
use App\Models\AiQuestionJob;
use App\Models\AiQuestionJobCategory;
use App\Models\TaxonomyExam;
use App\Services\AiQuestionWorkflowService;
use App\Services\PlatformSettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use ZipArchive;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AiQuestionWorkspaceController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'exam_id' => ['nullable', 'integer', 'exists:taxonomy_exams,id'],
            'status' => ['nullable', 'string', 'max:40'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $jobs = AiQuestionJob::query()
            ->with(['exam', 'creator'])
            ->when($filters['exam_id'] ?? null, fn ($query, $examId) => $query->where('taxonomy_exam_id', $examId))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%'.$search.'%';

                $query->where(function ($jobQuery) use ($like) {
                    $jobQuery
                        ->where('job_name', 'like', $like)
                        ->orWhereHas('exam', fn ($examQuery) => $examQuery->where('name', 'like', $like));
                });
            })
            ->latest('id')
            ->paginate(12)
            ->appends($request->except('page'));

        return view('admin.ai-questions-index', [
            'jobs' => $jobs,
            'filters' => $filters,
            'exams' => TaxonomyExam::query()->orderBy('name')->get(),
            'statusOptions' => [
                'planned' => 'Planned',
                'running' => 'Running',
                'paused' => 'Paused',
                'generated' => 'Generated',
                'review_needed' => 'Review Needed',
                'ready_for_import' => 'Ready For Import',
                'imported' => 'Imported',
            ],
        ]);
    }

    public function create(Request $request, PlatformSettingsService $platformSettings): View
    {
        $examId = $request->integer('exam_id') ?: null;
        $selectedExam = $examId
            ? TaxonomyExam::query()->with(['subjects' => fn ($query) => $query->where('is_active', true)->orderBy('name')])->find($examId)
            : null;

        return view('admin.ai-questions-create', [
            'exams' => TaxonomyExam::query()->where('is_active', true)->orderBy('name')->get(),
            'selectedExam' => $selectedExam,
            'aiQuestionSettings' => $platformSettings->section('ai_questions'),
        ]);
    }

    public function store(Request $request, AiQuestionWorkflowService $workflowService): RedirectResponse
    {
        $data = $request->validate([
            'job_name' => ['required', 'string', 'max:255'],
            'taxonomy_exam_id' => ['required', 'integer', 'exists:taxonomy_exams,id'],
            'language_mode' => ['required', Rule::in(['bilingual', 'english', 'hindi'])],
            'ground_search' => ['nullable', 'boolean'],
            'explanation_mode' => ['required', Rule::in(['required', 'optional'])],
            'options_count' => ['required', 'integer', Rule::in([4])],
            'batch_size' => ['required', 'integer', 'min:1', 'max:20'],
            'cooldown_seconds' => ['required', 'integer', 'min:0', 'max:600'],
            'subject_plans' => ['required', 'array'],
            'subject_plans.*.taxonomy_subject_id' => ['required', 'integer', 'exists:taxonomy_subjects,id'],
            'subject_plans.*.enabled' => ['nullable', 'boolean'],
            'subject_plans.*.target_questions' => ['nullable', 'integer', 'min:1', 'max:50000'],
            'subject_plans.*.rule_text' => ['nullable', 'string'],
        ]);

        $groundSearch = $request->has('ground_search') ? $request->boolean('ground_search') : true;

        $job = $workflowService->createJob([
            ...$data,
            'ground_search' => $groundSearch,
            'subject_plans' => $data['subject_plans'],
        ], $request->user()?->id);

        ProcessAiQuestionGenerationJob::dispatch($job->id)
            ->onQueue('ai-questions');

        return redirect()
            ->route('admin.ai-questions.show', ['aiQuestionJob' => $job->id])
            ->with('status', 'AI Questions job created and queued for automatic generation.');
    }

    public function show(AiQuestionJob $aiQuestionJob, Request $request): View
    {
        $filters = $request->validate([
            'subject_id' => ['nullable', 'integer'],
            'category_job_id' => ['nullable', 'integer'],
            'question_status' => ['nullable', 'string', 'max:40'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $aiQuestionJob->load([
            'exam',
            'creator',
            'subjects.subject',
            'subjects.categories.masterTopic',
            'subjects.categories.categoryTopic',
        ]);

        $selectedCategory = $aiQuestionJob->categories()
            ->with(['jobSubject.subject', 'masterTopic', 'categoryTopic'])
            ->when($filters['subject_id'] ?? null, fn ($query, $subjectId) => $query->whereHas('jobSubject', fn ($subjectQuery) => $subjectQuery->where('taxonomy_subject_id', $subjectId)))
            ->when($filters['category_job_id'] ?? null, fn ($query, $categoryJobId) => $query->where('ai_question_job_categories.id', $categoryJobId))
            ->orderBy('ai_question_job_subject_id')
            ->orderBy('sort_order')
            ->first();

        $questionStatus = $filters['question_status'] ?? 'all';
        $selectedCategoryQuestions = $selectedCategory
            ? $selectedCategory->questions()
                ->reorder('row_number')
                ->when($questionStatus !== 'all', fn ($query) => $query->where('status', $questionStatus))
                ->when($filters['search'] ?? null, function ($query, $search) {
                    $like = '%'.$search.'%';

                    $query->where(function ($questionQuery) use ($search, $like) {
                        $questionQuery
                            ->where('id', $search)
                            ->orWhere('question_text_en', 'like', $like)
                            ->orWhere('question_text_hi', 'like', $like)
                            ->orWhere('tag', 'like', $like);
                    });
                })
                ->orderBy('row_number')
                ->paginate(10)
                ->appends($request->except('page'))
            : null;

        $recentBatches = $aiQuestionJob->batches()
            ->with(['jobSubject.subject', 'masterTopic', 'categoryTopic'])
            ->latest('id')
            ->limit(12)
            ->get();

        return view('admin.ai-questions-show', [
            'job' => $aiQuestionJob,
            'selectedCategory' => $selectedCategory,
            'selectedCategoryQuestions' => $selectedCategoryQuestions,
            'recentBatches' => $recentBatches,
            'filters' => $filters,
            'questionStatusOptions' => [
                'all' => 'All',
                'generated' => 'Generated',
                'flagged' => 'Flagged',
                'approved' => 'Approved',
                'imported' => 'Imported',
            ],
        ]);
    }

    public function updateCategory(
        Request $request,
        AiQuestionJob $aiQuestionJob,
        AiQuestionJobCategory $aiQuestionJobCategory,
        AiQuestionWorkflowService $workflowService
    ): RedirectResponse {
        $data = $request->validate([
            'category_rule_text' => ['required', 'string'],
        ]);

        $workflowService->updateCategoryRule($aiQuestionJob, $aiQuestionJobCategory, $data['category_rule_text']);

        return back()->with('status', 'AI category rule updated.');
    }

    public function storeManualBatch(
        Request $request,
        AiQuestionJob $aiQuestionJob,
        AiQuestionJobCategory $aiQuestionJobCategory,
        AiQuestionWorkflowService $workflowService
    ): RedirectResponse {
        $data = $request->validate([
            'json_payload' => ['required', 'string'],
        ]);

        $workflowService->storeManualBatch($aiQuestionJob, $aiQuestionJobCategory, $data['json_payload']);

        return redirect()
            ->route('admin.ai-questions.show', [
                'aiQuestionJob' => $aiQuestionJob->id,
                'category_job_id' => $aiQuestionJobCategory->id,
            ])
            ->with('status', 'Manual AI question batch saved for review.');
    }

    public function runNextBatch(AiQuestionJob $aiQuestionJob, AiQuestionWorkflowService $workflowService): RedirectResponse
    {
        $batch = $workflowService->runNextBatch($aiQuestionJob);

        $freshJob = $aiQuestionJob->fresh(['exam', 'subjects.subject', 'subjects.categories.categoryTopic', 'subjects.categories.masterTopic']);
        if ($freshJob && $workflowService->hasPendingGeneration($freshJob)) {
            ProcessAiQuestionGenerationJob::dispatch($freshJob->id)
                ->onQueue('ai-questions')
                ->delay(now()->addSeconds(max($workflowService->nextGenerationDelaySeconds($freshJob), 0)));
        }

        return redirect()
            ->route('admin.ai-questions.show', [
                'aiQuestionJob' => $aiQuestionJob->id,
                'category_job_id' => $batch->ai_question_job_category_id,
            ])
            ->with('status', 'Next AI generation batch completed for review.');
    }

    public function pause(AiQuestionJob $aiQuestionJob, AiQuestionWorkflowService $workflowService): RedirectResponse
    {
        $pausedJob = $workflowService->pauseJob($aiQuestionJob);

        return redirect()
            ->route('admin.ai-questions.show', ['aiQuestionJob' => $pausedJob->id])
            ->with('status', 'AI Questions job paused.');
    }

    public function resume(AiQuestionJob $aiQuestionJob, AiQuestionWorkflowService $workflowService): RedirectResponse
    {
        $resumedJob = $workflowService->resumeJob($aiQuestionJob);

        $freshJob = $resumedJob->fresh(['exam', 'subjects.subject', 'subjects.categories.categoryTopic', 'subjects.categories.masterTopic']);
        if ($freshJob && $workflowService->hasPendingGeneration($freshJob)) {
            ProcessAiQuestionGenerationJob::dispatch($freshJob->id)
                ->onQueue('ai-questions')
                ->delay(now()->addSeconds(max($workflowService->nextGenerationDelaySeconds($freshJob), 0)));
        }

        return redirect()
            ->route('admin.ai-questions.show', ['aiQuestionJob' => $resumedJob->id])
            ->with('status', 'AI Questions job resumed.');
    }

    public function destroy(AiQuestionJob $aiQuestionJob): RedirectResponse
    {
        $jobName = $aiQuestionJob->job_name;
        $aiQuestionJob->delete();

        return redirect()
            ->route('admin.ai-questions.index')
            ->with('status', 'AI Questions job "'.$jobName.'" deleted.');
    }

    public function updateQuestion(
        Request $request,
        AiQuestionJob $aiQuestionJob,
        AiGeneratedQuestion $aiGeneratedQuestion,
        AiQuestionWorkflowService $workflowService
    ): RedirectResponse {
        $data = $request->validate([
            'question_text_en' => ['nullable', 'string'],
            'question_text_hi' => ['nullable', 'string'],
            'option_a_en' => ['nullable', 'string'],
            'option_b_en' => ['nullable', 'string'],
            'option_c_en' => ['nullable', 'string'],
            'option_d_en' => ['nullable', 'string'],
            'option_a_hi' => ['nullable', 'string'],
            'option_b_hi' => ['nullable', 'string'],
            'option_c_hi' => ['nullable', 'string'],
            'option_d_hi' => ['nullable', 'string'],
            'correct_option' => ['nullable', 'string', 'max:5'],
            'explanation_en' => ['nullable', 'string'],
            'explanation_hi' => ['nullable', 'string'],
            'difficulty' => ['nullable', 'string', 'max:40'],
            'source_name' => ['nullable', 'string', 'max:255'],
            'tag' => ['nullable', 'string', 'max:255'],
            'review_notes' => ['nullable', 'string'],
        ]);

        $workflowService->updateQuestion($aiQuestionJob, $aiGeneratedQuestion, $data, $request->user()?->id);

        return back()->with('status', 'AI-generated question updated.');
    }

    public function approveQuestion(
        Request $request,
        AiQuestionJob $aiQuestionJob,
        AiGeneratedQuestion $aiGeneratedQuestion,
        AiQuestionWorkflowService $workflowService
    ): RedirectResponse {
        $data = $request->validate([
            'review_notes' => ['nullable', 'string'],
        ]);

        $workflowService->approveQuestion($aiQuestionJob, $aiGeneratedQuestion, $request->user()?->id, $data['review_notes'] ?? null);

        return back()->with('status', 'AI-generated question approved.');
    }

    public function flagQuestion(
        Request $request,
        AiQuestionJob $aiQuestionJob,
        AiGeneratedQuestion $aiGeneratedQuestion,
        AiQuestionWorkflowService $workflowService
    ): RedirectResponse {
        $data = $request->validate([
            'review_notes' => ['nullable', 'string'],
        ]);

        $workflowService->flagQuestion($aiQuestionJob, $aiGeneratedQuestion, $data['review_notes'] ?? null);

        return back()->with('status', 'AI-generated question flagged for review.');
    }

    public function approveReadyCategory(
        AiQuestionJob $aiQuestionJob,
        AiQuestionJobCategory $aiQuestionJobCategory,
        AiQuestionWorkflowService $workflowService,
        Request $request
    ): RedirectResponse {
        $approvedCount = $workflowService->approveReadyCategory($aiQuestionJob, $aiQuestionJobCategory, $request->user()?->id);

        return back()->with('status', $approvedCount.' AI-generated questions approved in this category.');
    }

    public function importApproved(AiQuestionJob $aiQuestionJob, AiQuestionWorkflowService $workflowService): RedirectResponse
    {
        $summary = $workflowService->importApprovedQuestions($aiQuestionJob);

        return back()->with(
            'status',
            'AI Questions import finished. Imported: '.$summary['imported'].', skipped: '.$summary['skipped'].', errors: '.$summary['errors'].'.'
        );
    }

    public function export(AiQuestionJob $aiQuestionJob, Request $request, string $format = 'xlsx'): StreamedResponse|JsonResponse
    {
        return $this->exportQuestions($aiQuestionJob, $request, $format, 'clean');
    }

    public function exportReview(AiQuestionJob $aiQuestionJob, Request $request, string $format = 'xlsx'): StreamedResponse|JsonResponse
    {
        return $this->exportQuestions($aiQuestionJob, $request, $format, 'review');
    }

    protected function exportQuestions(AiQuestionJob $aiQuestionJob, Request $request, string $format, string $scope): StreamedResponse|JsonResponse
    {
        $filters = $request->validate([
            'subject_id' => ['nullable', 'integer'],
            'category_job_id' => ['nullable', 'integer'],
            'question_status' => ['nullable', 'string', 'max:40'],
        ]);

        $questions = AiGeneratedQuestion::query()
            ->with(['exam', 'subject', 'masterTopic', 'categoryTopic', 'batch'])
            ->where('ai_question_job_id', $aiQuestionJob->id)
            ->when(
                $scope === 'review',
                fn ($query) => $query->where('status', 'flagged'),
                fn ($query) => $query->whereIn('status', ['generated', 'approved', 'imported'])
            )
            ->when($filters['subject_id'] ?? null, fn ($query, $subjectId) => $query->where('taxonomy_subject_id', $subjectId))
            ->when($filters['category_job_id'] ?? null, fn ($query, $categoryJobId) => $query->where('ai_question_job_category_id', $categoryJobId))
            ->when(
                ($filters['question_status'] ?? 'all') !== 'all',
                fn ($query) => $query->where('status', $filters['question_status'])
            )
            ->orderBy('taxonomy_subject_id')
            ->orderBy('taxonomy_master_topic_id')
            ->orderBy('taxonomy_category_topic_id')
            ->orderBy('row_number')
            ->get();

        $rows = $questions->map(function (AiGeneratedQuestion $question) use ($aiQuestionJob, $scope) {
            $exam = $question->exam;
            $subject = $question->subject;
            $masterTopic = $question->masterTopic;
            $categoryTopic = $question->categoryTopic;
            $reviewFlags = collect((array) ($question->validation_flags ?? []))
                ->filter()
                ->values()
                ->all();
            $reviewReason = $reviewFlags !== [] ? implode(' | ', $reviewFlags) : '';

            $row = [
                'question_uid' => (string) ($question->question_uid ?? ''),
                'exam' => (string) ($exam?->name ?? $aiQuestionJob->exam?->name ?? ''),
                'exam_slug' => (string) ($exam?->slug ?? $aiQuestionJob->exam?->slug ?? ''),
                'subject' => (string) ($subject?->name ?? ''),
                'subject_slug' => (string) ($subject?->slug ?? ''),
                'master_topic' => (string) ($masterTopic?->name ?? ''),
                'master_topic_slug' => (string) ($masterTopic?->slug ?? ''),
                'category_topic' => (string) ($categoryTopic?->name ?? ''),
                'category_slug' => (string) ($categoryTopic?->slug ?? ''),
                'question_text_en' => $question->question_text_en,
                'question_text_hi' => $question->question_text_hi,
                'option_a_en' => $question->option_a_en,
                'option_b_en' => $question->option_b_en,
                'option_c_en' => $question->option_c_en,
                'option_d_en' => $question->option_d_en,
                'option_e_en' => '',
                'option_a_hi' => $question->option_a_hi,
                'option_b_hi' => $question->option_b_hi,
                'option_c_hi' => $question->option_c_hi,
                'option_d_hi' => $question->option_d_hi,
                'option_e_hi' => '',
                'correct_option' => $question->correct_option,
                'explanation_en' => $question->explanation_en,
                'explanation_hi' => $question->explanation_hi,
                'difficulty' => $question->difficulty,
                'source' => $question->source_name,
                'tag' => $question->tag,
                'is_active' => $question->is_active ? 'true' : 'false',
            ];

            if ($scope === 'review') {
                $row['row_number'] = (string) $question->row_number;
                $row['batch_number'] = (string) ($question->batch?->batch_number ?? '');
                $row['status'] = $question->status;
                $row['validation_flags'] = $reviewReason;
                $row['review_notes'] = (string) ($question->review_notes ?? '');
            }

            return $row;
        })->values();

        $headers = array_keys($rows->first() ?? [
            'question_uid' => '',
            'exam' => '',
            'exam_slug' => '',
            'subject' => '',
            'subject_slug' => '',
            'master_topic' => '',
            'master_topic_slug' => '',
            'category_topic' => '',
            'category_slug' => '',
            'question_text_en' => '',
            'question_text_hi' => '',
            'option_a_en' => '',
            'option_b_en' => '',
            'option_c_en' => '',
            'option_d_en' => '',
            'option_e_en' => '',
            'option_a_hi' => '',
            'option_b_hi' => '',
            'option_c_hi' => '',
            'option_d_hi' => '',
            'option_e_hi' => '',
            'correct_option' => '',
            'explanation_en' => '',
            'explanation_hi' => '',
            'difficulty' => '',
            'source' => '',
            'tag' => '',
            'is_active' => '',
        ]);

        if ($scope === 'review') {
            $headers = array_keys($rows->first() ?? [
                'question_uid' => '',
                'exam' => '',
                'exam_slug' => '',
                'subject' => '',
                'subject_slug' => '',
                'master_topic' => '',
                'master_topic_slug' => '',
                'category_topic' => '',
                'category_slug' => '',
                'row_number' => '',
                'batch_number' => '',
                'status' => '',
                'validation_flags' => '',
                'review_notes' => '',
                'question_text_en' => '',
                'question_text_hi' => '',
                'option_a_en' => '',
                'option_b_en' => '',
                'option_c_en' => '',
                'option_d_en' => '',
                'option_e_en' => '',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'option_e_hi' => '',
                'correct_option' => '',
                'explanation_en' => '',
                'explanation_hi' => '',
                'difficulty' => '',
                'source' => '',
                'tag' => '',
                'is_active' => '',
            ]);
        }

        $normalizedFormat = Str::lower($format);
        $filenameBase = 'ai-questions-job-'.$aiQuestionJob->id.($scope === 'review' ? '-review' : '');

        return match ($normalizedFormat) {
            'json' => response()->json([
                'job' => $aiQuestionJob->only(['id', 'job_name', 'status']),
                'rows' => $rows,
            ]),
            'xls', 'xlsx' => $this->streamXlsxDownload($filenameBase.'.xlsx', $headers, $rows),
            default => $this->streamXlsxDownload($filenameBase.'.xlsx', $headers, $rows),
        };
    }

    /**
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<string, mixed>>  $rows
     */
    protected function streamXlsxDownload(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $tmpFile = tempnam(sys_get_temp_dir(), 'ai-questions-xlsx-');
            if ($tmpFile === false) {
                throw new \RuntimeException('Unable to create temporary export file.');
            }

            $zip = new ZipArchive();
            if ($zip->open($tmpFile, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
                @unlink($tmpFile);

                throw new \RuntimeException('Unable to create XLSX archive.');
            }

            $zip->addFromString('[Content_Types].xml', $this->xlsxContentTypesXml());
            $zip->addFromString('_rels/.rels', $this->xlsxRootRelsXml());
            $zip->addFromString('docProps/app.xml', $this->xlsxAppXml());
            $zip->addFromString('docProps/core.xml', $this->xlsxCoreXml());
            $zip->addFromString('xl/workbook.xml', $this->xlsxWorkbookXml());
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->xlsxWorkbookRelsXml());
            $zip->addFromString('xl/styles.xml', $this->xlsxStylesXml());
            $zip->addFromString('xl/worksheets/sheet1.xml', $this->xlsxSheetXml($headers, $rows));
            $zip->close();

            readfile($tmpFile);
            @unlink($tmpFile);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<string, mixed>>  $rows
     */
    protected function xlsxSheetXml(array $headers, iterable $rows): string
    {
        $sheetRows = [];
        $sheetRows[] = $this->xlsxRowXml(1, $headers);

        $rowNumber = 2;
        foreach ($rows as $row) {
            $sheetRows[] = $this->xlsxRowXml($rowNumber, array_map(
                fn (string $header) => (string) Arr::get($row, $header, ''),
                $headers
            ));
            $rowNumber++;
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetData>'.implode('', $sheetRows).'</sheetData>'
            .'<autoFilter ref="A1:'.$this->xlsxCellReference(count($headers), max($rowNumber - 1, 1)).'"/>'
            .'</worksheet>';
    }

    /**
     * @param  array<int, string>  $values
     */
    protected function xlsxRowXml(int $rowNumber, array $values): string
    {
        $cells = [];
        foreach ($values as $columnIndex => $value) {
            $cells[] = $this->xlsxCellXml($columnIndex + 1, $rowNumber, $value);
        }

        return '<row r="'.$rowNumber.'">'.implode('', $cells).'</row>';
    }

    protected function xlsxCellXml(int $columnIndex, int $rowNumber, string $value): string
    {
        $reference = $this->xlsxCellReference($columnIndex, $rowNumber);
        $escaped = $this->xlsxEscape($value);

        return '<c r="'.$reference.'" t="inlineStr"><is><t xml:space="preserve">'.$escaped.'</t></is></c>';
    }

    protected function xlsxCellReference(int $columnIndex, int $rowNumber): string
    {
        $column = '';
        while ($columnIndex > 0) {
            $remainder = ($columnIndex - 1) % 26;
            $column = chr(65 + $remainder).$column;
            $columnIndex = intdiv($columnIndex - 1, 26);
        }

        return $column.$rowNumber;
    }

    protected function xlsxEscape(string $value): string
    {
        $value = preg_replace('/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F]/u', '', $value) ?? $value;

        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    protected function xlsxContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            .'</Types>';
    }

    protected function xlsxRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            .'</Relationships>';
    }

    protected function xlsxWorkbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="AI Questions" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    protected function xlsxWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    protected function xlsxStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
            .'</styleSheet>';
    }

    protected function xlsxAppXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            .'<Application>VertexExam</Application>'
            .'</Properties>';
    }

    protected function xlsxCoreXml(): string
    {
        $created = now()->utc()->format('Y-m-d\TH:i:s\Z');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            .'xmlns:dc="http://purl.org/dc/elements/1.1/" '
            .'xmlns:dcterms="http://purl.org/dc/terms/" '
            .'xmlns:dcmitype="http://purl.org/dc/dcmitype/" '
            .'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:creator>VertexExam</dc:creator>'
            .'<cp:lastModifiedBy>VertexExam</cp:lastModifiedBy>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.$created.'</dcterms:created>'
            .'</cp:coreProperties>';
    }
}
