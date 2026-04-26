<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ? $title.' | '.data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') : data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</title>
        @if (data_get($platformBranding ?? [], 'favicon_url'))
            <link rel="icon" type="image/png" href="{{ data_get($platformBranding, 'favicon_url') }}">
        @endif
        @include('partials.theme-script')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="student-body">
        <div class="mx-auto min-h-screen max-w-6xl px-4 py-6 lg:px-6">
            <div class="rounded-[36px] border border-white/8 bg-slate-950/65 p-5 shadow-2xl shadow-black/25 backdrop-blur-xl">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex items-center gap-3">
                        @if (data_get($platformBranding ?? [], 'website_logo_url'))
                            <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="h-12 w-12 rounded-2xl object-cover">
                        @else
                            <div class="brand-orb h-12 w-12 text-base font-bold">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</div>
                        @endif
                        <div>
                            <p class="text-xs uppercase tracking-[0.32em] text-orange-300/70">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</p>
                            <h1 class="mt-1 text-2xl font-semibold text-white">{{ $heading ?? 'Website Checkout' }}</h1>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <a href="{{ route('student.app') }}" class="secondary-cta">Open Student App</a>
                        <a href="{{ route('billing.plans') }}" class="secondary-cta">Upgrade Plans</a>
                    </div>
                </div>
            </div>

            @if (session('status'))
                <div class="mt-5 rounded-2xl border border-emerald-400/25 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-100">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="mt-5 rounded-2xl border border-rose-400/25 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">
                    {{ $errors->first() }}
                </div>
            @endif

            <main class="mt-6">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
