@php
    $brandName = data_get($platformBranding ?? [], 'website_name', 'Vertex Exam');
    $brandTitle = data_get($platformBranding ?? [], 'website_title', 'Vertex Exam | AI Guided Exam Prep');
    $brandTagline = data_get($platformBranding ?? [], 'website_tagline', 'AI Guided Prep');
    $brandDescription = data_get($platformBranding ?? [], 'website_meta_description', 'Vertex Exam helps aspirants move from diagnostic to guided practice, mocks, revision, and progress tracking across web and Android.');
    $logoUrl = data_get($platformBranding ?? [], 'website_logo_url');
    $faviconUrl = data_get($platformBranding ?? [], 'favicon_url');
    $brandInitial = data_get($platformBranding ?? [], 'brand_initial', 'V');
    $trialUrl = auth()->check() ? route('student.app') : route('register');
    $freeUrl = auth()->check() ? route('student.app') : route('register');
    $premiumUrl = auth()->check() ? route('billing.plans') : route('register');
    $loginUrl = auth()->check() ? route('student.app') : route('login');
    $playStoreUrl = 'https://play.google.com/store/apps/details?id=in.vertexexam.app';
    $appDeepLinkUrl = 'vertexexam://open';
    $androidIntentUrl = 'intent://open#Intent;scheme=vertexexam;package=in.vertexexam.app;S.browser_fallback_url='.rawurlencode($playStoreUrl).';end';
    $supportFooterPages = collect($supportFooterPages ?? []);
    $legalFooterPages = collect($legalFooterPages ?? []);
    $landingPlans = collect($landingPlans ?? []);
    $featuredLandingPlan = $landingPlans->first();
    $askViniEnabled = (bool) ($askViniEnabled ?? config('vini.enabled', true));
    $footerPageUrlResolver = $footerPageUrlResolver ?? fn ($page) => '#';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#4C1D95">
        <meta name="msapplication-navbutton-color" content="#4C1D95">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <title>{{ $brandTitle }}</title>
        <meta name="description" content="{{ $brandDescription }}">
        @if ($faviconUrl)
            <link rel="icon" type="image/png" href="{{ $faviconUrl }}">
        @endif
        @include('partials.theme-script')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/pages/welcome.js'])

    </head>
    <body>
        <div
            x-data="{ menuOpen: false, scrolled: false }"
            x-init="scrolled = window.scrollY > 10; window.addEventListener('scroll', () => { scrolled = window.scrollY > 10; });"
            class="landing-shell"
        >
            <header class="landing-sticky-header sticky top-0 z-50" x-bind:data-scrolled="scrolled ? 'true' : 'false'">
                <div class="landing-container">
                    <div class="landing-header-row flex items-center justify-between gap-3">
                        <a href="{{ url('/') }}" class="landing-focus-ring flex min-w-0 items-center gap-3 rounded-2xl">
                            @if ($logoUrl)
                                <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" class="h-8 w-8 rounded-xl bg-white object-contain p-1 md:h-10 md:w-10 md:rounded-2xl lg:h-11 lg:w-11" width="44" height="44" decoding="async">
                            @else
                                <span class="grid h-8 w-8 place-items-center rounded-xl bg-white/14 text-sm font-black text-white md:h-10 md:w-10 md:rounded-2xl lg:h-11 lg:w-11">{{ $brandInitial }}</span>
                            @endif
                            <span class="min-w-0">
                                <span class="landing-header-text block truncate text-[17px] font-black uppercase tracking-[0.02em] md:text-[20px] lg:text-[22px]">{{ $brandName }}</span>
                                <span class="landing-brand-sub block text-[10.5px] font-medium md:text-[11px]">AI Govt Exam Preparation</span>
                            </span>
                        </a>

                        <nav class="hidden items-center gap-7 lg:flex">
                            <a href="#features" class="landing-nav-link landing-focus-ring rounded-xl px-1 py-1">Features</a>
                            <a href="#ai-mentor" class="landing-nav-link landing-focus-ring rounded-xl px-1 py-1">AI Mentor</a>
                            <a href="#mock-preview" class="landing-nav-link landing-focus-ring rounded-xl px-1 py-1">Mock Tests</a>
                            <a href="#pricing" class="landing-nav-link landing-focus-ring rounded-xl px-1 py-1">Pricing</a>
                            <a href="#faq" class="landing-nav-link landing-focus-ring rounded-xl px-1 py-1">FAQ</a>
                        </nav>

                        <div class="hidden items-center gap-3 lg:flex">
                            <a href="{{ $loginUrl }}" class="landing-nav-login landing-focus-ring">
                                {{ auth()->check() ? 'Open App' : 'Login' }}
                            </a>
                            <a href="{{ $trialUrl }}" class="landing-nav-trial landing-focus-ring">
                                Start Free Trial
                            </a>
                        </div>

                        <div class="flex items-center gap-2 lg:hidden">
                            <a href="{{ $trialUrl }}" class="landing-nav-trial landing-mobile-nav-cta landing-focus-ring">
                                Start Free
                            </a>
                            <button type="button" x-on:click="menuOpen = !menuOpen" class="landing-mobile-menu-button landing-focus-ring inline-flex h-10 w-10 items-center justify-center rounded-2xl" aria-label="Open navigation menu" x-bind:aria-expanded="menuOpen ? 'true' : 'false'">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="landing-container lg:hidden" x-cloak x-show="menuOpen" x-transition.opacity.origin.top>
                    <div class="landing-mobile-menu mb-4 rounded-[24px] p-4">
                        <div class="grid gap-3">
                            <a href="#features" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-white/90">Features</a>
                            <a href="#ai-mentor" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-white/90">AI Mentor</a>
                            <a href="#mock-preview" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-white/90">Mock Tests</a>
                            <a href="#pricing" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-white/90">Pricing</a>
                            <a href="#faq" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-white/90">FAQ</a>
                        </div>
                        <div class="mt-4 grid gap-3 border-t border-white/10 pt-4">
                            <a href="{{ $loginUrl }}" class="landing-nav-login landing-mobile-nav-cta landing-focus-ring">
                                {{ auth()->check() ? 'Open App' : 'Login' }}
                            </a>
                            <a href="{{ $trialUrl }}" class="landing-nav-trial landing-mobile-nav-cta landing-focus-ring">
                                Start Free Trial
                            </a>
                        </div>
                    </div>
                </div>
            </header>

            <main>
                <section class="landing-hero">
                    <div class="landing-hero-particles"></div>
                    <div class="landing-container relative">
                        <div class="landing-hero-grid">
                            <div class="landing-hero-copy">
                                <div class="landing-hero-badge">
                                    <span class="landing-hero-badge-icon" aria-hidden="true">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                            <path d="M10 1.75l1.56 4.19 4.19 1.56-4.19 1.56L10 13.25l-1.56-4.19-4.19-1.56 4.19-1.56L10 1.75zM15.75 11.5l.94 2.31 2.31.94-2.31.94-.94 2.31-.94-2.31-2.31-.94 2.31-.94.94-2.31zM4.25 11.5l.78 1.97 1.97.78-1.97.78-.78 1.97-.78-1.97-1.97-.78 1.97-.78.78-1.97z"/>
                                        </svg>
                                    </span>
                                    AI-Powered Haryana Exam Prep
                                </div>

                                <h1 class="landing-hero-title">
                                    Prepare Smarter for Govt Exams with <span class="landing-hero-title-accent">AI-Guided Practice</span>
                                </h1>

                                <p class="landing-hero-subtitle">
                                    Vertex Exam helps you identify weak topics, improve accuracy, and prepare smarter with AI Mentor, mock tests, analytics, and guided community support.
                                </p>

                                <div class="landing-hero-actions">
                                    <a href="{{ $trialUrl }}" class="landing-hero-primary landing-focus-ring">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 19c5.5-1 10.5-6 11.5-11.5L19 5l-2.5 2.5C15.5 13 11 17.5 5 19zm0 0l4-4" />
                                        </svg>
                                        Start 2-Day Free Trial
                                    </a>
                                    <a
                                        href="{{ $playStoreUrl }}"
                                        class="landing-hero-secondary landing-hero-app-open landing-focus-ring"
                                        data-open-vertex-app
                                        data-play-store-url="{{ $playStoreUrl }}"
                                        data-app-scheme-url="{{ $appDeepLinkUrl }}"
                                        data-android-intent-url="{{ $androidIntentUrl }}"
                                    >
                                        <span class="landing-hero-app-open-copy">
                                            <span class="landing-hero-app-open-text">Open Vertex Exam App</span>
                                        </span>
                                        <span class="landing-hero-store-badge" aria-hidden="true">
                                            <img src="{{ asset('images/google-play-store.svg') }}" alt="">
                                        </span>
                                    </a>
                                </div>

                                <div class="landing-hero-trust-list">
                                    <span class="landing-hero-trust-item"><span class="landing-hero-trust-dot">*</span>AI-first practice flow</span>
                                    <span class="landing-hero-trust-item"><span class="landing-hero-trust-dot">*</span>Haryana exam focus</span>
                                    <span class="landing-hero-trust-item"><span class="landing-hero-trust-dot">*</span>Live mock analytics</span>
                                    <span class="landing-hero-trust-item"><span class="landing-hero-trust-dot">*</span>2-day free trial</span>
                                </div>
                            </div>

                            <div class="landing-hero-visual" aria-hidden="true">
                                <div class="landing-visual-stage">
                                    <div class="landing-visual-glow"></div>

                                    <article class="landing-dashboard-card">
                                        <div class="landing-dashboard-top">
                                            <div>
                                                <p class="landing-dashboard-label">AI Target</p>
                                                <h2 class="landing-dashboard-title">Govt Job Recovery Plan</h2>
                                                <p class="landing-dashboard-copy">You're improving well. Keep practicing daily to boost your score.</p>
                                            </div>
                                            <div class="landing-ring"><span>73%</span></div>
                                        </div>

                                        <div class="landing-dashboard-metrics">
                                            <div class="landing-dashboard-metric">
                                                <p class="landing-dashboard-metric-label">Rank</p>
                                                <p class="landing-dashboard-metric-value">#128</p>
                                            </div>
                                            <div class="landing-dashboard-metric">
                                                <p class="landing-dashboard-metric-label">Accuracy</p>
                                                <p class="landing-dashboard-metric-value">81%</p>
                                            </div>
                                            <div class="landing-dashboard-metric">
                                                <p class="landing-dashboard-metric-label">Mock Score</p>
                                                <p class="landing-dashboard-metric-value">68/100</p>
                                            </div>
                                            <div class="landing-dashboard-metric">
                                                <p class="landing-dashboard-metric-label">Daily Goal</p>
                                                <p class="landing-dashboard-metric-value">18 Qs</p>
                                            </div>
                                        </div>

                                        <div class="landing-dashboard-subjects">
                                            <div class="landing-dashboard-subject-row">
                                                <div class="landing-dashboard-subject-head"><span>General Science</span><span>78%</span></div>
                                                <div class="landing-dashboard-subject-bar"><span style="--fill: 78%; --bar-color: #16a34a;"></span></div>
                                            </div>
                                            <div class="landing-dashboard-subject-row">
                                                <div class="landing-dashboard-subject-head"><span>Reasoning</span><span>69%</span></div>
                                                <div class="landing-dashboard-subject-bar"><span style="--fill: 69%; --bar-color: #f59e0b;"></span></div>
                                            </div>
                                            <div class="landing-dashboard-subject-row">
                                                <div class="landing-dashboard-subject-head"><span>Maths</span><span>73%</span></div>
                                                <div class="landing-dashboard-subject-bar"><span style="--fill: 73%; --bar-color: #3d8bff;"></span></div>
                                            </div>
                                            <div class="landing-dashboard-subject-row">
                                                <div class="landing-dashboard-subject-head"><span>Hindi</span><span>64%</span></div>
                                                <div class="landing-dashboard-subject-bar"><span style="--fill: 64%; --bar-color: #36c8ff;"></span></div>
                                            </div>
                                        </div>

                                        <span class="landing-dashboard-link">View Plan <span aria-hidden="true">-></span></span>
                                    </article>

                                    <div class="landing-float-scroll landing-chip-track">
                                        <article class="landing-float-card landing-float-card--mentor">
                                            <p class="landing-float-card-kicker">{{ $askViniEnabled ? 'AI Mentor' : 'AI Mentor - Coming Soon' }}</p>
                                            <h3 class="landing-float-card-title">{{ $askViniEnabled ? 'What should I practice next?' : 'Ask Vini is coming soon' }}</h3>
                                            <div class="mt-4 flex flex-wrap gap-2">
                                                <span class="landing-float-pill">Analogies</span>
                                                <span class="landing-float-pill">Haryana GK</span>
                                            </div>
                                            <p class="landing-float-card-copy">{{ $askViniEnabled ? 'Take one targeted topic test, then a timed mini mock to lift accuracy faster.' : 'The AI mentor experience is intentionally disabled until the feature is enabled by admin.' }}</p>
                                        </article>

                                        <article class="landing-float-card landing-float-card--mock">
                                            <p class="landing-float-card-kicker">Mock Test</p>
                                            <h3 class="landing-float-card-title">Govt Job Mock Test 01</h3>
                                            <p class="landing-float-card-copy">Latest attempt score with AI recovery hints after submission.</p>
                                            <div class="mt-4 inline-flex rounded-full bg-white/12 px-4 py-2 text-sm font-black">68/100</div>
                                        </article>

                                        <article class="landing-float-card landing-float-card--community">
                                            <p class="landing-float-card-kicker">Community</p>
                                            <h3 class="landing-float-card-title">Get answers from mentors</h3>
                                            <p class="landing-float-card-copy">Doubt solving with peers, mentor nudges, and fast concept support.</p>
                                            <div class="landing-community-avatars">
                                                <span class="landing-community-avatar">VK</span>
                                                <span class="landing-community-avatar">RS</span>
                                                <span class="landing-community-avatar">AI</span>
                                            </div>
                                        </article>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section id="ai-mentor" class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">How It Works</p>
                            <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">AI guides your daily preparation</h2>
                            <p class="landing-muted mt-3 text-sm leading-6 md:text-base md:leading-7">Instead of guessing what to study, Vertex Exam shows the next best move from your real performance.</p>
                        </div>

                        <div class="landing-how-grid mt-8 md:mt-10">
                            @foreach ([
                                ['title' => 'Detect Weak Topics', 'copy' => 'Diagnostic and mock performance reveal exactly where you are leaking marks.', 'bg' => 'bg-red-50', 'color' => 'text-red-500', 'icon' => '!'],
                                ['title' => 'Smart Practice Plan', 'copy' => 'Practice recommendations keep your daily effort focused and exam-oriented.', 'bg' => 'bg-violet-50', 'color' => 'text-violet-600', 'icon' => 'P'],
                                ['title' => 'Mock Test Analysis', 'copy' => 'Subject-wise performance, weak areas, and next-step actions appear after every mock.', 'bg' => 'bg-sky-50', 'color' => 'text-sky-600', 'icon' => 'M'],
                                ['title' => 'Ask Vini AI Mentor', 'copy' => $askViniEnabled ? 'Clarify doubts, understand mistakes, and get guided practice suggestions in one place.' : 'Coming Soon: Ask Vini will guide doubt solving and next-step practice from your account.', 'bg' => 'bg-cyan-50', 'color' => 'text-cyan-600', 'icon' => 'AI', 'badge' => $askViniEnabled ? null : 'Coming Soon'],
                            ] as $step)
                                <article class="landing-card rounded-[22px] p-4 md:p-5 lg:min-h-[190px] lg:rounded-[24px] lg:p-6">
                                    <div class="{{ $step['bg'] }} {{ $step['color'] }} grid h-[42px] w-[42px] place-items-center rounded-2xl text-base font-black lg:h-[52px] lg:w-[52px] lg:text-lg">{{ $step['icon'] }}</div>
                                    <div class="mt-4 flex items-start gap-2">
                                        <h3 class="text-[17px] font-black lg:text-xl">{{ $step['title'] }}</h3>
                                        @if (! empty($step['badge']))
                                            <span class="inline-flex shrink-0 rounded-full bg-cyan-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-[0.16em] text-cyan-700">{{ $step['badge'] }}</span>
                                        @endif
                                    </div>
                                    <p class="landing-muted mt-2 text-[13px] leading-6 lg:text-sm lg:leading-7">{{ $step['copy'] }}</p>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section id="features" class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">AI Features</p>
                            <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">Everything an HSSC aspirant needs</h2>
                        </div>

                        <div class="landing-feature-grid mt-8 md:mt-10">
                            @foreach ([
                                ['title' => 'Ask Vini AI Mentor', 'copy' => $askViniEnabled ? 'Ask Vini for guided next steps and concept help.' : 'Ask Vini is coming soon. The card stays visible, but the action is intentionally disabled.', 'bg' => 'bg-cyan-50', 'color' => 'text-cyan-600', 'badge' => $askViniEnabled ? null : 'Coming Soon'],
                                ['title' => 'Smart Practice', 'copy' => 'Practice plans adapt to weak areas and recent tests.', 'bg' => 'bg-cyan-50', 'color' => 'text-cyan-600'],
                                ['title' => 'Full Mock Tests', 'copy' => 'Attempt full exam-like mocks with structured results.', 'bg' => 'bg-sky-50', 'color' => 'text-sky-600'],
                                ['title' => 'Previous Year Questions', 'copy' => 'Use PYQ tests to prepare with actual pattern feel.', 'bg' => 'bg-orange-50', 'color' => 'text-orange-500'],
                                ['title' => 'Community Doubts', 'copy' => 'Ask and solve doubts with aspirants and experts.', 'bg' => 'bg-violet-50', 'color' => 'text-violet-600'],
                                ['title' => 'Performance Analytics', 'copy' => 'See exactly where accuracy and score need work.', 'bg' => 'bg-emerald-50', 'color' => 'text-emerald-600'],
                                ['title' => 'Weak Topic Recovery', 'copy' => 'Recover low-score areas before they hurt your next mock.', 'bg' => 'bg-red-50', 'color' => 'text-red-500'],
                                ['title' => 'Daily Coins / Usage', 'copy' => 'Track plan-based usage with controlled access flows.', 'bg' => 'bg-amber-50', 'color' => 'text-amber-600'],
                            ] as $feature)
                                <article class="landing-card rounded-[20px] p-4 transition duration-200 hover:-translate-y-0.5 hover:shadow-[0_20px_42px_rgba(15,23,42,0.12)] md:p-5 lg:min-h-[150px]">
                                    <div class="{{ $feature['bg'] }} {{ $feature['color'] }} grid h-[34px] w-[34px] place-items-center rounded-2xl text-sm font-black lg:h-10 lg:w-10">-</div>
                                    <div class="mt-4 flex items-start gap-2">
                                        <h3 class="text-base font-black lg:text-base">{{ $feature['title'] }}</h3>
                                        @if (! empty($feature['badge']))
                                            <span class="inline-flex shrink-0 rounded-full bg-cyan-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-[0.16em] text-cyan-700">{{ $feature['badge'] }}</span>
                                        @endif
                                    </div>
                                    <p class="landing-muted mt-2 text-sm leading-6 lg:text-[13px] lg:leading-6">{{ $feature['copy'] }}</p>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section id="mock-preview" class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="grid gap-8 lg:grid-cols-[0.96fr,1.04fr] lg:items-center">
                            <div>
                                <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">Analytics</p>
                                <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">Know exactly where you lost marks</h2>
                                <p class="landing-muted mt-4 text-sm leading-7 md:text-base">Result analysis is not just a score. Vertex highlights subject-wise gaps, weak topics, and what to practice next.</p>
                                <div class="mt-6 grid gap-4">
                                    @foreach ([
                                        'Subject-wise correct / incorrect / unattempted',
                                        'Weak topics highlighted automatically',
                                        'AI insights after every mock',
                                        'Practice weak areas in one tap',
                                    ] as $point)
                                        <div class="landing-card rounded-[20px] p-4">
                                            <div class="flex items-start gap-3">
                                                <span class="mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-full bg-violet-100 text-sm font-black text-violet-700">Check</span>
                                                <p class="text-sm font-semibold leading-6">{{ $point }}</p>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="landing-mock-preview rounded-[24px] p-4 md:p-5 lg:rounded-[28px] lg:p-6">
                                <div class="grid gap-4">
                                    <div class="landing-soft-card rounded-[22px] p-4">
                                        <div class="flex items-start justify-between gap-4">
                                            <div class="landing-ring h-[78px] w-[78px] shrink-0"><span>68%</span></div>
                                            <div class="min-w-0 flex-1">
                                                <p class="landing-mock-score-tone text-sm font-black">Good control with room to improve</p>
                                                <p class="landing-muted mt-1 text-[11px]">Score</p>
                                                <p class="landing-mock-score-value text-[22px] font-black">68 / 100</p>
                                                <div class="mt-3 grid grid-cols-2 gap-2 text-center">
                                                    <div class="landing-mock-mini-stat px-3 py-2">
                                                        <p class="landing-mock-mini-stat-label text-[10px] font-bold uppercase tracking-[0.16em]">Rank</p>
                                                        <p class="landing-mock-mini-stat-value mt-1 text-sm font-black">Not published</p>
                                                    </div>
                                                    <div class="landing-mock-mini-stat px-3 py-2">
                                                        <p class="landing-mock-mini-stat-label text-[10px] font-bold uppercase tracking-[0.16em]">Percentile</p>
                                                        <p class="landing-mock-mini-stat-value mt-1 text-sm font-black">82%</p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="landing-card rounded-[22px] p-4">
                                        <div class="grid grid-cols-2 gap-2 text-center md:grid-cols-4">
                                            @foreach ([
                                                ['label' => 'Attempted', 'value' => '84', 'tone' => 'text-sky-600', 'bg' => 'bg-sky-50'],
                                                ['label' => 'Correct', 'value' => '68', 'tone' => 'text-emerald-600', 'bg' => 'bg-emerald-50'],
                                                ['label' => 'Incorrect', 'value' => '16', 'tone' => 'text-red-600', 'bg' => 'bg-red-50'],
                                                ['label' => 'Unattempted', 'value' => '16', 'tone' => 'text-slate-500', 'bg' => 'bg-slate-100'],
                                            ] as $stat)
                                                <div class="rounded-2xl {{ $stat['bg'] }} px-2 py-3">
                                                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">{{ $stat['label'] }}</p>
                                                    <p class="mt-2 text-xl font-black {{ $stat['tone'] }}">{{ $stat['value'] }}</p>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    <div class="landing-card rounded-[22px] p-4">
                                        <div class="flex items-center justify-between gap-3">
                                            <h3 class="text-base font-black">Subject Performance</h3>
                                            <span class="text-xs font-black text-sky-700">7 subjects</span>
                                        </div>
                                        <div class="mt-4 space-y-3">
                                            @foreach ([
                                                ['name' => 'General Science', 'score' => 74, 'correct' => 58, 'incorrect' => 22, 'rest' => 20],
                                                ['name' => 'Reasoning', 'score' => 69, 'correct' => 54, 'incorrect' => 24, 'rest' => 22],
                                                ['name' => 'Haryana GK', 'score' => 52, 'correct' => 42, 'incorrect' => 30, 'rest' => 28],
                                            ] as $subject)
                                                <div>
                                                    <div class="flex items-center justify-between gap-3 text-sm font-semibold">
                                                        <span>{{ $subject['name'] }}</span>
                                                        <span class="{{ $subject['score'] >= 60 ? 'text-sky-700' : 'text-amber-700' }}">{{ $subject['score'] }}%</span>
                                                    </div>
                                                    <div class="landing-visual-bar mt-2">
                                                        <span style="width: {{ $subject['correct'] }}%; background:#16a34a; float:left;"></span>
                                                        <span style="width: {{ $subject['incorrect'] }}%; background:#dc2626; float:left;"></span>
                                                        <span style="width: {{ $subject['rest'] }}%; background:#94a3b8; float:left;"></span>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section id="pricing" class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">Pricing</p>
                            <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">Start free, upgrade when you are ready</h2>
                            <p class="landing-muted mt-3 text-sm leading-6 md:text-base md:leading-7">Trial and free access stay fixed, while premium pricing comes from the live backend plan catalog.</p>
                        </div>

                        <div class="landing-pricing-grid mt-8 md:mt-10">
                            <article class="landing-card rounded-[26px] p-6 lg:min-h-[390px]">
                                <span class="inline-flex rounded-full bg-violet-100 px-3 py-1 text-[11px] font-black uppercase tracking-[0.18em] text-violet-700">Best Start</span>
                                <h3 class="mt-4 text-[22px] font-black lg:text-2xl">2-Day Trial</h3>
                                <div class="mt-4 flex items-end gap-1">
                                    <span class="text-[42px] font-black tracking-[-0.04em] lg:text-[48px]">Rs. 0</span>
                                </div>
                                <p class="landing-muted mt-2 text-sm">Complete free access for 2 days</p>
                                <ul class="mt-6 space-y-3 text-[13.5px] leading-6">
                                    @foreach ([
                                        'All premium features unlocked',
                                        'AI Mentor access',
                                        'Full mock tests',
                                        'Smart practice plan',
                                        'Community doubts',
                                        'Performance analysis',
                                    ] as $item)
                                        <li class="flex items-start gap-3">
                                            <span class="mt-1 text-violet-600">Check</span>
                                            <span>{{ $item }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                                <a href="{{ $trialUrl }}" class="landing-primary-cta landing-focus-ring mt-8 inline-flex h-[46px] w-full items-center justify-center rounded-2xl px-6 text-[13.5px] font-black lg:h-[50px]">
                                    Start Free Trial
                                </a>
                            </article>

                            <article class="landing-card rounded-[26px] p-6 lg:min-h-[390px]">
                                <h3 class="mt-1 text-[22px] font-black lg:text-2xl">Free Plan</h3>
                                <div class="mt-4 flex items-end gap-1">
                                    <span class="text-[42px] font-black tracking-[-0.04em] lg:text-[48px]">Rs. 0</span>
                                </div>
                                <p class="landing-muted mt-2 text-sm">Basic access with limited features</p>
                                <ul class="mt-6 space-y-3 text-[13.5px] leading-6">
                                    @foreach ([
                                        'Limited practice access',
                                        'Some mock tests unlocked',
                                        'Basic community access',
                                        'Limited AI usage',
                                        'Upgrade anytime',
                                    ] as $item)
                                        <li class="flex items-start gap-3">
                                            <span class="mt-1 text-slate-500">Check</span>
                                            <span>{{ $item }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                                <a href="{{ $freeUrl }}" class="landing-outline-cta-dark landing-focus-ring mt-8 inline-flex h-[46px] w-full items-center justify-center rounded-2xl px-6 text-[13.5px] font-black lg:h-[50px]">
                                    Continue Free
                                </a>
                            </article>

                            <article class="landing-card rounded-[26px] border-violet-200 p-6 lg:min-h-[390px]">
                                <span class="inline-flex rounded-full bg-orange-100 px-3 py-1 text-[11px] font-black uppercase tracking-[0.18em] text-orange-700">Most Popular</span>
                                <h3 class="mt-4 text-[22px] font-black lg:text-2xl">{{ $featuredLandingPlan['name'] ?? 'Premium Plan' }}</h3>
                                <div class="mt-4 flex items-end gap-1">
                                    <span class="text-[42px] font-black tracking-[-0.04em] lg:text-[48px]">Rs. {{ number_format((float) data_get($featuredLandingPlan, 'partner_pricing.final_amount', data_get($featuredLandingPlan, 'discount_price', data_get($featuredLandingPlan, 'price', 0))), 0) }}</span>
                                    <span class="pb-2 text-sm font-semibold text-slate-500">/{{ strtolower($featuredLandingPlan['billing_cycle_label'] ?? 'month') }}</span>
                                </div>
                                <p class="landing-muted mt-2 text-sm">{{ $featuredLandingPlan['duration_label'] ?? 'Live backend premium access' }}</p>
                                <ul class="mt-6 space-y-3 text-[13.5px] leading-6">
                                    @foreach ([
                                        'Unlimited / higher practice access according to backend plan',
                                        'AI-guided weak topic recovery',
                                        'Full mock analysis',
                                        'Priority Ask Vini access',
                                        'Premium study plan',
                                        'Community support',
                                    ] as $item)
                                        <li class="flex items-start gap-3">
                                            <span class="mt-1 text-orange-500">Check</span>
                                            <span>{{ $item }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                                <a href="{{ $premiumUrl }}" class="landing-focus-ring mt-8 inline-flex h-[46px] w-full items-center justify-center rounded-2xl bg-[linear-gradient(135deg,#5b5fff,#c04cff)] px-6 text-[13.5px] font-black text-white shadow-[0_18px_42px_rgba(91,95,255,0.28)] transition hover:-translate-y-0.5 lg:h-[50px]">
                                    Upgrade to {{ $featuredLandingPlan['billing_cycle_label'] ?? 'Premium' }}
                                </a>
                            </article>
                            @foreach ($landingPlans->skip(1) as $extraPlan)
                                @php
                                    $extraPlanAmount = (float) data_get($extraPlan, 'partner_pricing.final_amount', data_get($extraPlan, 'discount_price', data_get($extraPlan, 'price', 0)));
                                    $extraPlanLabel = data_get($extraPlan, 'billing_cycle_label', 'Premium');
                                    $extraPlanFeatures = collect(data_get($extraPlan, 'features', []))->filter()->values();
                                @endphp
                                <article class="landing-card rounded-[26px] p-6 lg:min-h-[390px]">
                                    <span class="inline-flex rounded-full bg-sky-100 px-3 py-1 text-[11px] font-black uppercase tracking-[0.18em] text-sky-700">{{ $extraPlanLabel }}</span>
                                    <h3 class="mt-4 text-[22px] font-black lg:text-2xl">{{ data_get($extraPlan, 'name', 'Premium Plan') }}</h3>
                                    <div class="mt-4 flex items-end gap-1">
                                        <span class="text-[42px] font-black tracking-[-0.04em] lg:text-[48px]">Rs. {{ number_format($extraPlanAmount, 0) }}</span>
                                        <span class="pb-2 text-sm font-semibold text-slate-500">/{{ strtolower($extraPlanLabel) }}</span>
                                    </div>
                                    <p class="landing-muted mt-2 text-sm">{{ data_get($extraPlan, 'duration_label', 'Live backend premium access') }}</p>
                                    <ul class="mt-6 space-y-3 text-[13.5px] leading-6">
                                        @foreach (($extraPlanFeatures->isNotEmpty() ? $extraPlanFeatures : collect([
                                            'AI-guided weak topic recovery',
                                            'Full mock analysis',
                                            'Priority Ask Vini access',
                                            'Premium study plan',
                                            'Community support',
                                        ])) as $item)
                                            <li class="flex items-start gap-3">
                                                <span class="mt-1 text-sky-500">Check</span>
                                                <span>{{ $item }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <a href="{{ $premiumUrl }}" class="landing-focus-ring mt-8 inline-flex h-[46px] w-full items-center justify-center rounded-2xl bg-[linear-gradient(135deg,#5b5fff,#c04cff)] px-6 text-[13.5px] font-black text-white shadow-[0_18px_42px_rgba(91,95,255,0.28)] transition hover:-translate-y-0.5 lg:h-[50px]">
                                        Upgrade to {{ $extraPlanLabel }}
                                    </a>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">Why VertexExam</p>
                            <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">One focused platform for HSSC preparation</h2>
                        </div>

                        <div class="landing-trust-grid mt-8 md:mt-10">
                            <article class="landing-card rounded-[20px] p-5">
                                <div class="grid h-10 w-10 place-items-center rounded-2xl bg-violet-50 text-xl text-violet-700">O</div>
                                <h3 class="mt-4 text-lg font-black">HSSC-focused preparation</h3>
                                <p class="landing-muted mt-2 text-sm leading-6">Built around the actual needs of Group D and CET aspirants, not generic exam noise.</p>
                            </article>
                            <article class="landing-card rounded-[20px] p-5">
                                <div class="grid h-10 w-10 place-items-center rounded-2xl bg-cyan-50 text-xl text-cyan-700">AI</div>
                                <h3 class="mt-4 text-lg font-black">AI-guided practice</h3>
                                <p class="landing-muted mt-2 text-sm leading-6">Weak topics, practice recommendations, and mentor nudges make prep more intentional.</p>
                            </article>
                            <article class="landing-card rounded-[20px] p-5">
                                <div class="grid h-10 w-10 place-items-center rounded-2xl bg-sky-50 text-xl text-sky-700">=</div>
                                <h3 class="mt-4 text-lg font-black">Mock + PYQ + Community</h3>
                                <p class="landing-muted mt-2 text-sm leading-6">Tests, analysis, doubts, and guided practice stay in one connected flow.</p>
                            </article>
                        </div>
                    </div>
                </section>

                <section id="faq" class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">FAQ</p>
                            <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">Frequently asked questions</h2>
                        </div>

                        <div class="mx-auto mt-8 max-w-[820px] space-y-3 md:mt-10">
                            @foreach ([
                                ['q' => 'Trial kitne din ka hai?', 'a' => 'Trial 2 days ka hai aur isme premium features unlocked rahenge as per current plan configuration.'],
                                ['q' => 'Free plan me kya milega?', 'a' => 'Free plan me limited/basic features milenge. Exact access backend plan configuration ke according rahega.'],
                                ['q' => 'Premium plan ka price?', 'a' => $featuredLandingPlan ? ('Premium plan price live backend plan ke according Rs. '.number_format((float) data_get($featuredLandingPlan, 'partner_pricing.final_amount', data_get($featuredLandingPlan, 'discount_price', data_get($featuredLandingPlan, 'price', 0))), 0).' / '.strtolower($featuredLandingPlan['billing_cycle_label'] ?? 'month').' hai.') : 'Premium plan price live backend plan ke according show hoga.'],
                                ['q' => 'Kya AI answer 100% final hota hai?', 'a' => 'AI guidance practice improvement ke liye hai. Final exam preparation me explanations, mock analysis aur manual study bhi important hai.'],
                                ['q' => 'Payment ke baad plan kab active hoga?', 'a' => 'Successful payment ke baad plan account me activate hoga.'],
                            ] as $faq)
                                <details class="landing-accordion landing-card rounded-2xl p-4" x-data="{ open: false }" x-on:toggle="open = $el.open">
                                    <summary class="landing-focus-ring flex min-h-[54px] cursor-pointer items-center justify-between gap-4 rounded-xl text-left text-sm font-black md:text-[15px]" x-bind:aria-expanded="open ? 'true' : 'false'">
                                        <span>{{ $faq['q'] }}</span>
                                        <span class="text-violet-600" x-text="open ? '-' : '+'"></span>
                                    </summary>
                                    <p class="landing-muted pt-2 text-[13px] leading-6 md:text-sm md:leading-7">{{ $faq['a'] }}</p>
                                </details>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="landing-card rounded-[28px] px-5 py-8 text-center md:px-8 md:py-10 lg:px-12">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">Get Started</p>
                            <h2 class="mx-auto mt-3 max-w-3xl text-[28px] font-black tracking-[-0.04em] md:text-[38px] lg:text-[46px]">Start your 2-day free trial and let Vertex guide your next study move.</h2>
                            <p class="landing-muted mx-auto mt-4 max-w-2xl text-sm leading-7 md:text-base">Public landing page is only the start. The real value begins when the system sees your baseline and starts recommending what to practice next.</p>
                            <div class="mt-6 flex flex-col justify-center gap-3 md:flex-row">
                                <a href="{{ $trialUrl }}" class="landing-primary-cta landing-focus-ring inline-flex h-12 items-center justify-center rounded-2xl px-6 text-[15px] font-black">Start 2-Day Free Trial</a>
                                <a href="{{ $loginUrl }}" class="landing-outline-cta-dark landing-focus-ring inline-flex h-12 items-center justify-center rounded-2xl px-6 text-[15px] font-black">{{ auth()->check() ? 'Open Dashboard' : 'Login' }}</a>
                            </div>
                        </div>
                    </div>
                </section>
            </main>

            <footer class="landing-footer py-10 md:py-12">
                <div class="landing-container">
                    <div class="landing-footer-grid">
                        <div>
                            <div class="flex items-center gap-3">
                                @if ($logoUrl)
                                    <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" class="h-9 w-9 rounded-2xl bg-white object-contain p-1" width="36" height="36" loading="lazy" decoding="async">
                                @else
                                    <span class="grid h-9 w-9 place-items-center rounded-2xl bg-white/10 text-sm font-black">{{ $brandInitial }}</span>
                                @endif
                                <div>
                                    <p class="text-lg font-black text-white">{{ $brandName }}</p>
                                    <p class="text-xs uppercase tracking-[0.22em] text-slate-400">{{ $brandTagline }}</p>
                                </div>
                            </div>
                            <p class="mt-4 max-w-sm text-sm leading-7 text-slate-400">AI-guided exam preparation for HSSC aspirants who want focused practice, better mock analysis, and a cleaner improvement flow.</p>
                        </div>

                        <div>
                            <p class="text-sm font-black uppercase tracking-[0.2em] text-white">Product</p>
                            <div class="mt-4 grid gap-3 text-sm">
                                <a href="#features">Features</a>
                                <a href="#pricing">Pricing</a>
                                <a href="#mock-preview">Mock Tests</a>
                                <a href="#ai-mentor">AI Mentor</a>
                            </div>
                        </div>

                        <div>
                            <p class="text-sm font-black uppercase tracking-[0.2em] text-white">Support</p>
                            <div class="mt-4 grid gap-3 text-sm">
                                @foreach ($supportFooterPages as $page)
                                    <a href="{{ $footerPageUrlResolver($page) }}">{{ $page->nav_label }}</a>
                                @endforeach
                                <a href="#faq">FAQ</a>
                                <a href="{{ $loginUrl }}">{{ auth()->check() ? 'Dashboard' : 'Login' }}</a>
                            </div>
                        </div>

                        <div>
                            <p class="text-sm font-black uppercase tracking-[0.2em] text-white">Legal</p>
                            <div class="mt-4 grid gap-3 text-sm">
                                @foreach ($legalFooterPages as $page)
                                    <a href="{{ $footerPageUrlResolver($page) }}">{{ $page->nav_label }}</a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </footer>
        </div>
    </body>
</html>
