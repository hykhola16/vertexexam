<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JobDepartment;
use App\Models\JobOrganization;
use App\Models\JobNotificationCampaign;
use App\Models\JobNotificationOperationalAlert;
use App\Models\JobRecruitment;
use App\Support\Jobs\JobsAdminSidebar;
use App\Support\Jobs\RecruitmentLifecycleOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator as PaginationLengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class JobsAdminWorkspaceController extends Controller
{
    public function show(Request $request, string $section): View
    {
        $meta = $this->sectionMeta()[$section] ?? abort(404);
        $search = trim((string) $request->query('search', ''));
        $workspaceReady = Schema::hasTable('job_recruitments');

        if ($section === 'organizations') {
            [$cards, $rows, $columns, $emptyState, $toolbarActions] = $this->buildOrganizationWorkspace($search, $request);
        } else {
            [$cards, $rows, $columns, $emptyState, $toolbarActions] = match ($section) {
                'settings' => $this->buildSettingsWorkspace($request),
                'system-health' => $this->buildSystemHealthWorkspace($request),
                default => $workspaceReady
                    ? $this->buildRecruitmentWorkspace($section, $search, $request)
                    : $this->emptyWorkspace('Run `php artisan migrate` to load the jobs lifecycle workspace data first.'),
            };
        }

        return view('jobs.admin.sections.index', [
            'sidebarItems' => JobsAdminSidebar::items(),
            'workspaceMeta' => $meta,
            'workspaceSection' => $section,
            'workspaceReady' => $workspaceReady,
            'filters' => ['search' => $search],
            'summaryCards' => $cards,
            'rows' => $rows,
            'columns' => $columns,
            'emptyState' => $emptyState,
            'toolbarActions' => $toolbarActions,
        ]);
    }

    private function sectionMeta(): array
    {
        return [
            'job-posts' => [
                'eyebrow' => 'Jobs Workspace',
                'title' => 'Job Posts',
                'subtitle' => 'Browse and manage every recruitment lifecycle record from one indexed workspace.',
            ],
            'categories' => [
                'eyebrow' => 'Classification',
                'title' => 'Categories',
                'subtitle' => 'See which job categories are active, verified, and most used across the jobs portal.',
            ],
            'organizations' => [
                'eyebrow' => 'Classification',
                'title' => 'Organizations / Departments',
                'subtitle' => 'Create and manage central or state-level organizations and departments for the jobs portal.',
            ],
            'locations' => [
                'eyebrow' => 'Coverage',
                'title' => 'Locations',
                'subtitle' => 'Review where jobs are being published across states, districts, and scope levels.',
            ],
            'job-types' => [
                'eyebrow' => 'Coverage',
                'title' => 'Job Types',
                'subtitle' => 'Monitor role categories, employment types, and job-type usage with real database counts.',
            ],
            'results' => [
                'eyebrow' => 'Lifecycle',
                'title' => 'Results',
                'subtitle' => 'Inspect result-stage recruitments and linked result releases without opening each record manually.',
            ],
            'admit-cards' => [
                'eyebrow' => 'Lifecycle',
                'title' => 'Admit Cards',
                'subtitle' => 'Track recruitments that already contain admit card stages and public release metadata.',
            ],
            'answer-keys' => [
                'eyebrow' => 'Lifecycle',
                'title' => 'Answer Keys',
                'subtitle' => 'Review answer-key ready recruitments and release volume from the jobs lifecycle tables.',
            ],
            'featured-updates' => [
                'eyebrow' => 'Publishing',
                'title' => 'Featured Updates',
                'subtitle' => 'See which recruitments are currently featured or pinned for the public jobs experience.',
            ],
            'seo-slugs' => [
                'eyebrow' => 'Publishing',
                'title' => 'SEO / Slugs',
                'subtitle' => 'Audit public job slugs, publication state, and preview URLs in one place.',
            ],
            'settings' => [
                'eyebrow' => 'Operations',
                'title' => 'Jobs Settings',
                'subtitle' => 'Open the relevant global workspaces that influence jobs publishing, pricing, branding, and alerts.',
            ],
            'system-health' => [
                'eyebrow' => 'Operations',
                'title' => 'Jobs System Health',
                'subtitle' => 'Surface jobs-specific readiness, draft backlog, notification alerts, and operational hand-off links.',
            ],
        ];
    }

    private function buildRecruitmentWorkspace(string $section, string $search, Request $request): array
    {
        return match ($section) {
            'job-posts' => $this->buildJobPostsWorkspace($search),
            'categories' => $this->buildGroupedWorkspace(
                titleField: 'category_name',
                search: $search,
                columns: [
                    ['key' => 'name', 'label' => 'Category'],
                    ['key' => 'updates', 'label' => 'Updates'],
                    ['key' => 'published', 'label' => 'Published'],
                    ['key' => 'verified', 'label' => 'Verified'],
                    ['key' => 'featured', 'label' => 'Featured'],
                    ['key' => 'latest', 'label' => 'Latest Activity'],
                ],
                summaryBuilder: fn (): array => [
                    ['label' => 'Tracked Categories', 'value' => $this->countDistinct('category_name'), 'tone' => 'purple'],
                    ['label' => 'Published Categories', 'value' => $this->countDistinct('category_name', fn (Builder $query) => $query->where('publish_status', 'Published')), 'tone' => 'green'],
                    ['label' => 'Verified Categories', 'value' => $this->countDistinct('category_name', fn (Builder $query) => $query->where('verification_status', 'Verified')), 'tone' => 'blue'],
                    ['label' => 'Featured Categories', 'value' => $this->countDistinct('category_name', fn (Builder $query) => $query->where('is_featured', true)), 'tone' => 'orange'],
                ],
                rowMapper: fn (object $row): array => [
                    'name' => $row->bucket_name ?: 'Unassigned',
                    'updates' => $row->updates_count,
                    'published' => $row->published_count,
                    'verified' => $row->verified_count,
                    'featured' => $row->featured_count,
                    'latest' => $this->formatDateTimeValue($row->latest_activity_at),
                    'actions' => [
                        ['label' => 'Open Posts', 'href' => route('jobs.admin.job-posts.index', ['search' => $row->bucket_name])],
                    ],
                ],
                emptyState: 'No job categories have been assigned yet.'
            ),
            'organizations' => $this->buildGroupedWorkspace(
                titleField: 'organization_name',
                search: $search,
                columns: [
                    ['key' => 'name', 'label' => 'Organization'],
                    ['key' => 'departments', 'label' => 'Departments Used'],
                    ['key' => 'updates', 'label' => 'Updates'],
                    ['key' => 'published', 'label' => 'Published'],
                    ['key' => 'verified', 'label' => 'Verified'],
                    ['key' => 'latest', 'label' => 'Latest Activity'],
                ],
                summaryBuilder: fn (): array => [
                    ['label' => 'Organizations', 'value' => $this->countDistinct('organization_name'), 'tone' => 'purple'],
                    ['label' => 'Departments Tagged', 'value' => $this->countDistinct('department_name'), 'tone' => 'blue'],
                    ['label' => 'Published Bodies', 'value' => $this->countDistinct('organization_name', fn (Builder $query) => $query->where('publish_status', 'Published')), 'tone' => 'green'],
                    ['label' => 'Featured Bodies', 'value' => $this->countDistinct('organization_name', fn (Builder $query) => $query->where('is_featured', true)), 'tone' => 'orange'],
                ],
                rowMapper: fn (object $row): array => [
                    'name' => $row->bucket_name ?: 'Unassigned',
                    'departments' => $row->secondary_count,
                    'updates' => $row->updates_count,
                    'published' => $row->published_count,
                    'verified' => $row->verified_count,
                    'latest' => $this->formatDateTimeValue($row->latest_activity_at),
                    'actions' => [
                        ['label' => 'Open Posts', 'href' => route('jobs.admin.job-posts.index', ['search' => $row->bucket_name])],
                    ],
                ],
                emptyState: 'No organizations have been tagged yet.',
                secondaryField: 'department_name'
            ),
            'locations' => $this->buildLocationsWorkspace($search),
            'job-types' => $this->buildJobTypesWorkspace($search),
            'results' => $this->buildLifecycleListWorkspace(
                title: 'Results',
                search: $search,
                filter: fn (Builder $query) => $query->where(function (Builder $nested): void {
                    $nested->whereIn('current_stage', ['result', 'scorecard', 'cutoff', 'merit_list', 'waiting_list', 'final_selection'])
                        ->orWhereHas('results');
                }),
                countColumn: 'results_count',
                countLabel: 'Result Releases',
                emptyState: 'No result-stage recruitments are available yet.'
            ),
            'admit-cards' => $this->buildLifecycleListWorkspace(
                title: 'Admit Cards',
                search: $search,
                filter: fn (Builder $query) => $query->where(function (Builder $nested): void {
                    $nested->where('current_stage', 'admit_card')->orWhereHas('admitCards');
                }),
                countColumn: 'admit_cards_count',
                countLabel: 'Admit Card Stages',
                emptyState: 'No admit-card stages are available yet.'
            ),
            'answer-keys' => $this->buildLifecycleListWorkspace(
                title: 'Answer Keys',
                search: $search,
                filter: fn (Builder $query) => $query->where(function (Builder $nested): void {
                    $nested->whereIn('current_stage', ['answer_key', 'revised_answer_key', 'final_answer_key'])
                        ->orWhereHas('answerKeyReleases');
                }),
                countColumn: 'answer_key_releases_count',
                countLabel: 'Answer Key Releases',
                emptyState: 'No answer-key stages are available yet.'
            ),
            'featured-updates' => $this->buildFeaturedWorkspace($search),
            'seo-slugs' => $this->buildSeoWorkspace($search),
            default => $this->emptyWorkspace('This workspace is not available.'),
        };
    }

    private function buildOrganizationWorkspace(string $search, Request $request): array
    {
        $organizationQuery = JobOrganization::query();
        $departmentQuery = JobDepartment::query();

        if ($search !== '') {
            $organizationQuery->where(function (Builder $builder) use ($search): void {
                $builder->where('name', 'like', '%'.$search.'%')
                    ->orWhere('scope_type', 'like', '%'.$search.'%')
                    ->orWhere('state_name', 'like', '%'.$search.'%');
            });

            $departmentQuery->where(function (Builder $builder) use ($search): void {
                $builder->where('name', 'like', '%'.$search.'%')
                    ->orWhere('scope_type', 'like', '%'.$search.'%')
                    ->orWhere('state_name', 'like', '%'.$search.'%');
            });
        }

        $organizations = $organizationQuery->orderByDesc('created_at')->get()->map(function (JobOrganization $organization): array {
            $scopeType = $organization->scope_type === 'state' ? 'State' : 'Central';

            return [
                'kind' => 'Organization',
                'name' => $organization->name,
                'description' => $scopeType.' organization',
                'scope_type' => $scopeType,
                'state_name' => $organization->scope_type === 'state' ? ($organization->state_name ?: 'Not set') : 'All India',
                'latest' => $this->formatDateTimeValue($organization->updated_at ?: $organization->created_at),
                'created_at' => $organization->created_at,
                'actions' => [],
            ];
        });

        $departments = $departmentQuery->orderByDesc('created_at')->get()->map(function (JobDepartment $department): array {
            $scopeType = $department->scope_type === 'state' ? 'State' : 'Central';

            return [
                'kind' => 'Department',
                'name' => $department->name,
                'description' => $scopeType.' department',
                'scope_type' => $scopeType,
                'state_name' => $department->scope_type === 'state' ? ($department->state_name ?: 'Not set') : 'All India',
                'latest' => $this->formatDateTimeValue($department->updated_at ?: $department->created_at),
                'created_at' => $department->created_at,
                'actions' => [],
            ];
        });

        $rows = $organizations
            ->merge($departments)
            ->sortByDesc(fn (array $row) => optional($row['created_at'])->timestamp ?? 0)
            ->values();

        $perPage = 12;
        $currentPage = PaginationLengthAwarePaginator::resolveCurrentPage();
        $currentItems = $rows->forPage($currentPage, $perPage)->values();

        $paginator = new PaginationLengthAwarePaginator(
            $currentItems,
            $rows->count(),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return [
            [
                ['label' => 'Organizations', 'value' => $organizationQuery->count(), 'tone' => 'purple'],
                ['label' => 'Departments', 'value' => $departmentQuery->count(), 'tone' => 'blue'],
                ['label' => 'Central', 'value' => (clone $organizationQuery)->where('scope_type', 'central')->count() + (clone $departmentQuery)->where('scope_type', 'central')->count(), 'tone' => 'green'],
                ['label' => 'State', 'value' => (clone $organizationQuery)->where('scope_type', 'state')->count() + (clone $departmentQuery)->where('scope_type', 'state')->count(), 'tone' => 'orange'],
            ],
            $paginator,
            [
                ['key' => 'kind', 'label' => 'Type'],
                ['key' => 'name', 'label' => 'Name'],
                ['key' => 'scope_type', 'label' => 'Scope'],
                ['key' => 'state_name', 'label' => 'State'],
                ['key' => 'latest', 'label' => 'Latest Activity'],
            ],
            'No organizations or departments have been created yet.',
            [
                ['label' => 'Create Organization', 'href' => '#organization-create', 'tone' => 'primary'],
                ['label' => 'Create Department', 'href' => '#department-create', 'tone' => 'secondary'],
            ],
        ];
    }

    public function storeOrganization(Request $request)
    {
        $data = $request->validate([
            'organization_name' => ['required', 'string', 'max:180'],
            'organization_scope_type' => ['required', 'in:central,state'],
            'organization_state_name' => ['nullable', 'string', 'max:120', 'required_if:organization_scope_type,state'],
        ]);

        JobOrganization::firstOrCreate([
            'name' => trim($data['organization_name']),
            'scope_type' => $data['organization_scope_type'],
            'state_name' => $data['organization_scope_type'] === 'state' ? trim((string) ($data['organization_state_name'] ?? '')) : null,
        ]);

        return redirect()
            ->route('jobs.admin.organizations.index')
            ->with('status', 'Organization saved successfully.');
    }

    public function storeDepartment(Request $request)
    {
        $data = $request->validate([
            'department_name' => ['required', 'string', 'max:180'],
            'department_scope_type' => ['required', 'in:central,state'],
            'department_state_name' => ['nullable', 'string', 'max:120', 'required_if:department_scope_type,state'],
        ]);

        JobDepartment::firstOrCreate([
            'name' => trim($data['department_name']),
            'scope_type' => $data['department_scope_type'],
            'state_name' => $data['department_scope_type'] === 'state' ? trim((string) ($data['department_state_name'] ?? '')) : null,
        ]);

        return redirect()
            ->route('jobs.admin.organizations.index')
            ->with('status', 'Department saved successfully.');
    }

    private function buildJobPostsWorkspace(string $search): array
    {
        $query = $this->recruitmentQuery()->withCount(['results', 'admitCards', 'answerKeyReleases']);

        $this->applyRecruitmentSearch($query, $search);

        $paginator = $query
            ->orderByDesc(DB::raw('COALESCE(latest_public_update_at, published_at, updated_at, created_at)'))
            ->paginate(12)
            ->through(function (JobRecruitment $recruitment): array {
                return [
                    'title' => $recruitment->title,
                    'organization' => $recruitment->organization_name ?: 'Unassigned',
                    'type' => RecruitmentLifecycleOptions::updateTypeLabel($recruitment->current_stage ?: 'job_vacancy'),
                    'publish' => $recruitment->publish_status,
                    'verification' => $recruitment->verification_status,
                    'latest' => $this->formatDateTime($recruitment->latest_public_update_at ?: $recruitment->updated_at ?: $recruitment->created_at),
                    'featured' => $recruitment->is_featured ? 'Featured' : ($recruitment->is_pinned ? 'Pinned' : 'Standard'),
                    'actions' => [
                        ['label' => 'Edit', 'href' => route('jobs.admin.edit', $recruitment)],
                        ['label' => 'Preview', 'href' => route('jobs.show', $recruitment->slug), 'new_tab' => true],
                    ],
                ];
            });

        return [
            [
                ['label' => 'Total Posts', 'value' => $this->recruitmentQuery()->count(), 'tone' => 'purple'],
                ['label' => 'Published', 'value' => $this->recruitmentQuery()->where('publish_status', 'Published')->count(), 'tone' => 'green'],
                ['label' => 'Draft / Scheduled', 'value' => $this->recruitmentQuery()->whereIn('publish_status', ['Draft', 'Scheduled'])->count(), 'tone' => 'orange'],
                ['label' => 'Verified', 'value' => $this->recruitmentQuery()->where('verification_status', 'Verified')->count(), 'tone' => 'blue'],
            ],
            $paginator,
            [
                ['key' => 'title', 'label' => 'Job Post'],
                ['key' => 'organization', 'label' => 'Organization'],
                ['key' => 'type', 'label' => 'Current Stage'],
                ['key' => 'publish', 'label' => 'Publish'],
                ['key' => 'verification', 'label' => 'Verification'],
                ['key' => 'latest', 'label' => 'Latest Activity'],
                ['key' => 'featured', 'label' => 'Placement'],
            ],
            'No job posts matched your current filters.',
            [
                ['label' => 'Create New Update', 'href' => route('jobs.admin.create'), 'tone' => 'primary'],
            ],
        ];
    }

    private function buildGroupedWorkspace(
        string $titleField,
        string $search,
        array $columns,
        callable $summaryBuilder,
        callable $rowMapper,
        string $emptyState,
        ?string $secondaryField = null
    ): array {
        $query = JobRecruitment::query()
            ->selectRaw($titleField.' as bucket_name')
            ->selectRaw('COUNT(*) as updates_count')
            ->selectRaw("SUM(CASE WHEN publish_status = 'Published' THEN 1 ELSE 0 END) as published_count")
            ->selectRaw("SUM(CASE WHEN verification_status = 'Verified' THEN 1 ELSE 0 END) as verified_count")
            ->selectRaw('SUM(CASE WHEN is_featured = 1 THEN 1 ELSE 0 END) as featured_count')
            ->selectRaw('MAX(COALESCE(latest_public_update_at, published_at, updated_at, created_at)) as latest_activity_at')
            ->whereNotNull($titleField)
            ->where($titleField, '!=', '');

        if ($secondaryField !== null) {
            $query->selectRaw('COUNT(DISTINCT '.$secondaryField.') as secondary_count');
        }

        if ($search !== '') {
            $query->where($titleField, 'like', '%'.$search.'%');
        }

        $paginator = $query
            ->groupBy($titleField)
            ->orderByDesc('updates_count')
            ->orderBy('bucket_name')
            ->paginate(12)
            ->through(fn (object $row): array => $rowMapper($row));

        return [
            $summaryBuilder(),
            $paginator,
            $columns,
            $emptyState,
            [
                ['label' => 'Open All Posts', 'href' => route('jobs.admin.job-posts.index'), 'tone' => 'secondary'],
            ],
        ];
    }

    private function buildLocationsWorkspace(string $search): array
    {
        $query = JobRecruitment::query()
            ->selectRaw("COALESCE(NULLIF(state_name, ''), NULLIF(scope, ''), 'Unassigned') as state_scope")
            ->selectRaw("COALESCE(NULLIF(district_name, ''), '—') as district_name")
            ->selectRaw('COUNT(*) as updates_count')
            ->selectRaw("SUM(CASE WHEN publish_status = 'Published' THEN 1 ELSE 0 END) as published_count")
            ->selectRaw("SUM(CASE WHEN overall_status IN ('Open', 'Upcoming', 'Released') THEN 1 ELSE 0 END) as active_count")
            ->selectRaw('MAX(COALESCE(latest_public_update_at, published_at, updated_at, created_at)) as latest_activity_at');

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('state_name', 'like', '%'.$search.'%')
                    ->orWhere('district_name', 'like', '%'.$search.'%')
                    ->orWhere('scope', 'like', '%'.$search.'%');
            });
        }

        $paginator = $query
            ->groupBy('state_scope', 'district_name')
            ->orderByDesc('updates_count')
            ->paginate(12)
            ->through(fn (object $row): array => [
                'state_scope' => $row->state_scope,
                'district_name' => $row->district_name,
                'updates' => $row->updates_count,
                'published' => $row->published_count,
                'active' => $row->active_count,
                'latest' => $this->formatDateTimeValue($row->latest_activity_at),
                'actions' => [
                    ['label' => 'Open Posts', 'href' => route('jobs.admin.job-posts.index', ['search' => $row->district_name !== '—' ? $row->district_name : $row->state_scope])],
                ],
            ]);

        return [
            [
                ['label' => 'States / Scopes', 'value' => $this->countDistinct('state_name') + $this->countDistinct('scope'), 'tone' => 'purple'],
                ['label' => 'District Tags', 'value' => $this->countDistinct('district_name'), 'tone' => 'blue'],
                ['label' => 'Published Locations', 'value' => $this->countDistinct('state_name', fn (Builder $query) => $query->where('publish_status', 'Published')), 'tone' => 'green'],
                ['label' => 'Open / Upcoming', 'value' => $this->recruitmentQuery()->whereIn('overall_status', ['Open', 'Upcoming', 'Released'])->count(), 'tone' => 'orange'],
            ],
            $paginator,
            [
                ['key' => 'state_scope', 'label' => 'State / Scope'],
                ['key' => 'district_name', 'label' => 'District'],
                ['key' => 'updates', 'label' => 'Updates'],
                ['key' => 'published', 'label' => 'Published'],
                ['key' => 'active', 'label' => 'Open / Upcoming'],
                ['key' => 'latest', 'label' => 'Latest Activity'],
            ],
            'No location coverage data matched your search.',
            [
                ['label' => 'Open Public Jobs', 'href' => route('jobs.index'), 'tone' => 'secondary', 'new_tab' => true],
            ],
        ];
    }

    private function buildJobTypesWorkspace(string $search): array
    {
        $query = JobRecruitment::query()
            ->selectRaw("COALESCE(NULLIF(job_type_name, ''), 'Unassigned') as job_type_name")
            ->selectRaw("COALESCE(NULLIF(category_name, ''), 'Unassigned') as category_name")
            ->selectRaw("COALESCE(NULLIF(employment_type, ''), 'Unspecified') as employment_type")
            ->selectRaw('COUNT(*) as updates_count')
            ->selectRaw("SUM(CASE WHEN publish_status = 'Published' THEN 1 ELSE 0 END) as published_count")
            ->selectRaw("SUM(CASE WHEN is_featured = 1 THEN 1 ELSE 0 END) as featured_count");

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('job_type_name', 'like', '%'.$search.'%')
                    ->orWhere('category_name', 'like', '%'.$search.'%')
                    ->orWhere('employment_type', 'like', '%'.$search.'%');
            });
        }

        $paginator = $query
            ->groupBy('job_type_name', 'category_name', 'employment_type')
            ->orderByDesc('updates_count')
            ->paginate(12)
            ->through(fn (object $row): array => [
                'job_type_name' => $row->job_type_name,
                'category_name' => $row->category_name,
                'employment_type' => $row->employment_type,
                'updates' => $row->updates_count,
                'published' => $row->published_count,
                'featured' => $row->featured_count,
                'actions' => [
                    ['label' => 'Open Posts', 'href' => route('jobs.admin.job-posts.index', ['search' => $row->job_type_name !== 'Unassigned' ? $row->job_type_name : $row->category_name])],
                ],
            ]);

        return [
            [
                ['label' => 'Job Types', 'value' => $this->countDistinct('job_type_name'), 'tone' => 'purple'],
                ['label' => 'Categories Used', 'value' => $this->countDistinct('category_name'), 'tone' => 'blue'],
                ['label' => 'Employment Types', 'value' => $this->countDistinct('employment_type'), 'tone' => 'orange'],
                ['label' => 'Published Records', 'value' => $this->recruitmentQuery()->where('publish_status', 'Published')->count(), 'tone' => 'green'],
            ],
            $paginator,
            [
                ['key' => 'job_type_name', 'label' => 'Job Type'],
                ['key' => 'category_name', 'label' => 'Category'],
                ['key' => 'employment_type', 'label' => 'Employment Type'],
                ['key' => 'updates', 'label' => 'Updates'],
                ['key' => 'published', 'label' => 'Published'],
                ['key' => 'featured', 'label' => 'Featured'],
            ],
            'No job type rows are available yet.',
            [
                ['label' => 'Create New Update', 'href' => route('jobs.admin.create'), 'tone' => 'primary'],
            ],
        ];
    }

    private function buildLifecycleListWorkspace(
        string $title,
        string $search,
        callable $filter,
        string $countColumn,
        string $countLabel,
        string $emptyState
    ): array {
        $query = $this->recruitmentQuery()
            ->withCount(['results', 'admitCards', 'answerKeyReleases']);

        $this->applyRecruitmentSearch($query, $search);
        $filter($query);

        $paginator = $query
            ->orderByDesc(DB::raw('COALESCE(latest_public_update_at, published_at, updated_at, created_at)'))
            ->paginate(12)
            ->through(function (JobRecruitment $recruitment) use ($countColumn, $countLabel): array {
                return [
                    'title' => $recruitment->title,
                    'organization' => $recruitment->organization_name ?: 'Unassigned',
                    'current_stage' => RecruitmentLifecycleOptions::updateTypeLabel($recruitment->current_stage ?: 'job_vacancy'),
                    'count_value' => $recruitment->{$countColumn},
                    'count_label' => $countLabel,
                    'publish' => $recruitment->publish_status,
                    'verification' => $recruitment->verification_status,
                    'latest' => $this->formatDateTime($recruitment->latest_public_update_at ?: $recruitment->updated_at ?: $recruitment->created_at),
                    'actions' => [
                        ['label' => 'Edit', 'href' => route('jobs.admin.edit', $recruitment)],
                        ['label' => 'Preview', 'href' => route('jobs.show', $recruitment->slug), 'new_tab' => true],
                    ],
                ];
            });

        return [
            [
                ['label' => $title.' Records', 'value' => $paginator->total(), 'tone' => 'purple'],
                ['label' => 'Published', 'value' => (clone $query)->where('publish_status', 'Published')->count(), 'tone' => 'green'],
                ['label' => 'Verified', 'value' => (clone $query)->where('verification_status', 'Verified')->count(), 'tone' => 'blue'],
                ['label' => 'Featured', 'value' => (clone $query)->where('is_featured', true)->count(), 'tone' => 'orange'],
            ],
            $paginator,
            [
                ['key' => 'title', 'label' => $title.' Recruitment'],
                ['key' => 'organization', 'label' => 'Organization'],
                ['key' => 'current_stage', 'label' => 'Current Stage'],
                ['key' => 'count_value', 'label' => $countLabel],
                ['key' => 'publish', 'label' => 'Publish'],
                ['key' => 'verification', 'label' => 'Verification'],
                ['key' => 'latest', 'label' => 'Latest Activity'],
            ],
            $emptyState,
            [
                ['label' => 'Create New Update', 'href' => route('jobs.admin.create'), 'tone' => 'primary'],
            ],
        ];
    }

    private function buildFeaturedWorkspace(string $search): array
    {
        $query = $this->recruitmentQuery()->where(function (Builder $builder): void {
            $builder->where('is_featured', true)->orWhere('is_pinned', true);
        });

        $this->applyRecruitmentSearch($query, $search);

        $paginator = $query
            ->orderByDesc('is_featured')
            ->orderByDesc('is_pinned')
            ->orderByDesc(DB::raw('COALESCE(latest_public_update_at, published_at, updated_at, created_at)'))
            ->paginate(12)
            ->through(fn (JobRecruitment $recruitment): array => [
                'title' => $recruitment->title,
                'organization' => $recruitment->organization_name ?: 'Unassigned',
                'featured' => $recruitment->is_featured ? 'Featured' : 'Not Featured',
                'pinned' => $recruitment->is_pinned ? 'Pinned' : 'Standard',
                'publish' => $recruitment->publish_status,
                'verification' => $recruitment->verification_status,
                'latest' => $this->formatDateTime($recruitment->latest_public_update_at ?: $recruitment->updated_at ?: $recruitment->created_at),
                'actions' => [
                    ['label' => 'Edit', 'href' => route('jobs.admin.edit', $recruitment)],
                    ['label' => 'Preview', 'href' => route('jobs.show', $recruitment->slug), 'new_tab' => true],
                ],
            ]);

        return [
            [
                ['label' => 'Featured', 'value' => $this->recruitmentQuery()->where('is_featured', true)->count(), 'tone' => 'purple'],
                ['label' => 'Pinned', 'value' => $this->recruitmentQuery()->where('is_pinned', true)->count(), 'tone' => 'orange'],
                ['label' => 'Published Featured', 'value' => $this->recruitmentQuery()->where('is_featured', true)->where('publish_status', 'Published')->count(), 'tone' => 'green'],
                ['label' => 'Verified Featured', 'value' => $this->recruitmentQuery()->where('is_featured', true)->where('verification_status', 'Verified')->count(), 'tone' => 'blue'],
            ],
            $paginator,
            [
                ['key' => 'title', 'label' => 'Recruitment'],
                ['key' => 'organization', 'label' => 'Organization'],
                ['key' => 'featured', 'label' => 'Featured'],
                ['key' => 'pinned', 'label' => 'Pinned'],
                ['key' => 'publish', 'label' => 'Publish'],
                ['key' => 'verification', 'label' => 'Verification'],
                ['key' => 'latest', 'label' => 'Latest Activity'],
            ],
            'No featured updates are currently configured.',
            [
                ['label' => 'Open Public Jobs', 'href' => route('jobs.index'), 'tone' => 'secondary', 'new_tab' => true],
            ],
        ];
    }

    private function buildSeoWorkspace(string $search): array
    {
        $query = $this->recruitmentQuery();

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('title', 'like', '%'.$search.'%')
                    ->orWhere('slug', 'like', '%'.$search.'%')
                    ->orWhere('organization_name', 'like', '%'.$search.'%');
            });
        }

        $paginator = $query
            ->orderByDesc(DB::raw('COALESCE(latest_public_update_at, published_at, updated_at, created_at)'))
            ->paginate(12)
            ->through(fn (JobRecruitment $recruitment): array => [
                'title' => $recruitment->title,
                'slug' => $recruitment->slug,
                'publish' => $recruitment->publish_status,
                'public' => $recruitment->is_public ? 'Public' : 'Private',
                'featured' => $recruitment->is_featured ? 'Featured' : 'Standard',
                'preview' => route('jobs.show', $recruitment->slug),
                'latest' => $this->formatDateTime($recruitment->latest_public_update_at ?: $recruitment->updated_at ?: $recruitment->created_at),
                'actions' => [
                    ['label' => 'Edit', 'href' => route('jobs.admin.edit', $recruitment)],
                    ['label' => 'Preview', 'href' => route('jobs.show', $recruitment->slug), 'new_tab' => true],
                ],
            ]);

        return [
            [
                ['label' => 'Slugs', 'value' => $this->recruitmentQuery()->count(), 'tone' => 'purple'],
                ['label' => 'Public URLs', 'value' => $this->recruitmentQuery()->where('is_public', true)->count(), 'tone' => 'green'],
                ['label' => 'Featured URLs', 'value' => $this->recruitmentQuery()->where('is_featured', true)->count(), 'tone' => 'orange'],
                ['label' => 'Draft URLs', 'value' => $this->recruitmentQuery()->where('publish_status', 'Draft')->count(), 'tone' => 'blue'],
            ],
            $paginator,
            [
                ['key' => 'title', 'label' => 'Recruitment'],
                ['key' => 'slug', 'label' => 'Slug'],
                ['key' => 'publish', 'label' => 'Publish'],
                ['key' => 'public', 'label' => 'Visibility'],
                ['key' => 'featured', 'label' => 'Placement'],
                ['key' => 'latest', 'label' => 'Latest Activity'],
            ],
            'No SEO slug rows matched your filters.',
            [
                ['label' => 'Open Public Jobs', 'href' => route('jobs.index'), 'tone' => 'secondary', 'new_tab' => true],
            ],
        ];
    }

    private function buildSettingsWorkspace(Request $request): array
    {
        $rows = collect([
            [
                'workspace' => 'Platform Settings',
                'description' => 'Branding, SMTP, WhatsApp, payments, OneSignal, and shared platform configuration.',
                'status' => 'Available',
                'target' => 'Global Admin Settings',
                'actions' => [
                    ['label' => 'Open Settings', 'href' => route('admin.settings.index')],
                ],
            ],
            [
                'workspace' => 'Pricing',
                'description' => 'Premium plan management that impacts jobs CTA monetization and public pricing state.',
                'status' => 'Available',
                'target' => 'Pricing Workspace',
                'actions' => [
                    ['label' => 'Open Pricing', 'href' => route('admin.pricing.index')],
                ],
            ],
            [
                'workspace' => 'Home Banners',
                'description' => 'Shared marketing surfaces used across the public experience when jobs promotions need banner support.',
                'status' => 'Available',
                'target' => 'Home Banner Workspace',
                'actions' => [
                    ['label' => 'Open Banners', 'href' => route('admin.home-banners.index')],
                ],
            ],
            [
                'workspace' => 'Jobs Alerts',
                'description' => 'Notification campaign console and analytics for anonymous web push and OneSignal mobile alerts.',
                'status' => config('jobs_alerts.analytics.enabled') ? 'Analytics Enabled' : 'Analytics Disabled',
                'target' => 'Jobs Notifications',
                'actions' => [
                    ['label' => 'Open Campaigns', 'href' => route('jobs.admin.notifications.index')],
                    ['label' => 'Open Analytics', 'href' => route('jobs.admin.notifications.analytics')],
                ],
            ],
        ]);

        return [
            [
                ['label' => 'Analytics', 'value' => config('jobs_alerts.analytics.enabled') ? 'On' : 'Off', 'tone' => config('jobs_alerts.analytics.enabled') ? 'green' : 'orange'],
                ['label' => 'Click Tracking', 'value' => config('jobs_alerts.click_tracking.enabled') ? 'On' : 'Off', 'tone' => config('jobs_alerts.click_tracking.enabled') ? 'green' : 'orange'],
                ['label' => 'Health Monitoring', 'value' => config('jobs_alerts.health_monitoring.enabled') ? 'On' : 'Off', 'tone' => config('jobs_alerts.health_monitoring.enabled') ? 'blue' : 'orange'],
                ['label' => 'Export Tools', 'value' => config('jobs_alerts.export.enabled') ? 'On' : 'Off', 'tone' => config('jobs_alerts.export.enabled') ? 'purple' : 'orange'],
            ],
            $this->collectionPaginator($rows, $request),
            [
                ['key' => 'workspace', 'label' => 'Workspace'],
                ['key' => 'description', 'label' => 'Description'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'target', 'label' => 'Target'],
            ],
            'No jobs settings workspaces are available.',
            [
                ['label' => 'Open Global Settings', 'href' => route('admin.settings.index'), 'tone' => 'primary'],
            ],
        ];
    }

    private function buildSystemHealthWorkspace(Request $request): array
    {
        $rows = collect();

        $rows->push([
            'check' => 'Recruitment lifecycle tables',
            'status' => Schema::hasTable('job_recruitments') ? 'Ready' : 'Missing',
            'details' => Schema::hasTable('job_recruitments') ? 'Core job lifecycle tables are available.' : 'Run migrations before using jobs admin workspaces.',
            'target' => 'Jobs Migrations',
            'actions' => [],
        ]);

        if (Schema::hasTable('job_recruitments')) {
            $rows->push([
                'check' => 'Draft backlog',
                'status' => (string) $this->recruitmentQuery()->where('publish_status', 'Draft')->count(),
                'details' => 'Recruitments still waiting to be published.',
                'target' => 'Job Posts',
                'actions' => [
                    ['label' => 'Open Draft Posts', 'href' => route('jobs.admin.job-posts.index', ['search' => ''])],
                ],
            ]);

            $rows->push([
                'check' => 'Verification backlog',
                'status' => (string) $this->recruitmentQuery()->where('verification_status', '!=', 'Verified')->count(),
                'details' => 'Recruitments not fully verified yet.',
                'target' => 'Job Posts',
                'actions' => [
                    ['label' => 'Open Posts', 'href' => route('jobs.admin.job-posts.index')],
                ],
            ]);
        }

        if (Schema::hasTable('job_notification_operational_alerts')) {
            $rows->push([
                'check' => 'Active notification alerts',
                'status' => (string) JobNotificationOperationalAlert::query()->whereNull('resolved_at')->count(),
                'details' => 'Operational alert rows currently open in the jobs notifications system.',
                'target' => 'Operational Alerts',
                'actions' => [
                    ['label' => 'Open Alerts', 'href' => route('jobs.admin.notifications.analytics.alerts')],
                ],
            ]);
        }

        if (Schema::hasTable('job_notification_campaigns')) {
            $rows->push([
                'check' => 'Notification campaigns',
                'status' => (string) JobNotificationCampaign::query()->count(),
                'details' => 'Campaign records created for jobs alert delivery.',
                'target' => 'Campaign Console',
                'actions' => [
                    ['label' => 'Open Campaigns', 'href' => route('jobs.admin.notifications.index')],
                ],
            ]);
        }

        if ($request->user()?->isSuperAdmin()) {
            $rows->push([
                'check' => 'Global system health',
                'status' => 'Available',
                'details' => 'Super-admin health dashboard with infrastructure-level checks.',
                'target' => 'Global System Health',
                'actions' => [
                    ['label' => 'Open Global Health', 'href' => route('admin.system-health.index')],
                ],
            ]);
        }

        return [
            [
                ['label' => 'Lifecycle Ready', 'value' => Schema::hasTable('job_recruitments') ? 'Yes' : 'No', 'tone' => Schema::hasTable('job_recruitments') ? 'green' : 'red'],
                ['label' => 'Draft Records', 'value' => Schema::hasTable('job_recruitments') ? $this->recruitmentQuery()->where('publish_status', 'Draft')->count() : 0, 'tone' => 'orange'],
                ['label' => 'Unverified', 'value' => Schema::hasTable('job_recruitments') ? $this->recruitmentQuery()->where('verification_status', '!=', 'Verified')->count() : 0, 'tone' => 'blue'],
                ['label' => 'Open Alerts', 'value' => Schema::hasTable('job_notification_operational_alerts') ? JobNotificationOperationalAlert::query()->whereNull('resolved_at')->count() : 0, 'tone' => 'purple'],
            ],
            $this->collectionPaginator($rows, $request),
            [
                ['key' => 'check', 'label' => 'Check'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'details', 'label' => 'Details'],
                ['key' => 'target', 'label' => 'Target'],
            ],
            'No jobs health checks are available yet.',
            [
                ['label' => 'Open Delivery Health', 'href' => route('jobs.admin.notifications.analytics.deliveries'), 'tone' => 'secondary'],
                ['label' => 'Open Operational Alerts', 'href' => route('jobs.admin.notifications.analytics.alerts'), 'tone' => 'primary'],
            ],
        ];
    }

    private function emptyWorkspace(string $emptyState): array
    {
        return [[], $this->collectionPaginator(collect(), request()), [], $emptyState, []];
    }

    private function recruitmentQuery(): Builder
    {
        return JobRecruitment::query();
    }

    private function applyRecruitmentSearch(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($search): void {
            $builder->where('title', 'like', '%'.$search.'%')
                ->orWhere('organization_name', 'like', '%'.$search.'%')
                ->orWhere('department_name', 'like', '%'.$search.'%')
                ->orWhere('exam_name', 'like', '%'.$search.'%')
                ->orWhere('slug', 'like', '%'.$search.'%')
                ->orWhere('category_name', 'like', '%'.$search.'%')
                ->orWhere('job_type_name', 'like', '%'.$search.'%')
                ->orWhere('state_name', 'like', '%'.$search.'%')
                ->orWhere('district_name', 'like', '%'.$search.'%');
        });
    }

    private function countDistinct(string $column, ?callable $scope = null): int
    {
        $query = $this->recruitmentQuery()
            ->whereNotNull($column)
            ->where($column, '!=', '');

        if ($scope !== null) {
            $scope($query);
        }

        return (int) $query->distinct()->count($column);
    }

    private function collectionPaginator(Collection $rows, Request $request, int $perPage = 12): PaginationLengthAwarePaginator
    {
        $page = max(1, (int) $request->query('page', 1));
        $slice = $rows->forPage($page, $perPage)->values();

        return (new PaginationLengthAwarePaginator(
            $slice,
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        ));
    }

    private function formatDateTimeValue(mixed $value): string
    {
        if (blank($value)) {
            return '—';
        }

        return $this->formatDateTime($value);
    }

    private function formatDateTime(mixed $value): string
    {
        $date = $value instanceof \Carbon\CarbonInterface ? $value : Carbon::parse($value);

        return $date->format('d M Y, h:i A');
    }
}
