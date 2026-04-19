<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MockAttempt;
use App\Models\MockTest;
use App\Services\MockBuilderService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

class MockManagerController extends Controller
{
    public function __construct(
        protected MockBuilderService $builder
    ) {
    }

    public function index(Request $request): View
    {
        $filters = [
            'q' => (string) $request->input('q', ''),
            'exam_id' => (string) $request->input('exam_id', ''),
            'type' => (string) $request->input('type', ''),
            'status' => (string) $request->input('status', ''),
            'visibility' => (string) $request->input('visibility', ''),
            'view' => (string) $request->input('view', 'all'),
            'sort' => (string) $request->input('sort', 'updated_desc'),
        ];

        $mocks = MockTest::query()
            ->with('exam')
            ->withCount('attempts')
            ->withAvg('attempts as avg_score', 'score')
            ->withAvg('attempts as avg_accuracy', 'accuracy');

        if ($request->filled('q')) {
            $search = trim((string) $request->input('q'));
            $mocks->where(function (Builder $query) use ($search) {
                $query->where('title', 'like', '%'.$search.'%')
                    ->orWhere('slug', 'like', '%'.$search.'%')
                    ->orWhereRaw('JSON_UNQUOTE(JSON_EXTRACT(meta, "$.code")) like ?', ['%'.$search.'%'])
                    ->orWhereHas('exam', fn (Builder $examQuery) => $examQuery->where('name', 'like', '%'.$search.'%'));

                if (is_numeric($search)) {
                    $query->orWhere('id', (int) $search);
                }
            });
        }

        if ($request->filled('exam_id')) {
            $mocks->where('exam_id', $request->integer('exam_id'));
        }

        if ($request->filled('type')) {
            $mocks->where('category', $request->input('type'));
        }

        if ($request->filled('status')) {
            $mocks->where('status', $request->input('status'));
        }

        if ($request->filled('visibility')) {
            $mocks->where('visibility_plan', $request->input('visibility'));
        }

        match ((string) $request->input('view', 'all')) {
            'active' => $mocks->where('status', 'active'),
            'draft' => $mocks->where('status', 'draft'),
            'archived' => $mocks->where('status', 'archived'),
            'high_attempt' => $mocks->having('attempts_count', '>=', 5),
            'zero_attempt' => $mocks->having('attempts_count', '=', 0),
            default => null,
        };

        match ((string) $request->input('sort', 'updated_desc')) {
            'title' => $mocks->orderBy('title'),
            'attempts' => $mocks->orderByDesc('attempts_count')->orderByDesc('updated_at'),
            'avg_score' => $mocks->orderByDesc('avg_score')->orderByDesc('updated_at'),
            'updated_asc' => $mocks->oldest('updated_at'),
            default => $mocks->latest('updated_at'),
        };

        $mocks = $mocks->paginate(12)->withQueryString();
        $mocks->getCollection()->transform(function (MockTest $mock) {
            $meta = $mock->meta ?? [];
            $mock->resolved_exam_name = $mock->exam?->name;
            $mock->code = $meta['code'] ?? null;
            $mock->type = $mock->category;
            $mock->mode = $mock->category;
            $mock->visibility = $mock->visibility_plan;
            $mock->release_at = $meta['release_at'] ?? null;
            $mock->negative_mark = $meta['negative_mark'] ?? 1;
            $mock->subject_name = null;
            if (! empty($meta['subject_id'])) {
                $mock->subject_name = optional(\App\Models\Subject::query()->find($meta['subject_id']))->name;
            }
            $mock->avg_score = round((float) ($mock->avg_score ?? 0), 1);
            $mock->avg_accuracy = round((float) ($mock->avg_accuracy ?? 0), 1);
            $mock->avg_completion_rate = $mock->attempts_count > 0
                ? round((MockAttempt::query()->where('mock_test_id', $mock->id)->where('status', 'submitted')->count() / max(1, $mock->attempts_count)) * 100, 1)
                : 0;
            return $mock;
        });

        return view('admin.mocks.index', [
            'filters' => $filters,
            'data' => [
                'mocks' => $mocks,
                'options' => $this->builder->options($filters['exam_id'] ?: null),
                'cards' => $this->builder->managerCards(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $config = $this->builder->defaultConfig();
        $config['exam_id'] = (string) $request->input('exam_id', '');
        $preview = $this->builder->preview($config);

        return $this->renderForm(null, $config, $preview);
    }

    public function edit(MockTest $mock): View
    {
        $config = $this->builder->configFromMock($mock);
        $preview = $this->builder->preview($config);

        return $this->renderForm($mock, $config, $preview);
    }

    public function store(Request $request): View|RedirectResponse
    {
        return $this->handleSubmit($request, new MockTest());
    }

    public function update(Request $request, MockTest $mock): View|RedirectResponse
    {
        return $this->handleSubmit($request, $mock);
    }

    public function duplicate(MockTest $mock): RedirectResponse
    {
        $copy = $this->builder->duplicate($mock);

        return redirect()
            ->route('admin.mocks.edit', $copy)
            ->with('status', 'Mock duplicated into draft mode.');
    }

    public function status(Request $request, MockTest $mock): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:draft,active,inactive,archived'],
        ]);

        if ($data['status'] === 'active') {
            $preview = $this->builder->preview($this->builder->configFromMock($mock));
            if ($preview['state'] !== 'ready') {
                return back()->withErrors([
                    'status' => 'This mock still has preview gaps. Open builder, review preview, then publish it.',
                ]);
            }
        }

        $mock->update(['status' => $data['status']]);

        return back()->with('status', 'Mock status updated.');
    }

    protected function handleSubmit(Request $request, MockTest $mock): View|RedirectResponse
    {
        $config = $this->builder->configFromRequest($request, $mock->exists ? $mock : null);
        $preview = $this->builder->preview($config);
        $previewSignature = $this->builder->previewSignature($config);
        $action = (string) $request->input('action', 'draft');

        $validator = validator($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'type' => ['required', 'in:full,sectional'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'visibility' => ['required', 'in:all,trial,premium'],
            'status' => ['nullable', 'in:draft,active,inactive,archived'],
            'total_questions' => ['required', 'integer', 'min:1'],
            'duration_minutes' => ['required', 'integer', 'min:1'],
        ]);

        if ($config['type'] === 'sectional' && ! filled($config['subject_id'])) {
            $validator->after(function ($validator) {
                $validator->errors()->add('subject_id', 'Sectional mock ke liye subject required hai.');
            });
        }

        if ($validator->fails()) {
            return $this->renderForm($mock->exists ? $mock : null, $config, $preview, $validator->errors());
        }

        if ($action === 'preview') {
            return $this->renderForm(
                $mock->exists ? $mock : null,
                $config,
                $preview,
                new MessageBag(),
                'Preview refreshed. Review the generated question composition before publishing.'
            );
        }

        if ($action === 'publish' && (string) $request->input('preview_signature', '') !== $previewSignature) {
            return $this->renderForm(
                $mock->exists ? $mock : null,
                $config,
                $preview,
                new MessageBag([
                    'preview' => 'Publish karne se pehle current configuration ka fresh preview run karo.',
                ])
            );
        }

        try {
            $savedMock = $this->builder->persist($mock, $config, $preview, $action);
        } catch (ValidationException $exception) {
            return $this->renderForm(
                $mock->exists ? $mock : null,
                $config,
                $preview,
                new MessageBag($exception->errors())
            );
        }

        return redirect()
            ->route('admin.mocks.edit', $savedMock)
            ->with('status', match ($action) {
                'publish' => 'Mock published successfully.',
                'archive' => 'Mock archived successfully.',
                default => 'Mock draft saved successfully.',
            });
    }

    protected function buildFormPayload(?MockTest $mock, array $config, array $preview): array
    {
        $examId = $config['exam_id'] ?: ($mock?->exam_id ? (string) $mock->exam_id : null);
        $options = $this->builder->options($examId);

        return [
            'mock' => $mock,
            'config' => $config,
            'preview' => $preview,
            'preview_signature' => $this->builder->previewSignature($config),
            'options' => $options,
            'attempts' => $this->builder->attemptsForMock($mock),
            'subject_analysis' => $this->builder->subjectAnalysisForMock($mock),
            'analyticsRouteAvailable' => RouteFacade::has('admin.testing.analytics'),
        ];
    }

    protected function renderForm(?MockTest $mock, array $config, array $preview, ?MessageBag $errors = null, ?string $inlineStatus = null): View
    {
        $errorBag = new ViewErrorBag();
        $errorBag->put('default', $errors ?? new MessageBag());

        return view('admin.mocks.form', [
            'form' => $this->buildFormPayload($mock, $config, $preview),
            'errors' => $errorBag,
            'inlineStatus' => $inlineStatus,
        ]);
    }
}
