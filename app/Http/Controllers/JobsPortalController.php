<?php

namespace App\Http\Controllers;

use App\Models\JobRecruitment;
use App\Services\Jobs\JobsPublicPortalService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class JobsPortalController extends Controller
{
    public function index(Request $request, JobsPublicPortalService $publicPortalService): View
    {
        if ($publicPortalService->shouldUseDatabaseSource()) {
            $databaseViewData = $this->databaseIndexViewData($request, $publicPortalService);

            if ($databaseViewData !== null) {
                return view('jobs.index', $databaseViewData);
            }
        }

        return view('jobs.index', $this->staticIndexViewData($request));
    }

    public function show(string $slug, JobsPublicPortalService $publicPortalService): View
    {
        if ($publicPortalService->shouldUseDatabaseSource()) {
            $recruitment = $publicPortalService->findPublishedBySlug($slug);

            if ($recruitment) {
                return view('jobs.show', $this->databaseShowViewData($recruitment, $publicPortalService));
            }

            if (! $publicPortalService->staticFallbackEnabled()) {
                abort(404);
            }
        }

        return view('jobs.show', $this->staticShowViewData($slug));
    }

    public function sitemap(JobsPublicPortalService $publicPortalService): Response
    {
        $entries = [];

        if ($publicPortalService->shouldUseDatabaseSource()) {
            $entries = $publicPortalService->buildSitemapEntries();
        }

        if ($entries === [] && $publicPortalService->staticFallbackEnabled()) {
            $entries = $this->legacySitemapEntries();
        }

        return response($this->renderSitemapXml($entries), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }

    public function legacyVacancyDetailRecords(): array
    {
        return $this->vacancyDetailRecords();
    }

    public function legacySitemapEntries(): array
    {
        return collect($this->legacyVacancyDetailRecords())
            ->map(fn (array $vacancy) => [
                'loc' => route('jobs.show', $vacancy['slug']),
                'lastmod' => now()->toAtomString(),
            ])
            ->values()
            ->all();
    }

    private function databaseIndexViewData(Request $request, JobsPublicPortalService $publicPortalService): ?array
    {
        $paginator = $publicPortalService->paginateRecruitments($request);

        if ($paginator->total() === 0 && $publicPortalService->staticFallbackEnabled()) {
            return null;
        }

        $filters = $this->normalizeFilters($request);
        $filterOptions = $publicPortalService->buildFilterOptions();
        $featuredUpdates = $publicPortalService->featuredRecruitments($request, 4);
        $latestUpdates = collect($paginator->items())
            ->map(fn (JobRecruitment $recruitment) => $publicPortalService->buildListingCardData($recruitment))
            ->values();
        $appLinks = $publicPortalService->appLinks();

        return [
            'categories' => $this->categoryTabs($filters),
            'promoFeatures' => $this->promoFeatures(),
            'featuredUpdates' => $featuredUpdates,
            'latestUpdates' => $latestUpdates,
            'latestUpdatesTotal' => $paginator->total(),
            'latestUpdatesPaginator' => $paginator,
            'filters' => $filters,
            'departments' => $filterOptions['departments'] ?? [],
            'navLinks' => $this->publicNavLinks(),
            'playStoreUrl' => $appLinks['play_store_url'],
            'androidIntentUrl' => $appLinks['android_intent_url'],
            'downloadAppUrl' => $appLinks['play_store_url'],
            'openAppUrl' => $appLinks['android_intent_url'],
            'loadMoreUrl' => null,
            'focusUpdate' => $filters['focus'],
        ];
    }

    private function databaseShowViewData(JobRecruitment $recruitment, JobsPublicPortalService $publicPortalService): array
    {
        $vacancy = $publicPortalService->buildDetailPageData($recruitment);
        $canonicalUrl = route('jobs.show', $recruitment->slug);
        $appLinks = $publicPortalService->appLinks();

        return [
            'vacancy' => $vacancy,
            'relatedUpdates' => $publicPortalService->resolveRelatedRecruitments($recruitment, 4),
            'promoFeatures' => $this->promoFeatures(),
            'navLinks' => $this->publicNavLinks(),
            'downloadAppUrl' => $appLinks['play_store_url'],
            'openAppUrl' => $appLinks['android_intent_url'],
            'playStoreUrl' => $appLinks['play_store_url'],
            'canonicalUrl' => $canonicalUrl,
            'metaTitle' => $vacancy['meta_title'] ?: ($vacancy['title'].' | VertexExam Jobs'),
            'metaDescription' => $vacancy['meta_description'] ?: Str::limit(strip_tags($vacancy['intro'] ?: $vacancy['hero_description']), 155),
            'metaRobots' => trim(($vacancy['robots_index'] ?? 'index').', '.($vacancy['robots_follow'] ?? 'follow')),
            'ogTitle' => $vacancy['og_title'] ?: ($vacancy['meta_title'] ?: $vacancy['title']),
            'ogDescription' => $vacancy['og_description'] ?: ($vacancy['meta_description'] ?: Str::limit(strip_tags($vacancy['intro'] ?: $vacancy['hero_description']), 155)),
            'jobPostingSchema' => $this->buildDatabaseJobPostingSchema($recruitment, $vacancy, $canonicalUrl),
            'breadcrumbItems' => [
                ['label' => 'Home', 'href' => route('home')],
                ['label' => 'Jobs', 'href' => route('jobs.index')],
                ['label' => $vacancy['title'], 'href' => $canonicalUrl],
            ],
        ];
    }

    private function staticIndexViewData(Request $request): array
    {
        $appLinks = $this->appLinks();
        $records = collect($this->jobsListingRecords())
            ->map(fn (array $update) => $this->mapListingRecord($update, $appLinks['android_intent_url']));

        $filters = $this->normalizeFilters($request);

        $filtered = $records->filter(function (array $update) use ($filters) {
            $matchesSearch = $filters['search'] === ''
                || Str::contains(
                    Str::lower($update['title'].' '.$update['organization'].' '.$update['description']),
                    Str::lower($filters['search'])
                );

            $matchesType = $filters['type'] === '' || $filters['type'] === 'all'
                || $update['type'] === $filters['type'];

            $matchesDepartment = $filters['department'] === '' || $filters['department'] === 'all'
                || Str::lower($update['organization']) === Str::lower($filters['department']);

            $matchesStatus = $filters['status'] === '' || $filters['status'] === 'all'
                || $update['status'] === $filters['status'];

            return $matchesSearch && $matchesType && $matchesDepartment && $matchesStatus;
        })->values();

        $featured = collect($this->featuredListingSlugs())
            ->map(fn (string $slug) => $records->firstWhere('slug', $slug))
            ->filter()
            ->filter(function (array $update) use ($filters) {
                if ($filters['type'] !== '' && $filters['type'] !== 'all' && $update['type'] !== $filters['type']) {
                    return false;
                }

                if ($filters['department'] !== '' && $filters['department'] !== 'all' && Str::lower($update['organization']) !== Str::lower($filters['department'])) {
                    return false;
                }

                if ($filters['status'] !== '' && $filters['status'] !== 'all' && $update['status'] !== $filters['status']) {
                    return false;
                }

                if ($filters['search'] !== '' && ! Str::contains(Str::lower($update['title'].' '.$update['organization'].' '.$update['description']), Str::lower($filters['search']))) {
                    return false;
                }

                return true;
            })
            ->values();

        if ($featured->isEmpty()) {
            $featured = collect($this->featuredListingSlugs())
                ->map(fn (string $slug) => $records->firstWhere('slug', $slug))
                ->filter()
                ->values();
        }

        $departments = $records
            ->pluck('organization')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $visibleLatest = $filters['show'] === 'all'
            ? $filtered
            : $filtered->take(5);

        return [
            'categories' => $this->categoryTabs($filters),
            'promoFeatures' => $this->promoFeatures(),
            'featuredUpdates' => $featured,
            'latestUpdates' => $visibleLatest,
            'latestUpdatesTotal' => $filtered->count(),
            'latestUpdatesPaginator' => null,
            'filters' => $filters,
            'departments' => $departments,
            'navLinks' => $this->publicNavLinks(),
            'playStoreUrl' => $appLinks['play_store_url'],
            'androidIntentUrl' => $appLinks['android_intent_url'],
            'downloadAppUrl' => $appLinks['play_store_url'],
            'openAppUrl' => $appLinks['android_intent_url'],
            'loadMoreUrl' => route('jobs.index', array_filter([
                'search' => $filters['search'] ?: null,
                'type' => $filters['type'] !== 'all' ? $filters['type'] : null,
                'department' => $filters['department'] !== 'all' ? $filters['department'] : null,
                'status' => $filters['status'] !== 'all' ? $filters['status'] : null,
                'show' => 'all',
            ])).'#latest-updates',
            'focusUpdate' => $filters['focus'],
        ];
    }

    private function staticShowViewData(string $slug): array
    {
        $vacancy = collect($this->vacancyDetailRecords())->firstWhere('slug', $slug);

        abort_unless($vacancy, 404);

        $appLinks = $this->appLinks();
        $relatedUpdates = collect($this->vacancyDetailRecords())
            ->reject(fn (array $item) => $item['slug'] === $slug)
            ->take(4)
            ->map(fn (array $item) => [
                'slug' => $item['slug'],
                'title' => $item['title'],
                'organization' => $item['organization'],
                'status' => $item['status'],
                'type_label' => $item['type_label'],
                'important_date' => $item['important_dates'][2]['date'] ?? $item['summary_metrics'][5]['value'] ?? null,
                'url' => route('jobs.show', $item['slug']),
            ])
            ->values();

        $canonicalUrl = route('jobs.show', $vacancy['slug']);
        $metaTitle = $vacancy['seo_title'] ?? ($vacancy['title'].' | VertexExam Jobs');
        $metaDescription = $vacancy['seo_description'] ?? Str::limit(strip_tags($vacancy['intro']), 155);

        return [
            'vacancy' => $vacancy,
            'relatedUpdates' => $relatedUpdates,
            'promoFeatures' => $this->promoFeatures(),
            'navLinks' => $this->publicNavLinks(),
            'downloadAppUrl' => $appLinks['play_store_url'],
            'openAppUrl' => $appLinks['android_intent_url'],
            'playStoreUrl' => $appLinks['play_store_url'],
            'canonicalUrl' => $canonicalUrl,
            'metaTitle' => $metaTitle,
            'metaDescription' => $metaDescription,
            'metaRobots' => 'index, follow',
            'ogTitle' => $metaTitle,
            'ogDescription' => $metaDescription,
            'jobPostingSchema' => $this->buildJobPostingSchema($vacancy, $canonicalUrl),
            'breadcrumbItems' => [
                ['label' => 'Home', 'href' => route('home')],
                ['label' => 'Jobs', 'href' => route('jobs.index')],
                ['label' => $vacancy['title'], 'href' => $canonicalUrl],
            ],
        ];
    }

    private function normalizeFilters(Request $request): array
    {
        return [
            'search' => trim((string) $request->string('search')),
            'type' => trim((string) $request->string('type', 'all')),
            'department' => trim((string) $request->string('department', 'all')),
            'status' => trim((string) $request->string('status', 'all')),
            'focus' => trim((string) $request->string('focus')),
            'show' => trim((string) $request->string('show')),
        ];
    }

    private function categoryTabs(array $filters): array
    {
        return collect($this->categories())
            ->map(function (array $category) use ($filters) {
                $href = route('jobs.index', array_filter([
                    'search' => $filters['search'] ?: null,
                    'type' => $category['key'] === 'all' ? null : $category['key'],
                    'department' => $filters['department'] !== 'all' ? $filters['department'] : null,
                    'status' => $filters['status'] !== 'all' ? $filters['status'] : null,
                ]));

                return array_merge($category, [
                    'href' => $href,
                    'active' => ($filters['type'] ?: 'all') === $category['key'],
                ]);
            })
            ->values()
            ->all();
    }

    private function mapListingRecord(array $update, string $androidIntentUrl): array
    {
        $detailUrl = $update['type'] === 'job-vacancy' && ! empty($update['detail_slug'])
            ? route('jobs.show', $update['detail_slug'])
            : route('jobs.index', ['focus' => $update['slug']]).'#update-'.$update['slug'];

        return array_merge($update, [
            'detail_url' => $detailUrl,
            'primary_url' => $update['type'] === 'job-vacancy'
                ? (! empty($update['detail_slug']) ? route('jobs.show', $update['detail_slug']) : route('register'))
                : $detailUrl,
            'open_app_url' => $androidIntentUrl,
        ]);
    }

    private function appLinks(): array
    {
        $playStoreUrl = 'https://play.google.com/store/apps/details?id=in.vertexexam.app';

        return [
            'play_store_url' => $playStoreUrl,
            'android_intent_url' => 'intent://open#Intent;scheme=vertexexam;package=in.vertexexam.app;S.browser_fallback_url='.rawurlencode($playStoreUrl).';end',
        ];
    }

    private function categories(): array
    {
        return [
            ['key' => 'all', 'label' => 'All Updates', 'icon' => 'grid'],
            ['key' => 'job-vacancy', 'label' => 'Job Vacancy', 'icon' => 'briefcase'],
            ['key' => 'result', 'label' => 'Result', 'icon' => 'trophy'],
            ['key' => 'admit-card', 'label' => 'Admit Card', 'icon' => 'id-card'],
            ['key' => 'answer-key', 'label' => 'Answer Key', 'icon' => 'key'],
        ];
    }

    private function promoFeatures(): array
    {
        return [
            ['label' => 'AI Mentor', 'icon' => 'spark'],
            ['label' => 'Mock Tests', 'icon' => 'mock'],
            ['label' => 'Smart Practice', 'icon' => 'target'],
            ['label' => 'Weak-topic Recovery', 'icon' => 'shield'],
            ['label' => '50 AI Coins Monthly', 'icon' => 'bell'],
        ];
    }

    private function publicNavLinks(): array
    {
        return [
            ['label' => 'Home', 'href' => route('home')],
            ['label' => 'Courses', 'href' => url('/#courses')],
            ['label' => 'Mock Tests', 'href' => url('/#mock-tests')],
            ['label' => 'Test Series', 'href' => url('/#test-series')],
            ['label' => 'Free Practice', 'href' => url('/#free-practice')],
            ['label' => 'Jobs', 'href' => route('jobs.index'), 'active' => true],
            ['label' => 'Blog', 'href' => url('/#blog')],
            ['label' => 'About Us', 'href' => url('/#about-us')],
        ];
    }

    private function featuredListingSlugs(): array
    {
        return [
            'ssc-cgl-2026-recruitment',
            'haryana-police-constable-admit-card',
            'hssc-group-c-result-2024',
            'cet-answer-key-released-2026',
        ];
    }

    private function jobsListingRecords(): array
    {
        return [
            [
                'slug' => 'ssc-cgl-2026-recruitment',
                'detail_slug' => 'ssc-cgl-2026-recruitment',
                'type' => 'job-vacancy',
                'title' => 'SSC CGL 2026 Recruitment',
                'organization' => 'Staff Selection Commission',
                'status' => 'open',
                'meta_label' => 'Total Posts',
                'meta_value' => '14582',
                'important_label' => 'Last Date',
                'important_value' => '12 Jul 2026',
                'description' => 'Combined Graduate Level recruitment with 14,582 vacancies across India for Group B and Group C posts.',
                'primary_cta' => 'Prepare Now',
            ],
            [
                'slug' => 'haryana-police-constable-admit-card',
                'type' => 'admit-card',
                'title' => 'Haryana Police Constable Admit Card',
                'organization' => 'Haryana Police Department',
                'status' => 'upcoming',
                'meta_label' => 'Exam Date',
                'meta_value' => '20 Jun 2026',
                'important_label' => 'Availability',
                'important_value' => 'Upcoming',
                'description' => 'Admit card for Haryana Police Constable exam will be available soon. Download your hall ticket.',
                'primary_cta' => 'Download',
            ],
            [
                'slug' => 'hssc-group-c-result-2024',
                'type' => 'result',
                'title' => 'HSSC Group C Result 2024',
                'organization' => 'Haryana Staff Selection Commission',
                'status' => 'released',
                'meta_label' => 'Result Date',
                'meta_value' => '08 Jun 2026',
                'important_label' => 'Scorecard',
                'important_value' => 'Available',
                'description' => 'HSSC Group C exam result has been declared. Check your result and download score card.',
                'primary_cta' => 'Check Result',
            ],
            [
                'slug' => 'cet-answer-key-released-2026',
                'type' => 'answer-key',
                'title' => 'CET Answer Key Released 2026',
                'organization' => 'Haryana Staff Selection Commission',
                'status' => 'released',
                'meta_label' => 'Released On',
                'meta_value' => '07 Jun 2026',
                'important_label' => 'Objection Last Date',
                'important_value' => '10 Jun 2026',
                'description' => 'CET 2026 answer key has been released. Check your answers and calculate your score.',
                'primary_cta' => 'Check Answer Key',
            ],
            [
                'slug' => 'haryana-clerk-group-c-vacancy',
                'detail_slug' => 'haryana-clerk-group-c-vacancy-2026',
                'type' => 'job-vacancy',
                'title' => 'Haryana Clerk / Group C Vacancy',
                'organization' => 'Various Departments',
                'status' => 'closing-soon',
                'meta_label' => 'Qualification',
                'meta_value' => 'Graduate',
                'important_label' => 'Last Date',
                'important_value' => '20 Jun 2026',
                'description' => 'New Group C and clerk vacancies are open across Haryana departments. Check district-wise and category-wise breakup.',
                'primary_cta' => 'Prepare Now',
            ],
        ];
    }

    private function vacancyDetailRecords(): array
    {
        return [
            [
                'slug' => 'ssc-cgl-2026-recruitment',
                'title' => 'SSC CGL 2026 Recruitment - 14,582 Vacancies Across India',
                'organization' => 'Staff Selection Commission',
                'type_label' => 'Job Vacancy',
                'status' => 'open',
                'verified' => true,
                'published_at' => '18 Jun 2026',
                'updated_at' => '21 Jun 2026',
                'intro' => 'SSC CGL 2026 is one of the largest central government recruitments for graduate candidates, covering multiple Group B and Group C posts across ministries, departments, attached offices, and constitutional bodies across India.',
                'hero_description' => 'This detail page is designed to scale for future India-level vacancies. Vacancy numbers, dates, fees, post distribution, category breakup, state-wise spread, and official links should all come from backend variables once wired.',
                'official_notification_url' => 'https://ssc.gov.in/',
                'apply_url' => 'https://ssc.gov.in/login',
                'allow_apply' => true,
                'save_enabled' => true,
                'share_enabled' => true,
                'seo_title' => 'SSC CGL 2026 Recruitment - 14,582 Vacancies | VertexExam Jobs',
                'seo_description' => 'Complete SSC CGL 2026 vacancy detail page with dates, eligibility, state-wise distribution, category-wise vacancies, fees, salary, links, and exam preparation support.',
                'summary_metrics' => [
                    ['label' => 'Total Vacancies', 'value' => '14,582', 'helper' => 'All India', 'icon' => 'users', 'tone' => 'purple'],
                    ['label' => 'Qualification', 'value' => 'Graduate', 'helper' => 'Bachelor degree', 'icon' => 'graduation-cap', 'tone' => 'blue'],
                    ['label' => 'Age Limit', 'value' => '18 - 32 years', 'helper' => 'Post-wise variation', 'icon' => 'clock-3', 'tone' => 'orange'],
                    ['label' => 'Application Fee', 'value' => 'Rs. 100', 'helper' => 'Fee exemption applies', 'icon' => 'wallet', 'tone' => 'green'],
                    ['label' => 'Start Date', 'value' => '18 Jun 2026', 'helper' => 'Online mode', 'icon' => 'calendar-plus', 'tone' => 'blue'],
                    ['label' => 'Last Date', 'value' => '12 Jul 2026', 'helper' => '11:00 PM', 'icon' => 'calendar-x', 'tone' => 'red'],
                    ['label' => 'Salary / Pay Level', 'value' => 'Level 4 - 8', 'helper' => 'Post-based salary', 'icon' => 'badge-rupee', 'tone' => 'purple'],
                    ['label' => 'Official Website', 'value' => 'ssc.gov.in', 'helper' => 'Official source', 'icon' => 'globe', 'tone' => 'green'],
                ],
                'overview_paragraphs' => [
                    'The SSC Combined Graduate Level Examination is conducted for recruitment to multiple Group B and Group C posts in ministries, attached offices, constitutional bodies, tribunals, and government departments. It supports pan-India postings and department-level allocations based on merit, post preference, and vacancy availability.',
                    'The 2026 cycle includes Assistant Section Officer, Inspector, Auditor, Accountant, Tax Assistant, and other post clusters. Depending on the notified post, the examination pattern, skill test requirement, physical standards, and final allocation rules may vary.',
                    'Applicants should always verify the detailed official notice for post-specific eligibility, reservation, document formats, and city preference rules before applying. This page is structured to remain reusable for different government recruitment scenarios once backend vacancy records are wired in.',
                ],
                'vacancy_overview' => [
                    ['label' => 'Recruitment Board', 'value' => 'Staff Selection Commission'],
                    ['label' => 'Exam Name', 'value' => 'Combined Graduate Level Examination 2026'],
                    ['label' => 'Job Type', 'value' => 'Central Government'],
                    ['label' => 'Posts Covered', 'value' => 'Group B and Group C'],
                    ['label' => 'Job Location', 'value' => 'Across India'],
                    ['label' => 'Application Mode', 'value' => 'Online'],
                    ['label' => 'Employment Type', 'value' => 'Permanent / Regular Cadre'],
                    ['label' => 'Exam Level', 'value' => 'National'],
                    ['label' => 'Mode of Exam', 'value' => 'Computer Based Examination'],
                ],
                'quick_facts' => [
                    ['label' => 'Recruitment Body', 'value' => 'Staff Selection Commission'],
                    ['label' => 'Post Name', 'value' => 'CGL Multi-post Recruitment'],
                    ['label' => 'Total Vacancies', 'value' => '14,582'],
                    ['label' => 'Job Location', 'value' => 'All India'],
                    ['label' => 'Mode of Apply', 'value' => 'Online'],
                    ['label' => 'Job Type', 'value' => 'Central Govt Vacancy'],
                    ['label' => 'Selection Process', 'value' => 'Tier I, Tier II, skill/document process'],
                    ['label' => 'Official Website', 'value' => 'ssc.gov.in'],
                ],
                'state_distribution' => [
                    ['state' => 'Uttar Pradesh', 'vacancies' => '1,842', 'departments' => 'Income Tax, CGST, Audit'],
                    ['state' => 'Maharashtra', 'vacancies' => '1,566', 'departments' => 'CBDT, CBIC, CAG'],
                    ['state' => 'Delhi', 'vacancies' => '1,955', 'departments' => 'Central Secretariat, CSS'],
                    ['state' => 'Rajasthan', 'vacancies' => '1,128', 'departments' => 'Audit, Postal Accounts'],
                    ['state' => 'Bihar', 'vacancies' => '1,044', 'departments' => 'Income Tax, CAG'],
                    ['state' => 'Haryana', 'vacancies' => '624', 'departments' => 'CBIC, EPFO, Regional Offices'],
                    ['state' => 'Punjab', 'vacancies' => '538', 'departments' => 'Audit, Accounts'],
                    ['state' => 'West Bengal', 'vacancies' => '1,018', 'departments' => 'CGST, CBDT, Accounts'],
                    ['state' => 'Tamil Nadu', 'vacancies' => '1,004', 'departments' => 'Customs, Audit'],
                    ['state' => 'Karnataka', 'vacancies' => '932', 'departments' => 'Accounts, Tax'],
                    ['state' => 'Other States', 'vacancies' => '2,931', 'departments' => 'Pan-India distribution'],
                ],
                'category_breakdown' => [
                    ['label' => 'UR', 'value' => '5,812'],
                    ['label' => 'OBC', 'value' => '3,928'],
                    ['label' => 'EWS', 'value' => '1,462'],
                    ['label' => 'SC', 'value' => '2,158'],
                    ['label' => 'ST', 'value' => '1,019'],
                    ['label' => 'PwD', 'value' => '203'],
                ],
                'important_dates' => [
                    ['label' => 'Notification Date', 'date' => '18 Jun 2026', 'tone' => 'muted'],
                    ['label' => 'Application Start Date', 'date' => '18 Jun 2026', 'tone' => 'blue'],
                    ['label' => 'Last Date', 'date' => '12 Jul 2026', 'tone' => 'red'],
                    ['label' => 'Fee Payment Last Date', 'date' => '13 Jul 2026', 'tone' => 'red'],
                    ['label' => 'Correction Window', 'date' => '16 - 17 Jul 2026', 'tone' => 'muted'],
                    ['label' => 'Admit Card', 'date' => 'To be announced', 'tone' => 'blue'],
                    ['label' => 'Exam Date', 'date' => 'Sep 2026 (Tentative)', 'tone' => 'blue'],
                    ['label' => 'Answer Key', 'date' => 'After Tier I', 'tone' => 'muted'],
                    ['label' => 'Result', 'date' => 'To be announced', 'tone' => 'muted'],
                ],
                'eligibility_sections' => [
                    'Education' => [
                        'Bachelor degree from a recognized university is required for most SSC CGL posts.',
                        'Certain posts may require Economics, Statistics, Mathematics, or Commerce as compulsory subjects.',
                    ],
                    'Age Limit' => [
                        'Minimum age 18 years and maximum age 32 years depending on the post.',
                        'Age is calculated as per the official cut-off date mentioned in the notice.',
                    ],
                    'Age Relaxation' => [
                        'Age relaxation for SC, ST, OBC, PwD, Ex-Servicemen and other eligible categories will apply as per Government norms.',
                    ],
                    'Nationality' => [
                        'Applicants must satisfy SSC nationality and citizenship conditions as per the official notice.',
                    ],
                    'Experience' => [
                        'Most posts do not require prior experience unless specifically mentioned.',
                    ],
                ],
                'selection_process' => [
                    'Tier 1 Computer Based Examination',
                    'Tier 2 Computer Based Examination',
                    'Skill Test / Computer Proficiency Test for applicable posts',
                    'Document Verification',
                    'Final Merit and Department Allocation',
                ],
                'application_fee' => [
                    'General / OBC / EWS: Rs. 100',
                    'SC / ST: Fee exempted',
                    'PwD: Fee exempted',
                    'Women candidates: Fee exempted',
                    'Payment mode: Online through debit card, credit card, net banking or UPI as enabled on the official portal',
                ],
                'how_to_apply' => [
                    'Visit the official SSC website and open the CGL 2026 recruitment notice.',
                    'Complete one-time registration or log in using your existing SSC credentials.',
                    'Fill post preference, communication details, category data, and educational information carefully.',
                    'Upload photo, signature, and required certificates in the prescribed format.',
                    'Pay the applicable fee if required and submit the application form.',
                    'Download the final submitted application and keep a print or PDF copy for records.',
                ],
                'required_documents' => [
                    'Recent passport-size photograph',
                    'Signature image in prescribed dimensions',
                    'Valid identity proof',
                    'Graduation certificate / marksheets',
                    'Category certificate if applicable',
                    'PwD certificate if applicable',
                    'Ex-Servicemen certificate if applicable',
                ],
                'salary_benefits' => [
                    ['label' => 'Pay Level', 'value' => 'Level 4 - 8', 'icon' => 'layers'],
                    ['label' => 'Basic Pay', 'value' => 'Rs. 25,500 - 47,600', 'icon' => 'badge-rupee'],
                    ['label' => 'Allowances', 'value' => 'HRA, TA, DA', 'icon' => 'wallet'],
                    ['label' => 'Career Growth', 'value' => 'Department promotions', 'icon' => 'trending-up'],
                    ['label' => 'Pension / NPS', 'value' => 'As applicable', 'icon' => 'shield'],
                    ['label' => 'Benefits', 'value' => 'Medical and job security', 'icon' => 'heart-handshake'],
                ],
                'important_links' => [
                    ['label' => 'Notification PDF', 'url' => 'https://ssc.gov.in/', 'external' => true],
                    ['label' => 'Apply Online', 'url' => 'https://ssc.gov.in/login', 'external' => true],
                    ['label' => 'Official Website', 'url' => 'https://ssc.gov.in/', 'external' => true],
                    ['label' => 'Previous Papers', 'url' => route('jobs.index'), 'external' => false],
                    ['label' => 'Syllabus', 'url' => route('jobs.index'), 'external' => false],
                ],
                'official_notice_text' => 'All details are sourced from the official notification. Please verify all information from the official website before applying.',
                'schema' => [
                    'datePosted' => '2026-06-18',
                    'validThrough' => '2026-07-12',
                    'employmentType' => 'FULL_TIME',
                    'jobLocation' => 'India',
                    'baseSalary' => '25500',
                ],
            ],
            [
                'slug' => 'hssc-cet-group-d-recruitment-2026',
                'title' => 'HSSC CET Group D Recruitment 2026 - 13,536 Vacancies',
                'organization' => 'Haryana Staff Selection Commission',
                'type_label' => 'Job Vacancy',
                'status' => 'open',
                'verified' => true,
                'published_at' => '10 Jun 2026',
                'updated_at' => '19 Jun 2026',
                'intro' => 'HSSC CET Group D 2026 offers large-scale Haryana state recruitment for support staff, field posts, and multi-department Group D cadres.',
                'hero_description' => 'This reusable detail template can handle state-wise and district-level job vacancies along with category counts, fee rules, qualification filters, and related preparation content.',
                'official_notification_url' => 'https://www.hssc.gov.in/',
                'apply_url' => 'https://www.hssc.gov.in/',
                'allow_apply' => true,
                'save_enabled' => true,
                'share_enabled' => true,
                'summary_metrics' => [
                    ['label' => 'Total Vacancies', 'value' => '13,536', 'helper' => 'State wide', 'icon' => 'users', 'tone' => 'purple'],
                    ['label' => 'Qualification', 'value' => '10th Pass', 'helper' => 'Hindi/Sanskrit required', 'icon' => 'graduation-cap', 'tone' => 'blue'],
                    ['label' => 'Age Limit', 'value' => '18 - 42 years', 'helper' => 'Relaxation applicable', 'icon' => 'clock-3', 'tone' => 'orange'],
                    ['label' => 'Application Fee', 'value' => 'Category wise', 'helper' => 'See fee card', 'icon' => 'wallet', 'tone' => 'green'],
                    ['label' => 'Start Date', 'value' => '10 Jun 2026', 'helper' => 'Online mode', 'icon' => 'calendar-plus', 'tone' => 'blue'],
                    ['label' => 'Last Date', 'value' => '12 Jul 2026', 'helper' => 'Before midnight', 'icon' => 'calendar-x', 'tone' => 'red'],
                    ['label' => 'Salary / Pay Level', 'value' => 'Level DL', 'helper' => 'As per Haryana rules', 'icon' => 'badge-rupee', 'tone' => 'purple'],
                    ['label' => 'Official Website', 'value' => 'hssc.gov.in', 'helper' => 'Official source', 'icon' => 'globe', 'tone' => 'green'],
                ],
                'overview_paragraphs' => [
                    'HSSC CET Group D recruitment is used for multiple Haryana state departments and boards. Final allocation may depend on merit, social category, department requirement, and document verification.',
                    'Candidates should carefully review department-specific conditions, socio-economic weightage rules if applicable, domicile criteria, and post-specific medical or physical standards.',
                ],
                'vacancy_overview' => [
                    ['label' => 'Recruitment Board', 'value' => 'HSSC'],
                    ['label' => 'Exam Name', 'value' => 'CET Group D 2026'],
                    ['label' => 'Job Type', 'value' => 'State Government'],
                    ['label' => 'Posts Covered', 'value' => 'Multi-department Group D'],
                    ['label' => 'Job Location', 'value' => 'Haryana'],
                    ['label' => 'Application Mode', 'value' => 'Online'],
                    ['label' => 'Employment Type', 'value' => 'Regular / Department allocation'],
                    ['label' => 'Exam Level', 'value' => 'State'],
                    ['label' => 'Mode of Exam', 'value' => 'OMR / CBT as notified'],
                ],
                'quick_facts' => [
                    ['label' => 'Recruitment Body', 'value' => 'HSSC'],
                    ['label' => 'Post Name', 'value' => 'Group D Various Posts'],
                    ['label' => 'Total Vacancies', 'value' => '13,536'],
                    ['label' => 'Job Location', 'value' => 'Haryana'],
                    ['label' => 'Mode of Apply', 'value' => 'Online'],
                    ['label' => 'Job Type', 'value' => 'State Govt Vacancy'],
                    ['label' => 'Selection Process', 'value' => 'CET score + verification'],
                    ['label' => 'Official Website', 'value' => 'hssc.gov.in'],
                ],
                'distribution_title' => 'District-wise Vacancy Distribution',
                'state_distribution' => [
                    ['state' => 'Ambala', 'vacancies' => '1,082', 'departments' => 'Civic support, transport, field duty'],
                    ['state' => 'Bhiwani', 'vacancies' => '964', 'departments' => 'Rural support and public facilities'],
                    ['state' => 'Faridabad', 'vacancies' => '1,126', 'departments' => 'Urban services, maintenance, boards'],
                    ['state' => 'Gurugram', 'vacancies' => '1,148', 'departments' => 'Municipal and state service units'],
                    ['state' => 'Hisar', 'vacancies' => '1,012', 'departments' => 'Agriculture, campus, operations'],
                    ['state' => 'Jhajjar', 'vacancies' => '842', 'departments' => 'Administrative and logistics support'],
                    ['state' => 'Jind', 'vacancies' => '896', 'departments' => 'Field and registry support'],
                    ['state' => 'Karnal', 'vacancies' => '1,041', 'departments' => 'State boards and district offices'],
                    ['state' => 'Kurukshetra', 'vacancies' => '914', 'departments' => 'Education and local service roles'],
                    ['state' => 'Other Districts', 'vacancies' => '4,511', 'departments' => 'Remaining Haryana district allocation'],
                ],
                'category_breakdown' => [
                    ['label' => 'UR', 'value' => '5,176'],
                    ['label' => 'OBC', 'value' => '3,202'],
                    ['label' => 'SC', 'value' => '2,488'],
                    ['label' => 'EWS', 'value' => '1,084'],
                    ['label' => 'BCA/BCB', 'value' => '1,021'],
                    ['label' => 'ESM/PwD', 'value' => '565'],
                ],
                'important_dates' => [
                    ['label' => 'Notification Date', 'date' => '10 Jun 2026', 'tone' => 'muted'],
                    ['label' => 'Application Start Date', 'date' => '10 Jun 2026', 'tone' => 'blue'],
                    ['label' => 'Last Date', 'date' => '12 Jul 2026', 'tone' => 'red'],
                    ['label' => 'Fee Payment Last Date', 'date' => '13 Jul 2026', 'tone' => 'red'],
                    ['label' => 'Correction Window', 'date' => 'To be announced', 'tone' => 'muted'],
                    ['label' => 'Exam Date', 'date' => 'Tentative Aug 2026', 'tone' => 'blue'],
                ],
                'eligibility_sections' => [
                    'Education' => ['10th pass or equivalent from a recognized board.', 'Hindi/Sanskrit subject requirement may apply as per Haryana rules.'],
                    'Age Limit' => ['18 to 42 years as per state recruitment rules.'],
                    'Domicile' => ['Haryana reservation benefits are subject to valid domicile and category records.'],
                ],
                'selection_process' => [
                    'Online application submission',
                    'CET score consideration',
                    'Shortlisting as per notified rules',
                    'Document verification',
                    'Final department allocation',
                ],
                'application_fee' => [
                    'General category fee as per HSSC notification',
                    'Reserved category concessions apply as notified',
                    'Payment through online gateway only',
                ],
                'how_to_apply' => [
                    'Open the official HSSC portal and find the CET Group D recruitment advertisement.',
                    'Register or log in with your candidate profile.',
                    'Complete personal, category, educational, and preference details.',
                    'Upload required documents and submit the form after payment where applicable.',
                ],
                'required_documents' => [
                    'Photo and signature',
                    'Aadhaar or valid ID proof',
                    '10th certificate',
                    'Category certificate if applicable',
                    'Domicile certificate if applicable',
                ],
                'salary_benefits' => [
                    ['label' => 'Pay Scale', 'value' => 'Department-wise', 'icon' => 'layers'],
                    ['label' => 'Basic Pay', 'value' => 'As notified', 'icon' => 'badge-rupee'],
                    ['label' => 'Allowances', 'value' => 'State rules', 'icon' => 'wallet'],
                    ['label' => 'Benefits', 'value' => 'Job security', 'icon' => 'shield'],
                ],
                'important_links' => [
                    ['label' => 'Notification PDF', 'url' => 'https://www.hssc.gov.in/', 'external' => true],
                    ['label' => 'Apply Online', 'url' => 'https://www.hssc.gov.in/', 'external' => true],
                    ['label' => 'Official Website', 'url' => 'https://www.hssc.gov.in/', 'external' => true],
                    ['label' => 'Detailed Advertisement', 'url' => 'https://www.hssc.gov.in/', 'external' => true],
                    ['label' => 'Syllabus', 'url' => route('jobs.index'), 'external' => false],
                    ['label' => 'Previous Papers', 'url' => route('jobs.index'), 'external' => false],
                    ['label' => 'Correction Window', 'url' => 'https://www.hssc.gov.in/', 'external' => true],
                    ['label' => 'Exam Calendar', 'url' => route('jobs.index'), 'external' => false],
                ],
                'official_notice_text' => 'All details are sourced from the official notification. Please verify all information from the official website before applying.',
                'schema' => [
                    'datePosted' => '2026-06-10',
                    'validThrough' => '2026-07-12',
                    'employmentType' => 'FULL_TIME',
                    'jobLocation' => 'Haryana, India',
                ],
            ],
            [
                'slug' => 'haryana-police-constable-vacancy-2026',
                'title' => 'Haryana Police Constable Vacancy 2026 - 6,000+ Posts',
                'organization' => 'Haryana Police Department',
                'type_label' => 'Job Vacancy',
                'status' => 'open',
                'verified' => true,
                'published_at' => '14 Jun 2026',
                'updated_at' => '22 Jun 2026',
                'intro' => 'Haryana Police Constable recruitment covers male and female constable vacancies with physical eligibility, CET prerequisites, and category reservation rules.',
                'hero_description' => 'This responsive layout supports post-wise, category-wise, and physical standard information without crushing mobile readability.',
                'official_notification_url' => 'https://haryanapolice.gov.in/',
                'apply_url' => 'https://haryanapolice.gov.in/',
                'allow_apply' => true,
                'save_enabled' => true,
                'share_enabled' => true,
                'summary_metrics' => [
                    ['label' => 'Total Vacancies', 'value' => '6,000+', 'helper' => 'Constable posts', 'icon' => 'users', 'tone' => 'purple'],
                    ['label' => 'Qualification', 'value' => '12th Pass', 'helper' => 'CET requirement', 'icon' => 'graduation-cap', 'tone' => 'blue'],
                    ['label' => 'Age Limit', 'value' => '18 - 25 years', 'helper' => 'Category relaxation', 'icon' => 'clock-3', 'tone' => 'orange'],
                    ['label' => 'Application Fee', 'value' => 'As notified', 'helper' => 'Check notice', 'icon' => 'wallet', 'tone' => 'green'],
                    ['label' => 'Start Date', 'value' => '14 Jun 2026', 'helper' => 'Online mode', 'icon' => 'calendar-plus', 'tone' => 'blue'],
                    ['label' => 'Last Date', 'value' => '05 Jul 2026', 'helper' => 'Apply before closing', 'icon' => 'calendar-x', 'tone' => 'red'],
                    ['label' => 'Salary / Pay Level', 'value' => 'Level 3', 'helper' => 'Police pay matrix', 'icon' => 'badge-rupee', 'tone' => 'purple'],
                    ['label' => 'Official Website', 'value' => 'haryanapolice.gov.in', 'helper' => 'Official source', 'icon' => 'globe', 'tone' => 'green'],
                ],
                'overview_paragraphs' => [
                    'Haryana Police Constable vacancies are generally filled through a combination of CET score, physical measurement, physical screening, knowledge test, and verification as per the official notification.',
                    'Candidates must verify gender-specific vacancy distribution, category reservation, sports quota, and district or battalion preferences where applicable.',
                ],
                'vacancy_overview' => [
                    ['label' => 'Recruitment Board', 'value' => 'Haryana Police / HSSC linkage as notified'],
                    ['label' => 'Exam Name', 'value' => 'Constable Recruitment 2026'],
                    ['label' => 'Job Type', 'value' => 'State Government Police'],
                    ['label' => 'Posts Covered', 'value' => 'Constable Male / Female'],
                    ['label' => 'Job Location', 'value' => 'Haryana'],
                    ['label' => 'Application Mode', 'value' => 'Online'],
                    ['label' => 'Employment Type', 'value' => 'Regular'],
                    ['label' => 'Exam Level', 'value' => 'State'],
                    ['label' => 'Mode of Exam', 'value' => 'Physical + written stages'],
                ],
                'quick_facts' => [
                    ['label' => 'Recruitment Body', 'value' => 'Haryana Police Department'],
                    ['label' => 'Post Name', 'value' => 'Police Constable'],
                    ['label' => 'Total Vacancies', 'value' => '6,000+'],
                    ['label' => 'Job Location', 'value' => 'Haryana'],
                    ['label' => 'Mode of Apply', 'value' => 'Online'],
                    ['label' => 'Job Type', 'value' => 'Police Vacancy'],
                    ['label' => 'Selection Process', 'value' => 'CET + physical + knowledge test'],
                    ['label' => 'Official Website', 'value' => 'haryanapolice.gov.in'],
                ],
                'distribution_title' => 'District-wise Vacancy Distribution',
                'state_distribution' => [
                    ['state' => 'Ambala Range', 'vacancies' => '542', 'departments' => 'District police and line units'],
                    ['state' => 'Hisar Range', 'vacancies' => '688', 'departments' => 'Constable male/female mix'],
                    ['state' => 'Rohtak Range', 'vacancies' => '621', 'departments' => 'District postings and reserve duty'],
                    ['state' => 'Karnal Range', 'vacancies' => '704', 'departments' => 'Traffic and field policing'],
                    ['state' => 'Gurugram Range', 'vacancies' => '846', 'departments' => 'Urban field deployment'],
                    ['state' => 'Faridabad Commissionerate', 'vacancies' => '618', 'departments' => 'City policing units'],
                    ['state' => 'Panchkula Units', 'vacancies' => '432', 'departments' => 'Training and support wings'],
                    ['state' => 'Battalion / IRB Units', 'vacancies' => '911', 'departments' => 'Armed reserve deployment'],
                    ['state' => 'Women Reservation Pool', 'vacancies' => '538', 'departments' => 'District women constable allocation'],
                    ['state' => 'Other Districts', 'vacancies' => '1,100+', 'departments' => 'Remaining district allocation'],
                ],
                'category_breakdown' => [
                    ['label' => 'General', 'value' => '2,410'],
                    ['label' => 'SC', 'value' => '1,102'],
                    ['label' => 'BCA', 'value' => '832'],
                    ['label' => 'BCB', 'value' => '622'],
                    ['label' => 'EWS', 'value' => '684'],
                    ['label' => 'Women', 'value' => '1,240'],
                ],
                'important_dates' => [
                    ['label' => 'Notification Date', 'date' => '14 Jun 2026', 'tone' => 'muted'],
                    ['label' => 'Application Start Date', 'date' => '14 Jun 2026', 'tone' => 'blue'],
                    ['label' => 'Last Date', 'date' => '05 Jul 2026', 'tone' => 'red'],
                    ['label' => 'Admit Card', 'date' => 'To be announced', 'tone' => 'muted'],
                    ['label' => 'Physical Test', 'date' => 'As per schedule', 'tone' => 'blue'],
                    ['label' => 'Result', 'date' => 'To be announced', 'tone' => 'muted'],
                ],
                'eligibility_sections' => [
                    'Education' => ['12th pass from a recognized board.', 'CET score requirement may apply as per notification.'],
                    'Age Limit' => ['18 to 25 years, with relaxation for eligible categories.'],
                    'Physical Eligibility' => ['Height, running, and physical standards will apply as per male/female category rules.'],
                    'Language Requirement' => ['Hindi or Sanskrit requirement may apply.'],
                ],
                'selection_process' => [
                    'Online application',
                    'Shortlisting through notified criteria / CET relevance',
                    'Physical Measurement Test',
                    'Physical Screening Test',
                    'Knowledge Test / written stage',
                    'Document Verification and final merit',
                ],
                'application_fee' => [
                    'Fee structure is category-wise and subject to official notice.',
                    'Concessions for reserved and female categories may apply if notified.',
                ],
                'how_to_apply' => [
                    'Read the official police constable recruitment notice carefully.',
                    'Register through the notified recruitment portal.',
                    'Fill category, gender, and district-preference details correctly.',
                    'Upload photo, signature, and supporting certificates.',
                    'Submit the form and retain the final confirmation copy.',
                ],
                'required_documents' => [
                    'Photo and signature',
                    '12th certificate',
                    'Identity proof',
                    'Category certificate if applicable',
                    'Domicile certificate if applicable',
                    'Sports or special quota certificate where relevant',
                ],
                'salary_benefits' => [
                    ['label' => 'Pay Level', 'value' => 'Level 3', 'icon' => 'layers'],
                    ['label' => 'Basic Pay', 'value' => 'Rs. 21,700+', 'icon' => 'badge-rupee'],
                    ['label' => 'Risk / Uniform', 'value' => 'Department rules', 'icon' => 'shield'],
                    ['label' => 'Benefits', 'value' => 'Medical, pension norms', 'icon' => 'heart-handshake'],
                ],
                'important_links' => [
                    ['label' => 'Notification PDF', 'url' => 'https://haryanapolice.gov.in/', 'external' => true],
                    ['label' => 'Apply Online', 'url' => 'https://haryanapolice.gov.in/', 'external' => true],
                    ['label' => 'Official Website', 'url' => 'https://haryanapolice.gov.in/', 'external' => true],
                    ['label' => 'Detailed Advertisement', 'url' => 'https://haryanapolice.gov.in/', 'external' => true],
                    ['label' => 'Physical Standards', 'url' => route('jobs.index'), 'external' => false],
                    ['label' => 'Previous Papers', 'url' => route('jobs.index'), 'external' => false],
                    ['label' => 'Helpdesk', 'url' => 'https://haryanapolice.gov.in/', 'external' => true],
                ],
                'official_notice_text' => 'All details are sourced from the official notification. Please verify all information from the official website before applying.',
                'schema' => [
                    'datePosted' => '2026-06-14',
                    'validThrough' => '2026-07-05',
                    'employmentType' => 'FULL_TIME',
                    'jobLocation' => 'Haryana, India',
                    'baseSalary' => '21700',
                ],
            ],
            [
                'slug' => 'haryana-clerk-group-c-vacancy-2026',
                'title' => 'Haryana Clerk / Group C Vacancy 2026',
                'organization' => 'Various Haryana Departments',
                'type_label' => 'Job Vacancy',
                'status' => 'closing-soon',
                'verified' => true,
                'published_at' => '12 Jun 2026',
                'updated_at' => '20 Jun 2026',
                'intro' => 'This vacancy template supports multi-department clerk and Group C recruitment with post-wise counts, category tiles, important dates, and department filters.',
                'hero_description' => 'It is designed to stay readable on mobile while scaling to larger state-wise or department-wise vacancy structures in future updates.',
                'official_notification_url' => 'https://www.hssc.gov.in/',
                'apply_url' => 'https://www.hssc.gov.in/',
                'allow_apply' => true,
                'save_enabled' => true,
                'share_enabled' => true,
                'summary_metrics' => [
                    ['label' => 'Total Vacancies', 'value' => '2,150', 'helper' => 'Group C / Clerk', 'icon' => 'users', 'tone' => 'purple'],
                    ['label' => 'Qualification', 'value' => 'Graduate', 'helper' => 'Typing may apply', 'icon' => 'graduation-cap', 'tone' => 'blue'],
                    ['label' => 'Age Limit', 'value' => '18 - 42 years', 'helper' => 'Relaxation applies', 'icon' => 'clock-3', 'tone' => 'orange'],
                    ['label' => 'Application Fee', 'value' => 'Category wise', 'helper' => 'Check official rules', 'icon' => 'wallet', 'tone' => 'green'],
                    ['label' => 'Start Date', 'value' => '12 Jun 2026', 'helper' => 'Online mode', 'icon' => 'calendar-plus', 'tone' => 'blue'],
                    ['label' => 'Last Date', 'value' => '20 Jun 2026', 'helper' => 'Closing soon', 'icon' => 'calendar-x', 'tone' => 'red'],
                    ['label' => 'Salary / Pay Level', 'value' => 'Level 4 / 5', 'helper' => 'Post based', 'icon' => 'badge-rupee', 'tone' => 'purple'],
                    ['label' => 'Official Website', 'value' => 'hssc.gov.in', 'helper' => 'Official source', 'icon' => 'globe', 'tone' => 'green'],
                ],
                'overview_paragraphs' => [
                    'Clerk and Group C vacancies may be distributed across multiple departments, boards, and district offices. Final appointment depends on merit, reservation, document verification, and departmental allocation.',
                ],
                'vacancy_overview' => [
                    ['label' => 'Recruitment Board', 'value' => 'HSSC / Departmental Recruitment'],
                    ['label' => 'Exam Name', 'value' => 'Clerk / Group C Recruitment 2026'],
                    ['label' => 'Job Type', 'value' => 'State Government'],
                    ['label' => 'Posts Covered', 'value' => 'Clerk, assistant, office support cadres'],
                    ['label' => 'Job Location', 'value' => 'Haryana'],
                    ['label' => 'Application Mode', 'value' => 'Online'],
                    ['label' => 'Employment Type', 'value' => 'Regular'],
                    ['label' => 'Exam Level', 'value' => 'State'],
                    ['label' => 'Mode of Exam', 'value' => 'CBT / typing / verification'],
                ],
                'quick_facts' => [
                    ['label' => 'Recruitment Body', 'value' => 'Various Haryana Departments'],
                    ['label' => 'Post Name', 'value' => 'Clerk / Group C'],
                    ['label' => 'Total Vacancies', 'value' => '2,150'],
                    ['label' => 'Job Location', 'value' => 'Haryana'],
                    ['label' => 'Mode of Apply', 'value' => 'Online'],
                    ['label' => 'Job Type', 'value' => 'Clerical State Vacancy'],
                    ['label' => 'Selection Process', 'value' => 'CBT + typing/verification'],
                    ['label' => 'Official Website', 'value' => 'hssc.gov.in'],
                ],
                'distribution_title' => 'Department-wise Vacancy Distribution',
                'state_distribution' => [
                    ['state' => 'Revenue Department', 'vacancies' => '324', 'departments' => 'Clerk, registry and office support'],
                    ['state' => 'Education Department', 'vacancies' => '276', 'departments' => 'Campus and records support'],
                    ['state' => 'Health Department', 'vacancies' => '248', 'departments' => 'Office administration'],
                    ['state' => 'Transport Department', 'vacancies' => '186', 'departments' => 'Regional office clerical posts'],
                    ['state' => 'Urban Local Bodies', 'vacancies' => '298', 'departments' => 'Municipal support cadres'],
                    ['state' => 'Agriculture Boards', 'vacancies' => '142', 'departments' => 'Field office support'],
                    ['state' => 'Secretariat Services', 'vacancies' => '214', 'departments' => 'HQ clerical roles'],
                    ['state' => 'District Courts Support', 'vacancies' => '128', 'departments' => 'Registry and admin support'],
                    ['state' => 'Public Works Offices', 'vacancies' => '144', 'departments' => 'Records and billing assistance'],
                    ['state' => 'Other Departments', 'vacancies' => '190', 'departments' => 'Remaining Group C allocation'],
                ],
                'category_breakdown' => [
                    ['label' => 'UR', 'value' => '864'],
                    ['label' => 'OBC', 'value' => '486'],
                    ['label' => 'SC', 'value' => '398'],
                    ['label' => 'EWS', 'value' => '198'],
                    ['label' => 'PwD', 'value' => '74'],
                    ['label' => 'ESM', 'value' => '130'],
                ],
                'important_dates' => [
                    ['label' => 'Notification Date', 'date' => '12 Jun 2026', 'tone' => 'muted'],
                    ['label' => 'Application Start Date', 'date' => '12 Jun 2026', 'tone' => 'blue'],
                    ['label' => 'Last Date', 'date' => '20 Jun 2026', 'tone' => 'red'],
                    ['label' => 'Correction Window', 'date' => 'To be announced', 'tone' => 'muted'],
                    ['label' => 'Exam Date', 'date' => 'Tentative Jul 2026', 'tone' => 'blue'],
                ],
                'eligibility_sections' => [
                    'Education' => ['Graduate from a recognized university.', 'Typing or computer knowledge may apply for certain departments.'],
                    'Age Limit' => ['18 to 42 years as per Haryana rules.'],
                    'Experience' => ['Usually not mandatory unless specifically notified.'],
                ],
                'selection_process' => [
                    'Online application',
                    'Written examination / CBT',
                    'Typing or skill test for relevant posts',
                    'Document verification',
                    'Final merit list',
                ],
                'application_fee' => [
                    'Category-wise fee as per official notification',
                    'Online payment only through official portal',
                ],
                'how_to_apply' => [
                    'Open the official recruitment portal.',
                    'Register, complete profile, and verify details.',
                    'Fill post preference and academic details carefully.',
                    'Upload required documents and submit final form.',
                ],
                'required_documents' => [
                    'Photo and signature',
                    'Graduation proof',
                    'Identity proof',
                    'Category certificate if applicable',
                    'Typing certificate if required',
                ],
                'salary_benefits' => [
                    ['label' => 'Pay Level', 'value' => '4 / 5', 'icon' => 'layers'],
                    ['label' => 'Basic Pay', 'value' => 'Rs. 25,500+', 'icon' => 'badge-rupee'],
                    ['label' => 'Allowances', 'value' => 'DA, HRA and others', 'icon' => 'wallet'],
                    ['label' => 'Benefits', 'value' => 'Stable government service', 'icon' => 'shield'],
                ],
                'important_links' => [
                    ['label' => 'Notification PDF', 'url' => 'https://www.hssc.gov.in/', 'external' => true],
                    ['label' => 'Apply Online', 'url' => 'https://www.hssc.gov.in/', 'external' => true],
                    ['label' => 'Official Website', 'url' => 'https://www.hssc.gov.in/', 'external' => true],
                    ['label' => 'Detailed Advertisement', 'url' => 'https://www.hssc.gov.in/', 'external' => true],
                    ['label' => 'Syllabus', 'url' => route('jobs.index'), 'external' => false],
                    ['label' => 'Previous Papers', 'url' => route('jobs.index'), 'external' => false],
                    ['label' => 'Correction Window', 'url' => 'https://www.hssc.gov.in/', 'external' => true],
                    ['label' => 'Login / Register', 'url' => 'https://www.hssc.gov.in/', 'external' => true],
                ],
                'official_notice_text' => 'All details are sourced from the official notification. Please verify all information from the official website before applying.',
                'schema' => [
                    'datePosted' => '2026-06-12',
                    'validThrough' => '2026-06-20',
                    'employmentType' => 'FULL_TIME',
                    'jobLocation' => 'Haryana, India',
                    'baseSalary' => '25500',
                ],
            ],
        ];
    }

    private function buildJobPostingSchema(array $vacancy, string $canonicalUrl): ?array
    {
        $schema = $vacancy['schema'] ?? [];

        if (empty($schema['datePosted']) || empty($schema['validThrough']) || empty($vacancy['organization']) || empty($vacancy['title'])) {
            return null;
        }

        $payload = [
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $vacancy['title'],
            'description' => strip_tags($vacancy['intro'].' '.$vacancy['hero_description']),
            'datePosted' => $schema['datePosted'],
            'validThrough' => $schema['validThrough'],
            'employmentType' => $schema['employmentType'] ?? 'FULL_TIME',
            'hiringOrganization' => [
                '@type' => 'Organization',
                'name' => $vacancy['organization'],
                'sameAs' => $vacancy['official_notification_url'] ?? $canonicalUrl,
            ],
            'applicantLocationRequirements' => [
                '@type' => 'Country',
                'name' => 'India',
            ],
            'directApply' => ! empty($vacancy['allow_apply']),
            'url' => $canonicalUrl,
        ];

        if (! empty($schema['jobLocation'])) {
            $payload['jobLocation'] = [
                '@type' => 'Place',
                'address' => [
                    '@type' => 'PostalAddress',
                    'addressCountry' => 'IN',
                    'addressRegion' => $schema['jobLocation'],
                ],
            ];
        }

        if (! empty($schema['baseSalary'])) {
            $payload['baseSalary'] = [
                '@type' => 'MonetaryAmount',
                'currency' => 'INR',
                'value' => [
                    '@type' => 'QuantitativeValue',
                    'value' => $schema['baseSalary'],
                    'unitText' => 'MONTH',
                ],
            ];
        }

        return $payload;
    }

    private function buildDatabaseJobPostingSchema(JobRecruitment $recruitment, array $vacancy, string $canonicalUrl): ?array
    {
        if (! in_array($recruitment->current_stage, [
            'job_vacancy',
            'application_update',
            'application_extended',
            'correction_window',
            'exam_date',
            'exam_city',
        ], true)) {
            return null;
        }

        $datePosted = optional($recruitment->published_at ?: $recruitment->latest_public_update_at ?: $recruitment->created_at)->toDateString();
        $lastDateRow = collect($vacancy['important_dates'] ?? [])->firstWhere('label', 'Application Last Date');
        $validThrough = is_array($lastDateRow) ? ($lastDateRow['date'] ?? null) : null;

        if (! $datePosted || ! $recruitment->title || ! $recruitment->organization_name) {
            return null;
        }

        $description = trim(strip_tags(($vacancy['intro'] ?? '').' '.($vacancy['hero_description'] ?? '')));
        if ($description === '') {
            return null;
        }

        $payload = [
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $recruitment->title,
            'description' => $description,
            'datePosted' => $datePosted,
            'employmentType' => $recruitment->employment_type ?: 'FULL_TIME',
            'hiringOrganization' => [
                '@type' => 'Organization',
                'name' => $recruitment->organization_name,
                'sameAs' => $vacancy['official_notification_url'] ?? $canonicalUrl,
            ],
            'applicantLocationRequirements' => [
                '@type' => 'Country',
                'name' => 'India',
            ],
            'directApply' => ! empty($vacancy['allow_apply']),
            'url' => $canonicalUrl,
        ];

        if (is_string($validThrough) && preg_match('/\d{1,2}\s+\w+\s+\d{4}/', $validThrough) === 1) {
            $payload['validThrough'] = optional(\Illuminate\Support\Carbon::parse($validThrough))->toDateString();
        }

        if ($recruitment->state_name || $recruitment->scope) {
            $payload['jobLocation'] = [
                '@type' => 'Place',
                'address' => [
                    '@type' => 'PostalAddress',
                    'addressCountry' => 'IN',
                    'addressRegion' => $recruitment->state_name ?: $recruitment->scope,
                ],
            ];
        }

        if ($recruitment->salary_summary) {
            $amount = preg_replace('/[^\d]/', '', (string) $recruitment->salary_summary);
            if ($amount !== '') {
                $payload['baseSalary'] = [
                    '@type' => 'MonetaryAmount',
                    'currency' => 'INR',
                    'value' => [
                        '@type' => 'QuantitativeValue',
                        'value' => $amount,
                        'unitText' => 'MONTH',
                    ],
                ];
            }
        }

        return $payload;
    }

    private function renderSitemapXml(array $entries): string
    {
        $xml = collect($entries)
            ->filter(fn (array $entry) => filled($entry['loc'] ?? null))
            ->map(function (array $entry): string {
                $loc = e((string) $entry['loc']);
                $lastmod = filled($entry['lastmod'] ?? null)
                    ? '<lastmod>'.e((string) $entry['lastmod']).'</lastmod>'
                    : '';

                return "<url><loc>{$loc}</loc>{$lastmod}</url>";
            })
            ->implode('');

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .$xml
            .'</urlset>';
    }
}
