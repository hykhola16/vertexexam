<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Vertex Exam</title>
        <script>
            (() => {
                const savedTheme = localStorage.getItem('theme') || 'light';
                document.documentElement.setAttribute('data-theme', savedTheme);
            })();
        </script>
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="student-body">
        <div class="mx-auto max-w-6xl px-4 py-6 lg:px-6">
            <header class="glass-panel rounded-[36px] px-6 py-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex items-center gap-4">
                        <div class="brand-orb h-14 w-14">V</div>
                        <div>
                            <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">Vertex Exam</p>
                            <h1 class="mt-1 text-2xl font-semibold text-white">AI-first exam prep, built for serious aspirants.</h1>
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <a href="{{ route('login') }}" class="secondary-cta">Login</a>
                        <a href="{{ route('register') }}" class="primary-cta">Start Trial</a>
                    </div>
                </div>
            </header>

            <main class="mt-6 grid gap-6 lg:grid-cols-[1.15fr,0.85fr]">
                <section class="hero-card rounded-[40px] px-7 py-8">
                    <p class="text-xs uppercase tracking-[0.3em] text-orange-200/70">Premium mobile-first system</p>
                    <h2 class="mt-4 max-w-2xl text-4xl font-semibold leading-tight text-white lg:text-5xl">Feel the next study action, don’t waste energy figuring it out.</h2>
                    <p class="mt-4 max-w-2xl text-base leading-8 text-slate-200/85">Vertex Exam combines hard-question trial logic, AI guidance, revision automation, readiness analytics, mock review intelligence, referrals, posters and a web-to-mobile shared backend stack.</p>

                    <div class="mt-8 grid gap-4 md:grid-cols-3">
                        <div class="rounded-[28px] border border-white/8 bg-slate-950/40 p-5">
                            <p class="text-lg font-semibold text-white">6 polished student pages</p>
                            <p class="mt-2 text-sm text-slate-300">Home, Practice, Mock, Revision, Progress and Profile in one app-like shell.</p>
                        </div>
                        <div class="rounded-[28px] border border-white/8 bg-slate-950/40 p-5">
                            <p class="text-lg font-semibold text-white">Low-cost AI architecture</p>
                            <p class="mt-2 text-sm text-slate-300">Rules drive readiness and recommendations. AI focuses on explanations and mentor depth.</p>
                        </div>
                        <div class="rounded-[28px] border border-white/8 bg-slate-950/40 p-5">
                            <p class="text-lg font-semibold text-white">Admin + mobile parity</p>
                            <p class="mt-2 text-sm text-slate-300">Blade admin console, React student shell and Expo app structure share the same business logic.</p>
                        </div>
                    </div>
                </section>

                <aside class="space-y-6">
                    <section class="glass-panel rounded-[34px] p-6">
                        <p class="text-xs uppercase tracking-[0.28em] text-orange-300/70">Demo credentials</p>
                        <div class="mt-5 space-y-4 text-sm">
                            <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                                <p class="font-semibold text-white">Admin</p>
                                <p class="mt-1 text-slate-300">admin@vertexexam.ai</p>
                            </div>
                            <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                                <p class="font-semibold text-white">Premium student</p>
                                <p class="mt-1 text-slate-300">premium@vertexexam.ai</p>
                            </div>
                            <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                                <p class="font-semibold text-white">Trial student</p>
                                <p class="mt-1 text-slate-300">trial@vertexexam.ai</p>
                            </div>
                            <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                                <p class="font-semibold text-white">Free student</p>
                                <p class="mt-1 text-slate-300">free@vertexexam.ai</p>
                            </div>
                            <p class="text-slate-300">Password for all accounts: <span class="text-orange-200">password</span></p>
                        </div>
                    </section>

                    <section class="campaign-banner">
                        <p class="text-xs uppercase tracking-[0.28em] text-orange-200/70">Growth loop</p>
                        <h3 class="mt-3 text-2xl font-semibold text-white">Referral rewards + shareable posters built in.</h3>
                        <p class="mt-3 text-sm leading-7 text-slate-200/80">Every successful referral grants AI coins, premium conversions add extra days, and mock/streak/readiness posters keep the viral engine active.</p>
                    </section>
                </aside>
            </main>
        </div>
    </body>
</html>
