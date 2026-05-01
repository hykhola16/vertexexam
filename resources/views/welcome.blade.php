@php
    $brandName = data_get($platformBranding ?? [], 'website_name', 'Vertex Exam');
    $brandTitle = data_get($platformBranding ?? [], 'website_title', 'Vertex Exam | AI Guided Exam Prep');
    $brandTagline = data_get($platformBranding ?? [], 'website_tagline', 'AI Guided Prep');
    $brandDescription = data_get($platformBranding ?? [], 'website_meta_description', 'Vertex Exam helps aspirants move from diagnostic to guided practice, mocks, revision, and progress tracking across web and Android.');
    $logoUrl = data_get($platformBranding ?? [], 'website_logo_url');
    $faviconUrl = data_get($platformBranding ?? [], 'favicon_url');
    $brandInitial = data_get($platformBranding ?? [], 'brand_initial', 'V');
    $supportAddress = trim((string) config('mail.from.address', ''));
    $supportUrl = $supportAddress !== '' ? 'mailto:'.$supportAddress : route('login');
    $trialUrl = auth()->check() ? route('student.app') : route('register');
    $freeUrl = auth()->check() ? route('student.app') : route('register');
    $premiumUrl = auth()->check() ? route('billing.plans') : route('register');
    $loginUrl = auth()->check() ? route('student.app') : route('login');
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
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>
            :root {
                color-scheme: light;
                --landing-bg: #f8fafc;
                --landing-surface: rgba(255, 255, 255, 0.96);
                --landing-surface-strong: #ffffff;
                --landing-soft: #f5f3ff;
                --landing-border: #dde5f1;
                --landing-text: #111827;
                --landing-muted: #64748b;
                --landing-header-text: #ffffff;
                --landing-shadow: 0 18px 40px rgba(15, 23, 42, 0.07);
                --landing-shadow-strong: 0 24px 70px rgba(15, 23, 42, 0.18);
                --landing-hero: linear-gradient(135deg, #4c1d95 0%, #7c3aed 48%, #2563eb 100%);
                --landing-hero-card: rgba(255, 255, 255, 0.12);
                --landing-hero-border: rgba(255, 255, 255, 0.18);
                --landing-footer: #0f172a;
                --landing-footer-muted: #94a3b8;
                --landing-accent: #6d28d9;
                --landing-accent-dark: #4c1d95;
                --landing-accent-blue: #2563eb;
                --landing-accent-cyan: #06b6d4;
                --landing-accent-green: #16a34a;
                --landing-accent-orange: #f97316;
            }

            html {
                scroll-behavior: smooth;
                background: #4c1d95;
            }

            body {
                background: #4c1d95;
                color: var(--landing-text);
            }

            html[data-theme='dark'] {
                color-scheme: dark;
            }

            html[data-theme='dark'] body {
                background: #160f33;
            }

            html[data-theme='dark'] .landing-shell {
                --landing-bg: #0f172a;
                --landing-surface: rgba(17, 24, 39, 0.94);
                --landing-surface-strong: #141c2f;
                --landing-soft: #1e1b4b;
                --landing-border: rgba(148, 163, 184, 0.26);
                --landing-text: #f8fafc;
                --landing-muted: #d5dfec;
                --landing-shadow: 0 18px 40px rgba(2, 6, 23, 0.5);
                --landing-shadow-strong: 0 28px 80px rgba(2, 6, 23, 0.68);
                --landing-hero-card: rgba(15, 23, 42, 0.48);
                --landing-hero-border: rgba(255, 255, 255, 0.14);
                --landing-footer: #020617;
                --landing-footer-muted: #94a3b8;
            }

            [x-cloak] {
                display: none !important;
            }

            .landing-shell {
                min-height: 100vh;
                background:
                    radial-gradient(circle at top left, rgba(124, 58, 237, 0.16), transparent 24%),
                    radial-gradient(circle at 88% 10%, rgba(37, 99, 235, 0.12), transparent 22%),
                    var(--landing-bg);
                color: var(--landing-text);
            }

            .landing-container {
                width: 100%;
                max-width: 1180px;
                margin: 0 auto;
                padding-left: 16px;
                padding-right: 16px;
            }

            .landing-sticky-header {
                padding-top: env(safe-area-inset-top);
                transition: background-color 160ms ease, box-shadow 160ms ease, border-color 160ms ease;
            }

            .landing-sticky-header[data-scrolled='false'] {
                background: linear-gradient(135deg, rgba(76, 29, 149, 0.98), rgba(124, 58, 237, 0.96));
                border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            }

            .landing-sticky-header[data-scrolled='false'] .landing-nav-link {
                color: rgba(255, 255, 255, 0.86);
            }

            .landing-sticky-header[data-scrolled='false'] .landing-nav-link:hover,
            .landing-sticky-header[data-scrolled='false'] .landing-nav-link:focus-visible {
                color: #ffffff;
            }

            .landing-sticky-header[data-scrolled='true'] {
                background: rgba(248, 250, 252, 0.86);
                border-bottom: 1px solid rgba(229, 231, 235, 0.94);
                box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
                backdrop-filter: blur(18px);
            }

            html[data-theme='dark'] .landing-sticky-header[data-scrolled='true'] {
                background: rgba(15, 23, 42, 0.88);
                border-bottom-color: rgba(148, 163, 184, 0.18);
            }

            .landing-nav-link {
                color: #334155;
                transition: color 160ms ease;
            }

            .landing-nav-link:hover,
            .landing-nav-link:focus-visible {
                color: var(--landing-accent);
            }

            .landing-header-text {
                color: var(--landing-header-text);
            }

            .landing-sticky-header[data-scrolled='true'] .landing-header-text,
            .landing-sticky-header[data-scrolled='true'] .landing-mobile-menu-button,
            .landing-sticky-header[data-scrolled='true'] .landing-brand-kicker {
                color: var(--landing-text);
            }

            .landing-sticky-header[data-scrolled='true'] .landing-brand-sub {
                color: var(--landing-muted);
            }

            .landing-mobile-menu {
                background: var(--landing-surface-strong);
                border: 1px solid var(--landing-border);
                box-shadow: var(--landing-shadow);
            }

            .landing-card {
                background: var(--landing-surface);
                border: 1px solid var(--landing-border);
                box-shadow: var(--landing-shadow);
            }

            .landing-card-strong {
                background: var(--landing-surface-strong);
                border: 1px solid var(--landing-border);
                box-shadow: var(--landing-shadow);
            }

            .landing-soft-card {
                background: var(--landing-soft);
                border: 1px solid rgba(109, 40, 217, 0.1);
            }

            .landing-muted {
                color: var(--landing-muted);
            }

            .landing-footer {
                background: var(--landing-footer);
                color: #ffffff;
            }

            .landing-footer a {
                color: var(--landing-footer-muted);
                transition: color 160ms ease;
            }

            .landing-footer a:hover,
            .landing-footer a:focus-visible {
                color: #ffffff;
            }

            .landing-hero {
                background: var(--landing-hero);
            }

            .landing-hero-panel {
                background: var(--landing-hero-card);
                border: 1px solid var(--landing-hero-border);
                backdrop-filter: blur(18px);
            }

            .landing-primary-cta {
                background: linear-gradient(135deg, #7c3aed, #2563eb);
                color: #ffffff;
                box-shadow: 0 16px 40px rgba(37, 99, 235, 0.24);
            }

            .landing-primary-cta:hover,
            .landing-primary-cta:focus-visible {
                transform: translateY(-1px);
                box-shadow: 0 20px 48px rgba(37, 99, 235, 0.32);
            }

            .landing-light-cta {
                background: #ffffff;
                color: #4c1d95;
                box-shadow: 0 14px 32px rgba(15, 23, 42, 0.14);
            }

            .landing-outline-cta {
                border: 1px solid rgba(255, 255, 255, 0.24);
                background: rgba(255, 255, 255, 0.1);
                color: #ffffff;
            }

            .landing-outline-cta-dark {
                border: 1px solid var(--landing-border);
                background: var(--landing-surface-strong);
                color: var(--landing-text);
            }

            html[data-theme='dark'] .landing-outline-cta-dark {
                background: rgba(15, 23, 42, 0.9);
                box-shadow: 0 12px 26px rgba(2, 6, 23, 0.22);
            }

            html[data-theme='dark'] .landing-card,
            html[data-theme='dark'] .landing-card-strong,
            html[data-theme='dark'] .landing-mock-preview {
                background: linear-gradient(180deg, rgba(19, 28, 47, 0.96), rgba(13, 20, 36, 0.98));
            }

            html[data-theme='dark'] .landing-mobile-menu {
                background: linear-gradient(180deg, rgba(19, 28, 47, 0.98), rgba(13, 20, 36, 0.98));
            }

            .landing-chip-track {
                scrollbar-width: none;
            }

            .landing-chip-track::-webkit-scrollbar {
                display: none;
            }

            .landing-visual-stack {
                position: relative;
                display: grid;
                gap: 12px;
                min-height: auto;
            }

            .landing-visual-main,
            .landing-visual-float,
            .landing-visual-mini {
                position: relative;
                border-radius: 24px;
                background: rgba(255, 255, 255, 0.96);
                color: #111827;
                border: 1px solid rgba(255, 255, 255, 0.18);
                box-shadow: var(--landing-shadow-strong);
                overflow: hidden;
            }

            .landing-visual-main {
                inset: auto;
                padding: 18px;
            }

            .landing-visual-secondary-grid {
                display: grid;
                gap: 12px;
            }

            .landing-visual-float,
            .landing-visual-mini {
                padding: 14px;
            }

            .landing-visual-bar {
                height: 8px;
                border-radius: 999px;
                background: #e5e7eb;
                overflow: hidden;
            }

            .landing-visual-bar > span {
                display: block;
                height: 100%;
                border-radius: inherit;
            }

            .landing-ring {
                width: 84px;
                height: 84px;
                border-radius: 999px;
                background: conic-gradient(#16a34a 0 73%, #e5e7eb 73% 100%);
                position: relative;
            }

            .landing-ring::after {
                content: "";
                position: absolute;
                inset: 8px;
                border-radius: inherit;
                background: #ffffff;
            }

            .landing-ring > span {
                position: absolute;
                inset: 0;
                display: grid;
                place-items: center;
                font-size: 18px;
                font-weight: 900;
                z-index: 1;
            }

            .landing-feature-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .landing-how-grid,
            .landing-pricing-grid,
            .landing-trust-grid,
            .landing-footer-grid {
                display: grid;
                gap: 14px;
            }

            .landing-mock-preview {
                background: linear-gradient(180deg, #ffffff, #f8fafc);
                border: 1px solid var(--landing-border);
                box-shadow: var(--landing-shadow-strong);
            }

            .landing-accordion summary {
                list-style: none;
            }

            .landing-accordion summary::-webkit-details-marker {
                display: none;
            }

            .landing-focus-ring:focus-visible,
            .landing-accordion summary:focus-visible,
            .landing-mobile-menu a:focus-visible,
            .landing-nav-link:focus-visible {
                outline: 2px solid rgba(124, 58, 237, 0.9);
                outline-offset: 2px;
            }

            @media (min-width: 481px) {
                .landing-container {
                    max-width: 820px;
                    padding-left: 24px;
                    padding-right: 24px;
                }

                .landing-visual-secondary-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    align-items: start;
                }

                .landing-feature-grid {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                    gap: 14px;
                }

                .landing-how-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    gap: 16px;
                }

                .landing-pricing-grid,
                .landing-trust-grid {
                    gap: 18px;
                }
            }

            @media (min-width: 901px) {
                .landing-container {
                    max-width: 1180px;
                }

                .landing-feature-grid {
                    grid-template-columns: repeat(4, minmax(0, 1fr));
                    gap: 16px;
                }

                .landing-how-grid {
                    grid-template-columns: repeat(4, minmax(0, 1fr));
                }

                .landing-pricing-grid {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }

                .landing-trust-grid {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }

                .landing-footer-grid {
                    grid-template-columns: 1.25fr 1fr 1fr 1fr;
                    gap: 24px;
                }

                .landing-visual-stack {
                    display: block;
                    min-height: 460px;
                }

                .landing-visual-secondary-grid {
                    display: contents;
                }

                .landing-visual-main {
                    position: absolute;
                    inset: 0;
                    padding: 24px;
                }

                .landing-visual-float {
                    position: absolute;
                    width: 47%;
                    top: 30px;
                    right: -10px;
                    padding: 16px;
                }

                .landing-visual-mini {
                    position: absolute;
                    width: 38%;
                    left: -10px;
                    bottom: 24px;
                    padding: 16px;
                }
            }
        </style>
    </head>
    <body>
        <div
            x-data="{ menuOpen: false, scrolled: false }"
            x-init="scrolled = window.scrollY > 10; window.addEventListener('scroll', () => { scrolled = window.scrollY > 10; });"
            class="landing-shell"
        >
            <header class="landing-sticky-header sticky top-0 z-50" x-bind:data-scrolled="scrolled ? 'true' : 'false'">
                <div class="landing-container">
                    <div class="flex h-16 items-center justify-between gap-3 md:h-[72px] lg:h-[76px]">
                        <a href="{{ url('/') }}" class="flex min-w-0 items-center gap-3 landing-focus-ring rounded-2xl">
                            @if ($logoUrl)
                                <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" class="h-[34px] w-[34px] rounded-2xl object-cover md:h-10 md:w-10 lg:h-[42px] lg:w-[42px]">
                            @else
                                <span class="grid h-[34px] w-[34px] place-items-center rounded-2xl bg-white/15 text-sm font-black text-white md:h-10 md:w-10 lg:h-[42px] lg:w-[42px]">{{ $brandInitial }}</span>
                            @endif
                            <span class="min-w-0">
                                <span class="landing-header-text block truncate text-[17px] font-black md:text-xl lg:text-[22px]">{{ $brandName }}</span>
                                <span class="landing-brand-sub hidden text-[11px] font-medium text-white/76 md:block">{{ $brandTagline }}</span>
                            </span>
                        </a>

                        <nav class="hidden items-center gap-8 lg:flex">
                            <a href="#features" class="landing-nav-link text-sm font-semibold">Features</a>
                            <a href="#ai-mentor" class="landing-nav-link text-sm font-semibold">AI Mentor</a>
                            <a href="#mock-preview" class="landing-nav-link text-sm font-semibold">Mock Tests</a>
                            <a href="#pricing" class="landing-nav-link text-sm font-semibold">Pricing</a>
                            <a href="#faq" class="landing-nav-link text-sm font-semibold">FAQ</a>
                        </nav>

                        <div class="hidden items-center gap-3 lg:flex">
                            <button type="button" data-theme-toggle class="landing-outline-cta-dark landing-focus-ring inline-flex h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold">
                                <span data-theme-toggle-state>Light</span>
                                <span data-theme-toggle-label>Dark mode</span>
                            </button>
                            <a href="{{ $loginUrl }}" class="landing-outline-cta-dark landing-focus-ring inline-flex h-10 items-center rounded-xl px-5 text-sm font-semibold">
                                {{ auth()->check() ? 'Go to App' : 'Login' }}
                            </a>
                            <a href="{{ $trialUrl }}" class="landing-primary-cta landing-focus-ring inline-flex h-[42px] items-center rounded-2xl px-5 text-sm font-black">
                                Start Free Trial
                            </a>
                        </div>

                        <div class="flex items-center gap-2 lg:hidden">
                            <a href="{{ $trialUrl }}" class="landing-light-cta landing-focus-ring inline-flex h-[34px] items-center rounded-full px-3.5 text-[12.5px] font-black">
                                Start Free
                            </a>
                            <button type="button" x-on:click="menuOpen = !menuOpen" class="landing-mobile-menu-button landing-focus-ring inline-flex h-10 w-10 items-center justify-center rounded-2xl text-white" aria-label="Open navigation menu" x-bind:aria-expanded="menuOpen ? 'true' : 'false'">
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
                            <a href="#features" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-[var(--landing-text)]">Features</a>
                            <a href="#ai-mentor" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-[var(--landing-text)]">AI Mentor</a>
                            <a href="#mock-preview" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-[var(--landing-text)]">Mock Tests</a>
                            <a href="#pricing" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-[var(--landing-text)]">Pricing</a>
                            <a href="#faq" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-[var(--landing-text)]">FAQ</a>
                        </div>
                        <div class="mt-4 grid gap-3 border-t border-[var(--landing-border)] pt-4">
                            <button type="button" data-theme-toggle class="landing-outline-cta-dark landing-focus-ring inline-flex h-11 items-center justify-between rounded-2xl px-4 text-sm font-semibold">
                                <span data-theme-toggle-state>Light</span>
                                <span data-theme-toggle-label>Dark mode</span>
                            </button>
                            <a href="{{ $loginUrl }}" class="landing-outline-cta-dark landing-focus-ring inline-flex h-11 items-center justify-center rounded-2xl px-4 text-sm font-semibold">
                                {{ auth()->check() ? 'Go to App' : 'Login' }}
                            </a>
                        </div>
                    </div>
                </div>
            </header>

            <main>
                <section class="landing-hero relative overflow-hidden pb-9 pt-7 text-white md:pb-14 md:pt-12 lg:min-h-[620px] lg:pb-20 lg:pt-20">
                    <div class="pointer-events-none absolute -left-12 top-20 h-44 w-44 rounded-full bg-cyan-400/18 blur-3xl"></div>
                    <div class="pointer-events-none absolute right-0 top-8 h-56 w-56 rounded-full bg-fuchsia-400/20 blur-3xl"></div>
                    <div class="landing-container relative">
                        <div class="grid gap-8 lg:grid-cols-[52%,48%] lg:items-center lg:gap-10">
                            <div class="text-center lg:text-left">
                                <div class="inline-flex h-[30px] items-center gap-2 rounded-full border border-white/20 bg-white/16 px-3 text-[11px] font-black uppercase tracking-[0.18em]">
                                    <span class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-white/18 text-[10px]">AI</span>
                                    AI Guided HSSC Exam Preparation
                                </div>
                                <h1 class="mx-auto mt-4 max-w-[360px] text-[32px] font-black leading-[1.18] tracking-[-0.04em] md:max-w-none md:text-[44px] md:leading-[1.15] lg:mx-0 lg:text-[58px] lg:leading-[1.14]">
                                    Crack HSSC Group D with AI-Guided Practice
                                </h1>
                                <p class="mx-auto mt-3 max-w-[620px] text-sm leading-[1.5rem] text-white/90 md:text-base md:leading-7 lg:mx-0 lg:text-lg lg:leading-[1.85rem]">
                                    Vertex Exam finds your weak topics, recommends smart practice, and helps you improve with mock tests, AI mentor, and community doubts.
                                </p>
                                <div class="mt-6 flex flex-col gap-3 md:flex-row md:justify-center lg:justify-start">
                                    <a href="{{ $trialUrl }}" class="landing-light-cta landing-focus-ring inline-flex h-12 items-center justify-center rounded-2xl px-6 text-[15px] font-black">
                                        Start 2-Day Free Trial
                                    </a>
                                    <a href="#features" class="landing-outline-cta landing-focus-ring inline-flex h-[46px] items-center justify-center rounded-2xl px-6 text-sm font-semibold">
                                        Explore Features
                                    </a>
                                </div>
                                <p class="mt-4 text-sm font-medium text-white/82">2 days free • All premium features unlocked • No risk</p>
                            </div>

                            <div class="landing-visual-stack mt-2 lg:mt-0" aria-hidden="true">
                                <div class="landing-visual-main">
                                    <div class="flex items-start justify-between gap-4">
                                        <div>
                                            <p class="text-[11px] font-black uppercase tracking-[0.2em] text-violet-700">AI Target</p>
                                            <h2 class="mt-2 text-2xl font-black tracking-[-0.03em] text-slate-900 lg:text-[30px]">HSSC Group D Recovery Plan</h2>
                                            <p class="mt-2 text-sm leading-6 text-slate-500">Weak topics are automatically surfaced after your diagnostic and mock attempts.</p>
                                        </div>
                                        <div class="landing-ring shrink-0"><span>73%</span></div>
                                    </div>
                                    <div class="mt-5 grid gap-3 sm:grid-cols-3">
                                        <div class="rounded-2xl bg-violet-50 p-3">
                                            <p class="text-[11px] font-black uppercase tracking-[0.18em] text-violet-700">Weak Topics</p>
                                            <p class="mt-2 text-base font-black text-slate-900">General Science</p>
                                            <div class="landing-visual-bar mt-3"><span style="width:58%;background:#ef4444;"></span></div>
                                        </div>
                                        <div class="rounded-2xl bg-sky-50 p-3">
                                            <p class="text-[11px] font-black uppercase tracking-[0.18em] text-sky-700">Readiness</p>
                                            <p class="mt-2 text-base font-black text-slate-900">Build Mode</p>
                                            <div class="landing-visual-bar mt-3"><span style="width:66%;background:#2563eb;"></span></div>
                                        </div>
                                        <div class="rounded-2xl bg-emerald-50 p-3">
                                            <p class="text-[11px] font-black uppercase tracking-[0.18em] text-emerald-700">Daily Plan</p>
                                            <p class="mt-2 text-base font-black text-slate-900">18 Questions</p>
                                            <div class="landing-visual-bar mt-3"><span style="width:82%;background:#16a34a;"></span></div>
                                        </div>
                                    </div>
                                    <div class="mt-5 rounded-[22px] bg-slate-950 px-4 py-4 text-white">
                                        <div class="flex items-center justify-between gap-3">
                                            <div>
                                                <p class="text-[11px] font-black uppercase tracking-[0.2em] text-violet-300">Next Mock</p>
                                                <p class="mt-2 text-lg font-black">Group D Mock Test 01</p>
                                                <p class="mt-1 text-sm text-slate-300">100 questions • 105 minutes • AI insights after submit</p>
                                            </div>
                                            <span class="rounded-full bg-violet-600 px-3 py-1 text-xs font-black">Resume</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="landing-visual-secondary-grid">
                                    <div class="landing-visual-float">
                                        <p class="text-[11px] font-black uppercase tracking-[0.18em] text-cyan-700">Ask Vini AI Mentor</p>
                                        <h3 class="mt-2 text-lg font-black text-slate-900">What should I practice next?</h3>
                                        <div class="mt-4 space-y-2">
                                            <div class="rounded-xl bg-cyan-50 px-3 py-2 text-xs font-semibold text-slate-700">Focus on analogies and Haryana GK.</div>
                                            <div class="rounded-xl bg-violet-50 px-3 py-2 text-xs font-semibold text-slate-700">Take one topic test before your next full mock.</div>
                                        </div>
                                    </div>

                                    <div class="landing-visual-mini">
                                        <p class="text-[11px] font-black uppercase tracking-[0.18em] text-orange-700">Community Doubts</p>
                                        <h3 class="mt-2 text-lg font-black text-slate-900">Get answers fast</h3>
                                        <div class="mt-3 rounded-2xl bg-orange-50 px-3 py-3 text-xs font-semibold text-slate-700">Organic Chemistry doubt solved by peers + mentor guidance.</div>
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
                            <p class="landing-muted mt-3 text-sm leading-6 md:text-base md:leading-7">Instead of guessing what to study, Vertex Exam shows what to practice next.</p>
                        </div>

                        <div class="landing-how-grid mt-8 md:mt-10">
                            @foreach ([
                                ['title' => 'Detect Weak Topics', 'copy' => 'Diagnostic and mock performance reveal exactly where you are leaking marks.', 'bg' => 'bg-red-50', 'color' => 'text-red-500', 'icon' => '!'],
                                ['title' => 'Smart Practice Plan', 'copy' => 'Practice recommendations keep your daily effort focused and exam-oriented.', 'bg' => 'bg-violet-50', 'color' => 'text-violet-600', 'icon' => 'P'],
                                ['title' => 'Mock Test Analysis', 'copy' => 'Subject-wise performance, weak areas, and next-step actions appear after every mock.', 'bg' => 'bg-sky-50', 'color' => 'text-sky-600', 'icon' => 'M'],
                                ['title' => 'Ask Vini AI Mentor', 'copy' => 'Clarify doubts, understand mistakes, and get guided practice suggestions in one place.', 'bg' => 'bg-cyan-50', 'color' => 'text-cyan-600', 'icon' => 'AI'],
                            ] as $step)
                                <article class="landing-card rounded-[22px] p-4 md:p-5 lg:min-h-[190px] lg:rounded-[24px] lg:p-6">
                                    <div class="{{ $step['bg'] }} {{ $step['color'] }} grid h-[42px] w-[42px] place-items-center rounded-2xl text-base font-black lg:h-[52px] lg:w-[52px] lg:text-lg">{{ $step['icon'] }}</div>
                                    <h3 class="mt-4 text-[17px] font-black lg:text-xl">{{ $step['title'] }}</h3>
                                    <p class="landing-muted mt-2 text-[13px] leading-6 lg:text-sm lg:leading-7">{{ $step['copy'] }}</p>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section id="features" class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">Platform Features</p>
                            <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">Everything an HSSC aspirant needs</h2>
                        </div>

                        <div class="landing-feature-grid mt-8 md:mt-10">
                            @foreach ([
                                ['title' => 'AI Mentor', 'copy' => 'Ask Vini for guided next steps and concept help.', 'bg' => 'bg-violet-50', 'color' => 'text-violet-600'],
                                ['title' => 'Smart Practice', 'copy' => 'Practice plans adapt to weak areas and recent tests.', 'bg' => 'bg-cyan-50', 'color' => 'text-cyan-600'],
                                ['title' => 'Full Mock Tests', 'copy' => 'Attempt full exam-like mocks with structured results.', 'bg' => 'bg-sky-50', 'color' => 'text-sky-600'],
                                ['title' => 'Previous Year Questions', 'copy' => 'Use PYQ tests to prepare with actual pattern feel.', 'bg' => 'bg-orange-50', 'color' => 'text-orange-500'],
                                ['title' => 'Community Doubts', 'copy' => 'Ask and solve doubts with aspirants and experts.', 'bg' => 'bg-violet-50', 'color' => 'text-violet-600'],
                                ['title' => 'Performance Analytics', 'copy' => 'See exactly where accuracy and score need work.', 'bg' => 'bg-emerald-50', 'color' => 'text-emerald-600'],
                                ['title' => 'Weak Topic Recovery', 'copy' => 'Recover low-score areas before they hurt your next mock.', 'bg' => 'bg-red-50', 'color' => 'text-red-500'],
                                ['title' => 'Daily Coins / Usage', 'copy' => 'Track plan-based usage with controlled access flows.', 'bg' => 'bg-amber-50', 'color' => 'text-amber-600'],
                            ] as $feature)
                                <article class="landing-card rounded-[20px] p-4 transition duration-200 hover:-translate-y-0.5 hover:shadow-[0_20px_42px_rgba(15,23,42,0.12)] md:p-5 lg:min-h-[150px]">
                                    <div class="{{ $feature['bg'] }} {{ $feature['color'] }} grid h-[34px] w-[34px] place-items-center rounded-2xl text-sm font-black lg:h-10 lg:w-10">•</div>
                                    <h3 class="mt-4 text-[13.5px] font-black lg:text-base">{{ $feature['title'] }}</h3>
                                    <p class="landing-muted mt-2 text-[10.5px] leading-5 lg:text-[13px] lg:leading-6">{{ $feature['copy'] }}</p>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section id="mock-preview" class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="grid gap-8 lg:grid-cols-[0.96fr,1.04fr] lg:items-center">
                            <div>
                                <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">Mock Result Power</p>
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
                                                <span class="mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-full bg-violet-100 text-sm font-black text-violet-700">✓</span>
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
                                                <p class="text-sm font-black text-amber-700">Good control with room to improve</p>
                                                <p class="landing-muted mt-1 text-[11px]">Score</p>
                                                <p class="text-[22px] font-black text-slate-900">68 / 100</p>
                                                <div class="mt-3 grid grid-cols-2 gap-2 text-center">
                                                    <div class="rounded-xl bg-white/80 px-3 py-2">
                                                        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">Rank</p>
                                                        <p class="mt-1 text-sm font-black text-slate-900">Not published</p>
                                                    </div>
                                                    <div class="rounded-xl bg-white/80 px-3 py-2">
                                                        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">Percentile</p>
                                                        <p class="mt-1 text-sm font-black text-slate-900">82%</p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="landing-card rounded-[22px] p-4">
                                        <div class="grid grid-cols-4 gap-2 text-center">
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
                            <p class="landing-muted mt-3 text-sm leading-6 md:text-base md:leading-7">Try all premium features free for 2 days.</p>
                        </div>

                        <div class="landing-pricing-grid mt-8 md:mt-10">
                            <article class="landing-card rounded-[26px] p-6 lg:min-h-[390px]">
                                <span class="inline-flex rounded-full bg-violet-100 px-3 py-1 text-[11px] font-black uppercase tracking-[0.18em] text-violet-700">Best Start</span>
                                <h3 class="mt-4 text-[22px] font-black lg:text-2xl">2-Day Trial</h3>
                                <div class="mt-4 flex items-end gap-1">
                                    <span class="text-[42px] font-black tracking-[-0.04em] lg:text-[48px]">₹0</span>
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
                                            <span class="mt-1 text-violet-600">✓</span>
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
                                    <span class="text-[42px] font-black tracking-[-0.04em] lg:text-[48px]">₹0</span>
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
                                            <span class="mt-1 text-slate-500">✓</span>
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
                                <h3 class="mt-4 text-[22px] font-black lg:text-2xl">Premium Plan</h3>
                                <div class="mt-4 flex items-end gap-1">
                                    <span class="text-[42px] font-black tracking-[-0.04em] lg:text-[48px]">₹99</span>
                                    <span class="pb-2 text-sm font-semibold text-slate-500">/month</span>
                                </div>
                                <p class="landing-muted mt-2 text-sm">Best for serious aspirants</p>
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
                                            <span class="mt-1 text-orange-500">✓</span>
                                            <span>{{ $item }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                                <a href="{{ $premiumUrl }}" class="landing-focus-ring mt-8 inline-flex h-[46px] w-full items-center justify-center rounded-2xl bg-[linear-gradient(135deg,#f97316,#7c3aed)] px-6 text-[13.5px] font-black text-white shadow-[0_18px_42px_rgba(124,58,237,0.24)] transition hover:-translate-y-0.5 lg:h-[50px]">
                                    Upgrade to Premium
                                </a>
                            </article>
                        </div>
                    </div>
                </section>

                <section class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">Trust Signals</p>
                            <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">One focused platform for HSSC preparation</h2>
                        </div>

                        <div class="landing-trust-grid mt-8 md:mt-10">
                            <article class="landing-card rounded-[20px] p-5">
                                <div class="grid h-10 w-10 place-items-center rounded-2xl bg-violet-50 text-xl text-violet-700">◎</div>
                                <h3 class="mt-4 text-lg font-black">HSSC-focused preparation</h3>
                                <p class="landing-muted mt-2 text-sm leading-6">Built around the actual needs of Group D and CET aspirants, not generic exam noise.</p>
                            </article>
                            <article class="landing-card rounded-[20px] p-5">
                                <div class="grid h-10 w-10 place-items-center rounded-2xl bg-cyan-50 text-xl text-cyan-700">AI</div>
                                <h3 class="mt-4 text-lg font-black">AI-guided practice</h3>
                                <p class="landing-muted mt-2 text-sm leading-6">Weak topics, practice recommendations, and mentor nudges make prep more intentional.</p>
                            </article>
                            <article class="landing-card rounded-[20px] p-5">
                                <div class="grid h-10 w-10 place-items-center rounded-2xl bg-sky-50 text-xl text-sky-700">≡</div>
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
                                ['q' => 'Premium plan ka price?', 'a' => 'Premium plan ₹99/month hai.'],
                                ['q' => 'Kya AI answer 100% final hota hai?', 'a' => 'AI guidance practice improvement ke liye hai. Final exam preparation me explanations, mock analysis aur manual study bhi important hai.'],
                                ['q' => 'Payment ke baad plan kab active hoga?', 'a' => 'Successful payment ke baad plan account me activate hoga.'],
                            ] as $faq)
                                <details class="landing-accordion landing-card rounded-2xl p-4" x-data="{ open: false }" x-on:toggle="open = $el.open">
                                    <summary class="landing-focus-ring flex min-h-[54px] cursor-pointer items-center justify-between gap-4 rounded-xl text-left text-sm font-black md:text-[15px]" x-bind:aria-expanded="open ? 'true' : 'false'">
                                        <span>{{ $faq['q'] }}</span>
                                        <span class="text-violet-600" x-text="open ? '−' : '+'"></span>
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
                                    <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" class="h-9 w-9 rounded-2xl object-cover">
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
                                <a href="{{ $supportUrl }}">Contact Support</a>
                                <a href="#faq">FAQ</a>
                                <a href="{{ $loginUrl }}">{{ auth()->check() ? 'Dashboard' : 'Login' }}</a>
                            </div>
                        </div>

                        <div>
                            <p class="text-sm font-black uppercase tracking-[0.2em] text-white">Legal</p>
                            <div class="mt-4 grid gap-3 text-sm">
                                <a href="{{ route('legal.terms') }}">Terms &amp; Conditions</a>
                                <a href="{{ route('legal.privacy') }}">Privacy Policy</a>
                                <a href="{{ $trialUrl }}">Start Free Trial</a>
                            </div>
                        </div>
                    </div>
                </div>
            </footer>
        </div>
    </body>
</html>
