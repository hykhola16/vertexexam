<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ data_get($platformBranding ?? [], 'website_title', config('app.name', 'Vertex Exam')) }}</title>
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
    <body class="marketing-shell student-body">
        <div class="mx-auto flex min-h-screen max-w-6xl flex-col px-4 py-6 lg:flex-row lg:items-center lg:gap-8">
            <section class="mb-6 flex-1 rounded-[40px] border border-white/8 bg-slate-950/55 p-8 shadow-2xl shadow-black/25 backdrop-blur-xl lg:mb-0 lg:p-12">
                <div class="flex items-center gap-3">
                    @if (data_get($platformBranding ?? [], 'website_logo_url'))
                        <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="h-12 w-12 rounded-2xl object-cover">
                    @else
                        <div class="brand-orb h-12 w-12 text-base font-bold">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</div>
                    @endif
                    <p class="text-xs uppercase tracking-[0.35em] text-orange-300/70">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</p>
                </div>
                <h1 class="mt-4 max-w-xl text-4xl font-semibold leading-tight text-white lg:text-5xl">Premium exam prep with a guided AI study engine.</h1>
                <p class="mt-4 max-w-xl text-base leading-8 text-slate-300">Structured practice, full mock intelligence, revision automation, readiness scoring, viral referrals, and plan-based access built for competitive exam momentum.</p>

                <div class="mt-8 grid gap-4 md:grid-cols-2">
                    <div class="rounded-[28px] border border-orange-400/15 bg-orange-500/10 p-5">
                        <p class="text-sm font-semibold text-white">2-day premium-feeling trial</p>
                        <p class="mt-2 text-sm text-slate-300">Hard-only practice, daily mock access, AI-led study targets and premium-style analytics from day one.</p>
                    </div>
                    <div class="rounded-[28px] border border-emerald-400/15 bg-emerald-500/10 p-5">
                        <p class="text-sm font-semibold text-white">Referral reward loop</p>
                        <p class="mt-2 text-sm text-slate-300">Each signup gives AI coins. Premium conversion adds bonus days to the referrer.</p>
                    </div>
                </div>
            </section>

            <section class="w-full lg:max-w-md">
                <div class="glass-panel rounded-[36px] p-6 lg:p-8">
                    {{ $slot }}
                </div>
            </section>
        </div>
    </body>
</html>
