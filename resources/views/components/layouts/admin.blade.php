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
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="admin-shell">
        @php
            $pendingAccountDeletionCount = \App\Models\AccountDeletionRequest::query()
                ->where('status', 'pending')
                ->count();
            $items = [
                ['route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'label' => 'Dashboard'],
                ['route' => 'admin.exams.index', 'active' => 'admin.exams.*|admin.subjects.*', 'label' => 'Legacy Exams (V1)'],
                ['route' => 'admin.topics.index', 'active' => 'admin.topics.*', 'label' => 'Topics'],
                ['route' => 'admin.questions.index', 'active' => 'admin.questions.*', 'label' => 'Question Bank'],
                ['route' => 'admin.taxonomy.dashboard', 'active' => 'admin.taxonomy.*', 'label' => 'Taxonomy V2'],
                ['route' => 'admin.taxonomy.exams.index', 'active' => 'admin.taxonomy.exams.*', 'label' => 'V2 Exams'],
                ['route' => 'admin.taxonomy.subjects.index', 'active' => 'admin.taxonomy.subjects.*', 'label' => 'V2 Subjects'],
                ['route' => 'admin.taxonomy.master-topics.index', 'active' => 'admin.taxonomy.master-topics.*', 'label' => 'V2 Master Topics'],
                ['route' => 'admin.taxonomy.categories.index', 'active' => 'admin.taxonomy.categories.*', 'label' => 'V2 Category Topics'],
                ['route' => 'admin.taxonomy.questions.index', 'active' => 'admin.taxonomy.questions.index|admin.taxonomy.questions.store|admin.taxonomy.questions.update|admin.taxonomy.questions.destroy', 'label' => 'V2 Questions'],
                ['route' => 'admin.taxonomy.questions.bulk.index', 'active' => 'admin.taxonomy.questions.bulk.*', 'label' => 'V2 Bulk Questions'],
                ['route' => 'admin.taxonomy.mocks.index', 'active' => 'admin.taxonomy.mocks.index|admin.taxonomy.mocks.edit|admin.taxonomy.mocks.store|admin.taxonomy.mocks.update', 'label' => 'V2 Mock Builder'],
                ['route' => 'admin.taxonomy.mocks.registry', 'active' => 'admin.taxonomy.mocks.registry|admin.taxonomy.mocks.show', 'label' => 'V2 Mock List'],
                ['route' => 'admin.footer-section.index', 'active' => 'admin.footer-section.*', 'label' => 'Footer Section'],
                ['route' => 'admin.question-imports.index', 'active' => 'admin.question-imports.*', 'label' => 'Bulk Question Upload'],
                ['route' => 'admin.students.index', 'active' => 'admin.students.*', 'label' => 'Students'],
                ['route' => 'admin.account-deletions.index', 'active' => 'admin.account-deletions.*', 'label' => 'Account Deletions', 'badge' => $pendingAccountDeletionCount > 0 ? $pendingAccountDeletionCount : null],
                ['route' => 'admin.mail.index', 'active' => 'admin.mail.*', 'label' => 'Mail'],
                ['route' => 'admin.notifications.index', 'active' => 'admin.notifications.*', 'label' => 'Notifications'],
                ['route' => 'admin.community.index', 'active' => 'admin.community.*', 'label' => 'Community'],
                ['route' => 'admin.pricing.index', 'active' => 'admin.pricing.*', 'label' => 'Pricing'],
                ['route' => 'admin.referrals.index', 'active' => 'admin.referrals.*', 'label' => 'Referrals'],
                ['route' => 'admin.settings.index', 'active' => 'admin.settings.*', 'label' => 'Settings'],
            ];

            if (request()->user()?->isSuperAdmin()) {
                $items[] = ['route' => 'admin.system-health.index', 'active' => 'admin.system-health.*', 'label' => 'System Health'];
            }
        @endphp

        <div class="admin-shell-frame mx-auto flex min-h-screen max-w-[1500px] gap-6 px-4 py-4 lg:px-6">
            <aside class="admin-side-nav hidden w-72 shrink-0 rounded-[34px] border border-white/8 bg-slate-950/75 p-5 xl:block">
                <div class="mb-8 flex items-center gap-3">
                    @if (data_get($platformBranding ?? [], 'website_logo_url'))
                        <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="h-12 w-12 rounded-2xl object-cover">
                    @else
                        <div class="brand-orb h-12 w-12">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</div>
                    @endif
                    <div>
                        <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</p>
                        <p class="text-lg font-semibold text-white">Admin Console</p>
                    </div>
                </div>

                <nav class="space-y-2 text-sm">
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
                        <a href="{{ route($item['route']) }}" class="block rounded-2xl px-4 py-3 {{ $isActive ? 'bg-orange-500 text-white' : 'bg-white/5 text-slate-200 hover:bg-white/10' }}">
                            <span class="flex items-center justify-between gap-3">
                                <span>{{ $item['label'] }}</span>
                                @if (!empty($item['badge']))
                                    <span class="rounded-full border border-white/15 bg-white/10 px-2 py-0.5 text-[10px] font-semibold text-white">{{ $item['badge'] }}</span>
                                @endif
                            </span>
                        </a>
                    @endforeach
                </nav>
            </aside>

            <main class="admin-shell-main min-w-0 flex-1">
                <div class="admin-top-nav admin-card mb-4 xl:hidden">
                    <div class="mb-4 flex items-center gap-3">
                        @if (data_get($platformBranding ?? [], 'website_logo_url'))
                            <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="h-11 w-11 rounded-2xl object-cover">
                        @else
                            <div class="brand-orb h-11 w-11">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</div>
                        @endif
                        <div class="min-w-0">
                            <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</p>
                            <p class="truncate text-lg font-semibold text-white">Admin Console</p>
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
                                {{ $item['label'] }}@if (!empty($item['badge'])) ({{ $item['badge'] }}) @endif
                            </a>
                        @endforeach
                    </nav>
                </div>

                <div class="admin-page-header admin-card mb-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <p class="text-xs uppercase tracking-[0.28em] text-orange-300/70">{{ $eyebrow ?? 'Workspace' }}</p>
                        <h1 class="mt-2 text-3xl font-semibold text-white">{{ $heading ?? 'Admin' }}</h1>
                        @if (!empty($subheading))
                            <p class="mt-2 text-sm text-slate-300">{{ $subheading }}</p>
                        @endif
                    </div>
                    <div class="admin-page-header__actions flex items-center gap-3">
                        <button type="button" data-theme-toggle class="theme-toggle-btn">
                            <span class="theme-toggle-btn__state" data-theme-toggle-state>Light</span>
                            <span data-theme-toggle-label>Dark mode</span>
                        </button>
                        <a href="{{ route('student.app') }}" class="secondary-cta">Open Student App</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="primary-cta">Logout</button>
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
    </body>
</html>
