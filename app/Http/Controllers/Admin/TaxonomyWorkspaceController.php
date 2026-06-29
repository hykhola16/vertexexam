<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TaxonomyCategoryTopic;
use App\Models\TaxonomyExam;
use App\Models\TaxonomyMasterTopic;
use App\Models\TaxonomyMock;
use App\Models\TaxonomyMockQuestion;
use App\Models\TaxonomyQuestion;
use App\Models\TaxonomySubject;
use App\Services\TaxonomyBulkQuestionImportService;
use App\Services\TaxonomyQuestionDiagramService;
use App\Services\TaxonomyMockBuilderService;
use App\Support\Mocks\MockExamRules;
use App\Support\PlanType;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;
use Throwable;

class TaxonomyWorkspaceController extends Controller
{
    public function dashboard(Request $request): View
    {
        $taxonomyCategories = TaxonomyCategoryTopic::query()
            ->select('taxonomy_category_topics.*')
            ->join('taxonomy_master_topics', 'taxonomy_master_topics.id', '=', 'taxonomy_category_topics.taxonomy_master_topic_id')
            ->join('taxonomy_subjects', 'taxonomy_subjects.id', '=', 'taxonomy_master_topics.taxonomy_subject_id')
            ->join('taxonomy_exams', 'taxonomy_exams.id', '=', 'taxonomy_subjects.taxonomy_exam_id')
            ->with('masterTopic.subject.exam')
            ->where('taxonomy_exams.slug', 'hssc-group-d')
            ->orderByRaw('LOWER(taxonomy_subjects.name)')
            ->orderByRaw('LOWER(taxonomy_master_topics.name)')
            ->orderBy('taxonomy_category_topics.sort_order')
            ->orderBy('taxonomy_category_topics.slug')
            ->paginate(20)
            ->appends($request->except('page'));

        return view('admin.taxonomy.dashboard', [
            'stats' => [
                'exams' => TaxonomyExam::query()->count(),
                'subjects' => TaxonomySubject::query()->count(),
                'master_topics' => TaxonomyMasterTopic::query()->count(),
                'category_topics' => TaxonomyCategoryTopic::query()->count(),
                'questions' => TaxonomyQuestion::query()->count(),
            ],
            'taxonomyCategories' => $taxonomyCategories,
        ]);
    }

    public function mocksIndex(): View
    {
        return view('admin.taxonomy.mocks', $this->mockBuilderData());
    }

    public function storeMock(Request $request, TaxonomyMockBuilderService $service): RedirectResponse
    {
        $data = $this->validateMockRequest($request);
        $mock = $service->create($data, $request->user()?->id);

        return redirect()
            ->route('admin.taxonomy.mocks.show', $mock)
            ->with('status', 'New V2 mock created from the taxonomy question bank.');
    }

    public function editMock(TaxonomyMock $taxonomyMock): View
    {
        if ((string) $taxonomyMock->mock_type === 'expert') {
            abort(404);
        }

        return view('admin.taxonomy.mocks', $this->mockBuilderData($taxonomyMock));
    }

    public function updateMock(Request $request, TaxonomyMock $taxonomyMock, TaxonomyMockBuilderService $service): RedirectResponse
    {
        if ((string) $taxonomyMock->mock_type === 'expert') {
            return redirect()
                ->route('admin.taxonomy.expert-mocks.index', ['edit' => $taxonomyMock->id])
                ->withErrors([
                    'mock' => 'Expert mock metadata is managed from the Expert Mock workspace.',
                ]);
        }

        $data = $this->validateMockRequest($request);
        $mock = $service->update($taxonomyMock, $data);

        return redirect()
            ->route('admin.taxonomy.mocks.show', $mock)
            ->with('status', 'V2 mock updated and question set regenerated from the taxonomy question bank.');
    }

    public function destroyMock(TaxonomyMock $taxonomyMock): RedirectResponse
    {
        $mockName = $taxonomyMock->name;
        $redirectRoute = (string) $taxonomyMock->mock_type === 'expert'
            ? 'admin.taxonomy.expert-mocks.index'
            : 'admin.taxonomy.mocks.registry';

        $taxonomyMock->delete();

        return redirect()
            ->route($redirectRoute)
            ->with('status', sprintf('Mock "%s" deleted successfully.', $mockName));
    }

    public function showMock(TaxonomyMock $taxonomyMock, Request $request): View
    {
        if ((string) $taxonomyMock->mock_type === 'expert') {
            return $this->showExpertMock($taxonomyMock, $request);
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'difficulty' => ['nullable', 'string', 'max:40'],
        ]);

        $mockQuestions = $taxonomyMock->mockQuestions()
            ->with('question.categoryTopic.masterTopic.subject.exam')
            ->when($filters['difficulty'] ?? null, fn ($query, $difficulty) => $query->whereHas('question', fn ($questionQuery) => $questionQuery->where('difficulty', $difficulty)))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%'.$search.'%';

                $query->whereHas('question', function ($questionQuery) use ($like, $search) {
                    $questionQuery
                        ->where('id', $search)
                        ->orWhere('question_uid', 'like', $like)
                        ->orWhere('question_text', 'like', $like)
                        ->orWhere('source_name', 'like', $like);
                });
            })
            ->paginate(20)
            ->appends($request->except('page'));

        return view('admin.taxonomy.mock-show', [
            'mock' => $taxonomyMock->load('exam', 'creator'),
            'mockQuestions' => $mockQuestions,
            'filters' => $filters,
            'previewBatch' => $this->resolveBulkQuestionPreview($request, $taxonomyMock),
            'mockImportDefaults' => $this->mockImportDefaults($taxonomyMock),
        ]);
    }

    public function mocksRegistry(Request $request): View
    {
        $filters = $request->validate([
            'type' => ['nullable', 'string', 'max:40'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $mocks = TaxonomyMock::query()
            ->with('exam', 'creator')
            ->withCount('mockQuestions')
            ->where('mock_type', '!=', 'expert')
            ->when(($filters['type'] ?? null) && ($filters['type'] !== 'all'), fn ($query) => $query->where('mock_type', $filters['type']))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%'.$search.'%';

                $query->where(function ($searchQuery) use ($like) {
                    $searchQuery
                        ->where('name', 'like', $like)
                        ->orWhere('slug', 'like', $like)
                        ->orWhere('comment', 'like', $like)
                        ->orWhereHas('exam', fn ($examQuery) => $examQuery->where('name', 'like', $like));
                });
            })
            ->latest('id')
            ->paginate(12)
            ->appends($request->except('page'));

        return view('admin.taxonomy.mocks-registry', [
            'mocks' => $mocks,
            'filters' => $filters,
            'mockTypes' => [
                ['value' => 'all', 'label' => 'All Types'],
                ['value' => 'full', 'label' => 'Full Mock'],
                ['value' => 'subject', 'label' => 'Subject Mock'],
                ['value' => 'topic', 'label' => 'Topic Mock'],
                ['value' => 'pyq', 'label' => 'PYQ Mock'],
            ],
        ]);
    }

    public function expertMocksIndex(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'edit' => ['nullable', 'integer'],
        ]);

        $exams = TaxonomyExam::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $expertMocks = TaxonomyMock::query()
            ->with('exam', 'creator')
            ->withCount('mockQuestions')
            ->where('mock_type', 'expert')
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%'.$search.'%';

                $query->where(function ($searchQuery) use ($like) {
                    $searchQuery
                        ->where('name', 'like', $like)
                        ->orWhere('slug', 'like', $like)
                        ->orWhere('comment', 'like', $like)
                        ->orWhereHas('exam', fn ($examQuery) => $examQuery->where('name', 'like', $like));
                });
            })
            ->latest('id')
            ->paginate(12)
            ->appends($request->except('page'));

        $editingMock = ($filters['edit'] ?? null)
            ? TaxonomyMock::query()
                ->where('mock_type', 'expert')
                ->with('exam')
                ->find((int) $filters['edit'])
            : null;

        return view('admin.taxonomy.expert-mocks', [
            'filters' => $filters,
            'exams' => $exams,
            'expertMocks' => $expertMocks,
            'editingMock' => $editingMock,
            'formDefaults' => $this->expertMockFormDefaults($editingMock),
        ]);
    }

    public function storeExpertMock(Request $request): RedirectResponse
    {
        $data = $this->validateExpertMockRequest($request);
        $exam = TaxonomyExam::query()->findOrFail((int) $data['taxonomy_exam_id']);
        $name = $data['name'] ?: $this->defaultExpertMockTitle($exam);

        $mock = TaxonomyMock::query()->create([
            'taxonomy_exam_id' => $exam->id,
            'created_by' => $request->user()?->id,
            'name' => $name,
            'slug' => $this->uniqueSlug(TaxonomyMock::class, $name),
            'mock_type' => 'expert',
            'total_questions' => 0,
            'duration_minutes' => (int) $data['duration_minutes'],
            'order_mode' => 'fixed',
            'comment' => $data['comment'],
            'builder_payload' => [
                'import_mode' => 'expert',
                'is_expert' => true,
                'question_ids' => [],
                'max_questions' => (int) $data['max_questions'],
                'student_view_mode' => (string) $data['student_view_mode'],
                'admin_active' => (bool) $data['admin_active'],
                'allowed_plan_types' => $data['allowed_plan_types'],
            ],
            'summary_payload' => [
                'is_pyq' => false,
                'is_expert' => true,
                'question_count' => 0,
                'max_questions' => (int) $data['max_questions'],
                'student_view_mode' => (string) $data['student_view_mode'],
                'admin_active' => (bool) $data['admin_active'],
                'allowed_plan_types' => $data['allowed_plan_types'],
                'mark_per_question' => (float) $data['mark_per_question'],
                'negative_mark_enabled' => (bool) $data['negative_mark_enabled'],
                'negative_mark' => (float) $data['negative_mark'],
                'unselected_penalty' => (float) $data['unselected_penalty'],
            ],
            'is_active' => false,
        ]);

        return redirect()
            ->route('admin.taxonomy.expert-mocks.show', $mock)
            ->with('status', 'Expert mock shell created. Ab isme JSON/XLSX upload ya JSON paste karke fixed-order questions add kar sakte ho.');
    }

    public function updateExpertMock(Request $request, TaxonomyMock $taxonomyMock): RedirectResponse
    {
        abort_unless((string) $taxonomyMock->mock_type === 'expert', 404);

        $data = $this->validateExpertMockRequest($request);
        $name = $data['name'] ?: $taxonomyMock->name;
        if ((int) $taxonomyMock->total_questions > (int) $data['max_questions']) {
            throw ValidationException::withMessages([
                'max_questions' => sprintf(
                    'Max Questions current uploaded questions (%d) se kam nahi ho sakta.',
                    (int) $taxonomyMock->total_questions
                ),
            ]);
        }

        $summaryPayload = array_merge((array) ($taxonomyMock->summary_payload ?? []), [
            'is_pyq' => false,
            'is_expert' => true,
            'max_questions' => (int) $data['max_questions'],
            'student_view_mode' => (string) $data['student_view_mode'],
            'admin_active' => (bool) $data['admin_active'],
            'allowed_plan_types' => $data['allowed_plan_types'],
            'mark_per_question' => (float) $data['mark_per_question'],
            'negative_mark_enabled' => (bool) $data['negative_mark_enabled'],
            'negative_mark' => (float) $data['negative_mark'],
            'unselected_penalty' => (float) $data['unselected_penalty'],
        ]);
        $builderPayload = array_merge((array) ($taxonomyMock->builder_payload ?? []), [
            'import_mode' => 'expert',
            'is_expert' => true,
            'max_questions' => (int) $data['max_questions'],
            'student_view_mode' => (string) $data['student_view_mode'],
            'admin_active' => (bool) $data['admin_active'],
            'allowed_plan_types' => $data['allowed_plan_types'],
        ]);

        $taxonomyMock->update([
            'taxonomy_exam_id' => (int) $data['taxonomy_exam_id'],
            'name' => $name,
            'slug' => $this->uniqueSlug(TaxonomyMock::class, $name, $taxonomyMock->id),
            'duration_minutes' => (int) $data['duration_minutes'],
            'comment' => $data['comment'],
            'builder_payload' => $builderPayload,
            'summary_payload' => $summaryPayload,
        ]);

        $this->syncExpertMockDefinition($taxonomyMock->fresh());

        return redirect()
            ->route('admin.taxonomy.expert-mocks.index', ['edit' => $taxonomyMock->id])
            ->with('status', 'Expert mock metadata updated.');
    }

    public function showExpertMock(TaxonomyMock $taxonomyMock, Request $request): View
    {
        abort_unless((string) $taxonomyMock->mock_type === 'expert', 404);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'difficulty' => ['nullable', 'string', 'max:40'],
        ]);

        $mockQuestions = $taxonomyMock->mockQuestions()
            ->with('question.categoryTopic.masterTopic.subject.exam')
            ->when($filters['difficulty'] ?? null, fn ($query, $difficulty) => $query->whereHas('question', fn ($questionQuery) => $questionQuery->where('difficulty', $difficulty)))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%'.$search.'%';

                $query->whereHas('question', function ($questionQuery) use ($like, $search) {
                    $questionQuery
                        ->where('id', $search)
                        ->orWhere('question_uid', 'like', $like)
                        ->orWhere('question_text', 'like', $like)
                        ->orWhere('source_name', 'like', $like);
                });
            })
            ->paginate(20)
            ->appends($request->except('page'));

        return view('admin.taxonomy.expert-mock-show', [
            'mock' => $taxonomyMock->load('exam', 'creator'),
            'mockQuestions' => $mockQuestions,
            'filters' => $filters,
            'previewBatch' => $this->resolveBulkQuestionPreview($request, $taxonomyMock),
            'mockImportDefaults' => $this->mockImportDefaults($taxonomyMock),
        ]);
    }

    public function destroyExpertMockQuestion(TaxonomyMock $taxonomyMock, TaxonomyMockQuestion $taxonomyMockQuestion): RedirectResponse
    {
        $this->ensureExpertMockQuestionBelongsToMock($taxonomyMock, $taxonomyMockQuestion);

        $taxonomyMockQuestion->delete();
        $this->syncExpertMockDefinition($taxonomyMock);

        return $this->redirectToMockDetail($taxonomyMock)
            ->with('status', 'Question removed from this expert mock and paper order refreshed.');
    }

    public function moveExpertMockQuestion(Request $request, TaxonomyMock $taxonomyMock, TaxonomyMockQuestion $taxonomyMockQuestion): RedirectResponse
    {
        $this->ensureExpertMockQuestionBelongsToMock($taxonomyMock, $taxonomyMockQuestion);

        $data = $request->validate([
            'direction' => ['required', Rule::in(['up', 'down'])],
        ]);

        $currentPosition = (int) $taxonomyMockQuestion->position;
        $targetPosition = $data['direction'] === 'up'
            ? max(1, $currentPosition - 1)
            : $currentPosition + 1;

        $swapCandidate = TaxonomyMockQuestion::query()
            ->where('taxonomy_mock_id', $taxonomyMock->id)
            ->where('position', $targetPosition)
            ->first();

        if (! $swapCandidate) {
            return $this->redirectToMockDetail($taxonomyMock)
                ->with('status', 'Question already at the edge of the paper order.');
        }

        DB::transaction(function () use ($taxonomyMockQuestion, $swapCandidate, $currentPosition, $targetPosition): void {
            $taxonomyMockQuestion->update(['position' => 0]);
            $swapCandidate->update(['position' => $currentPosition]);
            $taxonomyMockQuestion->update(['position' => $targetPosition]);
        });

        $this->syncExpertMockDefinition($taxonomyMock);

        return $this->redirectToMockDetail($taxonomyMock)
            ->with('status', 'Expert mock paper order updated.');
    }

    public function replaceExpertMockQuestion(Request $request, TaxonomyMock $taxonomyMock, TaxonomyMockQuestion $taxonomyMockQuestion): RedirectResponse
    {
        $this->ensureExpertMockQuestionBelongsToMock($taxonomyMock, $taxonomyMockQuestion);

        $data = $request->validate([
            'question_identifier' => ['required', 'string', 'max:255'],
        ]);

        $replacementQuestion = $this->resolveExpertMockReplacementQuestion(
            $taxonomyMock,
            (string) $data['question_identifier']
        );

        if (! $replacementQuestion) {
            return $this->redirectToMockDetail($taxonomyMock)
                ->withErrors([
                    'question_identifier' => 'Question ID ya question_uid isi exam ke active question bank me milna chahiye.',
                ]);
        }

        if ((int) $replacementQuestion->id === (int) $taxonomyMockQuestion->taxonomy_question_id) {
            return $this->redirectToMockDetail($taxonomyMock)
                ->with('status', 'Yahi question is slot par already linked hai.');
        }

        $existingLinkedRow = TaxonomyMockQuestion::query()
            ->where('taxonomy_mock_id', $taxonomyMock->id)
            ->where('taxonomy_question_id', $replacementQuestion->id)
            ->first();

        DB::transaction(function () use ($taxonomyMockQuestion, $existingLinkedRow, $replacementQuestion): void {
            if ($existingLinkedRow && (int) $existingLinkedRow->id !== (int) $taxonomyMockQuestion->id) {
                $currentPosition = (int) $taxonomyMockQuestion->position;
                $targetPosition = (int) $existingLinkedRow->position;

                $taxonomyMockQuestion->update(['position' => 0]);
                $existingLinkedRow->update(['position' => $currentPosition]);
                $taxonomyMockQuestion->update(['position' => $targetPosition]);

                return;
            }

            $taxonomyMockQuestion->update([
                'taxonomy_question_id' => $replacementQuestion->id,
                'selection_meta' => array_merge((array) ($taxonomyMockQuestion->selection_meta ?? []), [
                    'source_type' => 'expert_fixed',
                    'replaced_from_question_id' => (int) $taxonomyMockQuestion->taxonomy_question_id,
                    'replaced_at' => now()->toIso8601String(),
                ]),
            ]);
        });

        $this->syncExpertMockDefinition($taxonomyMock);

        $status = $existingLinkedRow && (int) $existingLinkedRow->id !== (int) $taxonomyMockQuestion->id
            ? 'Question already existed in this mock, so positions were swapped.'
            : 'Question replaced successfully in this expert mock slot.';

        return $this->redirectToMockDetail($taxonomyMock)->with('status', $status);
    }

    public function examsIndex(Request $request): View
    {
        $exams = TaxonomyExam::query()
            ->latest('id')
            ->paginate(20)
            ->appends($request->except(['page', 'edit']));
        $editingExam = $request->filled('edit')
            ? TaxonomyExam::query()->find($request->integer('edit'))
            : null;

        return view('admin.taxonomy.exams', [
            'exams' => $exams,
            'editingExam' => $editingExam,
        ]);
    }

    public function storeExam(Request $request): RedirectResponse
    {
        $data = $this->validateExam($request);

        $exam = TaxonomyExam::query()->create([
            'name' => $data['name'],
            'slug' => $this->uniqueSlug(TaxonomyExam::class, $data['slug'] ?: $data['name']),
            'description' => $data['description'] ?: null,
            'is_active' => $request->boolean('is_active'),
            'supports_optional_fifth_option' => $request->boolean('supports_optional_fifth_option'),
        ]);

        if ($exam->supports_optional_fifth_option) {
            $this->backfillOptionalFifthOptionForExam($exam);
        }

        return redirect()->route('admin.taxonomy.exams.index')->with('status', 'New taxonomy exam created.');
    }

    public function updateExam(Request $request, TaxonomyExam $taxonomyExam): RedirectResponse
    {
        $data = $this->validateExam($request, $taxonomyExam);
        $supportsOptionalFifthOption = $request->boolean('supports_optional_fifth_option');
        $slug = $this->uniqueSlug(TaxonomyExam::class, $data['slug'] ?: $data['name'], $taxonomyExam->id);

        $taxonomyExam->update([
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?: null,
            'is_active' => $request->boolean('is_active'),
            'supports_optional_fifth_option' => $supportsOptionalFifthOption,
        ]);

        if ($supportsOptionalFifthOption) {
            $this->backfillOptionalFifthOptionForExam($taxonomyExam->fresh());
        }

        return redirect()->route('admin.taxonomy.exams.index')->with('status', 'New taxonomy exam updated.');
    }

    public function destroyExam(TaxonomyExam $taxonomyExam): RedirectResponse
    {
        $taxonomyExam->delete();

        return redirect()->route('admin.taxonomy.exams.index')->with('status', 'New taxonomy exam removed.');
    }

    public function subjectsIndex(Request $request): View
    {
        $filters = $request->validate([
            'exam_id' => ['nullable', 'integer', 'exists:taxonomy_exams,id'],
            'edit' => ['nullable', 'integer'],
        ]);

        $exams = TaxonomyExam::query()->orderBy('name')->get();
        $subjects = TaxonomySubject::query()
            ->with('exam')
            ->when($filters['exam_id'] ?? null, fn ($query, $examId) => $query->where('taxonomy_exam_id', $examId))
            ->orderBy('taxonomy_exam_id')
            ->orderBy('name')
            ->paginate(20)
            ->appends($request->except(['page', 'edit']));

        $editingSubject = ($filters['edit'] ?? null)
            ? TaxonomySubject::query()->with('exam')->find((int) $filters['edit'])
            : null;

        return view('admin.taxonomy.subjects', [
            'filters' => $filters,
            'exams' => $exams,
            'subjects' => $subjects,
            'editingSubject' => $editingSubject,
        ]);
    }

    public function storeSubject(Request $request): RedirectResponse
    {
        $data = $this->validateSubject($request);

        TaxonomySubject::query()->create([
            'taxonomy_exam_id' => (int) $data['taxonomy_exam_id'],
            'name' => $data['name'],
            'slug' => $this->uniqueScopedSlug(
                TaxonomySubject::class,
                ['taxonomy_exam_id' => (int) $data['taxonomy_exam_id']],
                $data['slug'] ?: $data['name']
            ),
            'description' => $data['description'] ?: null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.taxonomy.subjects.index', ['exam_id' => $data['taxonomy_exam_id']])->with('status', 'New taxonomy subject created.');
    }

    public function updateSubject(Request $request, TaxonomySubject $taxonomySubject): RedirectResponse
    {
        $data = $this->validateSubject($request, $taxonomySubject);

        $taxonomySubject->update([
            'taxonomy_exam_id' => (int) $data['taxonomy_exam_id'],
            'name' => $data['name'],
            'slug' => $this->uniqueScopedSlug(
                TaxonomySubject::class,
                ['taxonomy_exam_id' => (int) $data['taxonomy_exam_id']],
                $data['slug'] ?: $data['name'],
                $taxonomySubject->id
            ),
            'description' => $data['description'] ?: null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.taxonomy.subjects.index', ['exam_id' => $data['taxonomy_exam_id']])->with('status', 'New taxonomy subject updated.');
    }

    public function destroySubject(TaxonomySubject $taxonomySubject): RedirectResponse
    {
        $examId = $taxonomySubject->taxonomy_exam_id;
        $taxonomySubject->delete();

        return redirect()->route('admin.taxonomy.subjects.index', ['exam_id' => $examId])->with('status', 'New taxonomy subject removed.');
    }

    public function masterTopicsIndex(Request $request): View
    {
        $filters = $request->validate([
            'exam_id' => ['nullable', 'integer', 'exists:taxonomy_exams,id'],
            'subject_id' => ['nullable', 'integer', 'exists:taxonomy_subjects,id'],
            'edit' => ['nullable', 'integer'],
        ]);

        $exams = TaxonomyExam::query()->orderBy('name')->get();
        $subjects = $this->subjectsForExam($filters['exam_id'] ?? null);
        $masterTopics = TaxonomyMasterTopic::query()
            ->with('subject.exam', 'categoryTopics')
            ->when($filters['subject_id'] ?? null, fn ($query, $subjectId) => $query->where('taxonomy_subject_id', $subjectId))
            ->when(
                ($filters['exam_id'] ?? null) && ! ($filters['subject_id'] ?? null),
                fn ($query) => $query->whereHas('subject', fn ($subjectQuery) => $subjectQuery->where('taxonomy_exam_id', $filters['exam_id']))
            )
            ->orderBy('taxonomy_subject_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(20)
            ->appends($request->except(['page', 'edit']));

        $editingMasterTopic = ($filters['edit'] ?? null)
            ? TaxonomyMasterTopic::query()->with('subject.exam')->find((int) $filters['edit'])
            : null;

        return view('admin.taxonomy.master-topics', [
            'filters' => $filters,
            'exams' => $exams,
            'subjects' => $subjects,
            'masterTopics' => $masterTopics,
            'editingMasterTopic' => $editingMasterTopic,
        ]);
    }

    public function storeMasterTopic(Request $request): RedirectResponse
    {
        $data = $this->validateMasterTopic($request);

        $masterTopic = TaxonomyMasterTopic::query()->create([
            'taxonomy_subject_id' => (int) $data['taxonomy_subject_id'],
            'name' => $data['name'],
            'slug' => $this->uniqueScopedSlug(
                TaxonomyMasterTopic::class,
                ['taxonomy_subject_id' => (int) $data['taxonomy_subject_id']],
                $data['slug'] ?: $data['name']
            ),
            'description' => $data['description'] ?: null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->ensureUcCategory($masterTopic);

        return redirect()->route('admin.taxonomy.master-topics.index', [
            'exam_id' => $masterTopic->subject?->taxonomy_exam_id,
            'subject_id' => $masterTopic->taxonomy_subject_id,
        ])->with('status', 'New taxonomy master topic created.');
    }

    public function updateMasterTopic(Request $request, TaxonomyMasterTopic $taxonomyMasterTopic): RedirectResponse
    {
        $data = $this->validateMasterTopic($request, $taxonomyMasterTopic);

        $taxonomyMasterTopic->update([
            'taxonomy_subject_id' => (int) $data['taxonomy_subject_id'],
            'name' => $data['name'],
            'slug' => $this->uniqueScopedSlug(
                TaxonomyMasterTopic::class,
                ['taxonomy_subject_id' => (int) $data['taxonomy_subject_id']],
                $data['slug'] ?: $data['name'],
                $taxonomyMasterTopic->id
            ),
            'description' => $data['description'] ?: null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->ensureUcCategory($taxonomyMasterTopic->fresh());

        return redirect()->route('admin.taxonomy.master-topics.index', [
            'exam_id' => $taxonomyMasterTopic->subject?->taxonomy_exam_id,
            'subject_id' => $taxonomyMasterTopic->taxonomy_subject_id,
        ])->with('status', 'New taxonomy master topic updated.');
    }

    public function destroyMasterTopic(TaxonomyMasterTopic $taxonomyMasterTopic): RedirectResponse
    {
        $subjectId = $taxonomyMasterTopic->taxonomy_subject_id;
        $examId = $taxonomyMasterTopic->subject?->taxonomy_exam_id;
        $taxonomyMasterTopic->delete();

        return redirect()->route('admin.taxonomy.master-topics.index', [
            'exam_id' => $examId,
            'subject_id' => $subjectId,
        ])->with('status', 'New taxonomy master topic removed.');
    }

    public function categoryTopicsIndex(Request $request): View
    {
        $filters = $request->validate([
            'exam_id' => ['nullable', 'integer', 'exists:taxonomy_exams,id'],
            'subject_id' => ['nullable', 'integer', 'exists:taxonomy_subjects,id'],
            'master_topic_id' => ['nullable', 'integer', 'exists:taxonomy_master_topics,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'edit' => ['nullable', 'integer'],
        ]);

        $exams = TaxonomyExam::query()->orderBy('name')->get();
        $subjects = $this->subjectsForExam($filters['exam_id'] ?? null);
        $masterTopics = $this->masterTopicsForSubject($filters['subject_id'] ?? null, $filters['exam_id'] ?? null);
        $allSubjectCategoryCounts = TaxonomyCategoryTopic::query()
            ->select('taxonomy_category_topics.*')
            ->join('taxonomy_master_topics', 'taxonomy_master_topics.id', '=', 'taxonomy_category_topics.taxonomy_master_topic_id')
            ->join('taxonomy_subjects', 'taxonomy_subjects.id', '=', 'taxonomy_master_topics.taxonomy_subject_id')
            ->join('taxonomy_exams', 'taxonomy_exams.id', '=', 'taxonomy_subjects.taxonomy_exam_id')
            ->with('masterTopic.subject.exam')
            ->when($filters['exam_id'] ?? null, fn ($query, $examId) => $query->where('taxonomy_exams.id', $examId))
            ->orderByRaw('LOWER(taxonomy_subjects.name)')
            ->orderByRaw('LOWER(taxonomy_master_topics.name)')
            ->orderBy('taxonomy_category_topics.sort_order')
            ->orderBy('taxonomy_category_topics.slug')
            ->get()
            ->groupBy(fn ($categoryTopic) => $categoryTopic->masterTopic?->subject?->name ?? 'Unknown')
            ->map(fn ($rows) => $rows->count())
            ->sortKeys();

        $categoryTopicsQuery = TaxonomyCategoryTopic::query()
            ->select('taxonomy_category_topics.*')
            ->join('taxonomy_master_topics', 'taxonomy_master_topics.id', '=', 'taxonomy_category_topics.taxonomy_master_topic_id')
            ->join('taxonomy_subjects', 'taxonomy_subjects.id', '=', 'taxonomy_master_topics.taxonomy_subject_id')
            ->join('taxonomy_exams', 'taxonomy_exams.id', '=', 'taxonomy_subjects.taxonomy_exam_id')
            ->with('masterTopic.subject.exam')
            ->when($filters['master_topic_id'] ?? null, fn ($query, $masterTopicId) => $query->where('taxonomy_category_topics.taxonomy_master_topic_id', $masterTopicId))
            ->when(
                ($filters['subject_id'] ?? null) && ! ($filters['master_topic_id'] ?? null),
                fn ($query) => $query->where('taxonomy_subjects.id', $filters['subject_id'])
            )
            ->when(
                ($filters['exam_id'] ?? null) && ! ($filters['subject_id'] ?? null),
                fn ($query) => $query->where('taxonomy_exams.id', $filters['exam_id'])
            )
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%'.$search.'%';

                $query->where(function ($searchQuery) use ($like) {
                    $searchQuery
                        ->where('taxonomy_category_topics.name', 'like', $like)
                        ->orWhere('taxonomy_category_topics.slug', 'like', $like)
                        ->orWhere('taxonomy_master_topics.name', 'like', $like)
                        ->orWhere('taxonomy_master_topics.slug', 'like', $like)
                        ->orWhere('taxonomy_subjects.name', 'like', $like)
                        ->orWhere('taxonomy_subjects.slug', 'like', $like);
                });
            })
            ->orderByRaw('LOWER(taxonomy_subjects.name)')
            ->orderByRaw('LOWER(taxonomy_master_topics.name)')
            ->orderBy('taxonomy_category_topics.sort_order')
            ->orderBy('taxonomy_category_topics.slug');
        $subjectCategoryCounts = (clone $categoryTopicsQuery)
            ->get()
            ->groupBy(fn ($categoryTopic) => $categoryTopic->masterTopic?->subject?->name ?? 'Unknown')
            ->map(fn ($rows) => $rows->count())
            ->sortKeys();
        $categoryTopics = $categoryTopicsQuery
            ->paginate(20)
            ->appends($request->except(['page', 'edit']));

        $editingCategoryTopic = ($filters['edit'] ?? null)
            ? TaxonomyCategoryTopic::query()->with('masterTopic.subject.exam')->find((int) $filters['edit'])
            : null;

        return view('admin.taxonomy.category-topics', [
            'filters' => $filters,
            'exams' => $exams,
            'subjects' => $subjects,
            'masterTopics' => $masterTopics,
            'categoryTopics' => $categoryTopics,
            'allSubjectCategoryCounts' => $allSubjectCategoryCounts,
            'subjectCategoryCounts' => $subjectCategoryCounts,
            'editingCategoryTopic' => $editingCategoryTopic,
        ]);
    }

    public function storeCategoryTopic(Request $request): RedirectResponse
    {
        $data = $this->validateCategoryTopic($request);
        $this->guardUcCategoryConflict(
            (int) $data['taxonomy_master_topic_id'],
            $request->boolean('is_uc', false)
        );

        TaxonomyCategoryTopic::query()->create([
            'taxonomy_master_topic_id' => (int) $data['taxonomy_master_topic_id'],
            'name' => $data['name'],
            'slug' => $this->uniqueScopedSlug(
                TaxonomyCategoryTopic::class,
                ['taxonomy_master_topic_id' => (int) $data['taxonomy_master_topic_id']],
                $data['slug'] ?: $data['name']
            ),
            'description' => $data['description'] ?: null,
            'pattern_description' => $data['pattern_description'] ?: null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_uc' => $request->boolean('is_uc', false),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.taxonomy.categories.index', [
            'master_topic_id' => $data['taxonomy_master_topic_id'],
        ])->with('status', 'New taxonomy category topic created.');
    }

    public function updateCategoryTopic(Request $request, TaxonomyCategoryTopic $taxonomyCategoryTopic): RedirectResponse
    {
        $data = $this->validateCategoryTopic($request, $taxonomyCategoryTopic);
        $this->guardUcCategoryConflict(
            (int) $data['taxonomy_master_topic_id'],
            $request->boolean('is_uc', false),
            $taxonomyCategoryTopic->id
        );

        $taxonomyCategoryTopic->update([
            'taxonomy_master_topic_id' => (int) $data['taxonomy_master_topic_id'],
            'name' => $data['name'],
            'slug' => $this->uniqueScopedSlug(
                TaxonomyCategoryTopic::class,
                ['taxonomy_master_topic_id' => (int) $data['taxonomy_master_topic_id']],
                $data['slug'] ?: $data['name'],
                $taxonomyCategoryTopic->id
            ),
            'description' => $data['description'] ?: null,
            'pattern_description' => $data['pattern_description'] ?: null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_uc' => $request->boolean('is_uc', false),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.taxonomy.categories.index', [
            'master_topic_id' => $taxonomyCategoryTopic->taxonomy_master_topic_id,
        ])->with('status', 'New taxonomy category topic updated.');
    }

    public function destroyCategoryTopic(TaxonomyCategoryTopic $taxonomyCategoryTopic): RedirectResponse
    {
        $masterTopicId = $taxonomyCategoryTopic->taxonomy_master_topic_id;
        $taxonomyCategoryTopic->delete();

        return redirect()->route('admin.taxonomy.categories.index', [
            'master_topic_id' => $masterTopicId,
        ])->with('status', 'New taxonomy category topic removed.');
    }

    public function questionsIndex(Request $request): View
    {
        $filters = $this->validateQuestionFilters($request);
        $questionScope = $filters['scope'] ?? 'bank';

        $exams = TaxonomyExam::query()->orderBy('name')->get();
        $subjects = $this->subjectsForExam($filters['exam_id'] ?? null);
        $masterTopics = $this->masterTopicsForSubject($filters['subject_id'] ?? null, $filters['exam_id'] ?? null);
        $categoryTopics = $this->categoryTopicsForMaster($filters['master_topic_id'] ?? null, $filters['subject_id'] ?? null, $filters['exam_id'] ?? null);
        $questions = $this->buildQuestionsQuery($filters)
            ->latest('id')
            ->paginate(20)
            ->appends($request->except(['page', 'edit']));

        $editingQuestion = $questionScope === 'bank' && ($filters['edit'] ?? null)
            ? TaxonomyQuestion::query()->with('categoryTopic.masterTopic.subject.exam')->find((int) $filters['edit'])
            : null;

        return view('admin.taxonomy.questions', [
            'filters' => $filters,
            'exams' => $exams,
            'subjects' => $subjects,
            'masterTopics' => $masterTopics,
            'categoryTopics' => $categoryTopics,
            'questions' => $questions,
            'editingQuestion' => $editingQuestion,
            'questionTypes' => $this->questionTypeFilters(),
            'questionCounts' => [
                'bank' => TaxonomyQuestion::query()->count(),
                'bin' => TaxonomyQuestion::onlyTrashed()->count(),
            ],
        ]);
    }

    public function questionsExportExcel(Request $request): StreamedResponse
    {
        $filters = $this->validateQuestionFilters($request);
        $questions = $this->buildQuestionsQuery($filters)
            ->latest('id')
            ->get();

        $headers = [
            'question_uid',
            'exam',
            'exam_slug',
            'subject',
            'subject_slug',
            'master_topic',
            'master_topic_slug',
            'category_topic',
            'category_slug',
            'question_text_en',
            'question_text_hi',
            'option_a_en',
            'option_b_en',
            'option_c_en',
            'option_d_en',
            'option_e_en',
            'option_a_hi',
            'option_b_hi',
            'option_c_hi',
            'option_d_hi',
            'option_e_hi',
            'correct_option',
            'explanation_en',
            'explanation_hi',
            'difficulty',
            'source',
            'tag',
            'is_active',
            'is_pyq',
            'pyq_year',
        ];

        $rows = $questions->map(function (TaxonomyQuestion $question): array {
            $payload = (array) ($question->payload ?? []);
            $categoryTopic = $question->categoryTopic;
            $masterTopic = $categoryTopic?->masterTopic;
            $subject = $masterTopic?->subject;
            $exam = $subject?->exam;

            return [
                'question_uid' => (string) ($question->question_uid ?? ''),
                'exam' => (string) ($exam?->name ?? ''),
                'exam_slug' => (string) ($exam?->slug ?? ''),
                'subject' => (string) ($subject?->name ?? ''),
                'subject_slug' => (string) ($subject?->slug ?? ''),
                'master_topic' => (string) ($masterTopic?->name ?? ''),
                'master_topic_slug' => (string) ($masterTopic?->slug ?? ''),
                'category_topic' => (string) ($categoryTopic?->name ?? ''),
                'category_slug' => (string) ($categoryTopic?->slug ?? ''),
                'question_text_en' => (string) ($payload['question_text_en'] ?? ($question->language === 'english' ? $question->question_text : '')),
                'question_text_hi' => (string) ($payload['question_text_hi'] ?? ($question->language === 'hindi' ? $question->question_text : '')),
                'option_a_en' => (string) ($payload['option_a_en'] ?? ''),
                'option_b_en' => (string) ($payload['option_b_en'] ?? ''),
                'option_c_en' => (string) ($payload['option_c_en'] ?? ''),
                'option_d_en' => (string) ($payload['option_d_en'] ?? ''),
                'option_e_en' => (string) ($payload['option_e_en'] ?? ''),
                'option_a_hi' => (string) ($payload['option_a_hi'] ?? ''),
                'option_b_hi' => (string) ($payload['option_b_hi'] ?? ''),
                'option_c_hi' => (string) ($payload['option_c_hi'] ?? ''),
                'option_d_hi' => (string) ($payload['option_d_hi'] ?? ''),
                'option_e_hi' => (string) ($payload['option_e_hi'] ?? ''),
                'correct_option' => (string) ($payload['correct_option'] ?? ''),
                'explanation_en' => (string) ($payload['explanation_en'] ?? ''),
                'explanation_hi' => (string) ($payload['explanation_hi'] ?? ''),
                'difficulty' => (string) ($question->difficulty ?? ''),
                'source' => (string) ($question->source_name ?? ''),
                'tag' => (string) ($payload['tag'] ?? ''),
                'is_active' => $question->is_active ? 'true' : 'false',
                'is_pyq' => $question->is_pyq ? 'Yes' : 'No',
                'pyq_year' => $question->pyq_year ? (string) $question->pyq_year : '',
            ];
        })->all();

        $filename = 'taxonomy-questions-'.now()->format('Y-m-d-His').'.xlsx';

        return $this->streamXlsxDownload($filename, $headers, $rows);
    }

    public function bulkQuestionsIndex(Request $request): View
    {
        $recentQuestions = TaxonomyQuestion::query()
            ->with('categoryTopic.masterTopic.subject.exam')
            ->latest('id')
            ->limit(12)
            ->get();

        return view('admin.taxonomy.questions-bulk', [
            'recentQuestions' => $recentQuestions,
            'schemaTemplate' => $this->bulkQuestionSchemaTemplate(),
            'csvTemplateHeader' => $this->bulkQuestionCsvTemplateHeader(),
            'previewBatch' => $this->resolveBulkQuestionPreview($request),
        ]);
    }

    public function bulkQuestionsStore(Request $request, TaxonomyBulkQuestionImportService $service): RedirectResponse
    {
        $options = $this->validateBulkQuestionImportRequest($request, null);
        $preview = $this->buildBulkQuestionPreview($request, $service, $options);
        $this->storeBulkQuestionPreview($request, $preview);

        return redirect()
            ->route('admin.taxonomy.questions.bulk.index')
            ->with('status', sprintf(
                'Preview ready: %d valid, %d duplicate, %d error rows.',
                $preview['summary']['ready'],
                $preview['summary']['duplicates'],
                $preview['summary']['errors']
            ));
    }

    public function bulkQuestionsCommit(Request $request, TaxonomyBulkQuestionImportService $service): RedirectResponse
    {
        $preview = $this->resolveBulkQuestionPreview($request);

        if (! is_array($preview)) {
            return redirect()
                ->route('admin.taxonomy.questions.bulk.index')
                ->withErrors([
                    'json_payload' => 'Upload JSON or CSV first so the admin preview can be generated.',
                ]);
        }

        $result = $service->commitPreview($preview, [
            'created_by' => $request->user()?->id,
        ]);

        $this->forgetBulkQuestionPreview($request);

        $status = sprintf(
            'Imported %d questions. Skipped %d duplicates across %d category buckets.',
            $result['imported'],
            $result['skipped'],
            count($result['category_slugs'])
        );

        if ($result['mock_id']) {
            $status .= ' Fixed-order PYQ mock created successfully.';
        }

        if (filled($result['search_warning'] ?? null)) {
            $status .= ' '.$result['search_warning'];
        }

        return redirect()
            ->route('admin.taxonomy.questions.bulk.index')
            ->with('status', $status);
    }

    public function bulkQuestionsSampleExcel(string $mode = 'bulk'): StreamedResponse
    {
        abort_unless(in_array($mode, ['bulk', 'pyq'], true), 404);

        return $this->streamQuestionImportTemplateExcel(
            $mode === 'pyq' ? 'pyq' : 'bulk',
            $mode === 'pyq' ? null : null
        );
    }

    public function mockQuestionsImportStore(Request $request, TaxonomyMock $taxonomyMock, TaxonomyBulkQuestionImportService $service): RedirectResponse
    {
        if (! $this->supportsFixedOrderMockImport($taxonomyMock)) {
            return $this->redirectToMockDetail($taxonomyMock)
                ->withErrors([
                    'json_payload' => 'Only PYQ and Expert mocks support fixed-order bulk import directly inside the mock detail page.',
                ]);
        }

        $options = $this->validateBulkQuestionImportRequest($request, $taxonomyMock);
        $preview = $this->buildBulkQuestionPreview($request, $service, $options);

        if ((string) $taxonomyMock->mock_type === 'expert') {
            $maxQuestions = (int) data_get($taxonomyMock->meta, 'max_questions', data_get($taxonomyMock->summary_payload, 'max_questions', data_get($taxonomyMock->builder_payload, 'max_questions', 0)));
            $currentQuestionCount = (int) $taxonomyMock->mockQuestions()->count();
            $readyCount = (int) data_get($preview, 'summary.ready', 0);

            if ($maxQuestions > 0 && ($currentQuestionCount + $readyCount) > $maxQuestions) {
                return $this->redirectToMockDetail($taxonomyMock)
                    ->withErrors([
                        'json_payload' => sprintf(
                            'This expert mock max %d questions allow karta hai. Current upload se limit cross ho rahi hai.',
                            $maxQuestions
                        ),
                    ]);
            }
        }

        $this->storeBulkQuestionPreview($request, $preview, $taxonomyMock);

        return $this->redirectToMockDetail($taxonomyMock)
            ->with('status', sprintf(
                'Preview ready for %s: %d valid, %d duplicate, %d error rows.',
                $taxonomyMock->name,
                $preview['summary']['ready'],
                $preview['summary']['duplicates'],
                $preview['summary']['errors']
            ));
    }

    public function mockQuestionsImportCommit(Request $request, TaxonomyMock $taxonomyMock, TaxonomyBulkQuestionImportService $service): RedirectResponse
    {
        $preview = $this->resolveBulkQuestionPreview($request, $taxonomyMock);

        if (! is_array($preview)) {
            return $this->redirectToMockDetail($taxonomyMock)
                ->withErrors([
                    'json_payload' => 'Upload the question file first so the preview can be generated for this mock.',
                ]);
        }

        $result = $service->commitPreview($preview, [
            'created_by' => $request->user()?->id,
            'append_to_mock_id' => $taxonomyMock->id,
            'target_mock_type' => $taxonomyMock->mock_type,
            'overwrite_existing_questions' => (string) $taxonomyMock->mock_type === 'expert',
        ]);

        $this->forgetBulkQuestionPreview($request, $taxonomyMock);

        $status = sprintf(
            'Imported %d questions into %s. Skipped %d duplicates.',
            $result['imported'],
            $taxonomyMock->name,
            $result['skipped']
        );

        if (filled($result['search_warning'] ?? null)) {
            $status .= ' '.$result['search_warning'];
        }

        return $this->redirectToMockDetail($taxonomyMock)
            ->with('status', $status);
    }

    public function mockQuestionsImportSampleExcel(TaxonomyMock $taxonomyMock): StreamedResponse
    {
        abort_unless($this->supportsFixedOrderMockImport($taxonomyMock), 404);

        return $this->streamQuestionImportTemplateExcel(
            (string) $taxonomyMock->mock_type === 'pyq' ? 'pyq' : 'bulk',
            $taxonomyMock
        );
    }

    public function bulkQuestionsPreviewUpdate(Request $request, int $rowIndex, TaxonomyBulkQuestionImportService $service): RedirectResponse
    {
        $preview = $this->resolveBulkQuestionPreview($request);

        if (! is_array($preview) || ! isset($preview['raw_rows'][$rowIndex])) {
            return redirect()
                ->route('admin.taxonomy.questions.bulk.index')
                ->withErrors([
                    'json_payload' => 'Preview row no longer exists. Re-upload the file once more.',
                ]);
        }

        $rawRows = $preview['raw_rows'];
        $rawRows[$rowIndex] = $this->validateBulkQuestionPreviewRow($request);
        $rebuiltPreview = $service->previewRows(array_values($rawRows), $preview['options'] ?? []);
        $this->storeBulkQuestionPreview($request, $rebuiltPreview);

        return redirect()
            ->route('admin.taxonomy.questions.bulk.index')
            ->with('status', 'Preview row updated. Validation and duplicate checks were refreshed.');
    }

    public function bulkQuestionsPreviewDestroy(Request $request, int $rowIndex, TaxonomyBulkQuestionImportService $service): RedirectResponse
    {
        $preview = $this->resolveBulkQuestionPreview($request);

        if (! is_array($preview) || ! isset($preview['raw_rows'][$rowIndex])) {
            return redirect()->route('admin.taxonomy.questions.bulk.index');
        }

        $rawRows = $preview['raw_rows'];
        unset($rawRows[$rowIndex]);
        $rawRows = array_values($rawRows);

        if ($rawRows === []) {
            $this->forgetBulkQuestionPreview($request);

            return redirect()
                ->route('admin.taxonomy.questions.bulk.index')
                ->with('status', 'Preview cleared because all rows were removed.');
        }

        $rebuiltPreview = $service->previewRows($rawRows, $preview['options'] ?? []);
        $this->storeBulkQuestionPreview($request, $rebuiltPreview);

        return redirect()
            ->route('admin.taxonomy.questions.bulk.index')
            ->with('status', 'Preview row deleted.');
    }

    public function mockQuestionsImportPreviewUpdate(Request $request, TaxonomyMock $taxonomyMock, int $rowIndex, TaxonomyBulkQuestionImportService $service): RedirectResponse
    {
        $preview = $this->resolveBulkQuestionPreview($request, $taxonomyMock);

        if (! is_array($preview) || ! isset($preview['raw_rows'][$rowIndex])) {
            return $this->redirectToMockDetail($taxonomyMock)
                ->withErrors([
                    'json_payload' => 'Preview row no longer exists. Re-upload the file for this fixed-order mock once more.',
                ]);
        }

        $rawRows = $preview['raw_rows'];
        $rawRows[$rowIndex] = $this->validateBulkQuestionPreviewRow($request);
        $rebuiltPreview = $service->previewRows(array_values($rawRows), $preview['options'] ?? []);
        $this->storeBulkQuestionPreview($request, $rebuiltPreview, $taxonomyMock);

        return $this->redirectToMockDetail($taxonomyMock)
            ->with('status', 'Preview row updated for this fixed-order mock. Validation and duplicate checks were refreshed.');
    }

    public function mockQuestionsImportPreviewDestroy(Request $request, TaxonomyMock $taxonomyMock, int $rowIndex, TaxonomyBulkQuestionImportService $service): RedirectResponse
    {
        $preview = $this->resolveBulkQuestionPreview($request, $taxonomyMock);

        if (! is_array($preview) || ! isset($preview['raw_rows'][$rowIndex])) {
            return $this->redirectToMockDetail($taxonomyMock);
        }

        $rawRows = $preview['raw_rows'];
        unset($rawRows[$rowIndex]);
        $rawRows = array_values($rawRows);

        if ($rawRows === []) {
            $this->forgetBulkQuestionPreview($request, $taxonomyMock);

            return redirect()
                ->route($this->mockDetailRouteName($taxonomyMock), $this->mockDetailRouteParameters($taxonomyMock))
                ->with('status', 'Preview cleared because all rows were removed from this fixed-order mock import.');
        }

        $rebuiltPreview = $service->previewRows($rawRows, $preview['options'] ?? []);
        $this->storeBulkQuestionPreview($request, $rebuiltPreview, $taxonomyMock);

        return $this->redirectToMockDetail($taxonomyMock)
            ->with('status', 'Preview row deleted.');
    }

    public function storeQuestion(Request $request, TaxonomyQuestionDiagramService $diagramService): RedirectResponse
    {
        $data = $this->validateQuestion($request);
        $payload = $this->prepareQuestionPayload($request, null, $diagramService, $data['payload'] ?? null);

        $question = TaxonomyQuestion::withoutSyncingToSearch(function () use ($data, $payload, $request) {
            return TaxonomyQuestion::query()->create([
                'taxonomy_category_topic_id' => (int) $data['taxonomy_category_topic_id'],
                'question_uid' => $data['question_uid'] ?: null,
                'question_text' => $data['question_text'],
                'language' => $data['language'],
                'difficulty' => $data['difficulty'] ?: null,
                'source_name' => $data['source_name'] ?: null,
                'is_pyq' => $request->boolean('is_pyq'),
                'pyq_year' => $this->resolvedPyqYear($request, $data),
                'payload' => $payload,
                'is_active' => $request->boolean('is_active', true),
            ]);
        });

        $status = $this->syncQuestionSearchState($question, 'created');

        return redirect()->route('admin.taxonomy.questions.index', [
            'category_topic_id' => $data['taxonomy_category_topic_id'],
        ])->with('status', $status ?? 'New taxonomy question created.');
    }

    public function updateQuestion(Request $request, TaxonomyQuestion $taxonomyQuestion, TaxonomyQuestionDiagramService $diagramService): RedirectResponse
    {
        $data = $this->validateQuestion($request, $taxonomyQuestion);
        $payload = $this->prepareQuestionPayload($request, $taxonomyQuestion, $diagramService, $data['payload'] ?? null);

        TaxonomyQuestion::withoutSyncingToSearch(function () use ($taxonomyQuestion, $data, $payload, $request) {
            $taxonomyQuestion->update([
                'taxonomy_category_topic_id' => (int) $data['taxonomy_category_topic_id'],
                'question_uid' => $data['question_uid'] ?: null,
                'question_text' => $data['question_text'],
                'language' => $data['language'],
                'difficulty' => $data['difficulty'] ?: null,
                'source_name' => $data['source_name'] ?: null,
                'is_pyq' => $request->boolean('is_pyq'),
                'pyq_year' => $this->resolvedPyqYear($request, $data),
                'payload' => $payload,
                'is_active' => $request->boolean('is_active', true),
            ]);
        });

        $taxonomyQuestion->refresh();
        $status = $this->syncQuestionSearchState($taxonomyQuestion, 'updated');

        return redirect()->route('admin.taxonomy.questions.index', [
            'category_topic_id' => $taxonomyQuestion->taxonomy_category_topic_id,
        ])->with('status', $status ?? 'New taxonomy question updated.');
    }

    public function destroyQuestion(Request $request, TaxonomyQuestion $taxonomyQuestion): RedirectResponse
    {
        $filters = $this->validateQuestionFilters($request);
        $categoryTopicId = $taxonomyQuestion->taxonomy_category_topic_id;
        $status = $this->moveQuestionsToBin(collect([$taxonomyQuestion]))
            ? 'Question bin me move ho gaya, but search index cleanup abhi unavailable hai. Search results Meilisearch wapas aane tak delay ho sakte hain.'
            : null;

        return redirect()->route('admin.taxonomy.questions.index', $this->questionIndexRouteParams($filters, [
            'category_topic_id' => $categoryTopicId,
        ]))->with('status', $status ?? 'Question bin me move kar diya gaya.');
    }

    public function destroySelectedQuestions(Request $request): RedirectResponse
    {
        $filters = $this->validateQuestionFilters($request);
        $questionIds = collect($request->input('question_ids', []))
            ->filter(fn ($id) => filled($id))
            ->values()
            ->all();

        if ($questionIds === []) {
            return redirect()
                ->route('admin.taxonomy.questions.index', $this->questionIndexRouteParams($filters))
                ->withErrors([
                    'question_ids' => 'Delete karne ke liye kam se kam ek question select karo.',
                ]);
        }

        $data = validator(
            ['question_ids' => $questionIds],
            [
                'question_ids' => ['required', 'array', 'min:1'],
                'question_ids.*' => ['integer', 'distinct', 'exists:taxonomy_questions,id'],
            ]
        )->validate();

        $questions = TaxonomyQuestion::query()
            ->whereKey($data['question_ids'])
            ->get();

        $searchCleanupFailed = $this->moveQuestionsToBin($questions);

        return redirect()
            ->route('admin.taxonomy.questions.index', $this->questionIndexRouteParams($filters, [
                'category_topic_id' => $questions->count() === 1 ? $questions->first()?->taxonomy_category_topic_id : null,
            ]))
            ->with('status', $searchCleanupFailed
                ? sprintf(
                    '%d selected questions bin me move hue, but search index cleanup abhi unavailable hai. Search results Meilisearch wapas aane tak delay ho sakte hain.',
                    $questions->count()
                )
                : sprintf('%d selected questions bin me move kiye gaye.', $questions->count()));
    }

    public function restoreQuestion(Request $request, int $questionId): RedirectResponse
    {
        $filters = $this->validateQuestionFilters($request);
        $question = TaxonomyQuestion::withTrashed()->findOrFail($questionId);

        $searchSyncFailed = $this->restoreQuestions(collect([$question]));

        return redirect()
            ->route('admin.taxonomy.questions.index', $this->questionIndexRouteParams($filters, ['scope' => 'bin']))
            ->with('status', $searchSyncFailed
                ? 'Question restore ho gaya, but search index sync abhi unavailable hai. Search results Meilisearch wapas aane tak delay ho sakte hain.'
                : 'Question bin se restore kar diya gaya.');
    }

    public function restoreSelectedQuestions(Request $request): RedirectResponse
    {
        $filters = $this->validateQuestionFilters($request);
        $data = $this->validateSelectedQuestionIds($request, 'Restore karne ke liye kam se kam ek question select karo.');

        $questions = TaxonomyQuestion::withTrashed()
            ->whereKey($data['question_ids'])
            ->onlyTrashed()
            ->get();

        $searchSyncFailed = $this->restoreQuestions($questions);

        return redirect()
            ->route('admin.taxonomy.questions.index', $this->questionIndexRouteParams($filters, ['scope' => 'bin']))
            ->with('status', $searchSyncFailed
                ? sprintf(
                    '%d selected questions restore hue, but search index sync abhi unavailable hai. Search results Meilisearch wapas aane tak delay ho sakte hain.',
                    $questions->count()
                )
                : sprintf('%d selected questions bin se restore kiye gaye.', $questions->count()));
    }

    public function forceDeleteQuestion(Request $request, int $questionId, TaxonomyQuestionDiagramService $diagramService): RedirectResponse
    {
        $filters = $this->validateQuestionFilters($request);
        $question = TaxonomyQuestion::withTrashed()->findOrFail($questionId);

        $searchCleanupFailed = $this->forceDeleteQuestions(collect([$question]), $diagramService);

        return redirect()
            ->route('admin.taxonomy.questions.index', $this->questionIndexRouteParams($filters, ['scope' => 'bin']))
            ->with('status', $searchCleanupFailed
                ? 'Question permanently delete ho gaya, but search index cleanup abhi unavailable hai. Search results Meilisearch wapas aane tak delay ho sakte hain.'
                : 'Question permanently delete kar diya gaya.');
    }

    public function forceDeleteSelectedQuestions(Request $request, TaxonomyQuestionDiagramService $diagramService): RedirectResponse
    {
        $filters = $this->validateQuestionFilters($request);
        $data = $this->validateSelectedQuestionIds($request, 'Permanently delete karne ke liye kam se kam ek question select karo.');

        $questions = TaxonomyQuestion::withTrashed()
            ->whereKey($data['question_ids'])
            ->onlyTrashed()
            ->get();

        $searchCleanupFailed = $this->forceDeleteQuestions($questions, $diagramService);

        return redirect()
            ->route('admin.taxonomy.questions.index', $this->questionIndexRouteParams($filters, ['scope' => 'bin']))
            ->with('status', $searchCleanupFailed
                ? sprintf(
                    '%d selected questions permanently delete hue, but search index cleanup abhi unavailable hai. Search results Meilisearch wapas aane tak delay ho sakte hain.',
                    $questions->count()
                )
                : sprintf('%d selected questions permanently delete kiye gaye.', $questions->count()));
    }

    protected function syncQuestionSearchState(TaxonomyQuestion $question, string $action): ?string
    {
        try {
            $question->loadMissing(['categoryTopic.masterTopic.subject.exam']);

            if ($question->shouldBeSearchable()) {
                $question->searchable();
            } else {
                $question->unsearchable();
            }

            return null;
        } catch (Throwable $exception) {
            Log::warning('Taxonomy question search sync failed after admin save.', [
                'action' => $action,
                'question_id' => $question->id,
                'search_index' => $question->searchableAs(),
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return sprintf(
                'New taxonomy question %s, but search index sync is unavailable right now. Question save is safe; search results may lag until Meilisearch is back.',
                $action
            );
        }
    }

    protected function removeQuestionFromSearchIndex(TaxonomyQuestion $question): ?string
    {
        try {
            $question->unsearchable();

            return null;
        } catch (Throwable $exception) {
            Log::warning('Taxonomy question search removal failed after admin delete.', [
                'action' => 'deleted',
                'question_id' => $question->id,
                'search_index' => $question->searchableAs(),
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return 'New taxonomy question removed, but search index cleanup is unavailable right now. The question is deleted; search results may lag until Meilisearch is back.';
        }
    }

    protected function moveQuestionsToBin(Collection $questions): bool
    {
        $questions = $questions
            ->reject(fn (TaxonomyQuestion $question) => $question->trashed())
            ->values();

        if ($questions->isEmpty()) {
            return false;
        }

        TaxonomyQuestion::withoutSyncingToSearch(function () use ($questions): void {
            $questions->each(function (TaxonomyQuestion $question): void {
                $question->delete();
            });
        });

        return $questions->contains(fn (TaxonomyQuestion $question) => $this->removeQuestionFromSearchIndex($question) !== null);
    }

    protected function restoreQuestions(Collection $questions): bool
    {
        $questions = $questions
            ->filter(fn (TaxonomyQuestion $question) => $question->trashed())
            ->values();

        if ($questions->isEmpty()) {
            return false;
        }

        TaxonomyQuestion::withoutSyncingToSearch(function () use ($questions): void {
            $questions->each(function (TaxonomyQuestion $question): void {
                $question->restore();
            });
        });

        return $questions->contains(function (TaxonomyQuestion $question): bool {
            $question->refresh();

            return $this->syncQuestionSearchState($question, 'restored') !== null;
        });
    }

    protected function forceDeleteQuestions(Collection $questions, TaxonomyQuestionDiagramService $diagramService): bool
    {
        $questions = $questions->values();

        if ($questions->isEmpty()) {
            return false;
        }

        $questions->each(function (TaxonomyQuestion $question) use ($diagramService): void {
            $diagramService->deleteStoredDiagram(data_get($question->payload, 'diagram_path'));
        });

        TaxonomyQuestion::withoutSyncingToSearch(function () use ($questions): void {
            $questions->each(function (TaxonomyQuestion $question): void {
                $question->forceDelete();
            });
        });

        return $questions->contains(fn (TaxonomyQuestion $question) => $this->removeQuestionFromSearchIndex($question) !== null);
    }

    protected function validateSelectedQuestionIds(Request $request, string $message): array
    {
        $questionIds = collect($request->input('question_ids', []))
            ->filter(fn ($id) => filled($id))
            ->values()
            ->all();

        if ($questionIds === []) {
            throw ValidationException::withMessages([
                'question_ids' => $message,
            ]);
        }

        return validator(
            ['question_ids' => $questionIds],
            [
                'question_ids' => ['required', 'array', 'min:1'],
                'question_ids.*' => ['integer', 'distinct', 'exists:taxonomy_questions,id'],
            ]
        )->validate();
    }

    protected function validateExam(Request $request, ?TaxonomyExam $exam = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'supports_optional_fifth_option' => ['nullable', 'boolean'],
        ]);
    }

    protected function validateSubject(Request $request, ?TaxonomySubject $subject = null): array
    {
        return $request->validate([
            'taxonomy_exam_id' => ['required', 'integer', 'exists:taxonomy_exams,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    protected function validateMasterTopic(Request $request, ?TaxonomyMasterTopic $masterTopic = null): array
    {
        return $request->validate([
            'taxonomy_subject_id' => ['required', 'integer', 'exists:taxonomy_subjects,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    protected function validateCategoryTopic(Request $request, ?TaxonomyCategoryTopic $categoryTopic = null): array
    {
        return $request->validate([
            'taxonomy_master_topic_id' => ['required', 'integer', 'exists:taxonomy_master_topics,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'pattern_description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_uc' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    protected function validateQuestion(Request $request, ?TaxonomyQuestion $question = null): array
    {
        return $request->validate([
            'taxonomy_category_topic_id' => ['required', 'integer', 'exists:taxonomy_category_topics,id'],
            'question_uid' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('taxonomy_questions', 'question_uid')->ignore($question?->id),
            ],
            'question_text' => ['required', 'string'],
            'question_text_en' => ['nullable', 'string'],
            'question_text_hi' => ['nullable', 'string'],
            'language' => ['required', 'string', 'max:40'],
            'difficulty' => ['nullable', 'string', 'max:40'],
            'source_name' => ['nullable', 'string', 'max:255'],
            'option_a_en' => ['nullable', 'string'],
            'option_b_en' => ['nullable', 'string'],
            'option_c_en' => ['nullable', 'string'],
            'option_d_en' => ['nullable', 'string'],
            'option_e_en' => ['nullable', 'string'],
            'option_a_hi' => ['nullable', 'string'],
            'option_b_hi' => ['nullable', 'string'],
            'option_c_hi' => ['nullable', 'string'],
            'option_d_hi' => ['nullable', 'string'],
            'option_e_hi' => ['nullable', 'string'],
            'correct_option' => ['nullable', 'string', Rule::in(['A', 'B', 'C', 'D'])],
            'explanation_en' => ['nullable', 'string'],
            'explanation_hi' => ['nullable', 'string'],
            'tag' => ['nullable', 'string', 'max:255'],
            'is_pyq' => ['nullable', 'boolean'],
            'pyq_year' => [
                Rule::requiredIf(fn () => $request->boolean('is_pyq')),
                'nullable',
                'integer',
                'digits:4',
                'min:1990',
                'max:'.((int) now()->format('Y') + 1),
            ],
            'payload' => ['nullable', 'string'],
            'diagram' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:12288'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    protected function resolvedPyqYear(Request $request, array $data): ?int
    {
        if (! $request->boolean('is_pyq')) {
            return null;
        }

        return isset($data['pyq_year']) ? (int) $data['pyq_year'] : null;
    }

    protected function validateMockRequest(Request $request): array
    {
        return $request->validate([
            'taxonomy_exam_id' => ['required', 'integer', 'exists:taxonomy_exams,id'],
            'name' => ['required', 'string', 'max:255'],
            'mock_type' => ['required', Rule::in(['full', 'subject', 'topic'])],
            'total_questions' => ['required', 'integer', 'min:1'],
            'duration_minutes' => ['required', 'integer', 'min:1'],
            'mark_per_question' => ['required', 'numeric', 'min:0.01'],
            'negative_mark_enabled' => ['nullable', 'boolean'],
            'negative_mark' => ['nullable', 'numeric', 'min:0'],
            'unselected_penalty' => ['required', 'numeric', 'min:0'],
            'order_mode' => ['required', Rule::in(['random', 'subject_ordered'])],
            'comment' => ['nullable', 'string'],
            'builder_state' => ['required', 'string'],
        ]);
    }

    protected function mockBuilderData(?TaxonomyMock $editingMock = null): array
    {
        $exams = TaxonomyExam::query()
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
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return [
            'mockTypes' => [
                ['value' => 'full', 'label' => 'Full Mock', 'copy' => 'Multiple subjects ko combine karke full-paper structure build karo. Full mock me multiple subject lanes allowed rahenge.'],
                ['value' => 'subject', 'label' => 'Subject Mock', 'copy' => 'Single subject ke andar master-topic/category splits plan karo. Subject mock me ek hi subject lane active rahegi.'],
                ['value' => 'topic', 'label' => 'Topic Mock', 'copy' => 'Topic-focused mock me ek hi subject lane aur uske andar sirf ek hi master topic allowed rahega.'],
            ],
            'exams' => $exams,
            'builderTree' => $this->mockBuilderTree($exams),
            'creationTimestamp' => optional($editingMock?->created_at)->format('d M Y, h:i A') ?: now()->format('d M Y, h:i A'),
            'orderModes' => [
                [
                    'value' => 'random',
                    'label' => 'Random Shuffle',
                    'copy' => 'Final publish par saare pulled questions globally random order me distribute honge.',
                ],
                [
                    'value' => 'subject_ordered',
                    'label' => 'Subject-wise Order',
                    'copy' => 'Subject lane order maintain hoga. Har subject ke andar master-topic level randomization hardcoded rahegi.',
                ],
            ],
            'editingMock' => $editingMock,
            'initialMockState' => $editingMock
                ? [
                    'taxonomy_exam_id' => $editingMock->taxonomy_exam_id,
                    'name' => $editingMock->name,
                    'mock_type' => $editingMock->mock_type,
                    'total_questions' => $editingMock->total_questions,
                    'duration_minutes' => $editingMock->duration_minutes,
                    'mark_per_question' => data_get($editingMock->summary_payload, 'mark_per_question', data_get($editingMock->meta, 'mark_per_question', 4)),
                    'negative_mark_enabled' => data_get($editingMock->summary_payload, 'negative_mark_enabled', data_get($editingMock->meta, 'negative_mark_enabled', true)),
                    'negative_mark' => data_get($editingMock->summary_payload, 'negative_mark', data_get($editingMock->meta, 'negative_mark', 1)),
                    'unselected_penalty' => data_get($editingMock->summary_payload, 'unselected_penalty', data_get($editingMock->meta, 'unselected_penalty', 0)),
                    'order_mode' => $editingMock->order_mode,
                    'comment' => $editingMock->comment,
                    'builder_state' => $editingMock->builder_payload,
                ]
                : null,
        ];
    }

    protected function mockBuilderTree(Collection $exams): Collection
    {
        $questionStats = TaxonomyQuestion::query()
            ->select('taxonomy_category_topic_id')
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw("SUM(CASE WHEN LOWER(difficulty) = 'easy' THEN 1 ELSE 0 END) as easy_count")
            ->selectRaw("SUM(CASE WHEN LOWER(difficulty) = 'medium' THEN 1 ELSE 0 END) as medium_count")
            ->selectRaw("SUM(CASE WHEN LOWER(difficulty) = 'hard' THEN 1 ELSE 0 END) as hard_count")
            ->where('is_active', true)
            ->groupBy('taxonomy_category_topic_id')
            ->get()
            ->keyBy('taxonomy_category_topic_id');

        return $exams->map(function (TaxonomyExam $exam) use ($questionStats) {
            return [
                'id' => $exam->id,
                'name' => $exam->name,
                'slug' => $exam->slug,
                'subjects' => $exam->subjects->map(function (TaxonomySubject $subject) use ($questionStats) {
                    $subjectLabel = strtolower($subject->name.' '.$subject->slug);

                    $masterTopics = $subject->masterTopics->map(function (TaxonomyMasterTopic $masterTopic) use ($questionStats) {
                        $categories = $masterTopic->categoryTopics->map(function (TaxonomyCategoryTopic $categoryTopic) use ($questionStats) {
                            $stats = $questionStats->get($categoryTopic->id);

                            return [
                                'id' => $categoryTopic->id,
                                'name' => $categoryTopic->name,
                                'slug' => $categoryTopic->slug,
                                'question_count' => (int) data_get($stats, 'total_count', 0),
                                'difficulty_counts' => [
                                    'easy' => (int) data_get($stats, 'easy_count', 0),
                                    'medium' => (int) data_get($stats, 'medium_count', 0),
                                    'hard' => (int) data_get($stats, 'hard_count', 0),
                                ],
                            ];
                        })->values();

                        return [
                            'id' => $masterTopic->id,
                            'name' => $masterTopic->name,
                            'slug' => $masterTopic->slug,
                            'question_count' => (int) $categories->sum('question_count'),
                            'difficulty_counts' => [
                                'easy' => (int) $categories->sum(fn ($category) => data_get($category, 'difficulty_counts.easy', 0)),
                                'medium' => (int) $categories->sum(fn ($category) => data_get($category, 'difficulty_counts.medium', 0)),
                                'hard' => (int) $categories->sum(fn ($category) => data_get($category, 'difficulty_counts.hard', 0)),
                            ],
                            'categories' => $categories->all(),
                        ];
                    })->values();

                    return [
                        'id' => $subject->id,
                        'name' => $subject->name,
                        'slug' => $subject->slug,
                        'is_math' => Str::contains($subjectLabel, ['math', 'mathematics']),
                        'question_count' => (int) $masterTopics->sum('question_count'),
                        'difficulty_counts' => [
                            'easy' => (int) $masterTopics->sum(fn ($master) => data_get($master, 'difficulty_counts.easy', 0)),
                            'medium' => (int) $masterTopics->sum(fn ($master) => data_get($master, 'difficulty_counts.medium', 0)),
                            'hard' => (int) $masterTopics->sum(fn ($master) => data_get($master, 'difficulty_counts.hard', 0)),
                        ],
                        'master_topics' => $masterTopics->all(),
                    ];
                })->values()->all(),
            ];
        })->values();
    }

    protected function subjectsForExam(?int $examId): Collection
    {
        return TaxonomySubject::query()
            ->when($examId, fn ($query) => $query->where('taxonomy_exam_id', $examId))
            ->orderBy('name')
            ->get();
    }

    protected function masterTopicsForSubject(?int $subjectId, ?int $examId = null): Collection
    {
        return TaxonomyMasterTopic::query()
            ->with('subject.exam')
            ->when($subjectId, fn ($query) => $query->where('taxonomy_subject_id', $subjectId))
            ->when(
                $examId && ! $subjectId,
                fn ($query) => $query->whereHas('subject', fn ($subjectQuery) => $subjectQuery->where('taxonomy_exam_id', $examId))
            )
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    protected function categoryTopicsForMaster(?int $masterTopicId, ?int $subjectId = null, ?int $examId = null): Collection
    {
        return TaxonomyCategoryTopic::query()
            ->with('masterTopic.subject.exam')
            ->when($masterTopicId, fn ($query) => $query->where('taxonomy_master_topic_id', $masterTopicId))
            ->when(
                $subjectId && ! $masterTopicId,
                fn ($query) => $query->whereHas('masterTopic', fn ($masterTopicQuery) => $masterTopicQuery->where('taxonomy_subject_id', $subjectId))
            )
            ->when(
                $examId && ! $subjectId,
                fn ($query) => $query->whereHas('masterTopic.subject', fn ($subjectQuery) => $subjectQuery->where('taxonomy_exam_id', $examId))
            )
            ->orderBy('slug')
            ->get();
    }

    protected function ensureUcCategory(TaxonomyMasterTopic $masterTopic): void
    {
        TaxonomyCategoryTopic::query()->firstOrCreate(
            [
                'taxonomy_master_topic_id' => $masterTopic->id,
                'is_uc' => true,
            ],
            [
                'slug' => $this->uniqueScopedSlug(
                    TaxonomyCategoryTopic::class,
                    ['taxonomy_master_topic_id' => $masterTopic->id],
                    $masterTopic->slug.'-uc'
                ),
                'name' => 'UC_'.$masterTopic->name,
                'description' => 'Default uncategorized bucket for this master topic.',
                'pattern_description' => 'Any question from this master topic that does not match the defined categories should land here.',
                'sort_order' => max(1, ((int) $masterTopic->categoryTopics()->max('sort_order')) + 1),
                'is_active' => true,
            ]
        );
    }

    protected function guardUcCategoryConflict(int $masterTopicId, bool $isUc, ?int $ignoreId = null): void
    {
        if (! $isUc) {
            return;
        }

        $exists = TaxonomyCategoryTopic::query()
            ->where('taxonomy_master_topic_id', $masterTopicId)
            ->where('is_uc', true)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        abort_if($exists, 422, 'This master topic already has a UC category.');
    }

    protected function uniqueSlug(string $modelClass, string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'item';
        $slug = $base;
        $counter = 2;

        while (
            $modelClass::query()
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    protected function uniqueScopedSlug(string $modelClass, array $scope, string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'item';
        $slug = $base;
        $counter = 2;

        while (
            $modelClass::query()
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->where($scope)
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    protected function normalizeOptionalString(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    protected function decodeJsonPayload(?string $payload): ?array
    {
        if (! filled($payload)) {
            return null;
        }

        $decoded = json_decode($payload, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : ['raw' => $payload];
    }

    protected function prepareQuestionPayload(
        Request $request,
        ?TaxonomyQuestion $question,
        TaxonomyQuestionDiagramService $diagramService,
        ?string $rawPayload
    ): ?array {
        $payload = $this->decodeJsonPayload($rawPayload) ?? [];
        $existingPayload = (array) ($question?->payload ?? []);
        $existingDiagram = Arr::only($existingPayload, TaxonomyQuestionDiagramService::payloadKeys());
        $structuredPayload = $this->extractStructuredQuestionPayload($request);

        if ($structuredPayload !== []) {
            $payload = array_merge($payload, $structuredPayload);
        }

        $payload = $this->applyOptionalFifthOptionPayloadDefaults(
            $payload,
            $this->selectedCategoryTopicSupportsOptionalFifthOption($request, $question)
        );

        if ($request->hasFile('diagram')) {
            $payload = array_merge(
                $payload,
                $diagramService->storeUploadedDiagram(
                    $request->file('diagram'),
                    data_get($existingPayload, 'diagram_path')
                )
            );
        } elseif ($existingDiagram !== []) {
            $payload = array_merge($payload, $existingDiagram);
        }

        return $payload !== [] ? $payload : null;
    }

    protected function applyOptionalFifthOptionPayloadDefaults(array $payload, bool $supportsOptionalFifthOption): array
    {
        if (! $supportsOptionalFifthOption) {
            return $payload;
        }

        if (trim((string) ($payload['option_e_en'] ?? '')) === '') {
            $payload['option_e_en'] = MockExamRules::NOT_ATTEMPTED_TEXT_EN;
        }

        if (trim((string) ($payload['option_e_hi'] ?? '')) === '') {
            $payload['option_e_hi'] = MockExamRules::NOT_ATTEMPTED_TEXT_HI;
        }

        return $payload;
    }

    protected function selectedCategoryTopicSupportsOptionalFifthOption(Request $request, ?TaxonomyQuestion $question = null): bool
    {
        $categoryTopicId = (int) ($request->integer('taxonomy_category_topic_id') ?: $question?->taxonomy_category_topic_id ?: 0);

        if ($categoryTopicId <= 0) {
            return false;
        }

        $categoryTopic = TaxonomyCategoryTopic::query()
            ->with('masterTopic.subject.exam')
            ->find($categoryTopicId);

        return (bool) $categoryTopic?->masterTopic?->subject?->exam?->supports_optional_fifth_option;
    }

    protected function backfillOptionalFifthOptionForExam(TaxonomyExam $exam): void
    {
        TaxonomyQuestion::query()
            ->with('categoryTopic.masterTopic.subject.exam')
            ->whereHas('categoryTopic.masterTopic.subject', fn ($subjectQuery) => $subjectQuery->where('taxonomy_exam_id', $exam->id))
            ->chunkById(200, function ($questions): void {
                foreach ($questions as $question) {
                    $payload = (array) ($question->payload ?? []);
                    $updatedPayload = $this->applyOptionalFifthOptionPayloadDefaults($payload, true);

                    if ($updatedPayload === $payload) {
                        continue;
                    }

                    $question->update([
                        'payload' => $updatedPayload,
                    ]);
                }
            });
    }

    protected function extractStructuredQuestionPayload(Request $request): array
    {
        $payload = [];

        foreach ([
            'question_text_en',
            'question_text_hi',
            'option_a_en',
            'option_b_en',
            'option_c_en',
            'option_d_en',
            'option_e_en',
            'option_a_hi',
            'option_b_hi',
            'option_c_hi',
            'option_d_hi',
            'option_e_hi',
            'correct_option',
            'explanation_en',
            'explanation_hi',
            'tag',
        ] as $field) {
            if (! $request->exists($field)) {
                continue;
            }

            $value = trim((string) $request->input($field, ''));

            if ($field === 'correct_option') {
                $value = strtoupper($value);
            }

            $payload[$field] = $value;
        }

        return $payload;
    }

    protected function bulkQuestionSchemaTemplate(): string
    {
        return <<<'JSON'
[
  {
    "question_uid": "SSC-CGL-GS-CELL-001",
    "exam": "SSC CGL",
    "subject": "General Science",
    "master_topic": "Biology",
    "category_topic": "Cell Structure",
    "question_text_en": "Which organelle is known as the powerhouse of the cell?",
    "question_text_hi": "कोशिका का पावरहाउस किस अंगक को कहा जाता है?",
    "option_a_en": "Nucleus",
    "option_b_en": "Mitochondria",
    "option_c_en": "Ribosome",
    "option_d_en": "Golgi body",
    "option_a_hi": "नाभिक",
    "option_b_hi": "माइटोकॉन्ड्रिया",
    "option_c_hi": "राइबोसोम",
    "option_d_hi": "गोल्जी बॉडी",
    "correct_option": "B",
    "explanation_en": "Mitochondria release usable energy for the cell.",
    "explanation_hi": "माइटोकॉन्ड्रिया कोशिका के लिए उपयोगी ऊर्जा बनाते हैं।",
    "difficulty": "easy",
    "source": "VertexExam Editorial",
    "tag": "biology-basics",
    "is_active": true
  }
]
JSON;
    }

    protected function bulkQuestionCsvTemplateHeader(): string
    {
        return 'question_uid,exam,exam_slug,subject,subject_slug,master_topic,master_topic_slug,category_topic,category_slug,question_text_en,question_text_hi,option_a_en,option_b_en,option_c_en,option_d_en,option_e_en,option_a_hi,option_b_hi,option_c_hi,option_d_hi,option_e_hi,correct_option,explanation_en,explanation_hi,difficulty,source,tag,is_active';
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateBulkQuestionPreviewRow(Request $request): array
    {
        return $request->validate([
            'question_uid' => ['nullable', 'string', 'max:255'],
            'exam' => ['nullable', 'string', 'max:255'],
            'exam_slug' => ['nullable', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'subject_slug' => ['nullable', 'string', 'max:255'],
            'master_topic' => ['nullable', 'string', 'max:255'],
            'master_topic_slug' => ['nullable', 'string', 'max:255'],
            'category_topic' => ['nullable', 'string', 'max:255'],
            'category_slug' => ['nullable', 'string', 'max:255'],
            'question_text_en' => ['nullable', 'string'],
            'question_text_hi' => ['nullable', 'string'],
            'option_a_en' => ['nullable', 'string'],
            'option_b_en' => ['nullable', 'string'],
            'option_c_en' => ['nullable', 'string'],
            'option_d_en' => ['nullable', 'string'],
            'option_e_en' => ['nullable', 'string'],
            'option_a_hi' => ['nullable', 'string'],
            'option_b_hi' => ['nullable', 'string'],
            'option_c_hi' => ['nullable', 'string'],
            'option_d_hi' => ['nullable', 'string'],
            'option_e_hi' => ['nullable', 'string'],
            'correct_option' => ['nullable', 'string', 'max:5'],
            'explanation_en' => ['nullable', 'string'],
            'explanation_hi' => ['nullable', 'string'],
            'difficulty' => ['nullable', 'string', 'max:40'],
            'source' => ['nullable', 'string', 'max:255'],
            'tag' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required'],
        ]);
    }

    protected function bulkQuestionPreviewSessionKey(?TaxonomyMock $taxonomyMock = null): string
    {
        return $taxonomyMock
            ? 'admin.taxonomy.questions.bulk.preview.mock.'.$taxonomyMock->getKey()
            : 'admin.taxonomy.questions.bulk.preview';
    }

    protected function bulkQuestionPreviewStorageDirectory(): string
    {
        return storage_path('app/taxonomy-question-preview-batches');
    }

    protected function bulkQuestionPreviewStoragePath(string $token): string
    {
        return $this->bulkQuestionPreviewStorageDirectory().DIRECTORY_SEPARATOR.$token.'.json';
    }

    protected function resolveBulkQuestionPreview(Request $request, ?TaxonomyMock $taxonomyMock = null): ?array
    {
        $sessionKey = $this->bulkQuestionPreviewSessionKey($taxonomyMock);
        $stored = $request->session()->get($sessionKey);

        if (is_array($stored) && $stored !== []) {
            $this->storeBulkQuestionPreview($request, $stored, $taxonomyMock);

            return $stored;
        }

        if (! is_string($stored) || trim($stored) === '') {
            return null;
        }

        $path = $this->bulkQuestionPreviewStoragePath($stored);

        if (! File::exists($path)) {
            $request->session()->forget($sessionKey);

            return null;
        }

        try {
            $preview = json_decode((string) File::get($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $request->session()->forget($sessionKey);

            return null;
        }

        return is_array($preview) ? $preview : null;
    }

    protected function storeBulkQuestionPreview(Request $request, array $preview, ?TaxonomyMock $taxonomyMock = null): void
    {
        $sessionKey = $this->bulkQuestionPreviewSessionKey($taxonomyMock);
        $storedToken = $request->session()->get($sessionKey);
        $token = is_string($storedToken) && trim($storedToken) !== ''
            ? $storedToken
            : Str::uuid()->toString();
        $directory = $this->bulkQuestionPreviewStorageDirectory();
        $encodedPreview = json_encode($preview, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($encodedPreview === false) {
            throw new \RuntimeException('Unable to encode bulk question preview.');
        }

        File::ensureDirectoryExists($directory);
        File::put($this->bulkQuestionPreviewStoragePath($token), $encodedPreview);

        $request->session()->put($sessionKey, $token);
    }

    protected function forgetBulkQuestionPreview(Request $request, ?TaxonomyMock $taxonomyMock = null): void
    {
        $sessionKey = $this->bulkQuestionPreviewSessionKey($taxonomyMock);
        $stored = $request->session()->get($sessionKey);

        if (is_string($stored) && trim($stored) !== '') {
            $path = $this->bulkQuestionPreviewStoragePath($stored);

            if (File::exists($path)) {
                File::delete($path);
            }
        }

        $request->session()->forget($sessionKey);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateBulkQuestionImportRequest(Request $request, ?TaxonomyMock $taxonomyMock = null): array
    {
        $isExistingFixedOrderMockImport = $taxonomyMock !== null;
        $data = $request->validate([
            'json_payload' => ['nullable', 'string', 'required_without:payload_file'],
            'payload_file' => ['nullable', 'file', 'required_without:json_payload', 'extensions:json,csv,txt,xlsx,xls'],
            'import_mode' => [
                Rule::requiredIf(! $isExistingFixedOrderMockImport),
                'nullable',
                Rule::in(['questions_only', 'pyq_with_mock']),
            ],
            'mock_title' => [
                Rule::requiredIf(fn () => $isExistingFixedOrderMockImport || $request->input('import_mode') === 'pyq_with_mock'),
                'nullable',
                'string',
                'max:255',
            ],
            'duration_minutes' => [
                Rule::requiredIf(fn () => $isExistingFixedOrderMockImport || $request->input('import_mode') === 'pyq_with_mock'),
                'nullable',
                'integer',
                'min:1',
            ],
            'mark_per_question' => [
                Rule::requiredIf(fn () => $isExistingFixedOrderMockImport || $request->input('import_mode') === 'pyq_with_mock'),
                'nullable',
                'numeric',
                'min:0.01',
            ],
            'negative_mark_enabled' => ['nullable', 'boolean'],
            'negative_mark' => [
                Rule::requiredIf(fn () => ($isExistingFixedOrderMockImport || $request->input('import_mode') === 'pyq_with_mock') && $request->boolean('negative_mark_enabled')),
                'nullable',
                'numeric',
                'min:0',
            ],
            'unselected_penalty' => [
                Rule::requiredIf(fn () => $isExistingFixedOrderMockImport || $request->input('import_mode') === 'pyq_with_mock'),
                'nullable',
                'numeric',
                'min:0',
            ],
            'comment' => ['nullable', 'string'],
        ]);

        return [
            'create_pyq_mock' => ! $isExistingFixedOrderMockImport && ($data['import_mode'] ?? 'questions_only') === 'pyq_with_mock',
            'append_to_mock_id' => $taxonomyMock?->id,
            'target_mock_type' => $taxonomyMock?->mock_type,
            'created_by' => $request->user()?->id,
            'mock_title' => $data['mock_title'] ?? null,
            'duration_minutes' => isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : null,
            'mark_per_question' => isset($data['mark_per_question']) ? (float) $data['mark_per_question'] : null,
            'negative_mark_enabled' => $request->boolean('negative_mark_enabled'),
            'negative_mark' => isset($data['negative_mark']) ? (float) $data['negative_mark'] : null,
            'unselected_penalty' => isset($data['unselected_penalty']) ? (float) $data['unselected_penalty'] : null,
            'comment' => $data['comment'] ?? null,
            'overwrite_existing_questions' => (string) ($taxonomyMock?->mock_type ?? '') === 'expert',
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function buildBulkQuestionPreview(Request $request, TaxonomyBulkQuestionImportService $service, array $options): array
    {
        if ($request->hasFile('payload_file')) {
            $file = $request->file('payload_file');
            $extension = strtolower((string) $file?->getClientOriginalExtension());
            $payload = (string) $file?->get();

            return match (true) {
                in_array($extension, ['csv', 'txt'], true) => $service->previewCsv($payload, $options),
                in_array($extension, ['xlsx', 'xls'], true) => $service->previewSpreadsheet($payload, $extension, $options),
                default => $service->preview($payload, $options),
            };
        }

        return $service->preview((string) $request->input('json_payload', ''), $options);
    }

    /**
     * @return array<string, mixed>
     */
    protected function mockImportDefaults(TaxonomyMock $taxonomyMock): array
    {
        $meta = $taxonomyMock->meta;

        return [
            'mock_title' => $taxonomyMock->name,
            'duration_minutes' => $taxonomyMock->duration_minutes,
            'mark_per_question' => data_get($meta, 'mark_per_question'),
            'negative_mark_enabled' => (bool) data_get($meta, 'negative_mark_enabled', false),
            'negative_mark' => data_get($meta, 'negative_mark'),
            'unselected_penalty' => data_get($meta, 'unselected_penalty'),
            'comment' => $taxonomyMock->comment,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateExpertMockRequest(Request $request): array
    {
        $data = $request->validate([
            'taxonomy_exam_id' => ['required', 'integer', 'exists:taxonomy_exams,id'],
            'name' => ['nullable', 'string', 'max:255'],
            'max_questions' => ['required', 'integer', 'min:1'],
            'student_view_mode' => ['required', Rule::in(['fixed', 'random'])],
            'admin_active' => ['nullable', 'boolean'],
            'allowed_plan_types' => ['nullable', 'array'],
            'allowed_plan_types.*' => ['string', Rule::in(PlanType::all())],
            'duration_minutes' => ['required', 'integer', 'min:1'],
            'mark_per_question' => ['required', 'numeric', 'min:0.01'],
            'negative_mark_enabled' => ['nullable', 'boolean'],
            'negative_mark' => [
                Rule::requiredIf(fn () => $request->boolean('negative_mark_enabled')),
                'nullable',
                'numeric',
                'min:0',
            ],
            'unselected_penalty' => ['required', 'numeric', 'min:0'],
            'comment' => ['nullable', 'string'],
        ]);

        return [
            'taxonomy_exam_id' => (int) $data['taxonomy_exam_id'],
            'name' => $this->normalizeOptionalString($data['name'] ?? null),
            'max_questions' => (int) $data['max_questions'],
            'student_view_mode' => (string) $data['student_view_mode'],
            'admin_active' => $request->boolean('admin_active', true),
            'allowed_plan_types' => $this->normalizeAllowedPlanTypes((array) ($data['allowed_plan_types'] ?? [])),
            'duration_minutes' => (int) $data['duration_minutes'],
            'mark_per_question' => (float) $data['mark_per_question'],
            'negative_mark_enabled' => $request->boolean('negative_mark_enabled'),
            'negative_mark' => $request->boolean('negative_mark_enabled')
                ? (float) ($data['negative_mark'] ?? 0)
                : 0.0,
            'unselected_penalty' => (float) $data['unselected_penalty'],
            'comment' => $this->normalizeOptionalString($data['comment'] ?? null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function expertMockFormDefaults(?TaxonomyMock $editingMock = null): array
    {
        if ($editingMock) {
            return [
                'taxonomy_exam_id' => $editingMock->taxonomy_exam_id,
                'name' => $editingMock->name,
                'max_questions' => (int) data_get($editingMock->summary_payload, 'max_questions', max(1, (int) $editingMock->total_questions)),
                'student_view_mode' => (string) data_get($editingMock->summary_payload, 'student_view_mode', 'fixed'),
                'admin_active' => (bool) data_get($editingMock->summary_payload, 'admin_active', data_get($editingMock->builder_payload, 'admin_active', true)),
                'allowed_plan_types' => $this->normalizeAllowedPlanTypes((array) data_get($editingMock->summary_payload, 'allowed_plan_types', data_get($editingMock->builder_payload, 'allowed_plan_types', PlanType::all()))),
                'duration_minutes' => $editingMock->duration_minutes,
                'mark_per_question' => (float) data_get($editingMock->summary_payload, 'mark_per_question', MockExamRules::MARK_PER_QUESTION),
                'negative_mark_enabled' => (bool) data_get($editingMock->summary_payload, 'negative_mark_enabled', MockExamRules::NEGATIVE_MARK_ENABLED),
                'negative_mark' => (float) data_get($editingMock->summary_payload, 'negative_mark', MockExamRules::NEGATIVE_MARK),
                'unselected_penalty' => (float) data_get($editingMock->summary_payload, 'unselected_penalty', MockExamRules::UNSELECTED_PENALTY),
                'comment' => $editingMock->comment,
            ];
        }

        return [
            'taxonomy_exam_id' => null,
            'name' => '',
            'max_questions' => 100,
            'student_view_mode' => 'fixed',
            'admin_active' => true,
            'allowed_plan_types' => PlanType::all(),
            'duration_minutes' => MockExamRules::FULL_MOCK_DURATION_MINUTES,
            'mark_per_question' => MockExamRules::MARK_PER_QUESTION,
            'negative_mark_enabled' => MockExamRules::NEGATIVE_MARK_ENABLED,
            'negative_mark' => MockExamRules::NEGATIVE_MARK,
            'unselected_penalty' => MockExamRules::UNSELECTED_PENALTY,
            'comment' => '',
        ];
    }

    protected function defaultExpertMockTitle(TaxonomyExam $exam): string
    {
        $nextNumber = TaxonomyMock::query()
            ->where('taxonomy_exam_id', $exam->id)
            ->where('mock_type', 'expert')
            ->count() + 1;

        return sprintf('%s Expert Mock %02d', $exam->name, $nextNumber);
    }

    protected function supportsFixedOrderMockImport(TaxonomyMock $taxonomyMock): bool
    {
        return in_array((string) $taxonomyMock->mock_type, ['pyq', 'expert'], true);
    }

    protected function ensureExpertMockQuestionBelongsToMock(TaxonomyMock $taxonomyMock, TaxonomyMockQuestion $taxonomyMockQuestion): void
    {
        abort_unless((string) $taxonomyMock->mock_type === 'expert', 404);
        abort_unless((int) $taxonomyMockQuestion->taxonomy_mock_id === (int) $taxonomyMock->id, 404);
    }

    protected function syncExpertMockDefinition(TaxonomyMock $taxonomyMock): void
    {
        abort_unless((string) $taxonomyMock->mock_type === 'expert', 404);

        DB::transaction(function () use ($taxonomyMock): void {
            $orderedRows = TaxonomyMockQuestion::query()
                ->where('taxonomy_mock_id', $taxonomyMock->id)
                ->orderBy('position')
                ->orderBy('id')
                ->get();

            foreach ($orderedRows->values() as $index => $row) {
                $expectedPosition = $index + 1;

                if ((int) $row->position !== $expectedPosition) {
                    $row->update(['position' => $expectedPosition]);
                }
            }

            $questionIds = TaxonomyMockQuestion::query()
                ->where('taxonomy_mock_id', $taxonomyMock->id)
                ->orderBy('position')
                ->pluck('taxonomy_question_id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            $builderPayload = array_merge((array) ($taxonomyMock->builder_payload ?? []), [
                'import_mode' => 'expert',
                'is_expert' => true,
                'question_ids' => $questionIds,
                'max_questions' => (int) data_get($taxonomyMock->summary_payload, 'max_questions', data_get($taxonomyMock->builder_payload, 'max_questions', count($questionIds))),
                'student_view_mode' => (string) data_get($taxonomyMock->summary_payload, 'student_view_mode', data_get($taxonomyMock->builder_payload, 'student_view_mode', 'fixed')),
                'admin_active' => (bool) data_get($taxonomyMock->summary_payload, 'admin_active', data_get($taxonomyMock->builder_payload, 'admin_active', true)),
                'allowed_plan_types' => $this->normalizeAllowedPlanTypes((array) data_get($taxonomyMock->summary_payload, 'allowed_plan_types', data_get($taxonomyMock->builder_payload, 'allowed_plan_types', PlanType::all()))),
            ]);
            $summaryPayload = array_merge((array) ($taxonomyMock->summary_payload ?? []), [
                'is_pyq' => false,
                'is_expert' => true,
                'question_count' => count($questionIds),
                'max_questions' => (int) data_get($taxonomyMock->summary_payload, 'max_questions', data_get($taxonomyMock->builder_payload, 'max_questions', count($questionIds))),
                'student_view_mode' => (string) data_get($taxonomyMock->summary_payload, 'student_view_mode', data_get($taxonomyMock->builder_payload, 'student_view_mode', 'fixed')),
                'admin_active' => (bool) data_get($taxonomyMock->summary_payload, 'admin_active', data_get($taxonomyMock->builder_payload, 'admin_active', true)),
                'allowed_plan_types' => $this->normalizeAllowedPlanTypes((array) data_get($taxonomyMock->summary_payload, 'allowed_plan_types', data_get($taxonomyMock->builder_payload, 'allowed_plan_types', PlanType::all()))),
            ]);

            $taxonomyMock->update([
                'total_questions' => count($questionIds),
                'builder_payload' => $builderPayload,
                'summary_payload' => $summaryPayload,
                'is_active' => $questionIds !== [] && (bool) data_get($summaryPayload, 'admin_active', true),
            ]);
        });
    }

    /**
     * @param  array<int, mixed>  $selectedPlans
     * @return array<int, string>
     */
    protected function normalizeAllowedPlanTypes(array $selectedPlans): array
    {
        $selectedLookup = collect($selectedPlans)
            ->map(fn ($planType) => (string) $planType)
            ->filter(fn (string $planType) => in_array($planType, PlanType::all(), true))
            ->flip();

        $ordered = collect(PlanType::all())
            ->filter(fn (string $planType) => $selectedLookup->has($planType))
            ->values()
            ->all();

        return $ordered === [] ? PlanType::all() : $ordered;
    }

    protected function resolveExpertMockReplacementQuestion(TaxonomyMock $taxonomyMock, string $identifier): ?TaxonomyQuestion
    {
        $trimmed = trim($identifier);

        if ($trimmed === '') {
            return null;
        }

        return TaxonomyQuestion::query()
            ->with('categoryTopic.masterTopic.subject')
            ->where('is_active', true)
            ->where(function ($query) use ($trimmed) {
                if (ctype_digit($trimmed)) {
                    $query->orWhereKey((int) $trimmed);
                }

                $query->orWhere('question_uid', $trimmed);
            })
            ->get()
            ->first(function (TaxonomyQuestion $question) use ($taxonomyMock) {
                return (int) ($question->categoryTopic?->masterTopic?->subject?->taxonomy_exam_id ?? 0) === (int) $taxonomyMock->taxonomy_exam_id;
            });
    }

    protected function mockDetailRouteName(TaxonomyMock $taxonomyMock): string
    {
        return (string) $taxonomyMock->mock_type === 'expert'
            ? 'admin.taxonomy.expert-mocks.show'
            : 'admin.taxonomy.mocks.show';
    }

    /**
     * @return array<string, mixed>|TaxonomyMock
     */
    protected function mockDetailRouteParameters(TaxonomyMock $taxonomyMock): array|TaxonomyMock
    {
        return (string) $taxonomyMock->mock_type === 'expert'
            ? ['taxonomyMock' => $taxonomyMock]
            : $taxonomyMock;
    }

    protected function redirectToMockDetail(TaxonomyMock $taxonomyMock): RedirectResponse
    {
        return redirect()->route(
            $this->mockDetailRouteName($taxonomyMock),
            $this->mockDetailRouteParameters($taxonomyMock)
        );
    }

    protected function streamQuestionImportTemplateExcel(string $mode, ?TaxonomyMock $taxonomyMock = null): StreamedResponse
    {
        $headers = explode(',', $this->bulkQuestionCsvTemplateHeader());
        $rows = $this->questionImportSampleRows($mode, $taxonomyMock);
        $filename = match (true) {
            $mode === 'pyq' => 'taxonomy-pyq-import-template'.($taxonomyMock ? '-'.$taxonomyMock->id : '').'.xlsx',
            $taxonomyMock && (string) $taxonomyMock->mock_type === 'expert' => 'taxonomy-expert-import-template-'.$taxonomyMock->id.'.xlsx',
            default => 'taxonomy-bulk-question-template.xlsx',
        };

        return $this->streamXlsxDownload($filename, $headers, $rows);
    }

    protected function streamXlsxDownload(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $tmpFile = tempnam(sys_get_temp_dir(), 'taxonomy-xlsx-');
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
            .'<sheets><sheet name="Taxonomy Questions" sheetId="1" r:id="rId1"/></sheets>'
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

    /**
     * @return array<int, array<string, string>>
     */
    protected function questionImportSampleRows(string $mode, ?TaxonomyMock $taxonomyMock = null): array
    {
        $pyqExam = $taxonomyMock?->exam?->name ?: 'HSSC Group D';
        $bulkRows = [
            [
                'question_uid' => '',
                'exam' => 'SSC CGL',
                'exam_slug' => '',
                'subject' => 'English Language',
                'subject_slug' => '',
                'master_topic' => 'Reading Comprehension',
                'master_topic_slug' => '',
                'category_topic' => 'Main Idea',
                'category_slug' => '',
                'question_text_en' => 'Choose the correct title for the passage.',
                'question_text_hi' => '',
                'option_a_en' => 'Climate Change',
                'option_b_en' => 'Healthy Diet',
                'option_c_en' => 'Travel Safety',
                'option_d_en' => 'Online Learning',
                'option_e_en' => '',
                'option_a_hi' => '',
                'option_b_hi' => '',
                'option_c_hi' => '',
                'option_d_hi' => '',
                'option_e_hi' => '',
                'correct_option' => 'B',
                'explanation_en' => 'The passage mainly talks about nutritious food habits.',
                'explanation_hi' => '',
                'difficulty' => 'easy',
                'source' => 'Template Sample',
                'tag' => 'english-only-sample',
                'is_active' => 'true',
            ],
            [
                'question_uid' => '',
                'exam' => 'UP TET',
                'exam_slug' => '',
                'subject' => 'Hindi Language',
                'subject_slug' => '',
                'master_topic' => 'Vyakaran',
                'master_topic_slug' => '',
                'category_topic' => 'Sangya',
                'category_slug' => '',
                'question_text_en' => '',
                'question_text_hi' => 'निम्न में से संज्ञा शब्द चुनिए।',
                'option_a_en' => '',
                'option_b_en' => '',
                'option_c_en' => '',
                'option_d_en' => '',
                'option_a_hi' => 'दौड़ना',
                'option_b_hi' => 'सुंदर',
                'option_c_hi' => 'विद्यालय',
                'option_d_hi' => 'तेज़',
                'correct_option' => 'C',
                'explanation_en' => '',
                'explanation_hi' => 'विद्यालय एक व्यक्ति, स्थान या वस्तु के नाम को दर्शाता है।',
                'difficulty' => 'easy',
                'source' => 'Template Sample',
                'tag' => 'hindi-only-sample',
                'is_active' => 'true',
            ],
            [
                'question_uid' => '',
                'exam' => 'HSSC Group D',
                'exam_slug' => '',
                'subject' => 'General Science',
                'subject_slug' => '',
                'master_topic' => 'Biology',
                'master_topic_slug' => '',
                'category_topic' => 'Cell Structure',
                'category_slug' => '',
                'question_text_en' => 'Which organelle is known as the powerhouse of the cell?',
                'question_text_hi' => 'कोशिका का पावरहाउस किस अंगक को कहा जाता है?',
                'option_a_en' => 'Nucleus',
                'option_b_en' => 'Mitochondria',
                'option_c_en' => 'Ribosome',
                'option_d_en' => 'Golgi body',
                'option_e_en' => 'Not attempted',
                'option_a_hi' => 'नाभिक',
                'option_b_hi' => 'माइटोकॉन्ड्रिया',
                'option_c_hi' => 'राइबोसोम',
                'option_d_hi' => 'गोल्जी बॉडी',
                'correct_option' => 'B',
                'explanation_en' => 'Mitochondria release usable energy for the cell.',
                'explanation_hi' => 'माइटोकॉन्ड्रिया कोशिका के लिए उपयोगी ऊर्जा बनाते हैं।',
                'difficulty' => 'easy',
                'source' => 'Template Sample',
                'tag' => 'bilingual-sample',
                'is_active' => 'true',
            ],
        ];

        if ($mode !== 'pyq') {
            return $bulkRows;
        }

        return [
            [
                'question_uid' => 'PYQ-'.Str::upper(Str::slug($pyqExam, '-')).'-001',
                'exam' => $pyqExam,
                'exam_slug' => '',
                'subject' => 'General Science',
                'subject_slug' => '',
                'master_topic' => 'Biology',
                'master_topic_slug' => '',
                'category_topic' => 'Cell Structure',
                'category_slug' => '',
                'question_text_en' => 'Which organelle is known as the powerhouse of the cell?',
                'question_text_hi' => 'कोशिका का पावरहाउस किस अंगक को कहा जाता है?',
                'option_a_en' => 'Nucleus',
                'option_b_en' => 'Mitochondria',
                'option_c_en' => 'Ribosome',
                'option_d_en' => 'Golgi body',
                'option_a_hi' => 'नाभिक',
                'option_b_hi' => 'माइटोकॉन्ड्रिया',
                'option_c_hi' => 'राइबोसोम',
                'option_d_hi' => 'गोल्जी बॉडी',
                'correct_option' => 'B',
                'explanation_en' => 'Mitochondria release usable energy for the cell.',
                'explanation_hi' => 'माइटोकॉन्ड्रिया कोशिका के लिए उपयोगी ऊर्जा बनाते हैं।',
                'difficulty' => 'easy',
                'source' => 'PYQ Template Sample',
                'tag' => 'pyq-paper-row-1',
                'is_active' => 'true',
            ],
            [
                'question_uid' => 'PYQ-'.Str::upper(Str::slug($pyqExam, '-')).'-002',
                'exam' => $pyqExam,
                'exam_slug' => '',
                'subject' => 'General Science',
                'subject_slug' => '',
                'master_topic' => 'Physics',
                'master_topic_slug' => '',
                'category_topic' => 'Motion',
                'category_slug' => '',
                'question_text_en' => 'The SI unit of force is:',
                'question_text_hi' => 'बल की SI इकाई क्या है?',
                'option_a_en' => 'Joule',
                'option_b_en' => 'Pascal',
                'option_c_en' => 'Newton',
                'option_d_en' => 'Watt',
                'option_a_hi' => 'जूल',
                'option_b_hi' => 'पास्कल',
                'option_c_hi' => 'न्यूटन',
                'option_d_hi' => 'वॉट',
                'correct_option' => 'C',
                'explanation_en' => 'Force is measured in newton.',
                'explanation_hi' => 'बल की इकाई न्यूटन होती है।',
                'difficulty' => 'easy',
                'source' => 'PYQ Template Sample',
                'tag' => 'pyq-paper-row-2',
                'is_active' => 'true',
            ],
        ];
    }

    protected function validateQuestionFilters(Request $request): array
    {
        return $request->validate([
            'exam_id' => ['nullable', 'integer', 'exists:taxonomy_exams,id'],
            'subject_id' => ['nullable', 'integer', 'exists:taxonomy_subjects,id'],
            'master_topic_id' => ['nullable', 'integer', 'exists:taxonomy_master_topics,id'],
            'category_topic_id' => ['nullable', 'integer', 'exists:taxonomy_category_topics,id'],
            'question_type' => ['nullable', Rule::in(['all', 'pyq', 'regular'])],
            'scope' => ['nullable', Rule::in(['bank', 'bin'])],
            'search' => ['nullable', 'string', 'max:255'],
            'edit' => ['nullable', 'integer'],
        ]);
    }

    protected function questionIndexRouteParams(array $filters, array $fallback = []): array
    {
        $params = Arr::where($filters, function ($value, $key) {
            if ($key === 'edit') {
                return false;
            }

            if ($key === 'scope') {
                return $value === 'bin';
            }

            return filled($value);
        });

        if ($params !== []) {
            return $params;
        }

        return Arr::where($fallback, fn ($value, $key) => $key === 'scope' ? $value === 'bin' : filled($value));
    }

    protected function buildQuestionsQuery(array $filters)
    {
        return TaxonomyQuestion::query()
            ->with('categoryTopic.masterTopic.subject.exam')
            ->when(($filters['scope'] ?? 'bank') === 'bin', fn ($query) => $query->onlyTrashed())
            ->when($filters['category_topic_id'] ?? null, fn ($query, $categoryId) => $query->where('taxonomy_category_topic_id', $categoryId))
            ->when(
                ($filters['master_topic_id'] ?? null) && ! ($filters['category_topic_id'] ?? null),
                fn ($query) => $query->whereHas('categoryTopic', fn ($categoryQuery) => $categoryQuery->where('taxonomy_master_topic_id', $filters['master_topic_id']))
            )
            ->when(
                ($filters['subject_id'] ?? null) && ! ($filters['master_topic_id'] ?? null),
                fn ($query) => $query->whereHas('categoryTopic.masterTopic', fn ($masterTopicQuery) => $masterTopicQuery->where('taxonomy_subject_id', $filters['subject_id']))
            )
            ->when(
                ($filters['exam_id'] ?? null) && ! ($filters['subject_id'] ?? null),
                fn ($query) => $query->whereHas('categoryTopic.masterTopic.subject', fn ($subjectQuery) => $subjectQuery->where('taxonomy_exam_id', $filters['exam_id']))
            )
            ->when(($filters['question_type'] ?? 'all') === 'pyq', fn ($query) => $query->where('is_pyq', true))
            ->when(($filters['question_type'] ?? 'all') === 'regular', fn ($query) => $query->where('is_pyq', false))
            ->when($filters['search'] ?? null, function ($query, $search) {
                $like = '%'.$search.'%';

                $query->where(function ($searchQuery) use ($like, $search) {
                    $searchQuery
                        ->where('id', $search)
                        ->orWhere('question_uid', 'like', $like)
                          ->orWhere('question_text', 'like', $like)
                          ->orWhere('source_name', 'like', $like)
                          ->orWhere('pyq_year', 'like', $like)
                          ->orWhere('language', 'like', $like)
                          ->orWhere('difficulty', 'like', $like)
                        ->orWhereHas('categoryTopic', function ($categoryQuery) use ($like) {
                            $categoryQuery
                                ->where('name', 'like', $like)
                                ->orWhere('slug', 'like', $like)
                                ->orWhereHas('masterTopic', function ($masterTopicQuery) use ($like) {
                                    $masterTopicQuery
                                        ->where('name', 'like', $like)
                                        ->orWhere('slug', 'like', $like)
                                        ->orWhereHas('subject', function ($subjectQuery) use ($like) {
                                            $subjectQuery
                                                ->where('name', 'like', $like)
                                                ->orWhere('slug', 'like', $like);
                                        });
                                });
                        });
                  });
              });
    }

    protected function questionTypeFilters(): array
    {
        return [
            ['value' => 'all', 'label' => 'All Questions'],
            ['value' => 'pyq', 'label' => 'PYQ Only'],
            ['value' => 'regular', 'label' => 'Regular Only'],
        ];
    }
}
