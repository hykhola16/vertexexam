<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ data_get($platformBranding ?? [], 'website_title', 'Vertex Exam | AI Guided Exam Prep') }}</title>
        <meta
            name="description"
            content="{{ data_get($platformBranding ?? [], 'website_meta_description', 'Vertex Exam helps aspirants move from diagnostic to guided practice, mocks, revision, and progress tracking across web and Android.') }}"
        >
        @if (data_get($platformBranding ?? [], 'favicon_url'))
            <link rel="icon" type="image/png" href="{{ data_get($platformBranding, 'favicon_url') }}">
        @endif
        @include('partials.theme-script')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="marketing-shell student-body text-white">
        <div class="relative overflow-hidden">
            <div class="pointer-events-none absolute inset-x-0 top-0 h-[760px] bg-[radial-gradient(circle_at_15%_20%,rgba(249,115,22,0.22),transparent_28%),radial-gradient(circle_at_82%_8%,rgba(59,130,246,0.18),transparent_24%),radial-gradient(circle_at_60%_52%,rgba(34,197,94,0.1),transparent_26%)]"></div>

            <header class="sticky top-0 z-40 border-b border-white/10 bg-slate-950/55 backdrop-blur-xl">
                <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-4 sm:px-6 lg:px-8">
                    <a href="/" class="flex items-center gap-3">
                        @if (data_get($platformBranding ?? [], 'website_logo_url'))
                            <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="h-11 w-11 rounded-2xl object-cover">
                        @else
                            <span class="brand-orb h-11 w-11 text-base font-bold">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</span>
                        @endif
                        <span>
                            <span class="block text-sm font-bold text-white">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</span>
                            <span class="block text-[11px] uppercase tracking-[0.24em] text-orange-300/75">{{ data_get($platformBranding ?? [], 'website_tagline', 'AI Guided Prep') }}</span>
                        </span>
                    </a>

                    <nav class="hidden items-center gap-8 text-sm font-medium text-slate-300 md:flex">
                        <a href="#how-it-works" class="transition hover:text-white">How It Works</a>
                        <a href="#features" class="transition hover:text-white">Features</a>
                        <a href="#plans" class="transition hover:text-white">Plans</a>
                    </nav>

                    <div class="flex items-center gap-3">
                        <button type="button" data-theme-toggle class="theme-toggle-btn">
                            <span class="theme-toggle-btn__state" data-theme-toggle-state>Light</span>
                            <span data-theme-toggle-label>Dark mode</span>
                        </button>
                        <a href="{{ route('login') }}" class="rounded-xl border border-white/12 bg-white/5 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/10">Login</a>
                        <a href="{{ route('register') }}" class="rounded-xl bg-orange-500 px-5 py-2 text-sm font-semibold text-white shadow-lg shadow-orange-500/25 transition hover:bg-orange-400">Start Trial</a>
                    </div>
                </div>
            </header>

            <main>
                <section class="relative px-4 pb-20 pt-16 sm:px-6 lg:px-8 lg:pb-24 lg:pt-24">
                    <div class="mx-auto grid max-w-7xl gap-12 lg:grid-cols-[1.05fr,0.95fr] lg:items-center">
                        <div>
                            <div class="inline-flex items-center gap-2 rounded-full border border-orange-400/20 bg-orange-500/10 px-4 py-2 text-[11px] font-bold uppercase tracking-[0.28em] text-orange-300">
                                Built For Serious Aspirants
                            </div>

                            <h1 class="mt-6 max-w-4xl text-5xl font-black leading-[0.95] tracking-[-0.05em] text-white sm:text-6xl lg:text-7xl">
                                Stop guessing your next study move.
                                <span class="block bg-[linear-gradient(120deg,#fb923c_0%,#facc15_100%)] bg-clip-text text-transparent">
                                    Vertex tells you what to do next.
                                </span>
                            </h1>

                            <p class="mt-6 max-w-2xl text-base leading-8 text-slate-300 sm:text-lg">
                                Start with a 40-question diagnostic, unlock guided Mentor practice, attempt structured mock formats, and keep your progress safe even after trial in a clean free-mode flow.
                            </p>

                            <div class="mt-8 flex flex-col gap-4 sm:flex-row">
                                <a href="{{ route('register') }}" class="rounded-2xl bg-orange-500 px-8 py-4 text-center text-base font-bold text-white shadow-[0_16px_40px_rgba(249,115,22,0.28)] transition hover:-translate-y-0.5 hover:bg-orange-400">
                                    Start 2-Day Trial
                                </a>
                                <a href="#how-it-works" class="rounded-2xl border border-orange-400/30 bg-white/5 px-8 py-4 text-center text-base font-bold text-white transition hover:border-orange-300 hover:bg-white/10">
                                    See How It Works
                                </a>
                            </div>

                            <div class="mt-10 grid gap-4 sm:grid-cols-3">
                                <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                                    <p class="text-2xl font-black text-orange-300">40 Qs</p>
                                    <p class="mt-1 text-xs uppercase tracking-[0.2em] text-slate-400">Diagnostic First</p>
                                </div>
                                <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                                    <p class="text-2xl font-black text-orange-300">4 Lanes</p>
                                    <p class="mt-1 text-xs uppercase tracking-[0.2em] text-slate-400">Full, PYQ, Subject, Topic</p>
                                </div>
                                <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                                    <p class="text-2xl font-black text-orange-300">Web + App</p>
                                    <p class="mt-1 text-xs uppercase tracking-[0.2em] text-slate-400">One Product Flow</p>
                                </div>
                            </div>
                        </div>

                        <div class="relative">
                            <div class="absolute -left-8 top-10 h-28 w-28 rounded-full bg-orange-500/20 blur-3xl"></div>
                            <div class="absolute -right-8 bottom-6 h-32 w-32 rounded-full bg-sky-500/15 blur-3xl"></div>

                            <div class="marketing-dark-panel relative rounded-[28px] border border-orange-400/16 bg-[linear-gradient(145deg,rgba(15,23,42,0.92),rgba(15,23,42,0.76))] p-6 shadow-[0_28px_80px_rgba(2,6,23,0.44)]">
                                <div class="flex items-start justify-between gap-4">
                                    <div>
                                        <p class="text-[11px] font-bold uppercase tracking-[0.28em] text-orange-300/75">Product Loop</p>
                                        <h2 class="marketing-dark-panel__title mt-3 text-2xl font-black leading-tight text-white sm:text-3xl">
                                            A prep system that feels like guidance, not a content dump.
                                        </h2>
                                    </div>
                                    <span class="rounded-full border border-white/12 bg-white/8 px-3 py-1 text-[11px] font-bold uppercase tracking-[0.2em] text-slate-200">
                                        Live Flow
                                    </span>
                                </div>

                                <div class="mt-6 space-y-3">
                                    <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                                        <div class="flex items-start gap-4">
                                            <span class="inline-flex h-10 min-w-[2.5rem] items-center justify-center rounded-xl bg-orange-500 text-xs font-black uppercase tracking-[0.18em] text-white">01</span>
                                            <div>
                                                <p class="marketing-dark-panel__title text-base font-bold text-white">Take Diagnostic Mock</p>
                                                <p class="marketing-dark-panel__copy mt-1 text-sm leading-7 text-slate-300">Start with a 40-question baseline so the system knows where to guide you.</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                                        <div class="flex items-start gap-4">
                                            <span class="inline-flex h-10 min-w-[2.5rem] items-center justify-center rounded-xl bg-sky-500 text-xs font-black uppercase tracking-[0.18em] text-white">02</span>
                                            <div>
                                                <p class="marketing-dark-panel__title text-base font-bold text-white">Unlock Mentor Guidance</p>
                                                <p class="marketing-dark-panel__copy mt-1 text-sm leading-7 text-slate-300">Practice weak topics, recovery areas, and focused subject lanes after the diagnostic.</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                                        <div class="flex items-start gap-4">
                                            <span class="inline-flex h-10 min-w-[2.5rem] items-center justify-center rounded-xl bg-emerald-500 text-xs font-black uppercase tracking-[0.18em] text-white">03</span>
                                            <div>
                                                <p class="marketing-dark-panel__title text-base font-bold text-white">Measure in Mock Center</p>
                                                <p class="marketing-dark-panel__copy mt-1 text-sm leading-7 text-slate-300">Attempt full mocks, PYQs, subject tests, and topic tests with a clear result flow.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-6 grid gap-3 sm:grid-cols-2">
                                    <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                                        <p class="text-[11px] font-bold uppercase tracking-[0.24em] text-orange-300/80">Trial</p>
                                        <p class="marketing-dark-panel__title mt-2 text-lg font-black text-white">Guided, focused, generous</p>
                                        <p class="marketing-dark-panel__copy mt-2 text-sm leading-7 text-slate-300">A 2-day trial meant to show the real product quickly, not trap users in tiny limits.</p>
                                    </div>
                                    <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                                        <p class="text-[11px] font-bold uppercase tracking-[0.24em] text-orange-300/80">After Trial</p>
                                        <p class="marketing-dark-panel__title mt-2 text-lg font-black text-white">Clear free mode</p>
                                        <p class="marketing-dark-panel__copy mt-2 text-sm leading-7 text-slate-300">The account remains active, progress stays saved, and the user keeps a usable free path.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section id="how-it-works" class="px-4 py-20 sm:px-6 lg:px-8">
                    <div class="mx-auto max-w-6xl">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-bold uppercase tracking-[0.28em] text-orange-300">How It Works</p>
                            <h2 class="mt-4 text-4xl font-black tracking-[-0.04em] text-white sm:text-5xl">A simple loop that keeps students moving forward.</h2>
                            <p class="mt-5 text-base leading-8 text-slate-300">
                                The system is designed to reduce confusion, surface the next best action, and keep progress measurable.
                            </p>
                        </div>

                        <div class="mt-14 grid gap-6 lg:grid-cols-3">
                            <article class="rounded-[28px] border border-white/10 bg-white/5 p-6">
                                <span class="inline-flex rounded-full bg-orange-500/12 px-3 py-1 text-[11px] font-black uppercase tracking-[0.2em] text-orange-300">Step 1</span>
                                <h3 class="mt-4 text-2xl font-black text-white">Start with a real baseline</h3>
                                <p class="mt-3 text-sm leading-7 text-slate-300">
                                    New students begin with the diagnostic mock so recommendations are based on actual signal, not assumptions.
                                </p>
                            </article>
                            <article class="rounded-[28px] border border-white/10 bg-white/5 p-6">
                                <span class="inline-flex rounded-full bg-orange-500/12 px-3 py-1 text-[11px] font-black uppercase tracking-[0.2em] text-orange-300">Step 2</span>
                                <h3 class="mt-4 text-2xl font-black text-white">Practice where it matters</h3>
                                <p class="mt-3 text-sm leading-7 text-slate-300">
                                    Mentor pushes weak-topic practice, subject improvement, and recovery paths instead of random question dumping.
                                </p>
                            </article>
                            <article class="rounded-[28px] border border-white/10 bg-white/5 p-6">
                                <span class="inline-flex rounded-full bg-orange-500/12 px-3 py-1 text-[11px] font-black uppercase tracking-[0.2em] text-orange-300">Step 3</span>
                                <h3 class="mt-4 text-2xl font-black text-white">Validate under test conditions</h3>
                                <p class="mt-3 text-sm leading-7 text-slate-300">
                                    Mock Center lets students test themselves, review outcomes, and return to targeted improvement with context.
                                </p>
                            </article>
                        </div>
                    </div>
                </section>

                <section id="features" class="border-y border-white/6 bg-slate-950/45 px-4 py-20 sm:px-6 lg:px-8">
                    <div class="mx-auto max-w-6xl">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-bold uppercase tracking-[0.28em] text-orange-300">What Students Get</p>
                            <h2 class="mt-4 text-4xl font-black tracking-[-0.04em] text-white sm:text-5xl">Everything needed for a structured prep flow.</h2>
                        </div>

                        <div class="mt-14 grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                            <article class="rounded-[28px] border border-white/10 bg-white/5 p-6 transition duration-200 hover:-translate-y-1 hover:border-orange-400/30">
                                <p class="text-[11px] font-black uppercase tracking-[0.24em] text-orange-300/80">Home</p>
                                <h3 class="mt-3 text-xl font-black text-white">One clear next action</h3>
                                <p class="mt-3 text-sm leading-7 text-slate-300">The home page acts like a decision page so students always know what to do now.</p>
                            </article>
                            <article class="rounded-[28px] border border-white/10 bg-white/5 p-6 transition duration-200 hover:-translate-y-1 hover:border-orange-400/30">
                                <p class="text-[11px] font-black uppercase tracking-[0.24em] text-orange-300/80">Mentor</p>
                                <h3 class="mt-3 text-xl font-black text-white">Weak-topic guidance</h3>
                                <p class="mt-3 text-sm leading-7 text-slate-300">Recommended practice, recovery packs, and subject-level improvement stay organized and actionable.</p>
                            </article>
                            <article class="rounded-[28px] border border-white/10 bg-white/5 p-6 transition duration-200 hover:-translate-y-1 hover:border-orange-400/30">
                                <p class="text-[11px] font-black uppercase tracking-[0.24em] text-orange-300/80">Mock Center</p>
                                <h3 class="mt-3 text-xl font-black text-white">Four mock formats</h3>
                                <p class="mt-3 text-sm leading-7 text-slate-300">Full mocks, PYQs, subject tests, and topic tests live in one clean library and result flow.</p>
                            </article>
                            <article class="rounded-[28px] border border-white/10 bg-white/5 p-6 transition duration-200 hover:-translate-y-1 hover:border-orange-400/30">
                                <p class="text-[11px] font-black uppercase tracking-[0.24em] text-orange-300/80">Progress</p>
                                <h3 class="mt-3 text-xl font-black text-white">Readiness with context</h3>
                                <p class="mt-3 text-sm leading-7 text-slate-300">Accuracy, streaks, mock averages, and readiness help students understand what needs work.</p>
                            </article>
                            <article class="rounded-[28px] border border-white/10 bg-white/5 p-6 transition duration-200 hover:-translate-y-1 hover:border-orange-400/30">
                                <p class="text-[11px] font-black uppercase tracking-[0.24em] text-orange-300/80">Lifecycle</p>
                                <h3 class="mt-3 text-xl font-black text-white">Trial to free mode</h3>
                                <p class="mt-3 text-sm leading-7 text-slate-300">When trial ends, the account stays active and the user moves into a clear free-mode experience.</p>
                            </article>
                            <article class="rounded-[28px] border border-white/10 bg-white/5 p-6 transition duration-200 hover:-translate-y-1 hover:border-orange-400/30">
                                <p class="text-[11px] font-black uppercase tracking-[0.24em] text-orange-300/80">Platform</p>
                                <h3 class="mt-3 text-xl font-black text-white">Web and Android flow</h3>
                                <p class="mt-3 text-sm leading-7 text-slate-300">The same core product logic carries across website and Android for a consistent student experience.</p>
                            </article>
                        </div>
                    </div>
                </section>

                <section id="plans" class="px-4 py-20 sm:px-6 lg:px-8">
                    <div class="mx-auto max-w-6xl">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-bold uppercase tracking-[0.28em] text-orange-300">Plans And Flow</p>
                            <h2 class="mt-4 text-4xl font-black tracking-[-0.04em] text-white sm:text-5xl">The product keeps working at every stage.</h2>
                        </div>

                        <div class="mt-14 grid gap-6 lg:grid-cols-3">
                            <article class="rounded-[30px] border border-white/10 bg-white/5 p-7">
                                <p class="text-[11px] font-black uppercase tracking-[0.24em] text-orange-300/80">Trial</p>
                                <h3 class="mt-3 text-3xl font-black text-white">2 Days</h3>
                                <p class="mt-2 text-sm text-slate-300">Guided entry into the real product.</p>
                                <ul class="mt-6 space-y-3 text-sm leading-7 text-slate-200">
                                    <li>40-question diagnostic first</li>
                                    <li>Mentor unlocks after diagnostic</li>
                                    <li>2 full mocks and 2 PYQs</li>
                                    <li>3 subject tests and 6 topic tests</li>
                                    <li>Max 3 subject or topic tests from one subject</li>
                                </ul>
                                <a href="{{ route('register') }}" class="mt-8 inline-flex w-full items-center justify-center rounded-2xl bg-orange-500 px-6 py-3 text-sm font-bold text-white transition hover:bg-orange-400">
                                    Start Trial
                                </a>
                            </article>

                            <article class="rounded-[30px] border border-orange-400/30 bg-[linear-gradient(180deg,rgba(249,115,22,0.14),rgba(255,255,255,0.05))] p-7 shadow-[0_20px_48px_rgba(249,115,22,0.12)]">
                                <p class="text-[11px] font-black uppercase tracking-[0.24em] text-orange-200">Free Mode</p>
                                <h3 class="mt-3 text-3xl font-black text-white">After Trial</h3>
                                <p class="mt-2 text-sm text-slate-200">A reduced but usable flow, not a dead end.</p>
                                <ul class="mt-6 space-y-3 text-sm leading-7 text-slate-100">
                                    <li>Account and history stay safe</li>
                                    <li>10 daily practice questions</li>
                                    <li>1 weekly full mock</li>
                                    <li>Clear upgrade path back to premium</li>
                                    <li>Mentor stays locked until upgrade</li>
                                </ul>
                                <a href="{{ route('register') }}" class="mt-8 inline-flex w-full items-center justify-center rounded-2xl border border-white/15 bg-white/10 px-6 py-3 text-sm font-bold text-white transition hover:bg-white/15">
                                    Get Started
                                </a>
                            </article>

                            <article class="rounded-[30px] border border-white/10 bg-white/5 p-7">
                                <p class="text-[11px] font-black uppercase tracking-[0.24em] text-orange-300/80">Premium</p>
                                <h3 class="mt-3 text-3xl font-black text-white">Full Product Access</h3>
                                <p class="mt-2 text-sm text-slate-300">For students who want the full improvement engine.</p>
                                <ul class="mt-6 space-y-3 text-sm leading-7 text-slate-200">
                                    <li>Mentor guidance across subjects</li>
                                    <li>Expanded mock and practice access</li>
                                    <li>Deeper improvement workflow</li>
                                    <li>Continuous long-term prep path</li>
                                    <li>Designed for consistent exam preparation</li>
                                </ul>
                                <a href="{{ route('login') }}" class="mt-8 inline-flex w-full items-center justify-center rounded-2xl border border-white/15 bg-white/10 px-6 py-3 text-sm font-bold text-white transition hover:bg-white/15">
                                    Login To Upgrade
                                </a>
                            </article>
                        </div>
                    </div>
                </section>

                <section class="border-y border-white/6 bg-slate-950/45 px-4 py-20 sm:px-6 lg:px-8">
                    <div class="mx-auto max-w-6xl">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-bold uppercase tracking-[0.28em] text-orange-300">Why This Flow Works</p>
                            <h2 class="mt-4 text-4xl font-black tracking-[-0.04em] text-white sm:text-5xl">Built to reduce wasted effort.</h2>
                        </div>

                        <div class="mt-14 grid gap-6 md:grid-cols-3">
                            <article class="rounded-[28px] border border-white/10 bg-white/5 p-6">
                                <p class="text-3xl font-black text-orange-300">01</p>
                                <h3 class="mt-4 text-2xl font-black text-white">Less confusion</h3>
                                <p class="mt-3 text-sm leading-7 text-slate-300">Students are not dropped into a blank product with too many choices and no signal.</p>
                            </article>
                            <article class="rounded-[28px] border border-white/10 bg-white/5 p-6">
                                <p class="text-3xl font-black text-orange-300">02</p>
                                <h3 class="mt-4 text-2xl font-black text-white">More targeted work</h3>
                                <p class="mt-3 text-sm leading-7 text-slate-300">Practice is driven by baseline performance, weak topics, and mock outcomes instead of random volume.</p>
                            </article>
                            <article class="rounded-[28px] border border-white/10 bg-white/5 p-6">
                                <p class="text-3xl font-black text-orange-300">03</p>
                                <h3 class="mt-4 text-2xl font-black text-white">Smoother conversion path</h3>
                                <p class="mt-3 text-sm leading-7 text-slate-300">Trial, free mode, and premium each have a clear purpose instead of feeling like disconnected product states.</p>
                            </article>
                        </div>
                    </div>
                </section>

                <section class="px-4 py-20 sm:px-6 lg:px-8">
                    <div class="marketing-dark-panel mx-auto max-w-5xl rounded-[32px] border border-orange-400/18 bg-[linear-gradient(145deg,rgba(15,23,42,0.92),rgba(15,23,42,0.78))] p-8 text-center shadow-[0_30px_80px_rgba(2,6,23,0.42)] sm:p-10">
                        <p class="text-sm font-bold uppercase tracking-[0.28em] text-orange-300">Ready To Begin</p>
                        <h2 class="marketing-dark-panel__title mt-4 text-4xl font-black tracking-[-0.04em] text-white sm:text-5xl">
                            Take the baseline and let the product tell you what to do next.
                        </h2>
                        <p class="marketing-dark-panel__copy mx-auto mt-5 max-w-2xl text-base leading-8 text-slate-300">
                            Vertex Exam is built for students who want structure, not just more content.
                        </p>
                        <div class="mt-8 flex flex-col justify-center gap-4 sm:flex-row">
                            <a href="{{ route('register') }}" class="rounded-2xl bg-orange-500 px-8 py-4 text-center text-base font-bold text-white shadow-[0_16px_40px_rgba(249,115,22,0.28)] transition hover:bg-orange-400">
                                Create Account
                            </a>
                            <a href="{{ route('login') }}" class="marketing-dark-panel__outline rounded-2xl border border-white/12 bg-white/5 px-8 py-4 text-center text-base font-bold text-white transition hover:bg-white/10">
                                Login
                            </a>
                        </div>
                    </div>
                </section>
            </main>

            <footer class="border-t border-white/10 bg-slate-950/60 px-4 py-10 sm:px-6 lg:px-8">
                <div class="mx-auto flex max-w-7xl flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-sm font-bold text-white">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</p>
                        <p class="mt-1 text-xs uppercase tracking-[0.22em] text-slate-400">{{ data_get($platformBranding ?? [], 'website_tagline', 'AI Guided Exam Preparation') }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-4 text-sm text-slate-300">
                        <a href="#how-it-works" class="transition hover:text-white">How It Works</a>
                        <a href="#features" class="transition hover:text-white">Features</a>
                        <a href="#plans" class="transition hover:text-white">Plans</a>
                        <a href="{{ route('login') }}" class="transition hover:text-white">Login</a>
                        <a href="{{ route('register') }}" class="transition hover:text-white">Start Trial</a>
                    </div>
                </div>
            </footer>
        </div>
    </body>
</html>
