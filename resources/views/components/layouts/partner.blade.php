<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ? $title.' | '.data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') : data_get($platformBranding ?? [], 'website_name', 'Vertex Exam').' Partner' }}</title>
        @if (data_get($platformBranding ?? [], 'favicon_url'))
            <link rel="icon" type="image/png" href="{{ data_get($platformBranding, 'favicon_url') }}">
        @endif
        @include('partials.theme-script')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/public-shell.js'])
    </head>
    <body class="partner-shell">
        <div class="partner-shell__frame">
            <header class="partner-shell__header">
                <a href="{{ route('partner.landing') }}" class="partner-shell__brand">
                    @if (data_get($platformBranding ?? [], 'website_logo_url'))
                        <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="partner-shell__brand-mark" width="48" height="48" decoding="async">
                    @else
                        <span class="partner-shell__brand-mark">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</span>
                    @endif
                    <span class="partner-shell__brand-copy">
                        <strong>{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</strong>
                        <small>Partner Program</small>
                    </span>
                </a>
                <div class="partner-shell__header-actions">
                    <button type="button" data-theme-toggle class="admin-header-action admin-header-action--soft">
                        <span class="admin-header-action__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="M12 3.75V2m0 20v-1.75M5.81 5.81 4.57 4.57m14.86 14.86-1.24-1.24M3.75 12H2m20 0h-1.75M5.81 18.19l-1.24 1.24m14.86-14.86-1.24 1.24M12 16.25A4.25 4.25 0 1 0 12 7.75a4.25 4.25 0 0 0 0 8.5Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                        <span data-theme-toggle-state>Light</span>
                    </button>
                    <a href="{{ route('partner.login') }}" class="secondary-cta">Partner Login</a>
                </div>
            </header>

            @if (session('status'))
                <div class="partner-shell__notice">{{ session('status') }}</div>
            @endif

            {{ $slot }}
        </div>
    </body>
</html>
