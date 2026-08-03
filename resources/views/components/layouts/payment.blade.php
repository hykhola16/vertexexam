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
        @vite(['resources/css/app.css', 'resources/js/public-shell.js'])
    </head>
    <body class="student-shell student-body {{ request()->routeIs('billing.plans') ? 'billing-upgrade-body' : '' }}">
        @php($isMinimalPaymentPage = request()->routeIs('billing.plans'))
        <div class="mx-auto min-h-screen {{ $isMinimalPaymentPage ? 'max-w-[1040px] px-[14px] py-[14px] lg:px-8 lg:py-8' : 'max-w-6xl px-4 py-6 lg:px-6' }}">
            @unless ($isMinimalPaymentPage)
                <div class="payment-shell-header rounded-[36px] p-5 backdrop-blur-xl">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex items-center gap-3">
                            @if (data_get($platformBranding ?? [], 'website_logo_url'))
                                <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="h-12 w-12 rounded-2xl bg-white object-contain p-1" width="48" height="48" decoding="async">
                            @else
                                <div class="brand-orb h-12 w-12 text-base font-bold">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</div>
                            @endif
                            <div>
                                <p class="payment-shell-kicker text-xs">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</p>
                                <h1 class="mt-1 text-2xl font-semibold text-white">{{ $heading ?? 'Website Checkout' }}</h1>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-3">
                            @auth
                                <a href="{{ route('student.app') }}" class="secondary-cta">Open Student App</a>
                                @unless(!empty($androidSafeMode))
                                    <a href="{{ route('billing.plans') }}" class="secondary-cta">Upgrade Plans</a>
                                @endunless
                            @else
                                <a href="{{ url('/') }}" class="secondary-cta">Back Home</a>
                            @endauth
                        </div>
                    </div>
                </div>
            @endunless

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

            <main class="{{ $isMinimalPaymentPage ? 'mt-0' : 'mt-6' }}">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
