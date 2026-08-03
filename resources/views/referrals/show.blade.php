@php
    $brandName = data_get($platformBranding ?? [], 'website_name', 'Vertex Exam');
    $brandTitle = data_get($platformBranding ?? [], 'website_title', 'Vertex Exam | AI Guided Exam Prep');
    $logoUrl = data_get($platformBranding ?? [], 'website_logo_url');
    $posterUrl = $posterUrl ?? asset('images/referrals/refer-and-earn-poster.webp');
    $registerUrl = $registerUrl ?? route('register', ['ref' => $referralCode]);
    $pageTitle = "Refer & Earn | {$brandName}";
    $pageDescription = "{$referrer->name} invited you to join {$brandName}. Use referral code {$referralCode} to get started and unlock rewards.";
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $pageTitle }}</title>
        <meta name="description" content="{{ $pageDescription }}">
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ $pageTitle }}">
        <meta property="og:description" content="{{ $pageDescription }}">
        <meta property="og:image" content="{{ $posterUrl }}">
        <meta property="og:url" content="{{ request()->fullUrl() }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $pageTitle }}">
        <meta name="twitter:description" content="{{ $pageDescription }}">
        <meta name="twitter:image" content="{{ $posterUrl }}">
        @if (data_get($platformBranding ?? [], 'favicon_url'))
            <link rel="icon" type="image/png" href="{{ data_get($platformBranding, 'favicon_url') }}">
        @endif
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/public-shell.js'])
    </head>
    <body class="min-h-screen bg-[radial-gradient(circle_at_top,_rgba(109,40,217,0.22),_transparent_30%),linear-gradient(180deg,#0f172a_0%,#111827_100%)] text-slate-50">
        <main class="mx-auto flex min-h-screen w-full max-w-6xl flex-col justify-center gap-8 px-4 py-8 lg:flex-row lg:items-center lg:px-8">
            <section class="w-full max-w-xl rounded-[32px] border border-white/10 bg-white/5 p-5 shadow-[0_30px_90px_rgba(15,23,42,0.45)] backdrop-blur-xl lg:p-6">
                <img src="{{ $posterUrl }}" alt="Refer and earn poster" class="w-full rounded-[24px] border border-white/10 object-cover shadow-2xl" width="1024" height="1536" decoding="async">
            </section>

            <section class="w-full max-w-xl rounded-[32px] border border-white/10 bg-white/6 p-6 shadow-[0_30px_90px_rgba(15,23,42,0.45)] backdrop-blur-xl lg:p-8">
                <div class="flex items-center gap-3">
                    @if ($logoUrl)
                        <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" class="h-12 w-12 rounded-2xl bg-white object-contain p-1" width="48" height="48" decoding="async">
                    @else
                        <span class="grid h-12 w-12 place-items-center rounded-2xl bg-white/10 text-lg font-black text-white">{{ strtoupper(substr($brandName, 0, 1)) }}</span>
                    @endif
                    <div>
                        <p class="text-xs font-black uppercase tracking-[0.24em] text-violet-200">Vertex Referral</p>
                        <h1 class="text-xl font-black text-white sm:text-2xl">{{ $referrer->name }} invited you to {{ $brandName }}</h1>
                    </div>
                </div>

                <p class="mt-5 text-sm leading-7 text-slate-200 sm:text-base">
                    Join with referral code <span class="rounded-full bg-white/10 px-3 py-1 font-black tracking-[0.2em] text-white">{{ $referralCode }}</span>
                    and start your prep flow with AI-guided support, smart mocks, and a cleaner improvement system.
                </p>

                <div class="mt-6 grid gap-4 sm:grid-cols-2">
                    <div class="rounded-[24px] border border-violet-300/20 bg-violet-400/10 p-4">
                        <p class="text-[11px] font-black uppercase tracking-[0.18em] text-violet-200">Reward 1</p>
                        <h2 class="mt-2 text-2xl font-black text-white">2 AI Coins</h2>
                        <p class="mt-2 text-sm leading-6 text-slate-200">Credited to the referrer when you register with their code.</p>
                    </div>
                    <div class="rounded-[24px] border border-sky-300/20 bg-sky-400/10 p-4">
                        <p class="text-[11px] font-black uppercase tracking-[0.18em] text-sky-200">Reward 2</p>
                        <h2 class="mt-2 text-2xl font-black text-white">7 Premium Days</h2>
                        <p class="mt-2 text-sm leading-6 text-slate-200">Added to the referrer when you later buy premium.</p>
                    </div>
                </div>

                <div class="mt-6 rounded-[24px] border border-white/10 bg-slate-950/30 p-4">
                    <p class="text-[11px] font-black uppercase tracking-[0.18em] text-slate-300">How To Join</p>
                    <ol class="mt-3 space-y-2 text-sm leading-6 text-slate-200">
                        <li>1. Tap the button below to open registration.</li>
                        <li>2. The referral code is already prefilled for you.</li>
                        <li>3. Complete signup and start practicing.</li>
                    </ol>
                </div>

                <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ $registerUrl }}" class="inline-flex min-h-[54px] flex-1 items-center justify-center rounded-2xl bg-[linear-gradient(135deg,#7c3aed,#2563eb)] px-6 text-sm font-black text-white shadow-[0_18px_40px_rgba(37,99,235,0.28)] transition hover:-translate-y-0.5">
                        Register With This Code
                    </a>
                    <a href="{{ route('login') }}" class="inline-flex min-h-[54px] items-center justify-center rounded-2xl border border-white/15 bg-white/8 px-6 text-sm font-bold text-white transition hover:bg-white/12">
                        Already have an account?
                    </a>
                </div>
            </section>
        </main>
    </body>
</html>
