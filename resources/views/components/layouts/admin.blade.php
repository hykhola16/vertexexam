<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ?? 'Vertex Exam Admin' }}</title>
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
                            ['route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'label' => 'Dashboard'],
                            ['route' => 'admin.exams.index', 'active' => 'admin.exams.*|admin.subjects.*', 'label' => 'Exam Management'],
                            ['route' => 'admin.topics.index', 'active' => 'admin.topics.*', 'label' => 'Topics'],
                            ['route' => 'admin.questions.index', 'active' => 'admin.questions.*', 'label' => 'Question Bank'],
                            ['route' => 'admin.mocks.index', 'active' => 'admin.mocks.*', 'label' => 'Mock Manager'],
                            ['route' => 'admin.question-imports.index', 'active' => 'admin.question-imports.*', 'label' => 'Bulk Question Upload'],
                            ['route' => 'admin.students.index', 'active' => 'admin.students.*', 'label' => 'Students'],
                            ['route' => 'admin.community.index', 'active' => 'admin.community.*', 'label' => 'Community'],
                            ['route' => 'admin.pricing.index', 'active' => 'admin.pricing.*', 'label' => 'Pricing'],
                            ['route' => 'admin.referrals.index', 'active' => 'admin.referrals.*', 'label' => 'Referrals'],
                            ['route' => 'admin.settings.index', 'active' => 'admin.settings.*', 'label' => 'Engine Settings'],
                            ['route' => 'admin.settings.weakness-system', 'active' => 'admin.settings.weakness-system', 'label' => 'Weakness Review'],
                        ];
                    @endphp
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
