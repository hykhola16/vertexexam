<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ? $title.' | '.data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') : data_get($platformBranding ?? [], 'website_name', 'Vertex Exam').' Partner Admin' }}</title>
        @if (data_get($platformBranding ?? [], 'favicon_url'))
            <link rel="icon" type="image/png" href="{{ data_get($platformBranding, 'favicon_url') }}">
        @endif
        @include('partials.theme-script')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/partner-admin.js'])
        @php
            $partnerAdminNav = [
                ['label' => 'Dashboard', 'route' => 'partner.admin.dashboard'],
                ['label' => 'Applications', 'route' => 'partner.admin.applications'],
                ['label' => 'Partners', 'route' => 'partner.admin.partners'],
                ['label' => 'Commissions', 'route' => 'partner.admin.commissions'],
                ['label' => 'Payouts', 'route' => 'partner.admin.payouts'],
                ['label' => 'Settings', 'route' => 'partner.admin.settings'],
                ['label' => 'Agreements', 'route' => 'partner.admin.agreements'],
                ['label' => 'Fraud', 'route' => 'partner.admin.fraud'],
            ];
        @endphp
    </head>
    <body class="partner-admin-shell">
        <div class="partner-admin-shell__frame">
            <aside class="partner-admin-shell__sidebar">
                <div class="partner-admin-shell__brand">
                    @if (data_get($platformBranding ?? [], 'website_logo_url'))
                        <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="partner-admin-shell__mark" width="40" height="40" decoding="async">
                    @else
                        <span class="partner-admin-shell__mark">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</span>
                    @endif
                    <div>
                        <p class="partner-admin-shell__eyebrow">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</p>
                        <p class="partner-admin-shell__title">Partner Admin</p>
                    </div>
                </div>

                <nav class="partner-admin-shell__nav">
                    @foreach ($partnerAdminNav as $item)
                        <a href="{{ route($item['route']) }}" class="partner-admin-shell__nav-link {{ request()->routeIs($item['route']) ? 'partner-admin-shell__nav-link--active' : '' }}">
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </nav>

                <div class="partner-admin-shell__foot">
                    <p class="partner-admin-shell__foot-label">Authenticated as</p>
                    <strong>{{ request()->user()?->name ?? 'Administrator' }}</strong>
                </div>
            </aside>

            <main class="partner-admin-shell__main">
                <header class="partner-admin-shell__header">
                    <div>
                        <p class="partner-admin-shell__header-eyebrow">{{ $eyebrow ?? 'Partner Admin' }}</p>
                        <h1 class="partner-admin-shell__header-title">{{ $heading ?? 'Dashboard' }}</h1>
                        @if (!empty($subheading))
                            <p class="partner-admin-shell__header-subtitle">{{ $subheading }}</p>
                        @endif
                    </div>
                    <div class="partner-admin-shell__header-actions">
                        <button type="button" data-theme-toggle class="admin-header-action admin-header-action--soft">
                            <span class="admin-header-action__icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M12 3.75V2m0 20v-1.75M5.81 5.81 4.57 4.57m14.86 14.86-1.24-1.24M3.75 12H2m20 0h-1.75M5.81 18.19l-1.24 1.24m14.86-14.86-1.24 1.24M12 16.25A4.25 4.25 0 1 0 12 7.75a4.25 4.25 0 0 0 0 8.5Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </span>
                            <span data-theme-toggle-state>Light</span>
                        </button>
                        <a href="{{ route('student.app') }}" class="secondary-cta">Open Student App</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="primary-cta admin-header-action admin-header-action--logout">Logout</button>
                        </form>
                    </div>
                </header>

                @if (session('status'))
                    <div class="partner-admin-shell__notice">{{ session('status') }}</div>
                @endif

                {{ $slot }}
            </main>
        </div>
    </body>
</html>
