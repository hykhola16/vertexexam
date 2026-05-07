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
        <script>
            (() => {
                const savedTheme = localStorage.getItem('theme') || 'light';
                document.documentElement.setAttribute('data-theme', savedTheme);
            })();
        </script>
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="admin-shell">
        <div class="mx-auto flex min-h-screen max-w-[1500px] gap-6 px-4 py-4 lg:px-6">
            <aside class="hidden w-72 shrink-0 rounded-[34px] border border-white/8 bg-slate-950/75 p-5 lg:block">
                <div class="mb-8 flex items-center gap-3">
                    <div class="brand-orb h-12 w-12">V</div>
                    <div>
                        <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">Vertex Exam</p>
                        <p class="text-lg font-semibold text-white">Admin Console</p>
                    </div>
                </div>

                <nav class="space-y-2 text-sm">
                    @php
                        $items = [
                            ['route' => 'admin.dashboard', 'label' => 'Dashboard', 'active' => 'admin.dashboard'],
                            ['route' => 'admin.exams.index', 'label' => 'Legacy Exams (V1)', 'active' => 'admin.exams.*'],
                            ['route' => 'admin.questions.index', 'label' => 'Question Bank', 'active' => 'admin.questions.*'],
                            ['route' => 'admin.taxonomy.dashboard', 'label' => 'Taxonomy V2', 'active' => 'admin.taxonomy.*'],
                            ['route' => 'admin.taxonomy.exams.index', 'label' => 'V2 Exams', 'active' => 'admin.taxonomy.exams.*'],
                            ['route' => 'admin.taxonomy.subjects.index', 'label' => 'V2 Subjects', 'active' => 'admin.taxonomy.subjects.*'],
                            ['route' => 'admin.taxonomy.master-topics.index', 'label' => 'V2 Master Topics', 'active' => 'admin.taxonomy.master-topics.*'],
                            ['route' => 'admin.taxonomy.categories.index', 'label' => 'V2 Category Topics', 'active' => 'admin.taxonomy.categories.*'],
                            ['route' => 'admin.taxonomy.questions.index', 'label' => 'V2 Questions', 'active' => 'admin.taxonomy.questions.index|admin.taxonomy.questions.store|admin.taxonomy.questions.update|admin.taxonomy.questions.destroy'],
                            ['route' => 'admin.taxonomy.questions.bulk.index', 'label' => 'V2 Bulk Questions', 'active' => 'admin.taxonomy.questions.bulk.*'],
                            ['route' => 'admin.taxonomy.mocks.index', 'label' => 'V2 Mock Builder', 'active' => 'admin.taxonomy.mocks.index|admin.taxonomy.mocks.edit|admin.taxonomy.mocks.store|admin.taxonomy.mocks.update'],
                            ['route' => 'admin.taxonomy.mocks.registry', 'label' => 'V2 Mock List', 'active' => 'admin.taxonomy.mocks.registry|admin.taxonomy.mocks.show'],
                            ['route' => 'admin.footer-section.index', 'label' => 'Footer Section', 'active' => 'admin.footer-section.*'],
                            ['route' => 'admin.students.index', 'label' => 'Students', 'active' => 'admin.students.*'],
                            ['route' => 'admin.community.index', 'label' => 'Community', 'active' => 'admin.community.*'],
                            ['route' => 'admin.pricing.index', 'label' => 'Pricing', 'active' => 'admin.pricing.*'],
                            ['route' => 'admin.referrals.index', 'label' => 'Referrals', 'active' => 'admin.referrals.*'],
                            ['route' => 'admin.settings.index', 'label' => 'Settings', 'active' => 'admin.settings.*'],
                        ];
                    @endphp
                    @foreach ($items as $item)
                        <a href="{{ route($item['route']) }}" class="block rounded-2xl px-4 py-3 {{ request()->routeIs($item['active'] ?? $item['route']) ? 'bg-orange-500 text-white' : 'bg-white/5 text-slate-200 hover:bg-white/10' }}">
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </nav>
            </aside>

            <main class="flex-1">
                <div class="admin-card mb-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <p class="text-xs uppercase tracking-[0.28em] text-orange-300/70">{{ $eyebrow ?? 'Workspace' }}</p>
                        <h1 class="mt-2 text-3xl font-semibold text-white">{{ $heading ?? 'Admin' }}</h1>
                        @if (!empty($subheading))
                            <p class="mt-2 text-sm text-slate-300">{{ $subheading }}</p>
                        @endif
                    </div>
                    <div class="flex items-center gap-3">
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
