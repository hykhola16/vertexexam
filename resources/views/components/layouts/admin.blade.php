<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ? $title.' | '.data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') : data_get($platformBranding ?? [], 'website_name', 'Vertex Exam').' Admin' }}</title>
        @if (data_get($platformBranding ?? [], 'favicon_url'))
            <link rel="icon" type="image/png" href="{{ data_get($platformBranding, 'favicon_url') }}">
        @endif
        @include('partials.theme-script')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/main-admin.js'])
    </head>
    <body class="admin-shell">
        @php
            $pendingAccountDeletionCount = rescue(
                fn () => \Illuminate\Support\Facades\Schema::hasTable('account_deletion_requests')
                    ? \App\Models\AccountDeletionRequest::query()
                        ->where('status', 'pending')
                        ->count()
                    : 0,
                0,
                report: false,
            );
            $openAndroidErrorCount = rescue(
                fn () => \Illuminate\Support\Facades\Schema::hasTable('mobile_app_error_reports')
                    ? \App\Models\MobileAppErrorReport::query()
                        ->whereNull('reviewed_at')
                        ->count()
                    : 0,
                0,
                report: false,
            );
            $openReportedQuestionCount = rescue(
                fn () => \Illuminate\Support\Facades\Schema::hasTable('taxonomy_question_reports')
                    ? \App\Models\TaxonomyQuestionReport::query()
                        ->where('status', \App\Models\TaxonomyQuestionReport::STATUS_OPEN)
                        ->distinct('taxonomy_question_id')
                        ->count('taxonomy_question_id')
                    : 0,
                0,
                report: false,
            );
            $items = [
                ['route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'label' => 'Dashboard'],
                ['route' => 'admin.taxonomy.dashboard', 'active' => 'admin.taxonomy.*', 'label' => 'Content Taxonomy'],
                ['route' => 'admin.taxonomy.exams.index', 'active' => 'admin.taxonomy.exams.*|admin.exams.*|admin.subjects.*', 'label' => 'Exams'],
                ['route' => 'admin.taxonomy.subjects.index', 'active' => 'admin.taxonomy.subjects.*', 'label' => 'Subjects'],
                ['route' => 'admin.taxonomy.master-topics.index', 'active' => 'admin.taxonomy.master-topics.*|admin.topics.*', 'label' => 'Master Topics'],
                ['route' => 'admin.taxonomy.categories.index', 'active' => 'admin.taxonomy.categories.*', 'label' => 'Category Topics'],
                ['route' => 'admin.taxonomy.questions.index', 'active' => 'admin.taxonomy.questions.index|admin.taxonomy.questions.store|admin.taxonomy.questions.update|admin.taxonomy.questions.destroy|admin.questions.*', 'label' => 'Questions'],
                ['route' => 'admin.taxonomy.questions.bulk.index', 'active' => 'admin.taxonomy.questions.bulk.*|admin.question-imports.*', 'label' => 'Bulk Questions'],
                ['route' => 'admin.ai-questions.index', 'active' => 'admin.ai-questions.*', 'label' => 'AI Questions'],
                ['route' => 'admin.taxonomy.mocks.index', 'active' => 'admin.taxonomy.mocks.index|admin.taxonomy.mocks.edit|admin.taxonomy.mocks.store|admin.taxonomy.mocks.update|admin.mocks.*', 'label' => 'Mock Builder'],
                ['route' => 'admin.taxonomy.expert-mocks.index', 'active' => 'admin.taxonomy.expert-mocks.*', 'label' => 'Create Expert Mock'],
                ['route' => 'admin.taxonomy.mocks.registry', 'active' => 'admin.taxonomy.mocks.registry|admin.taxonomy.mocks.show', 'label' => 'Mock List'],
                ['route' => 'admin.footer-section.index', 'active' => 'admin.footer-section.*', 'label' => 'Footer Section'],
                ['route' => 'admin.students.index', 'active' => 'admin.students.*', 'label' => 'Students'],
                ['route' => 'admin.orders.index', 'active' => 'admin.orders.*', 'label' => 'Orders'],
                ['route' => 'admin.account-deletions.index', 'active' => 'admin.account-deletions.*', 'label' => 'Account Deletions', 'badge' => $pendingAccountDeletionCount > 0 ? $pendingAccountDeletionCount : null],
                ['route' => 'admin.mail.index', 'active' => 'admin.mail.*', 'label' => 'Mail'],
                ['route' => 'admin.notifications.index', 'active' => 'admin.notifications.*', 'label' => 'Notifications'],
                ['route' => 'admin.home-banners.index', 'active' => 'admin.home-banners.*', 'label' => 'Home Banners'],
                ['route' => 'admin.exam-categories.index', 'active' => 'admin.exam-categories.*', 'label' => 'Exam Categories'],
                ['route' => 'admin.android-errors.index', 'active' => 'admin.android-errors.*', 'label' => 'Android Errors', 'badge' => $openAndroidErrorCount > 0 ? $openAndroidErrorCount : null],
                ['route' => 'admin.reported-questions.index', 'active' => 'admin.reported-questions.*', 'label' => 'Reported Questions', 'badge' => $openReportedQuestionCount > 0 ? $openReportedQuestionCount : null],
                ['route' => 'admin.community.index', 'active' => 'admin.community.*', 'label' => 'Community'],
                ['route' => 'admin.pricing.index', 'active' => 'admin.pricing.*', 'label' => 'Pricing'],
                ['route' => 'admin.referrals.index', 'active' => 'admin.referrals.*', 'label' => 'Referrals'],
                ['route' => 'admin.backups.index', 'active' => 'admin.backups.*', 'label' => 'Full Backup & Restore'],
                ['route' => 'admin.settings.index', 'active' => 'admin.settings.*', 'label' => 'Settings'],
            ];

            if (request()->user()?->isSuperAdmin()) {
                $items[] = ['route' => 'admin.system-health.index', 'active' => 'admin.system-health.*', 'label' => 'System Health'];
            }

            $items = array_values(array_filter(
                $items,
                fn (array $item) => \Illuminate\Support\Facades\Route::has($item['route'])
            ));

            $menuIcons = [
                'Dashboard' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h8v8H3Zm10 0h8v5h-8ZM3 13h5v8H3Zm7 0h11v8H10Z" fill="currentColor"/></svg>',
                'Content Taxonomy' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16v4H4Zm0 8h7v4H4Zm9 0h7v4h-7Z" fill="currentColor"/></svg>',
                'Exams' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 2h10v3h3v17H4V5h3Zm8 2H9v2h6Zm-7 6h8v2H8Zm0 4h8v2H8Zm0 4h5v2H8Z" fill="currentColor"/></svg>',
                'Subjects' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5a3 3 0 0 1 3-3h11v18H7a3 3 0 0 0-3 3Zm3-1a1 1 0 0 0-1 1v14.17A3 3 0 0 1 7 19h9V4Z" fill="currentColor"/></svg>',
                'Master Topics' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 3h4v4h-4Zm-7 7h4v4H3Zm14 0h4v4h-4Zm-7 7h4v4h-4Zm-4-5h8v2H6Z" fill="currentColor"/></svg>',
                'Category Topics' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h7l2 2h7v4H4Zm0 7h16v9H4Zm3 3v3h4v-3Z" fill="currentColor"/></svg>',
                'Questions' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 18h2v2h-2Zm1-16a10 10 0 1 0 10 10A10 10 0 0 0 12 2Zm0 15a1.25 1.25 0 1 1 1.25-1.25A1.25 1.25 0 0 1 12 17Zm1.69-5.75-.94.96A2.18 2.18 0 0 0 12 13h-2v-.5a3.28 3.28 0 0 1 .97-2.31l1.23-1.25a1.5 1.5 0 1 0-2.56-1.06H7.63a3.5 3.5 0 1 1 6.06 2.37Z" fill="currentColor"/></svg>',
                'Bulk Questions' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 7 8h3v6h4V8h3Zm-7 13h14v5H5Z" fill="currentColor"/></svg>',
                'AI Questions' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 4 7v6c0 4.97 3.05 9.53 8 11 4.95-1.47 8-6.03 8-11V7Zm0 4a3 3 0 1 1-3 3 3 3 0 0 1 3-3Zm-4.5 10a4.63 4.63 0 0 1 9 0Z" fill="currentColor"/></svg>',
                'Mock Builder' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 2h10v3h3v17H4V5h3Zm8 2H9v2h6Zm-1.59 6.17-4.24 4.24 1.42 1.42 4.24-4.24Zm2.83-2.83a1 1 0 0 0-1.41 0l-.71.71 1.41 1.41.71-.7a1 1 0 0 0 0-1.42Z" fill="currentColor"/></svg>',
                'Create Expert Mock' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4Zm3 3v8h10V8Zm2 2h6v2H9Zm0 4h4v2H9Z" fill="currentColor"/></svg>',
                'Mock List' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14v16H5Zm3 3v2h8V7Zm0 4v2h8v-2Zm0 4v2h5v-2Z" fill="currentColor"/></svg>',
                'Footer Section' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h18v12H3Zm0 14h18v2H3Zm3-11h5v6H6Zm7 0h5v3h-5Z" fill="currentColor"/></svg>',
                'Students' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 11a4 4 0 1 0-4-4 4 4 0 0 0 4 4Zm-8 1a4 4 0 1 0-4-4 4 4 0 0 0 4 4Zm8 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4ZM8 14c-.29 0-.62.02-.97.05C4.67 14.26 0 15.44 0 18v2h6v-2c0-1.2.62-2.26 1.71-3.06A8.43 8.43 0 0 1 8 14Z" fill="currentColor"/></svg>',
                'Orders' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4h10l1 2h4v2h-1l-1.6 8.02A2 2 0 0 1 17.44 18H8.56a2 2 0 0 1-1.96-1.58L5 8H2V6h4ZM9 20a2 2 0 1 0 2 2 2 2 0 0 0-2-2Zm8 0a2 2 0 1 0 2 2 2 2 0 0 0-2-2Z" fill="currentColor"/></svg>',
                'Account Deletions' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3h6l1 2h4v2H4V5h4Zm1 6h2v8h-2Zm4 0h2v8h-2ZM6 7h12l-1 13H7Z" fill="currentColor"/></svg>',
                'Mail' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h18a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm0 2v.51l9 5.62 9-5.62V7l-9 5.63L3 7Z" fill="currentColor"/></svg>',
                'Notifications' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22a2.5 2.5 0 0 0 2.45-2h-4.9A2.5 2.5 0 0 0 12 22Zm7-6V11a7 7 0 1 0-14 0v5L3 18v1h18v-1Z" fill="currentColor"/></svg>',
                'Home Banners' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4Zm2 2v10h12V7Zm1 8 3-4 2 2 3-4 3 6Z" fill="currentColor"/></svg>',
                'Exam Categories' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v16H4Zm3 3v10h10V7Zm1 2h8v2H8Zm0 4h5v2H8Z" fill="currentColor"/></svg>',
                'Android Errors' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M1 21h22L12 2Zm12-3h-2v2h2Zm0-8h-2v6h2Z" fill="currentColor"/></svg>',
                'Reported Questions' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2 21h20Zm0 5.25 4.66 8.25H7.34ZM11 10v5h2v-5Zm0 6.5V18h2v-1.5Z" fill="currentColor"/></svg>',
                'Community' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H8l-4 4V6a2 2 0 0 1 2-2Z" fill="currentColor"/></svg>',
                'Pricing' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4h10v2H7Zm10 4H7a2 2 0 0 0-2 2v7a3 3 0 0 0 3 3h8a3 3 0 0 0 3-3v-7a2 2 0 0 0-2-2Zm-3 8h-2v2h-2v-2H8v-2h2v-2h2v2h2Z" fill="currentColor"/></svg>',
                'Referrals' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 16a3 3 0 0 0-2.39 1.2L8.91 13.7a3.07 3.07 0 0 0 0-3.4l6.7-3.5A3 3 0 1 0 15 5a2.7 2.7 0 0 0 .05.51l-6.7 3.5a3 3 0 1 0 0 5.98l6.7 3.5A2.7 2.7 0 0 0 15 19a3 3 0 1 0 3-3Z" fill="currentColor"/></svg>',
                'Full Backup & Restore' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 4 7v5c0 5 3.11 9.74 8 11 4.89-1.26 8-6 8-11V7Zm0 3.2 4 1.8v4c0 3.63-2.08 7.14-4 8.16-1.92-1.02-4-4.53-4-8.16V8ZM11 9v3H8v2h3v3h2v-3h3v-2h-3V9Z" fill="currentColor"/></svg>',
                'Settings' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m19.14 12.94.04-.94-.04-.94 2.03-1.58a.5.5 0 0 0 .12-.65l-1.92-3.32a.5.5 0 0 0-.61-.22l-2.39.96a7.35 7.35 0 0 0-1.63-.94L14.5 2.8a.5.5 0 0 0-.49-.4h-4a.5.5 0 0 0-.49.4l-.36 2.51a7.35 7.35 0 0 0-1.63.94l-2.39-.96a.5.5 0 0 0-.61.22L2.61 8.83a.5.5 0 0 0 .12.65l2.03 1.58-.04.94.04.94-2.03 1.58a.5.5 0 0 0-.12.65l1.92 3.32a.5.5 0 0 0 .61.22l2.39-.96c.5.39 1.05.71 1.63.94l.36 2.51a.5.5 0 0 0 .49.4h4a.5.5 0 0 0 .49-.4l.36-2.51c.58-.23 1.13-.55 1.63-.94l2.39.96a.5.5 0 0 0 .61-.22l1.92-3.32a.5.5 0 0 0-.12-.65ZM12 15.5A3.5 3.5 0 1 1 15.5 12 3.5 3.5 0 0 1 12 15.5Z" fill="currentColor"/></svg>',
                'System Health' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 13h4l2-5 4 10 2-5h6v-2h-4l-2 5-4-10-2 5H3Z" fill="currentColor"/></svg>',
            ];
        @endphp

        <div class="admin-shell-frame mx-auto flex min-h-screen max-w-[1440px] gap-6 px-4 py-4 lg:px-5">
            <aside class="admin-side-nav hidden w-[270px] shrink-0 xl:block">
                <div class="admin-side-nav__inner">
                <div class="admin-side-nav__brand">
                    @if (data_get($platformBranding ?? [], 'website_logo_url'))
                        <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="admin-side-nav__logo-image" width="40" height="40" decoding="async">
                    @else
                        <div class="brand-orb admin-side-nav__logo-fallback">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</div>
                    @endif
                    <div class="min-w-0">
                        <p class="admin-side-nav__eyebrow">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</p>
                        <p class="admin-side-nav__title">Admin Console</p>
                    </div>
                </div>

                <nav class="admin-side-nav__menu">
                    @foreach ($items as $item)
                        @php
                            $patterns = explode('|', $item['active']);
                            $isActive = false;
                            foreach ($patterns as $pattern) {
                                if (request()->routeIs($pattern)) {
                                    $isActive = true;
                                    break;
                                }
                            }
                        @endphp
                        <a href="{{ route($item['route']) }}" class="admin-side-nav__link {{ $isActive ? 'admin-side-nav__link--active' : '' }}">
                            <span class="admin-side-nav__link-row">
                                <span class="admin-side-nav__icon">{!! $menuIcons[$item['label']] ?? $menuIcons['Dashboard'] !!}</span>
                                <span>{{ $item['label'] }}</span>
                                @if (!empty($item['badge']))
                                    <span class="admin-side-nav__badge">{{ $item['badge'] }}</span>
                                @endif
                            </span>
                        </a>
                    @endforeach
                </nav>
                <div class="admin-side-nav__account-card">
                    <div class="admin-side-nav__account-shield">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 4 5v6c0 5.25 3.44 10.74 8 12 4.56-1.26 8-6.75 8-12V5Z" fill="currentColor"/></svg>
                    </div>
                    <div class="admin-side-nav__account-copy">
                        <p class="admin-side-nav__account-label">Logged in as</p>
                        <p class="admin-side-nav__account-name">{{ request()->user()?->name ?? 'Administrator' }}</p>
                    </div>
                    <span class="admin-side-nav__account-dot" aria-hidden="true"></span>
                </div>
                </div>
            </aside>

            <main class="admin-main admin-shell-main min-w-0 flex-1">
                <div class="admin-top-nav admin-card mb-4 xl:hidden">
                    <div class="admin-top-nav__brand">
                        @if (data_get($platformBranding ?? [], 'website_logo_url'))
                            <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="admin-side-nav__logo-image" width="40" height="40" decoding="async">
                        @else
                            <div class="brand-orb admin-side-nav__logo-fallback">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</div>
                        @endif
                        <div class="admin-top-nav__brand-copy">
                            <p class="admin-side-nav__eyebrow">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</p>
                            <p class="admin-side-nav__title truncate">Admin Console</p>
                        </div>
                    </div>
                    <nav class="admin-top-nav__track">
                        @foreach ($items as $item)
                            @php
                                $patterns = explode('|', $item['active']);
                                $isActive = false;
                                foreach ($patterns as $pattern) {
                                    if (request()->routeIs($pattern)) {
                                        $isActive = true;
                                        break;
                                    }
                                }
                            @endphp
                            <a href="{{ route($item['route']) }}" class="admin-top-nav__link {{ $isActive ? 'admin-top-nav__link--active' : '' }}">
                                <span>{{ $item['label'] }}</span>@if (!empty($item['badge'])) <span class="admin-top-nav__badge">{{ $item['badge'] }}</span> @endif
                            </a>
                        @endforeach
                    </nav>
                </div>

                <div class="admin-page-header admin-page-header--hero admin-card mb-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="admin-page-header__copy">
                        <p class="admin-page-header__eyebrow">{{ $eyebrow ?? 'Workspace' }}</p>
                        <h1 class="admin-page-header__title">{{ $heading ?? 'Admin' }}</h1>
                        @if (!empty($subheading))
                            <p class="admin-page-header__subtitle">{{ $subheading }}</p>
                        @endif
                    </div>
                    <div class="admin-page-header__actions flex items-center gap-3">
                        <button type="button" data-theme-toggle class="theme-toggle-btn admin-header-action admin-header-action--soft">
                            <span class="admin-header-action__icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M12 3.75V2m0 20v-1.75M5.81 5.81 4.57 4.57m14.86 14.86-1.24-1.24M3.75 12H2m20 0h-1.75M5.81 18.19l-1.24 1.24m14.86-14.86-1.24 1.24M12 16.25A4.25 4.25 0 1 0 12 7.75a4.25 4.25 0 0 0 0 8.5Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </span>
                            <span class="theme-toggle-btn__state" data-theme-toggle-state>Light</span>
                            <span data-theme-toggle-label>Dark mode</span>
                        </button>
                        <a href="{{ route('student.app') }}" class="secondary-cta admin-header-action admin-header-action--soft">
                            <span class="admin-header-action__icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M14 4h6v6m-1.5-4.5L11 13m7 6H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </span>
                            <span>Open Student App</span>
                        </a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="primary-cta admin-header-action admin-header-action--logout">
                                <span class="admin-header-action__icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><path d="M14 8V5a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2v-3m-4-4h11m0 0-3.5-3.5M21 12l-3.5 3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </span>
                                <span>Logout</span>
                            </button>
                        </form>
                    </div>
                </div>

                @if (session('status'))
                    <div class="mb-6 rounded-2xl border border-emerald-400/25 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-100">
                        {{ session('status') }}
                    </div>
                @endif

                {{ $slot }}
            </main>
        </div>
        <script>
            (() => {
                const selector = 'select.admin-input:not([multiple]):not([size])';
                const instances = new WeakMap();

                const closeAll = (except = null) => {
                    document.querySelectorAll('.admin-select--open').forEach((wrapper) => {
                        if (wrapper !== except) {
                            wrapper.classList.remove('admin-select--open');
                            const menu = wrapper.querySelector('.admin-select__menu');
                            const trigger = wrapper.querySelector('.admin-select__trigger');
                            if (menu) {
                                menu.hidden = true;
                            }
                            if (trigger) {
                                trigger.setAttribute('aria-expanded', 'false');
                            }
                        }
                    });
                };

                const enhanceSelect = (select) => {
                    if (!(select instanceof HTMLSelectElement) || instances.has(select) || select.dataset.adminSelectIgnore === 'true') {
                        return;
                    }

                    const wrapper = document.createElement('div');
                    wrapper.className = 'admin-select';

                    select.className
                        .split(/\s+/)
                        .filter((className) => className && className !== 'admin-input')
                        .forEach((className) => wrapper.classList.add(className));

                    select.parentNode.insertBefore(wrapper, select);
                    wrapper.appendChild(select);
                    select.classList.add('admin-select__native');
                    select.tabIndex = -1;

                    const trigger = document.createElement('button');
                    trigger.type = 'button';
                    trigger.className = 'admin-select__trigger';
                    trigger.setAttribute('aria-haspopup', 'listbox');
                    trigger.setAttribute('aria-expanded', 'false');

                    const value = document.createElement('span');
                    value.className = 'admin-select__value';

                    const caret = document.createElement('span');
                    caret.className = 'admin-select__caret';
                    caret.innerHTML = '<svg viewBox="0 0 20 20" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m5 7.5 5 5 5-5"></path></svg>';

                    trigger.appendChild(value);
                    trigger.appendChild(caret);

                    const menu = document.createElement('div');
                    menu.className = 'admin-select__menu';
                    menu.hidden = true;
                    menu.setAttribute('role', 'listbox');

                    wrapper.appendChild(trigger);
                    wrapper.appendChild(menu);

                    const state = {
                        select,
                        wrapper,
                        trigger,
                        menu,
                        value,
                        optionButtons: [],
                    };

                    const updateValue = () => {
                        const current = select.options[select.selectedIndex] ?? null;
                        const label = current ? current.textContent.trim() : '';
                        const isPlaceholder = !current || current.value === '';
                        value.textContent = label || 'Select option';
                        value.classList.toggle('admin-select__value--placeholder', isPlaceholder);
                        trigger.disabled = select.disabled;
                    };

                    const syncSelection = () => {
                        state.optionButtons.forEach((button) => {
                            const selected = button.dataset.value === select.value;
                            button.classList.toggle('admin-select__option--selected', selected);
                            button.setAttribute('aria-selected', selected ? 'true' : 'false');
                        });
                        updateValue();
                    };

                    const buildOptions = () => {
                        menu.innerHTML = '';
                        state.optionButtons = [];

                        Array.from(select.options).forEach((option) => {
                            const button = document.createElement('button');
                            button.type = 'button';
                            button.className = 'admin-select__option';
                            button.dataset.value = option.value;
                            button.setAttribute('role', 'option');
                            button.textContent = option.textContent.trim();
                            button.disabled = option.disabled;

                            button.addEventListener('click', () => {
                                select.value = option.value;
                                select.dispatchEvent(new Event('change', { bubbles: true }));
                                closeAll();
                                syncSelection();
                                trigger.focus();
                            });

                            button.addEventListener('keydown', (event) => {
                                if (!['ArrowDown', 'ArrowUp', 'Home', 'End', 'Escape'].includes(event.key)) {
                                    return;
                                }

                                event.preventDefault();

                                const enabled = state.optionButtons.filter((item) => !item.disabled);
                                const currentIndex = enabled.indexOf(button);

                                if (event.key === 'Escape') {
                                    closeAll();
                                    trigger.focus();
                                    return;
                                }

                                let next = button;
                                if (event.key === 'ArrowDown' && currentIndex < enabled.length - 1) {
                                    next = enabled[currentIndex + 1];
                                } else if (event.key === 'ArrowUp' && currentIndex > 0) {
                                    next = enabled[currentIndex - 1];
                                } else if (event.key === 'Home') {
                                    next = enabled[0] ?? button;
                                } else if (event.key === 'End') {
                                    next = enabled.at(-1) ?? button;
                                }

                                next.focus();
                            });

                            menu.appendChild(button);
                            state.optionButtons.push(button);
                        });

                        syncSelection();
                    };

                    const openMenu = () => {
                        if (trigger.disabled) {
                            return;
                        }

                        closeAll(wrapper);
                        wrapper.classList.add('admin-select--open');
                        menu.hidden = false;
                        trigger.setAttribute('aria-expanded', 'true');

                        const selected = state.optionButtons.find((button) => button.dataset.value === select.value && !button.disabled)
                            ?? state.optionButtons.find((button) => !button.disabled);

                        selected?.focus();
                    };

                    const toggleMenu = () => {
                        if (wrapper.classList.contains('admin-select--open')) {
                            closeAll();
                        } else {
                            openMenu();
                        }
                    };

                    trigger.addEventListener('click', toggleMenu);
                    trigger.addEventListener('keydown', (event) => {
                        if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            openMenu();
                        }
                    });

                    select.addEventListener('change', syncSelection);

                    const observer = new MutationObserver(() => {
                        buildOptions();
                    });

                    observer.observe(select, {
                        childList: true,
                        subtree: true,
                        attributes: true,
                    });

                    const form = select.closest('form');
                    if (form) {
                        form.addEventListener('reset', () => {
                            requestAnimationFrame(() => {
                                syncSelection();
                            });
                        });
                    }

                    if (select.id && window.CSS?.escape) {
                        document.querySelectorAll(`label[for="${window.CSS.escape(select.id)}"]`).forEach((label) => {
                            label.addEventListener('click', (event) => {
                                event.preventDefault();
                                trigger.focus();
                            });
                        });
                    }

                    instances.set(select, { observer });
                    buildOptions();
                };

                const scan = (root = document) => {
                    root.querySelectorAll(selector).forEach(enhanceSelect);
                };

                document.addEventListener('click', (event) => {
                    if (!(event.target instanceof Element) || !event.target.closest('.admin-select')) {
                        closeAll();
                    }
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape') {
                        closeAll();
                    }
                });

                scan();

                const bodyObserver = new MutationObserver((mutations) => {
                    mutations.forEach((mutation) => {
                        mutation.addedNodes.forEach((node) => {
                            if (node instanceof Element) {
                                if (node.matches?.(selector)) {
                                    enhanceSelect(node);
                                }
                                scan(node);
                            }
                        });
                    });
                });

                bodyObserver.observe(document.body, {
                    childList: true,
                    subtree: true,
                });
            })();
        </script>
    </body>
</html>
