<?php

namespace App\Services\Jobs;

use App\Models\JobRecruitment;
use App\Models\JobRecruitmentAdmitCard;
use App\Models\JobRecruitmentAnswerKeyItem;
use App\Models\JobRecruitmentAnswerKeyRelease;
use App\Models\JobRecruitmentDate;
use App\Models\JobRecruitmentImportantLink;
use App\Models\JobRecruitmentResult;
use App\Models\JobRecruitmentUpdate;
use App\Models\JobRecruitmentVacancyDistribution;
use App\Support\Jobs\JobAlertOptions;
use App\Support\Jobs\RecruitmentLifecycleOptions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Str;

class JobsPublicPortalService
{
    private const VACANCY_STAGE_FILTERS = [
        'job_vacancy',
        'application_update',
        'application_extended',
        'correction_window',
        'exam_date',
        'exam_city',
    ];

    private const ANSWER_KEY_STAGE_FILTERS = [
        'answer_key',
        'revised_answer_key',
        'final_answer_key',
    ];

    private const RESULT_STAGE_FILTERS = [
        'result',
        'scorecard',
        'cutoff',
        'merit_list',
        'waiting_list',
        'final_selection',
    ];

    private const ADMIT_STAGE_FILTERS = [
        'admit_card',
    ];

    public function __construct(
        private readonly RecruitmentLifecycleService $lifecycleService,
        private readonly JobsPublicCacheService $cacheService,
    ) {
    }

    public function configuredDataSource(): string
    {
        return (string) config('jobs_portal.data_source', 'static');
    }

    public function staticFallbackEnabled(): bool
    {
        return (bool) config('jobs_portal.allow_static_fallback', true);
    }

    public function shouldUseDatabaseSource(): bool
    {
        return $this->configuredDataSource() === 'database' && $this->lifecycleService->tablesReady();
    }

    public function paginateRecruitments(Request $request): LengthAwarePaginator
    {
        $cacheKey = 'jobs:list:'.sha1(json_encode([
            'query' => $request->query(),
            'page' => max(1, (int) $request->query('page', 1)),
            'per_page' => $this->resolvePerPage($request),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $this->cacheService->remember(
            $cacheKey,
            (int) config('jobs_portal.cache.ttl_seconds', 300),
            fn (): LengthAwarePaginator => $this->runPaginateRecruitments($request)
        );
    }

    public function featuredRecruitments(Request $request, int $limit = 4): SupportCollection
    {
        $cacheKey = 'jobs:featured:'.sha1(json_encode([
            'query' => $request->query(),
            'limit' => $limit,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $this->cacheService->remember(
            $cacheKey,
            (int) config('jobs_portal.cache.ttl_seconds', 300),
            function () use ($request, $limit): SupportCollection {
                $query = $this->basePublicRecruitmentsQuery();
                $this->applyListingFilters($query, $request);

                return $query
                    ->orderByDesc('is_pinned')
                    ->orderByDesc('is_featured')
                    ->orderByDesc('latest_public_update_at')
                    ->orderByDesc('published_at')
                    ->limit($limit)
                    ->get()
                    ->map(fn (JobRecruitment $recruitment) => $this->buildListingCardData($recruitment));
            }
        );
    }

    public function buildListingCardData(JobRecruitment $recruitment): array
    {
        $latestStage = $this->resolveLatestStage($recruitment);
        $categoryKey = $this->listingCategoryKey($latestStage);
        $primaryAction = $this->resolvePrimaryAction($recruitment);
        $importantDate = $this->resolveListingImportantDate($recruitment);
        $status = $this->resolveListingStatus($recruitment, $latestStage);

        return [
            'id' => $recruitment->id,
            'public_id' => $recruitment->public_id,
            'slug' => $recruitment->slug,
            'detail_slug' => $recruitment->slug,
            'type' => $categoryKey,
            'stage_label' => RecruitmentLifecycleOptions::updateTypeLabel($latestStage),
            'title' => $recruitment->title,
            'organization' => $recruitment->organization_name ?: 'Unassigned',
            'status' => $status,
            'meta_label' => $importantDate['meta_label'],
            'meta_value' => $importantDate['meta_value'],
            'important_label' => $importantDate['important_label'],
            'important_value' => $importantDate['important_value'],
            'description' => $this->plainTextSummary($recruitment->short_description ?: $recruitment->content, 180),
            'primary_cta' => $primaryAction['label'],
            'primary_url' => $primaryAction['url'],
            'detail_url' => route('jobs.show', $recruitment->slug),
            'open_app_url' => $this->appLinks()['android_intent_url'],
        ];
    }

    public function findPublishedBySlug(string $slug): ?JobRecruitment
    {
        return $this->cacheService->remember(
            'jobs:detail:'.$slug,
            (int) config('jobs_portal.cache.ttl_seconds', 300),
            fn (): ?JobRecruitment => $this->runFindPublishedBySlug($slug)
        );
    }

    public function buildDetailPageData(JobRecruitment $recruitment): array
    {
        $latestStage = $this->resolveLatestStage($recruitment);
        $primaryAction = $this->resolvePrimaryAction($recruitment);
        $officialNotificationUrl = $this->resolveOfficialNotificationUrl($recruitment);
        $distribution = $this->buildDistributionSection($recruitment);
        $categoryBreakdown = $this->buildCategoryBreakdown($recruitment);
        $importantDates = $this->buildImportantDates($recruitment);
        $overviewParagraphs = $this->paragraphs($recruitment->content ?: $recruitment->short_description);
        $heroDescription = $this->plainTextSummary(optional($recruitment->updates->first())->summary ?: $recruitment->short_description, 220);
        $seoPayload = data_get($recruitment->latestUpdate?->payload, null, []);

        return [
            'id' => $recruitment->id,
            'slug' => $recruitment->slug,
            'title' => $recruitment->title,
            'organization' => $recruitment->organization_name ?: 'Unassigned',
            'type_label' => RecruitmentLifecycleOptions::updateTypeLabel($latestStage),
            'status' => $this->resolveListingStatus($recruitment, $latestStage),
            'verified' => $recruitment->verification_status === 'Verified',
            'published_at' => optional($recruitment->published_at)->format('d M Y') ?: optional($recruitment->created_at)->format('d M Y'),
            'updated_at' => optional($recruitment->latest_public_update_at ?: $recruitment->updated_at)->format('d M Y'),
            'intro' => $this->plainTextSummary($recruitment->short_description, 240),
            'hero_description' => $heroDescription,
            'official_notification_url' => $officialNotificationUrl,
            'apply_url' => $primaryAction['kind'] === 'apply' ? $primaryAction['url'] : $this->resolveApplyUrl($recruitment),
            'allow_apply' => $this->resolveApplyUrl($recruitment) !== null,
            'save_enabled' => true,
            'share_enabled' => true,
            'summary_metrics' => $this->buildSummaryMetrics($recruitment, $importantDates, $officialNotificationUrl),
            'overview_paragraphs' => $overviewParagraphs,
            'vacancy_overview' => $this->buildVacancyOverview($recruitment),
            'quick_facts' => $this->buildQuickFacts($recruitment, $officialNotificationUrl),
            'distribution_title' => $distribution['title'],
            'state_distribution' => $distribution['rows'],
            'category_breakdown' => $categoryBreakdown,
            'important_dates' => $importantDates,
            'eligibility_sections' => $this->buildEligibilitySections($recruitment),
            'selection_process' => $this->buildSelectionProcess($recruitment),
            'application_fee' => $this->buildApplicationFee($recruitment),
            'how_to_apply' => $this->buildHowToApply($recruitment),
            'required_documents' => $recruitment->requiredDocuments->pluck('name')->filter()->values()->all(),
            'salary_benefits' => $this->buildSalaryBenefits($recruitment),
            'important_links' => $this->buildImportantLinks($recruitment),
            'official_notice_text' => 'All details are sourced from the official notification. Please verify all information from the official website before applying.',
            'public_timeline' => $this->buildPublicTimeline($recruitment),
            'admit_cards' => $this->buildAdmitCards($recruitment),
            'answer_key_releases' => $this->groupAnswerKeys($recruitment),
            'result_cards' => $this->buildResultCards($recruitment),
            'meta_title' => data_get($seoPayload, 'meta_title'),
            'meta_description' => data_get($seoPayload, 'meta_description'),
            'robots_index' => data_get($seoPayload, 'robots_index', 'index'),
            'robots_follow' => data_get($seoPayload, 'robots_follow', 'follow'),
            'og_title' => data_get($seoPayload, 'og_title'),
            'og_description' => data_get($seoPayload, 'og_description'),
        ];
    }

    public function buildPublicTimeline(JobRecruitment $recruitment): array
    {
        return $recruitment->updates
            ->map(function (JobRecruitmentUpdate $update, int $index) use ($recruitment): array {
                $currentStage = $this->resolveLatestStage($recruitment);

                return [
                    'stage' => $update->type,
                    'stage_label' => RecruitmentLifecycleOptions::updateTypeLabel($update->type),
                    'title' => $update->title,
                    'summary' => $this->plainTextSummary($update->summary ?: $update->content, 180),
                    'date' => optional($update->effective_date ?: $update->published_at)->format('d M Y'),
                    'status' => $update->stage_status ?: $update->publish_status,
                    'url' => $this->safeExternalUrl($update->official_source_url),
                    'is_current' => $update->type === $currentStage && $index === 0,
                ];
            })
            ->values()
            ->all();
    }

    public function resolvePrimaryAction(JobRecruitment $recruitment): array
    {
        $latestStage = $this->resolveLatestStage($recruitment);
        $links = $recruitment->importantLinks;
        $typeLabel = RecruitmentLifecycleOptions::updateTypeLabel($latestStage);

        if ($latestStage === 'admit_card') {
            $admitCard = $recruitment->admitCards->first();
            if ($admitCard && $this->safeExternalUrl($admitCard->admit_card_url)) {
                return ['label' => 'Download Admit Card', 'url' => $admitCard->admit_card_url, 'kind' => 'admit_card'];
            }
        }

        if (in_array($latestStage, self::ANSWER_KEY_STAGE_FILTERS, true)) {
            $release = $this->preferredAnswerKeyRelease($recruitment);
            $answerKeyUrl = $this->resolvePreferredAnswerKeyUrl($release);
            if ($release && $answerKeyUrl) {
                return [
                    'label' => match ($latestStage) {
                        'revised_answer_key' => 'Check Revised Answer Key',
                        'final_answer_key' => 'Check Final Answer Key',
                        default => 'Check Answer Key',
                    },
                    'url' => $answerKeyUrl,
                    'kind' => 'answer_key',
                ];
            }
        }

        if (in_array($latestStage, self::RESULT_STAGE_FILTERS, true)) {
            $result = $recruitment->results->first();
            if ($result) {
                foreach ([
                    ['label' => 'Download Scorecard', 'url' => $result->scorecard_url],
                    ['label' => 'View Cut-off', 'url' => $result->cutoff_url],
                    ['label' => 'View Merit List', 'url' => $result->merit_list_url],
                    ['label' => 'Check Result', 'url' => $result->result_url],
                ] as $candidate) {
                    if ($this->safeExternalUrl($candidate['url'])) {
                        return ['label' => $candidate['label'], 'url' => $candidate['url'], 'kind' => 'result'];
                    }
                }
            }
        }

        $applyLink = $links->first(fn (JobRecruitmentImportantLink $link) => strcasecmp((string) $link->type, 'Apply Online') === 0 && $this->safeExternalUrl($link->url));
        if ($applyLink) {
            return ['label' => 'Apply Online', 'url' => $applyLink->url, 'kind' => 'apply'];
        }

        $officialLink = $links->first(fn (JobRecruitmentImportantLink $link) => strcasecmp((string) $link->type, 'Official Notification') === 0 && $this->safeExternalUrl($link->url));
        if ($officialLink) {
            return ['label' => 'View Details', 'url' => route('jobs.show', $recruitment->slug), 'kind' => 'detail'];
        }

        return ['label' => 'View Details', 'url' => route('jobs.show', $recruitment->slug), 'kind' => Str::slug($typeLabel, '_')];
    }

    public function resolveRelatedRecruitments(JobRecruitment $recruitment, int $limit = 4): SupportCollection
    {
        if ($recruitment->relatedRecruitments->isNotEmpty()) {
            return $recruitment->relatedRecruitments
                ->take($limit)
                ->map(fn (JobRecruitment $related) => [
                    'title' => $related->title,
                    'organization' => $related->organization_name ?: 'Unassigned',
                    'type_label' => RecruitmentLifecycleOptions::updateTypeLabel($this->resolveLatestStage($related)),
                    'url' => route('jobs.show', $related->slug),
                ]);
        }

        return JobRecruitment::query()
            ->whereKeyNot($recruitment->id)
            ->where('is_public', true)
            ->where('publish_status', 'Published')
            ->whereNull('archived_at')
            ->where(function (Builder $builder): void {
                $builder->whereNull('published_at')->orWhere('published_at', '<=', now());
            })
            ->where(function (Builder $builder) use ($recruitment): void {
                $builder
                    ->where('organization_name', $recruitment->organization_name)
                    ->orWhere('category_name', $recruitment->category_name)
                    ->orWhere('state_name', $recruitment->state_name);
            })
            ->with('latestUpdate')
            ->orderByDesc('latest_public_update_at')
            ->limit($limit)
            ->get()
            ->map(fn (JobRecruitment $related) => [
                'title' => $related->title,
                'organization' => $related->organization_name ?: 'Unassigned',
                'type_label' => RecruitmentLifecycleOptions::updateTypeLabel($this->resolveLatestStage($related)),
                'url' => route('jobs.show', $related->slug),
            ]);
    }

    public function buildFilterOptions(): array
    {
        return $this->cacheService->remember(
            'jobs:filter-options',
            (int) config('jobs_portal.cache.filter_options_ttl_seconds', 600),
            function (): array {
                $base = $this->basePublicRecruitmentsQuery();

                return [
                    'departments' => (clone $base)->pluck('organization_name')->filter()->unique()->sort()->values()->all(),
                    'states' => (clone $base)->pluck('state_name')->filter()->unique()->sort()->values()->all(),
                    'years' => (clone $base)->pluck('recruitment_year')->filter()->unique()->sortDesc()->values()->all(),
                ];
            }
        );
    }

    public function buildAlertPreferenceOptions(): array
    {
        return $this->cacheService->remember(
            'jobs:alerts:preference-options',
            (int) config('jobs_portal.cache.filter_options_ttl_seconds', 600),
            function (): array {
                $base = $this->basePublicRecruitmentsQuery();

                return [
                    'recruitments' => (clone $base)
                        ->orderByDesc('latest_public_update_at')
                        ->limit(50)
                        ->get(['id', 'title', 'slug', 'organization_name', 'current_stage'])
                        ->map(fn (JobRecruitment $recruitment): array => [
                            'id' => $recruitment->id,
                            'title' => $recruitment->title,
                            'slug' => $recruitment->slug,
                            'organization' => $recruitment->organization_name,
                            'stage' => $recruitment->current_stage,
                        ])
                        ->values()
                        ->all(),
                    'organizations' => (clone $base)->pluck('organization_name')->filter()->unique()->sort()->values()->all(),
                    'departments' => (clone $base)->pluck('department_name')->filter()->unique()->sort()->values()->all(),
                    'states' => (clone $base)->pluck('state_name')->filter()->unique()->sort()->values()->all(),
                    'districts' => (clone $base)->pluck('district_name')->filter()->unique()->sort()->values()->all(),
                    'categories' => (clone $base)->pluck('category_name')->filter()->unique()->sort()->values()->all(),
                    'exams' => (clone $base)->pluck('exam_name')->filter()->unique()->sort()->values()->all(),
                    'event_types' => collect(JobAlertOptions::eventTypeLabels())
                        ->map(fn (string $label, string $key): array => [
                            'key' => $key,
                            'label' => $label,
                        ])
                        ->values()
                        ->all(),
                ];
            }
        );
    }

    public function buildSitemapEntries(): array
    {
        return $this->cacheService->remember(
            'jobs:sitemap',
            (int) config('jobs_portal.cache.sitemap_ttl_seconds', 900),
            function (): array {
                return $this->basePublicRecruitmentsQuery()
                    ->with([
                        'latestUpdate' => fn ($relation) => $relation
                            ->where('is_public', true)
                            ->where('publish_status', 'Published'),
                    ])
                    ->latestFirst()
                    ->get()
                    ->filter(fn (JobRecruitment $recruitment) => (bool) data_get($recruitment->latestUpdate?->payload, 'include_in_sitemap', true))
                    ->map(fn (JobRecruitment $recruitment) => [
                        'loc' => route('jobs.show', $recruitment->slug),
                        'lastmod' => optional($recruitment->latest_public_update_at ?: $recruitment->updated_at)->toAtomString(),
                    ])
                    ->values()
                    ->all();
            }
        );
    }

    public function flushPublicCaches(?string $slug = null): void
    {
        $this->cacheService->flushPublicPortalCaches($slug);
    }

    public function appLinks(): array
    {
        $playStoreUrl = 'https://play.google.com/store/apps/details?id=in.vertexexam.app';

        return [
            'play_store_url' => $playStoreUrl,
            'android_intent_url' => 'intent://open#Intent;scheme=vertexexam;package=in.vertexexam.app;S.browser_fallback_url='.rawurlencode($playStoreUrl).';end',
        ];
    }

    private function applyListingFilters(Builder $query, Request $request): void
    {
        $search = trim((string) $request->query('search', ''));
        $type = trim((string) $request->query('type', 'all'));
        $department = trim((string) $request->query('department', 'all'));
        $status = trim((string) $request->query('status', 'all'));
        $state = trim((string) $request->query('state', ''));
        $year = trim((string) $request->query('year', ''));

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder
                    ->where('title', 'like', '%'.$search.'%')
                    ->orWhere('exam_name', 'like', '%'.$search.'%')
                    ->orWhere('organization_name', 'like', '%'.$search.'%')
                    ->orWhere('department_name', 'like', '%'.$search.'%')
                    ->orWhere('public_id', 'like', '%'.$search.'%');
            });
        }

        if ($department !== '' && $department !== 'all') {
            $query->where('organization_name', $department);
        }

        if ($state !== '' && $state !== 'all') {
            $query->where('state_name', $state);
        }

        if ($year !== '' && ctype_digit($year)) {
            $query->where('recruitment_year', (int) $year);
        }

        if ($type !== '' && $type !== 'all') {
            $query->whereIn('current_stage', match ($type) {
                'job-vacancy' => self::VACANCY_STAGE_FILTERS,
                'admit-card' => self::ADMIT_STAGE_FILTERS,
                'answer-key' => self::ANSWER_KEY_STAGE_FILTERS,
                'result' => self::RESULT_STAGE_FILTERS,
                default => RecruitmentLifecycleOptions::UPDATE_TYPES,
            });
        }

        if ($status !== '' && $status !== 'all') {
            $query->where(function (Builder $builder) use ($status): void {
                if ($status === 'released') {
                    $builder->whereIn('current_stage', array_merge(self::ANSWER_KEY_STAGE_FILTERS, self::RESULT_STAGE_FILTERS));
                    return;
                }

                if ($status === 'upcoming') {
                    $builder->whereIn('current_stage', self::ADMIT_STAGE_FILTERS);
                    return;
                }

                if ($status === 'open' || $status === 'closing-soon' || $status === 'closed') {
                    $builder->whereIn('current_stage', self::VACANCY_STAGE_FILTERS);
                }
            });
        }
    }

    private function applyListingSort(Builder $query, string $sort): void
    {
        match ($sort) {
            'newest_vacancy' => $query->whereIn('current_stage', self::VACANCY_STAGE_FILTERS)->orderByDesc('published_at'),
            'exam_date' => $query->leftJoin('job_recruitment_dates as exam_dates', function ($join) {
                $join->on('exam_dates.recruitment_id', '=', 'job_recruitments.id')
                    ->whereNull('exam_dates.deleted_at')
                    ->where('exam_dates.is_public', true)
                    ->where('exam_dates.event_type', 'Exam Date');
            })->orderBy('exam_dates.start_at')->select('job_recruitments.*'),
            'result_date' => $query->leftJoin('job_recruitment_results as public_results', function ($join) {
                $join->on('public_results.recruitment_id', '=', 'job_recruitments.id')
                    ->whereNull('public_results.deleted_at')
                    ->where('public_results.is_public', true)
                    ->where('public_results.publish_status', 'Published');
            })->orderByDesc('public_results.release_date')->select('job_recruitments.*'),
            'closing_soon' => $query->leftJoin('job_recruitment_dates as application_dates', function ($join) {
                $join->on('application_dates.recruitment_id', '=', 'job_recruitments.id')
                    ->whereNull('application_dates.deleted_at')
                    ->where('application_dates.is_public', true)
                    ->where('application_dates.event_type', 'Application Last Date');
            })->orderBy('application_dates.start_at')->select('job_recruitments.*'),
            default => $query
                ->orderByDesc('is_pinned')
                ->orderByDesc('is_featured')
                ->orderByDesc('latest_public_update_at')
                ->orderByDesc('published_at')
                ->orderByDesc('id'),
        };
    }

    private function resolvePerPage(Request $request): int
    {
        $perPage = (int) $request->query('per_page', 12);

        return in_array($perPage, [12, 24, 48], true) ? $perPage : 12;
    }

    private function runPaginateRecruitments(Request $request): LengthAwarePaginator
    {
        $perPage = $this->resolvePerPage($request);
        $page = max(1, (int) $request->query('page', 1));

        $query = $this->basePublicRecruitmentsQuery();
        $this->applyListingFilters($query, $request);
        $this->applyListingSort($query, (string) $request->query('sort', 'latest'));

        return $query->paginate($perPage, ['*'], 'page', $page)->withQueryString();
    }

    private function runFindPublishedBySlug(string $slug): ?JobRecruitment
    {
        return JobRecruitment::query()
            ->where('slug', $slug)
            ->where('is_public', true)
            ->where('publish_status', 'Published')
            ->whereNull('archived_at')
            ->where(function (Builder $builder): void {
                $builder->whereNull('published_at')->orWhere('published_at', '<=', now());
            })
            ->with([
                'latestUpdate' => fn ($relation) => $relation
                    ->where('is_public', true)
                    ->where('publish_status', 'Published'),
                'updates' => fn ($relation) => $relation
                    ->where('is_public', true)
                    ->where('publish_status', 'Published')
                    ->where(function (Builder $builder): void {
                        $builder->whereNull('published_at')->orWhere('published_at', '<=', now());
                    })
                    ->orderByDesc('published_at')
                    ->orderByDesc('effective_date')
                    ->orderBy('sort_order'),
                'dates' => fn ($relation) => $relation->where('is_public', true)->orderBy('start_at')->orderBy('sort_order')->orderBy('id'),
                'admitCards' => fn ($relation) => $relation
                    ->where('is_public', true)
                    ->where('publish_status', 'Published')
                    ->where(function (Builder $builder): void {
                        $builder->whereNull('published_at')->orWhere('published_at', '<=', now());
                    })
                    ->orderByDesc('release_date')
                    ->orderByDesc('published_at')
                    ->orderBy('sort_order'),
                'answerKeyReleases' => fn ($relation) => $relation
                    ->where('is_public', true)
                    ->where('publish_status', 'Published')
                    ->where(function (Builder $builder): void {
                        $builder->whereNull('published_at')->orWhere('published_at', '<=', now());
                    })
                    ->with(['items' => fn ($items) => $items->where('is_published', true)->orderByDesc('exam_date')->orderBy('shift_name')->orderBy('paper_name')->orderBy('sort_order')])
                    ->orderByRaw("CASE release_type WHEN 'Final' THEN 1 WHEN 'Revised' THEN 2 WHEN 'Provisional' THEN 3 ELSE 4 END")
                    ->orderByDesc('release_date')
                    ->orderBy('sort_order'),
                'results' => fn ($relation) => $relation
                    ->where('is_public', true)
                    ->where('publish_status', 'Published')
                    ->where(function (Builder $builder): void {
                        $builder->whereNull('published_at')->orWhere('published_at', '<=', now());
                    })
                    ->orderByDesc('release_date')
                    ->orderByDesc('published_at')
                    ->orderBy('sort_order'),
                'importantLinks' => fn ($relation) => $relation->where('is_public', true)->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id'),
                'requiredDocuments' => fn ($relation) => $relation->orderBy('sort_order')->orderBy('id'),
                'selectionStages' => fn ($relation) => $relation->where('is_public', true)->orderBy('stage_order')->orderBy('sort_order')->orderBy('id'),
                'feeRules' => fn ($relation) => $relation->orderBy('sort_order')->orderBy('id'),
                'vacancyDistributions' => fn ($relation) => $relation->orderBy('distribution_type')->orderBy('sort_order')->orderBy('id'),
                'relatedRecruitments' => fn ($relation) => $relation
                    ->where('job_recruitments.is_public', true)
                    ->where('job_recruitments.publish_status', 'Published')
                    ->whereNull('job_recruitments.archived_at')
                    ->withPivot('sort_order')
                    ->orderByPivot('sort_order'),
            ])
            ->first();
    }

    private function basePublicRecruitmentsQuery(): Builder
    {
        return JobRecruitment::query()
            ->where('is_public', true)
            ->where('publish_status', 'Published')
            ->whereNull('archived_at')
            ->where(function (Builder $builder): void {
                $builder->whereNull('published_at')->orWhere('published_at', '<=', now());
            })
            ->with([
                'latestUpdate' => fn ($relation) => $relation->where('is_public', true)->where('publish_status', 'Published'),
                'importantLinks' => fn ($relation) => $relation
                    ->where('is_public', true)
                    ->orderByDesc('is_primary')
                    ->orderBy('sort_order')
                    ->orderBy('id'),
                'admitCards' => fn ($relation) => $relation
                    ->where('is_public', true)
                    ->where('publish_status', 'Published')
                    ->where(function (Builder $builder): void {
                        $builder->whereNull('published_at')->orWhere('published_at', '<=', now());
                    })
                    ->orderByDesc('release_date')
                    ->orderByDesc('published_at')
                    ->orderBy('sort_order'),
                'answerKeyReleases' => fn ($relation) => $relation
                    ->where('is_public', true)
                    ->where('publish_status', 'Published')
                    ->where(function (Builder $builder): void {
                        $builder->whereNull('published_at')->orWhere('published_at', '<=', now());
                    })
                    ->orderByRaw("CASE release_type WHEN 'Final' THEN 1 WHEN 'Revised' THEN 2 WHEN 'Provisional' THEN 3 ELSE 4 END")
                    ->orderByDesc('release_date')
                    ->orderBy('sort_order'),
                'results' => fn ($relation) => $relation
                    ->where('is_public', true)
                    ->where('publish_status', 'Published')
                    ->where(function (Builder $builder): void {
                        $builder->whereNull('published_at')->orWhere('published_at', '<=', now());
                    })
                    ->orderByDesc('release_date')
                    ->orderByDesc('published_at')
                    ->orderBy('sort_order'),
                'dates' => fn ($relation) => $relation
                    ->where('is_public', true)
                    ->orderBy('start_at')
                    ->orderBy('sort_order')
                    ->orderBy('id'),
            ]);
    }

    private function resolveLatestStage(JobRecruitment $recruitment): string
    {
        $latestPublicUpdate = $recruitment->relationLoaded('updates')
            ? $recruitment->updates->first()
            : $this->lifecycleService->resolveLatestPublicUpdate($recruitment);

        return $latestPublicUpdate?->type ?: ($recruitment->current_stage ?: 'job_vacancy');
    }

    private function listingCategoryKey(string $latestStage): string
    {
        return match (true) {
            in_array($latestStage, self::ADMIT_STAGE_FILTERS, true) => 'admit-card',
            in_array($latestStage, self::ANSWER_KEY_STAGE_FILTERS, true) => 'answer-key',
            in_array($latestStage, self::RESULT_STAGE_FILTERS, true) => 'result',
            default => 'job-vacancy',
        };
    }

    private function resolveListingImportantDate(JobRecruitment $recruitment): array
    {
        $latestStage = $this->resolveLatestStage($recruitment);
        $dateMap = $recruitment->dates->keyBy('event_type');

        if (in_array($latestStage, self::RESULT_STAGE_FILTERS, true) && ($result = $recruitment->results->first())) {
            return [
                'meta_label' => 'Result Date',
                'meta_value' => optional($result->release_date)->format('d M Y') ?: 'Not specified',
                'important_label' => 'Current Stage',
                'important_value' => $result->result_type ?: RecruitmentLifecycleOptions::updateTypeLabel($latestStage),
            ];
        }

        if (in_array($latestStage, self::ANSWER_KEY_STAGE_FILTERS, true) && ($release = $this->preferredAnswerKeyRelease($recruitment))) {
            return [
                'meta_label' => 'Release Date',
                'meta_value' => optional($release->release_date)->format('d M Y') ?: 'Not specified',
                'important_label' => 'Answer Key',
                'important_value' => $release->release_type,
            ];
        }

        if ($latestStage === 'admit_card' && ($admitCard = $recruitment->admitCards->first())) {
            return [
                'meta_label' => 'Exam Date',
                'meta_value' => optional($admitCard->exam_date)->format('d M Y') ?: 'Not specified',
                'important_label' => 'Release Date',
                'important_value' => optional($admitCard->release_date)->format('d M Y') ?: 'Not specified',
            ];
        }

        $lastDate = data_get($dateMap, 'Application Last Date');
        $startDate = data_get($dateMap, 'Application Start');

        return [
            'meta_label' => 'Start Date',
            'meta_value' => optional($startDate?->start_at)->format('d M Y') ?: (optional($recruitment->published_at)->format('d M Y') ?: 'Not specified'),
            'important_label' => 'Last Date',
            'important_value' => optional($lastDate?->start_at)->format('d M Y') ?: 'Not specified',
        ];
    }

    private function resolveListingStatus(JobRecruitment $recruitment, string $latestStage): string
    {
        if (in_array($latestStage, self::RESULT_STAGE_FILTERS, true) || in_array($latestStage, self::ANSWER_KEY_STAGE_FILTERS, true)) {
            return 'released';
        }

        if ($latestStage === 'admit_card') {
            return 'upcoming';
        }

        $lastDate = $recruitment->dates->firstWhere('event_type', 'Application Last Date');
        $lastDateAt = $lastDate?->start_at;

        if (! $lastDateAt instanceof Carbon) {
            return 'open';
        }

        if ($lastDateAt->isPast()) {
            return 'closed';
        }

        return $lastDateAt->diffInDays(now()) <= 7 ? 'closing-soon' : 'open';
    }

    private function resolveOfficialNotificationUrl(JobRecruitment $recruitment): string
    {
        $officialLink = $recruitment->importantLinks->first(fn (JobRecruitmentImportantLink $link) => strcasecmp((string) $link->type, 'Official Notification') === 0 && $this->safeExternalUrl($link->url));

        return $officialLink?->url ?: ($this->safeExternalUrl($recruitment->latestUpdate?->official_source_url) ?: route('jobs.show', $recruitment->slug));
    }

    private function resolveApplyUrl(JobRecruitment $recruitment): ?string
    {
        $applyLink = $recruitment->importantLinks->first(fn (JobRecruitmentImportantLink $link) => strcasecmp((string) $link->type, 'Apply Online') === 0 && $this->safeExternalUrl($link->url));

        return $applyLink?->url;
    }

    private function buildSummaryMetrics(JobRecruitment $recruitment, array $importantDates, string $officialNotificationUrl): array
    {
        $firstStartDate = collect($importantDates)->firstWhere('label', 'Application Start');
        $lastDate = collect($importantDates)->firstWhere('label', 'Application Last Date');

        return array_values(array_filter([
            [
                'label' => 'Total Vacancies',
                'value' => $recruitment->total_vacancies ?: 'Not specified',
                'helper' => $recruitment->scope ?: ($recruitment->state_name ?: 'Public update'),
                'icon' => 'users',
                'tone' => 'purple',
            ],
            [
                'label' => 'Qualification',
                'value' => $recruitment->qualification_summary ?: 'Not specified',
                'helper' => $recruitment->content_language ?: 'Public notice',
                'icon' => 'graduation-cap',
                'tone' => 'blue',
            ],
            [
                'label' => 'Age Limit',
                'value' => trim(collect([$recruitment->minimum_age, $recruitment->maximum_age])->filter()->implode(' - ')) ?: 'Not specified',
                'helper' => $recruitment->age_as_on ?: 'As per notification',
                'icon' => 'clock-3',
                'tone' => 'orange',
            ],
            [
                'label' => 'Application Fee',
                'value' => $this->plainTextSummary($recruitment->application_fee_summary, 26),
                'helper' => 'Official rules apply',
                'icon' => 'wallet',
                'tone' => 'green',
            ],
            [
                'label' => 'Start Date',
                'value' => $firstStartDate['date'] ?? (optional($recruitment->published_at)->format('d M Y') ?: 'Not specified'),
                'helper' => 'Online mode',
                'icon' => 'calendar-plus',
                'tone' => 'blue',
            ],
            [
                'label' => 'Last Date',
                'value' => $lastDate['date'] ?? 'Not specified',
                'helper' => 'Before closing',
                'icon' => 'calendar-x',
                'tone' => 'red',
            ],
            [
                'label' => 'Salary / Pay Level',
                'value' => $recruitment->pay_level ?: $this->plainTextSummary($recruitment->salary_summary, 26),
                'helper' => 'As per rules',
                'icon' => 'badge-rupee',
                'tone' => 'purple',
            ],
            [
                'label' => 'Official Website',
                'value' => parse_url($officialNotificationUrl, PHP_URL_HOST) ?: 'Official source',
                'helper' => 'Official source',
                'icon' => 'globe',
                'tone' => 'green',
            ],
        ], fn (array $metric) => filled($metric['value'])));
    }

    private function buildVacancyOverview(JobRecruitment $recruitment): array
    {
        return array_values(array_filter([
            ['label' => 'Recruitment Board', 'value' => $recruitment->organization_name],
            ['label' => 'Exam Name', 'value' => $recruitment->exam_name ?: $recruitment->title],
            ['label' => 'Job Type', 'value' => $recruitment->category_name ?: RecruitmentLifecycleOptions::updateTypeLabel($this->resolveLatestStage($recruitment))],
            ['label' => 'Posts Covered', 'value' => $recruitment->job_type_name ?: $recruitment->title],
            ['label' => 'Job Location', 'value' => $recruitment->location_text ?: $recruitment->state_name ?: $recruitment->scope],
            ['label' => 'Application Mode', 'value' => $recruitment->application_mode],
            ['label' => 'Employment Type', 'value' => $recruitment->employment_type],
            ['label' => 'Exam Level', 'value' => $recruitment->scope],
            ['label' => 'Mode of Exam', 'value' => $recruitment->exam_mode],
        ], fn (array $row) => filled($row['value'])));
    }

    private function buildQuickFacts(JobRecruitment $recruitment, string $officialNotificationUrl): array
    {
        return array_values(array_filter([
            ['label' => 'Recruitment Body', 'value' => $recruitment->organization_name],
            ['label' => 'Post Name', 'value' => $recruitment->job_type_name ?: $recruitment->title],
            ['label' => 'Total Vacancies', 'value' => $recruitment->total_vacancies],
            ['label' => 'Job Location', 'value' => $recruitment->state_name ?: $recruitment->scope],
            ['label' => 'Mode of Apply', 'value' => $recruitment->application_mode],
            ['label' => 'Job Type', 'value' => $recruitment->category_name],
            ['label' => 'Selection Process', 'value' => $this->plainTextSummary($recruitment->selection_process_summary, 80)],
            ['label' => 'Official Website', 'value' => parse_url($officialNotificationUrl, PHP_URL_HOST) ?: null],
        ], fn (array $row) => filled($row['value'])));
    }

    private function buildDistributionSection(JobRecruitment $recruitment): array
    {
        $priorities = [
            'state' => 'State-wise Vacancy Distribution',
            'district' => 'District-wise Vacancy Distribution',
            'department' => 'Department-wise Vacancy Distribution',
            'zone' => 'Zone-wise Vacancy Distribution',
            'post' => 'Post-wise Vacancy Distribution',
        ];

        foreach ($priorities as $type => $title) {
            $rows = $recruitment->vacancyDistributions->where('distribution_type', $type)->values();
            if ($rows->isEmpty()) {
                continue;
            }

            return [
                'title' => $title,
                'rows' => $rows->map(fn (JobRecruitmentVacancyDistribution $row) => [
                    'state' => match ($type) {
                        'district' => $row->district_name ?: $row->state_name,
                        'department' => $row->department_name,
                        'zone' => $row->zone_name ?: $row->region_name,
                        'post' => $row->post_name ?: $row->post_code,
                        default => $row->state_name ?: $row->region_name ?: $row->department_name,
                    } ?: 'Not specified',
                    'vacancies' => (string) ($row->vacancy_count ?: $row->total ?: '—'),
                    'departments' => trim(collect([$row->notes, $row->department_name, $row->post_code])->filter()->implode(' • ')),
                ])->all(),
            ];
        }

        return [
            'title' => 'Vacancy Distribution',
            'rows' => [],
        ];
    }

    private function buildCategoryBreakdown(JobRecruitment $recruitment): array
    {
        $categoryRows = $recruitment->vacancyDistributions->where('distribution_type', 'category');
        if ($categoryRows->isNotEmpty()) {
            return $categoryRows->map(fn (JobRecruitmentVacancyDistribution $row) => [
                'label' => $row->category_name ?: 'Category',
                'value' => (string) ($row->vacancy_count ?: $row->total ?: '—'),
            ])->values()->all();
        }

        $postRows = $recruitment->vacancyDistributions->where('distribution_type', 'post');
        if ($postRows->isEmpty()) {
            return [];
        }

        $totals = [
            'UR' => $postRows->sum('ur'),
            'OBC' => $postRows->sum('obc'),
            'EWS' => $postRows->sum('ews'),
            'SC' => $postRows->sum('sc'),
            'ST' => $postRows->sum('st'),
            'PwD' => $postRows->sum('pwd'),
            'Female' => $postRows->sum('female'),
            'Ex-Servicemen' => $postRows->sum('ex_servicemen'),
            'Other' => $postRows->sum('other'),
        ];

        return collect($totals)
            ->filter(fn (int $count) => $count > 0)
            ->map(fn (int $count, string $label) => ['label' => $label, 'value' => (string) $count])
            ->values()
            ->all();
    }

    private function buildImportantDates(JobRecruitment $recruitment): array
    {
        return $recruitment->dates
            ->map(function (JobRecruitmentDate $date): array {
                $value = optional($date->start_at)->format('d M Y') ?: 'To be announced';
                if ($date->end_at) {
                    $value = $value.' - '.optional($date->end_at)->format('d M Y');
                }

                return [
                    'label' => $date->custom_label ?: $date->event_type,
                    'date' => $value,
                    'tone' => match ($date->date_status) {
                        'confirmed' => 'blue',
                        'tentative' => 'muted',
                        'postponed', 'cancelled' => 'red',
                        default => 'muted',
                    },
                ];
            })
            ->values()
            ->all();
    }

    private function buildEligibilitySections(JobRecruitment $recruitment): array
    {
        $sections = [];

        if ($recruitment->qualification_summary) {
            $sections['Education'] = [$recruitment->qualification_summary];
        }

        $ageItems = array_values(array_filter([
            trim(collect([$recruitment->minimum_age, $recruitment->maximum_age])->filter()->implode(' - ')),
            $recruitment->age_as_on ? 'Age as on '.$recruitment->age_as_on : null,
        ]));

        if ($ageItems !== []) {
            $sections['Age Limit'] = $ageItems;
        }

        if ($recruitment->age_relaxation_summary) {
            $sections['Age Relaxation'] = [$recruitment->age_relaxation_summary];
        }

        if ($recruitment->state_name || $recruitment->scope) {
            $sections['Location'] = [trim(collect([$recruitment->state_name, $recruitment->scope])->filter()->implode(' • '))];
        }

        return $sections;
    }

    private function buildSelectionProcess(JobRecruitment $recruitment): array
    {
        if ($recruitment->selectionStages->isNotEmpty()) {
            return $recruitment->selectionStages
                ->map(fn ($stage) => trim($stage->title.($stage->description ? ' - '.$stage->description : '')))
                ->filter()
                ->values()
                ->all();
        }

        if ($recruitment->selection_process_summary) {
            return $this->listFromText($recruitment->selection_process_summary);
        }

        return [];
    }

    private function buildApplicationFee(JobRecruitment $recruitment): array
    {
        if ($recruitment->feeRules->isNotEmpty()) {
            return $recruitment->feeRules
                ->map(function ($rule): string {
                    $parts = array_filter([
                        $rule->category,
                        $rule->gender && $rule->gender !== 'All' ? $rule->gender : null,
                        $rule->is_exempted ? 'Exempted' : $rule->amount,
                        $rule->notes,
                    ]);

                    return implode(': ', array_filter([
                        array_shift($parts),
                        $parts !== [] ? implode(' • ', $parts) : null,
                    ]));
                })
                ->filter()
                ->values()
                ->all();
        }

        return $this->listFromText($recruitment->application_fee_summary);
    }

    private function buildHowToApply(JobRecruitment $recruitment): array
    {
        $steps = [];
        $official = $this->resolveOfficialNotificationUrl($recruitment);
        $apply = $this->resolveApplyUrl($recruitment);

        if ($official) {
            $steps[] = 'Visit the official recruitment notice and read the latest published instructions.';
        }

        if ($apply) {
            $steps[] = 'Open the official apply link and complete the online application using the latest public instructions.';
        }

        if ($recruitment->requiredDocuments->isNotEmpty()) {
            $steps[] = 'Keep the required documents ready before final submission.';
        }

        return $steps;
    }

    private function buildSalaryBenefits(JobRecruitment $recruitment): array
    {
        return array_values(array_filter([
            $recruitment->pay_level ? ['label' => 'Pay Level', 'value' => $recruitment->pay_level, 'icon' => 'layers'] : null,
            $recruitment->salary_summary ? ['label' => 'Basic Pay', 'value' => $this->plainTextSummary($recruitment->salary_summary, 60), 'icon' => 'badge-rupee'] : null,
            $recruitment->employment_type ? ['label' => 'Employment Type', 'value' => $recruitment->employment_type, 'icon' => 'shield'] : null,
            $recruitment->selection_process_summary ? ['label' => 'Process', 'value' => $this->plainTextSummary($recruitment->selection_process_summary, 60), 'icon' => 'heart-handshake'] : null,
        ]));
    }

    private function buildImportantLinks(JobRecruitment $recruitment): array
    {
        return $recruitment->importantLinks
            ->filter(fn (JobRecruitmentImportantLink $link) => $this->safeExternalUrl($link->url) || str_starts_with((string) $link->url, '/'))
            ->map(fn (JobRecruitmentImportantLink $link) => [
                'label' => $link->label,
                'url' => $link->url,
                'external' => $this->safeExternalUrl($link->url) !== null,
            ])
            ->values()
            ->all();
    }

    private function buildAdmitCards(JobRecruitment $recruitment): array
    {
        return $recruitment->admitCards
            ->map(fn (JobRecruitmentAdmitCard $admitCard) => [
                'title' => $admitCard->title,
                'stage' => $admitCard->stage_name,
                'release_date' => optional($admitCard->release_date)->format('d M Y'),
                'exam_date' => optional($admitCard->exam_date)->format('d M Y'),
                'shift' => $admitCard->shift_name,
                'reporting_time' => optional($admitCard->reporting_time)->format('H:i'),
                'gate_closing_time' => optional($admitCard->gate_closing_time)->format('H:i'),
                'region' => trim(collect([$admitCard->region, $admitCard->state_name])->filter()->implode(' • ')),
                'admit_card_url' => $this->safeExternalUrl($admitCard->admit_card_url),
                'exam_city_url' => $this->safeExternalUrl($admitCard->exam_city_url),
                'instructions' => $admitCard->exam_day_instructions,
                'verification' => $admitCard->verification_status,
                'is_latest' => $admitCard->is($recruitment->admitCards->first()),
            ])
            ->values()
            ->all();
    }

    private function groupAnswerKeys(JobRecruitment $recruitment): array
    {
        $highlightedRelease = $this->preferredAnswerKeyRelease($recruitment);

        return $recruitment->answerKeyReleases
            ->map(function (JobRecruitmentAnswerKeyRelease $release) use ($highlightedRelease): array {
                return [
                    'release_type' => $release->release_type,
                    'release_title' => $release->release_title,
                    'release_date' => optional($release->release_date)->format('d M Y'),
                    'objection_window' => $this->objectionWindowLabel($release),
                    'objection_fee' => $release->objection_fee,
                    'official_notice_url' => $this->safeExternalUrl($release->official_notice_url),
                    'general_answer_key_url' => $this->safeExternalUrl($release->general_answer_key_url),
                    'response_sheet_url' => $this->safeExternalUrl($release->response_sheet_url),
                    'objection_url' => $this->safeExternalUrl($release->general_objection_url),
                    'verification' => $release->verification_status,
                    'is_highlighted' => $highlightedRelease && $highlightedRelease->is($release),
                    'items' => $release->items
                        ->filter(fn (JobRecruitmentAnswerKeyItem $item) => $item->is_published)
                        ->map(fn (JobRecruitmentAnswerKeyItem $item) => [
                            'exam_date' => optional($item->exam_date)->format('d M Y'),
                            'shift' => $item->shift_name,
                            'session' => $item->session_label,
                            'paper' => $item->paper_name ?: $item->subject_name ?: $item->post_name,
                            'set_series' => $item->set_series,
                            'language' => $item->language,
                            'answer_key_url' => $this->safeExternalUrl($item->answer_key_url),
                            'response_sheet_url' => $this->safeExternalUrl($item->response_sheet_url),
                            'question_paper_url' => $this->safeExternalUrl($item->question_paper_url),
                            'objection_url' => $this->safeExternalUrl($item->objection_url),
                            'notes' => $item->notes,
                        ])
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    private function buildResultCards(JobRecruitment $recruitment): array
    {
        return $recruitment->results
            ->map(fn (JobRecruitmentResult $result) => [
                'title' => $result->title,
                'result_type' => $result->result_type ?: RecruitmentLifecycleOptions::updateTypeLabel($this->resolveLatestStage($recruitment)),
                'stage' => $result->stage_name,
                'release_date' => optional($result->release_date)->format('d M Y'),
                'result_url' => $this->safeExternalUrl($result->result_url),
                'scorecard_url' => $this->safeExternalUrl($result->scorecard_url),
                'cutoff_url' => $this->safeExternalUrl($result->cutoff_url),
                'merit_list_url' => $this->safeExternalUrl($result->merit_list_url),
                'waiting_list_url' => $this->safeExternalUrl($result->waiting_list_url),
                'qualified_candidates_count' => $result->qualified_candidates_count,
                'next_stage' => $result->next_stage,
                'next_stage_date' => optional($result->next_stage_date)->format('d M Y'),
                'instructions' => $result->instructions,
                'verification' => $result->verification_status,
                'is_latest' => $result->is($recruitment->results->first()),
            ])
            ->values()
            ->all();
    }

    private function preferredAnswerKeyRelease(JobRecruitment $recruitment): ?JobRecruitmentAnswerKeyRelease
    {
        return $recruitment->answerKeyReleases->first();
    }

    private function resolvePreferredAnswerKeyUrl(?JobRecruitmentAnswerKeyRelease $release): ?string
    {
        if (! $release) {
            return null;
        }

        foreach ([
            $release->general_answer_key_url,
            optional($release->items->first())->answer_key_url,
            $release->response_sheet_url,
            $release->official_notice_url,
        ] as $candidate) {
            if ($this->safeExternalUrl($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function objectionWindowLabel(JobRecruitmentAnswerKeyRelease $release): ?string
    {
        if (! $release->objection_allowed) {
            return null;
        }

        $start = optional($release->objection_start_at)->format('d M Y h:i A');
        $end = optional($release->objection_end_at)->format('d M Y h:i A');

        return trim(collect([$start, $end])->filter()->implode(' to '));
    }

    private function plainTextSummary(?string $value, int $limit = 160): string
    {
        $text = trim(strip_tags((string) $value));

        return $text !== '' ? Str::limit(preg_replace('/\s+/u', ' ', $text) ?? $text, $limit) : 'Not specified';
    }

    private function paragraphs(?string $value): array
    {
        $text = trim(strip_tags((string) $value));
        if ($text === '') {
            return [];
        }

        return collect(preg_split('/\r\n|\r|\n/u', $text) ?: [])
            ->map(fn (string $line) => trim($line))
            ->filter()
            ->values()
            ->take(3)
            ->all();
    }

    private function listFromText(?string $value): array
    {
        $text = trim(strip_tags((string) $value));
        if ($text === '') {
            return [];
        }

        $parts = preg_split('/(?:\r\n|\r|\n|•|-|\|)/u', $text) ?: [];

        return collect($parts)
            ->map(fn (string $part) => trim($part))
            ->filter()
            ->values()
            ->all();
    }

    private function safeExternalUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $url : null;
    }
}
