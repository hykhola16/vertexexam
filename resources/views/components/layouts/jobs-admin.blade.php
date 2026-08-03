<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ? $title.' | '.data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') : data_get($platformBranding ?? [], 'website_name', 'Vertex Exam').' Jobs Admin' }}</title>
        @if (data_get($platformBranding ?? [], 'favicon_url'))
            <link rel="icon" type="image/png" href="{{ data_get($platformBranding, 'favicon_url') }}">
        @endif
        @include('partials.theme-script')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/jobs-admin.js'])
        @php
            $activeSection = (string) request()->query('section', '');
            if ($activeSection === '') {
                $activeSection = match (true) {
                    request()->routeIs('jobs.admin.job-posts.*') => 'job-posts',
                    request()->routeIs('jobs.admin.categories.*') => 'categories',
                    request()->routeIs('jobs.admin.organizations.*') => 'organizations',
                    request()->routeIs('jobs.admin.locations.*') => 'locations',
                    request()->routeIs('jobs.admin.job-types.*') => 'job-types',
                    request()->routeIs('jobs.admin.results.index') => 'results',
                    request()->routeIs('jobs.admin.admit-cards.index') => 'admit-cards',
                    request()->routeIs('jobs.admin.answer-keys.index') => 'answer-keys',
                    request()->routeIs('jobs.admin.featured-updates.index') => 'featured-updates',
                    request()->routeIs('jobs.admin.seo-slugs.index') => 'seo-slugs',
                    request()->routeIs('jobs.admin.settings.index') => 'settings',
                    request()->routeIs('jobs.admin.system-health.index') => 'system-health',
                    request()->routeIs('jobs.admin.notifications.analytics') => 'notifications-analytics',
                    request()->routeIs('jobs.admin.notifications.analytics.campaigns') => 'notifications-analytics',
                    request()->routeIs('jobs.admin.notifications.analytics.deliveries') => 'notifications-deliveries',
                    request()->routeIs('jobs.admin.notifications.analytics.retries') => 'notifications-retries',
                    request()->routeIs('jobs.admin.notifications.analytics.devices') => 'notifications-devices',
                    request()->routeIs('jobs.admin.notifications.analytics.preferences') => 'notifications-preferences',
                    request()->routeIs('jobs.admin.notifications.analytics.providers') => 'notifications-providers',
                    request()->routeIs('jobs.admin.notifications.analytics.alerts') => 'notifications-alerts',
                    request()->routeIs('jobs.admin.notifications*') => 'notifications',
                    request()->routeIs('jobs.admin.create'),
                    request()->routeIs('jobs.admin.store'),
                    request()->routeIs('jobs.admin.edit'),
                    request()->routeIs('jobs.admin.update') => 'job-posts',
                    default => 'dashboard',
                };
            }
            $navIcons = [
                'dashboard' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h7v7H4Zm9 0h7v5h-7ZM4 13h5v7H4Zm7 0h9v7h-9Z" fill="currentColor"/></svg>',
                'job-posts' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h10v3h3v15H4V6h3Zm8 2H9v1h6Zm-7 6h8v2H8Zm0 4h8v2H8Z" fill="currentColor"/></svg>',
                'categories' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h7v7H4Zm9 0h7v7h-7ZM4 13h7v7H4Zm9 0h7v7h-7Z" fill="currentColor"/></svg>',
                'organizations' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 21V7l6-4 6 4v14h-4v-5h-4v5Zm3-10h2V9H9Zm4 0h2V9h-2Z" fill="currentColor"/></svg>',
                'locations' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s7-5.15 7-11a7 7 0 1 0-14 0c0 5.85 7 11 7 11Zm0-8.5A2.5 2.5 0 1 1 12 7a2.5 2.5 0 0 1 0 5.5Z" fill="currentColor"/></svg>',
                'job-types' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h10v3h4v14H3V6h4Zm8 2H9v1h6Zm-8 6h10v2H7Zm0 4h7v2H7Z" fill="currentColor"/></svg>',
                'results' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h10v2h3v5a5 5 0 0 1-4 4.9V17h2v2H6v-2h2v-2.1A5 5 0 0 1 4 10V5h3Zm-1 4v3a3 3 0 0 0 2 2.82V7Zm12 0v5.82A3 3 0 0 0 20 10V7Z" fill="currentColor"/></svg>',
                'admit-cards' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4Zm3 3v2h10V8Zm0 4v4h10v-4Zm2 1h2v2H9Zm4 0h2v2h-2Z" fill="currentColor"/></svg>',
                'answer-keys' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3a7 7 0 1 0 4.95 11.95L22 18v3h-3v-2h-2v-2h-2.05A7 7 0 0 0 14 3Zm0 4a3 3 0 1 1 0 6 3 3 0 0 1 0-6Z" fill="currentColor"/></svg>',
                'featured-updates' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 2.2 4.46 4.92.72-3.56 3.47.84 4.9L12 14.77l-4.4 2.31.84-4.9L4.88 8.2l4.92-.72Z" fill="currentColor"/></svg>',
                'notifications' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22a2.5 2.5 0 0 0 2.45-2h-4.9A2.5 2.5 0 0 0 12 22Zm7-6V11a7 7 0 1 0-14 0v5L3 18v1h18v-1Z" fill="currentColor"/></svg>',
                'notifications-analytics' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19h16v2H4Zm1-3h3V8H5Zm5 0h3V4h-3Zm5 0h3v-6h-3Z" fill="currentColor"/></svg>',
                'notifications-deliveries' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h18v10H3Zm4 2v6h10V9Zm12 0h2v6h-2Z" fill="currentColor"/></svg>',
                'notifications-retries' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17.65 6.35A7.95 7.95 0 0 0 12 4V1L7 6l5 5V7a5 5 0 1 1-5 5H5a7 7 0 1 0 12.65-5.65Z" fill="currentColor"/></svg>',
                'notifications-devices' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Zm5 17a1.25 1.25 0 1 0 0-2.5A1.25 1.25 0 0 0 12 19Z" fill="currentColor"/></svg>',
                'notifications-preferences' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21 3 16V8l9-5 9 5v8Zm0-2.3 7-3.89V9.3L12 13.2 5 9.3v5.51Z" fill="currentColor"/></svg>',
                'notifications-providers' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2Zm1 5v5.17l3.59 3.58L15.17 17 11 12.83V7Z" fill="currentColor"/></svg>',
                'notifications-alerts' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 1 21h22Zm1 15h-2v-2h2Zm0-4h-2v-4h2Z" fill="currentColor"/></svg>',
                'seo-slugs' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.07 0l2.12-2.12a5 5 0 0 0-7.07-7.07L10 5.93m4 5.14a5 5 0 0 0-7.07 0L4.8 13.2a5 5 0 1 0 7.07 7.07L14 18.14" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
                'settings' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m19.14 12.94.04-.94-.04-.94 2.03-1.58a.5.5 0 0 0 .12-.65l-1.92-3.32a.5.5 0 0 0-.61-.22l-2.39.96a7.35 7.35 0 0 0-1.63-.94L14.5 2.8a.5.5 0 0 0-.49-.4h-4a.5.5 0 0 0-.49.4l-.36 2.51a7.35 7.35 0 0 0-1.63.94l-2.39-.96a.5.5 0 0 0-.61.22L2.61 8.83a.5.5 0 0 0 .12.65l2.03 1.58-.04.94.04.94-2.03 1.58a.5.5 0 0 0-.12.65l1.92 3.32a.5.5 0 0 0 .61.22l2.39-.96c.5.39 1.05.71 1.63.94l.36 2.51a.5.5 0 0 0 .49.4h4a.5.5 0 0 0 .49-.4l.36-2.51c.58-.23 1.13-.55 1.63-.94l2.39.96a.5.5 0 0 0 .61-.22l1.92-3.32a.5.5 0 0 0-.12-.65ZM12 15.5A3.5 3.5 0 1 1 15.5 12 3.5 3.5 0 0 1 12 15.5Z" fill="currentColor"/></svg>',
                'system-health' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 13h4l2-5 4 10 2-5h6v-2h-4l-2 5-4-10-2 5H3Z" fill="currentColor"/></svg>',
            ];
        @endphp

    </head>
    <body x-data="{ jobsAdminMenuOpen: false }">
        <div class="jobs-admin-page">
            <aside class="jobs-admin-sidebar">
                <div class="jobs-admin-brand">
                    @if (data_get($platformBranding ?? [], 'website_logo_url'))
                        <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="jobs-admin-brand__logo" width="34" height="34" decoding="async">
                    @else
                        <span class="jobs-admin-brand__mark">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</span>
                    @endif
                    <div>
                        <p class="jobs-admin-brand__eyebrow">VERTEX EXAM</p>
                        <p class="jobs-admin-brand__title">Jobs Admin Console</p>
                    </div>
                </div>

                <nav class="jobs-admin-nav">
                    @foreach (($sidebarItems ?? []) as $item)
                        @php($itemActive = $activeSection === ($item['key'] ?? 'dashboard'))
                        <a href="{{ $item['href'] }}" class="jobs-admin-nav__link {{ $itemActive ? 'jobs-admin-nav__link--active' : '' }}">
                            <span class="jobs-admin-nav__icon">{!! $navIcons[$item['key']] ?? $navIcons['dashboard'] !!}</span>
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </nav>

                <div class="jobs-admin-account">
                    <span class="jobs-admin-account__avatar">A</span>
                    <div>
                        <p class="jobs-admin-account__name">Admin User</p>
                        <p class="jobs-admin-account__email">{{ request()->user()?->email ?? 'admin@vertexexam.test' }}</p>
                    </div>
                </div>
            </aside>

            <main class="jobs-admin-main">
                <div class="jobs-admin-mobilebar">
                    <div class="jobs-admin-mobilebar__brand">
                        @if (data_get($platformBranding ?? [], 'website_logo_url'))
                            <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="jobs-admin-brand__logo" width="34" height="34" decoding="async">
                        @else
                            <span class="jobs-admin-brand__mark">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</span>
                        @endif
                        <div>
                            <p class="jobs-admin-brand__eyebrow">VERTEX EXAM</p>
                            <p class="jobs-admin-brand__title">Jobs Admin Console</p>
                        </div>
                    </div>
                    <button type="button" class="jobs-admin-mobilebar__menu" @click="jobsAdminMenuOpen = true" aria-label="Open jobs admin menu">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16"/><path d="M4 12h16"/><path d="M4 17h16"/></svg>
                    </button>
                </div>

                <div class="jobs-admin-drawer" x-show="jobsAdminMenuOpen" x-cloak>
                    <div class="jobs-admin-drawer__backdrop" @click="jobsAdminMenuOpen = false"></div>
                    <div class="jobs-admin-drawer__panel">
                        <div class="jobs-admin-brand">
                            @if (data_get($platformBranding ?? [], 'website_logo_url'))
                                <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="jobs-admin-brand__logo" width="34" height="34" decoding="async">
                            @else
                                <span class="jobs-admin-brand__mark">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</span>
                            @endif
                            <div>
                                <p class="jobs-admin-brand__eyebrow">VERTEX EXAM</p>
                                <p class="jobs-admin-brand__title">Jobs Admin Console</p>
                            </div>
                        </div>
                        <nav class="jobs-admin-nav">
                            @foreach (($sidebarItems ?? []) as $item)
                                @php($itemActive = $activeSection === ($item['key'] ?? 'dashboard'))
                                <a href="{{ $item['href'] }}" class="jobs-admin-nav__link {{ $itemActive ? 'jobs-admin-nav__link--active' : '' }}">
                                    <span class="jobs-admin-nav__icon">{!! $navIcons[$item['key']] ?? $navIcons['dashboard'] !!}</span>
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </nav>
                        <div class="jobs-admin-account">
                            <span class="jobs-admin-account__avatar">A</span>
                            <div>
                                <p class="jobs-admin-account__name">Admin User</p>
                                <p class="jobs-admin-account__email">{{ request()->user()?->email ?? 'admin@vertexexam.test' }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                {{ $slot }}
            </main>
        </div>
    </body>
</html>
