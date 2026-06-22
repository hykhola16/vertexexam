<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreJobRecruitmentRequest;
use App\Http\Requests\Admin\UpdateJobRecruitmentRequest;
use App\Models\JobDepartment;
use App\Models\JobRecruitment;
use App\Models\JobOrganization;
use App\Services\Jobs\RecruitmentLifecycleService;
use App\Support\Jobs\JobsAdminSidebar;
use App\Support\Jobs\RecruitmentLifecycleOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class JobsAdminUpdateController extends Controller
{
    public function __construct(
        private readonly RecruitmentLifecycleService $lifecycleService
    ) {
    }

    public function create(Request $request): View
    {
        $this->authorize('create', JobRecruitment::class);

        $type = $this->normalizeType((string) $request->query('type', old('update_type', '')));
        $selectedRecruitment = Schema::hasTable('job_recruitments') && $request->filled('recruitment')
            ? JobRecruitment::query()->with(['updates', 'latestUpdate'])->find($request->integer('recruitment'))
            : null;

        return $this->renderForm($request, 'create', null, $selectedRecruitment, $type);
    }

    public function store(StoreJobRecruitmentRequest $request): RedirectResponse
    {
        $this->authorize('create', JobRecruitment::class);

        if (! $this->lifecycleService->tablesReady()) {
            return back()->withInput()->withErrors([
                'jobs_lifecycle' => 'Jobs lifecycle tables are not migrated yet. Please run php artisan migrate first.',
            ]);
        }

        $data = $this->normalizePublishIntent($this->prepareMasterSelections($request->validated()));

        $recruitment = match ($data['workflow_mode']) {
            'historical_lifecycle' => $this->lifecycleService->createHistoricalRecruitment($data, $request->user()),
            'existing_lifecycle' => $this->lifecycleService->addExistingRecruitmentUpdate($data, $request->user()),
            default => $this->lifecycleService->createNewRecruitment($data, $request->user()),
        };

        return redirect()
            ->route('jobs.admin.edit', $recruitment)
            ->with('status', 'Recruitment lifecycle saved successfully. You can continue managing stages from the edit console.')
            ->with('jobs_admin_update_saved', true);
    }

    public function edit(Request $request, JobRecruitment $recruitment): View
    {
        $this->authorize('view', $recruitment);

        $recruitment->load([
            'latestUpdate',
            'updates',
            'dates',
            'admitCards',
            'answerKeyReleases.items',
            'results',
            'importantLinks',
            'requiredDocuments',
            'selectionStages',
            'feeRules',
            'vacancyDistributions',
            'relatedRecruitments',
            'revisions',
        ]);

        return $this->renderForm($request, 'edit', $recruitment, $recruitment, $recruitment->current_stage ?? '');
    }

    public function update(UpdateJobRecruitmentRequest $request, JobRecruitment $recruitment): RedirectResponse
    {
        $this->authorize('update', $recruitment);

        if (! $this->lifecycleService->tablesReady()) {
            return back()->withInput()->withErrors([
                'jobs_lifecycle' => 'Jobs lifecycle tables are not migrated yet. Please run php artisan migrate first.',
            ]);
        }

        $updatedRecruitment = $this->lifecycleService->saveFromForm($this->normalizePublishIntent($this->prepareMasterSelections($request->validated())), $request->user(), $recruitment);

        return redirect()
            ->route('jobs.admin.edit', $updatedRecruitment)
            ->with('status', 'Recruitment lifecycle changes saved successfully.')
            ->with('jobs_admin_update_saved', true);
    }

    private function renderForm(
        Request $request,
        string $mode,
        ?JobRecruitment $editingRecruitment,
        ?JobRecruitment $selectedRecruitment,
        string $defaultType
    ): View {
        $recruitments = $this->lifecycleService->adminRecruitments();
        $referenceRows = $recruitments->isNotEmpty() ? $this->relatedUpdatesFromDb($recruitments) : $this->dashboardRowsFallback();
        $organizations = $this->organizationOptions();
        $departments = $this->departmentOptions();

        $formState = $editingRecruitment
            ? $this->lifecycleService->buildFormState($editingRecruitment)
            : array_merge($this->lifecycleService->buildFormState(), [
                'selectedType' => old('update_type', $defaultType),
            ]);

        return view('jobs.admin.updates.create', [
            'mode' => $mode,
            'recruitment' => $editingRecruitment,
            'fieldDefaults' => $this->lifecycleService->fieldDefaults($editingRecruitment),
            'selectedType' => $formState['selectedType'] ?? $defaultType,
            'selectedRecruitment' => $selectedRecruitment,
            'timeline' => $editingRecruitment ? $this->lifecycleService->buildTimeline($editingRecruitment) : [],
            'sidebarItems' => $this->sidebarItems(),
            'activeTab' => (string) $request->query('tab', ($mode === 'edit' ? 'overview' : 'create-workflow')),
            'updateTypes' => [
                [
                    'value' => 'job_vacancy',
                    'label' => 'Job Vacancy',
                    'description' => 'Create the parent recruitment and initial vacancy stage',
                    'icon' => 'briefcase-business',
                    'accent' => '#7C3AED',
                    'soft' => '#F3E8FF',
                ],
                [
                    'value' => 'result',
                    'label' => 'Result',
                    'description' => 'Publish result, merit list, cut-off or scorecard stages',
                    'icon' => 'trophy',
                    'accent' => '#16A34A',
                    'soft' => '#DCFCE7',
                ],
                [
                    'value' => 'admit_card',
                    'label' => 'Admit Card',
                    'description' => 'Publish hall ticket, exam city or call letter stages',
                    'icon' => 'badge-id-card',
                    'accent' => '#2563EB',
                    'soft' => '#DBEAFE',
                ],
                [
                    'value' => 'answer_key',
                    'label' => 'Answer Key',
                    'description' => 'Publish provisional, revised or final answer key stages',
                    'icon' => 'key-round',
                    'accent' => '#F97316',
                    'soft' => '#FFEDD5',
                ],
            ],
            'formOptions' => [
                'organizations' => $organizations,
                'departments' => $departments,
                'languages' => ['English', 'Hindi', 'Bilingual'],
                'countries' => ['India'],
                'scopes' => ['All India', 'State Level', 'District Level', 'Department Level', 'Zone / Region Level'],
                'states' => ['Haryana', 'Punjab', 'Rajasthan', 'Uttar Pradesh', 'Delhi', 'All India'],
                'districts' => [
                    'Haryana' => ['Ambala', 'Bhiwani', 'Faridabad', 'Gurugram', 'Hisar', 'Jhajjar', 'Jind', 'Karnal', 'Kurukshetra'],
                    'Punjab' => ['Amritsar', 'Ludhiana', 'Patiala'],
                    'Rajasthan' => ['Jaipur', 'Ajmer', 'Jodhpur'],
                    'Uttar Pradesh' => ['Lucknow', 'Kanpur', 'Prayagraj'],
                    'Delhi' => ['Central Delhi', 'North Delhi', 'South Delhi'],
                ],
                'jobCategories' => ['SSC', 'HSSC', 'Railway', 'Banking', 'Police', 'Teaching', 'Defence', 'Health', 'State PSC', 'Other'],
                'jobTypes' => ['Group A', 'Group B', 'Group C', 'Group D', 'Police', 'Clerk', 'Teaching', 'Technical', 'Non-Technical', 'Apprenticeship', 'Contractual'],
                'employmentTypes' => ['Permanent', 'Temporary', 'Contract', 'Apprenticeship', 'Regular', 'Part-time', 'Not specified'],
                'applicationModes' => ['Online', 'Offline', 'Both', 'Not applicable'],
                'examModes' => ['CBT', 'OMR', 'Offline Written', 'Interview only', 'Multiple stages', 'Not specified'],
                'vacancyDateStatuses' => ['To Be Announced', 'Tentative', 'Confirmed'],
                'resultStatuses' => ['Released', 'Provisional', 'Revised', 'Final', 'Withheld', 'Upcoming'],
                'resultTypes' => RecruitmentLifecycleOptions::RESULT_TYPES,
                'admitStatuses' => ['Upcoming', 'Released', 'Revised', 'Closed'],
                'answerKeyTypes' => RecruitmentLifecycleOptions::ANSWER_KEY_RELEASE_TYPES,
                'verificationStatuses' => RecruitmentLifecycleOptions::VERIFICATION_STATUSES,
                'publishStatuses' => RecruitmentLifecycleOptions::PUBLISH_STATUSES,
                'linkTypes' => RecruitmentLifecycleOptions::LINK_TYPES,
                'feeCategories' => ['General', 'OBC', 'EWS', 'SC', 'ST', 'PwD', 'Women', 'Ex-Servicemen'],
                'genders' => ['All', 'Male', 'Female', 'Other'],
                'distributionTabs' => [
                    ['key' => 'state', 'label' => 'State / Region Wise'],
                    ['key' => 'district', 'label' => 'District Wise'],
                    ['key' => 'department', 'label' => 'Department Wise'],
                    ['key' => 'post', 'label' => 'Post Wise'],
                    ['key' => 'category', 'label' => 'Category Wise'],
                    ['key' => 'gender', 'label' => 'Gender Wise'],
                    ['key' => 'zone', 'label' => 'Zone Wise'],
                ],
                'relatedUpdates' => $referenceRows,
                'verificationAdmins' => ['Admin User', 'Vertex Content Lead', 'Jobs Review Desk'],
                'workflowModes' => RecruitmentLifecycleOptions::workflowModeOptions(),
                'advancedLifecycleTypes' => [
                    'application_update',
                    'application_extended',
                    'correction_window',
                    'exam_date',
                    'exam_city',
                    'exam_completed',
                    'revised_answer_key',
                    'final_answer_key',
                    'scorecard',
                    'cutoff',
                    'merit_list',
                    'waiting_list',
                    'document_verification',
                    'physical_test',
                    'skill_test',
                    'interview',
                    'final_selection',
                    'cancelled',
                    'other',
                ],
                'recruitments' => $recruitments->map(fn (JobRecruitment $recruitment) => [
                    'id' => $recruitment->id,
                    'public_id' => $recruitment->public_id,
                    'title' => $recruitment->title,
                    'organization' => $recruitment->organization_name,
                    'exam_name' => $recruitment->exam_name,
                    'short_description' => $recruitment->short_description,
                    'year' => $recruitment->recruitment_year,
                    'slug' => $recruitment->slug,
                    'current_stage' => $recruitment->current_stage,
                    'overall_status' => $recruitment->overall_status,
                    'publish_status' => $recruitment->publish_status,
                    'published_at' => optional($recruitment->published_at)->format('d M Y'),
                    'lifecycle_stages' => $recruitment->updates->pluck('type')->map(fn (string $type) => str_replace('_', ' ', $type))->map(fn (string $type) => ucwords($type))->implode(', '),
                    'url' => route('jobs.show', $recruitment->slug),
                ])->values()->all(),
            ],
            'formState' => $formState,
        ]);
    }

    private function normalizeType(string $type): string
    {
        $map = [
            'job-vacancy' => 'job_vacancy',
            'job_vacancy' => 'job_vacancy',
            'result' => 'result',
            'admit-card' => 'admit_card',
            'admit_card' => 'admit_card',
            'answer-key' => 'answer_key',
            'answer_key' => 'answer_key',
        ];

        return $map[$type] ?? $type;
    }

    private function sidebarItems(): array
    {
        return JobsAdminSidebar::items();
    }

    private function organizationOptions(): array
    {
        if (! Schema::hasTable('job_organizations')) {
            return [];
        }

        return JobOrganization::query()
            ->orderBy('name')
            ->orderBy('scope_type')
            ->orderBy('state_name')
            ->get()
            ->unique('name')
            ->map(fn (JobOrganization $organization) => [
                'value' => $organization->name,
                'label' => $organization->name,
            ])
            ->values()
            ->all();
    }

    private function departmentOptions(): array
    {
        if (! Schema::hasTable('job_departments')) {
            return [];
        }

        return JobDepartment::query()
            ->orderBy('name')
            ->orderBy('scope_type')
            ->orderBy('state_name')
            ->get()
            ->unique('name')
            ->map(fn (JobDepartment $department) => [
                'value' => $department->name,
                'label' => $department->name,
            ])
            ->values()
            ->all();
    }

    private function formatMasterOptionLabel(string $name, ?string $scopeType, ?string $stateName): string
    {
        $meta = [ucfirst($scopeType ?: 'central')];

        if ($stateName) {
            $meta[] = $stateName;
        }

        return $name.' ('.implode(' • ', $meta).')';
    }

    private function prepareMasterSelections(array $data): array
    {
        $data['organization'] = $this->resolveMasterSelection(
            (string) ($data['organization'] ?? ''),
            (string) ($data['organization_create_name'] ?? ''),
            (string) ($data['organization_create_scope_type'] ?? 'central'),
            (string) ($data['organization_create_state_name'] ?? ''),
            'organization'
        );

        $data['department'] = $this->resolveMasterSelection(
            (string) ($data['department'] ?? ''),
            (string) ($data['department_create_name'] ?? ''),
            (string) ($data['department_create_scope_type'] ?? 'central'),
            (string) ($data['department_create_state_name'] ?? ''),
            'department'
        );

        return $data;
    }

    private function normalizePublishIntent(array $data): array
    {
        if (($data['intent'] ?? 'draft') === 'publish') {
            $data['status'] = 'Published';
        }

        return $data;
    }

    private function resolveMasterSelection(
        string $selectedValue,
        string $createName,
        string $scopeType,
        string $stateName,
        string $kind
    ): ?string {
        $selectedValue = trim($selectedValue);

        if ($selectedValue !== '__create__') {
            return $selectedValue !== '' ? $selectedValue : null;
        }

        $name = trim($createName);
        if ($name === '') {
            return null;
        }

        $scopeType = $scopeType === 'state' ? 'state' : 'central';
        $stateName = $scopeType === 'state' ? trim($stateName) : null;

        if ($kind === 'organization' && Schema::hasTable('job_organizations')) {
            return JobOrganization::query()->firstOrCreate([
                'name' => $name,
                'scope_type' => $scopeType,
                'state_name' => $stateName ?: null,
            ])->name;
        }

        if ($kind === 'department' && Schema::hasTable('job_departments')) {
            return JobDepartment::query()->firstOrCreate([
                'name' => $name,
                'scope_type' => $scopeType,
                'state_name' => $stateName ?: null,
            ])->name;
        }

        return $name;
    }

    private function relatedUpdatesFromDb($recruitments): array
    {
        return $recruitments
            ->map(fn (JobRecruitment $row) => [
                'id' => $row->id,
                'title' => $row->title,
                'organization' => $row->organization_name,
                'type' => ucwords(str_replace('_', ' ', $row->current_stage ?? 'job_vacancy')),
                'status' => $row->overall_status ?? $row->publish_status,
            ])
            ->values()
            ->all();
    }

    private function dashboardRowsFallback(): array
    {
        return [
            ['id' => 0, 'title' => 'HSSC CET Group D Recruitment 2026', 'organization' => 'Haryana Staff Selection Commission', 'type' => 'Job Vacancy', 'status' => 'Open'],
            ['id' => 0, 'title' => 'Haryana Police Constable Admit Card', 'organization' => 'Haryana Police Department', 'type' => 'Admit Card', 'status' => 'Upcoming'],
            ['id' => 0, 'title' => 'CET Answer Key 2026', 'organization' => 'Haryana Staff Selection Commission', 'type' => 'Answer Key', 'status' => 'Released'],
            ['id' => 0, 'title' => 'HSSC Group C Result 2024', 'organization' => 'Haryana Staff Selection Commission', 'type' => 'Result', 'status' => 'Released'],
        ];
    }
}
