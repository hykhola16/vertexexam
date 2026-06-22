@php
    $brandName = data_get($platformBranding ?? [], 'website_name', 'Vertex Exam');
    $logoUrl = data_get($platformBranding ?? [], 'website_logo_url');
    $faviconUrl = data_get($platformBranding ?? [], 'favicon_url');
    $statusToneMap = [
        'open' => ['label' => 'Open', 'tone' => 'green'],
        'closing-soon' => ['label' => 'Closing Soon', 'tone' => 'orange'],
        'closed' => ['label' => 'Closed', 'tone' => 'red'],
        'upcoming' => ['label' => 'Upcoming', 'tone' => 'blue'],
        'released' => ['label' => 'Released', 'tone' => 'green'],
    ];
    $summaryToneClass = [
        'purple' => ['bg' => 'job-tone-bg-purple', 'text' => 'job-tone-text-purple'],
        'blue' => ['bg' => 'job-tone-bg-blue', 'text' => 'job-tone-text-blue'],
        'green' => ['bg' => 'job-tone-bg-green', 'text' => 'job-tone-text-green'],
        'orange' => ['bg' => 'job-tone-bg-orange', 'text' => 'job-tone-text-orange'],
        'red' => ['bg' => 'job-tone-bg-red', 'text' => 'job-tone-text-red'],
    ];
    $statusInfo = $statusToneMap[$vacancy['status']] ?? ['label' => ucfirst($vacancy['status']), 'tone' => 'blue'];
    $geoEntries = collect($vacancy['state_distribution'] ?? [])->values();
    $distributionTitle = $vacancy['distribution_title']
        ?? (str_contains(strtolower((string) data_get($vacancy['vacancy_overview'] ?? [], '2.value', '')), 'state government')
            ? 'District-wise Vacancy Distribution'
            : 'State-wise Vacancy Distribution');
    $categoryCount = collect($vacancy['category_breakdown'] ?? [])->count();
    $categoryGridClass = $categoryCount === 6 ? 'job-category-breakdown job-category-breakdown--balanced' : 'job-category-breakdown';
    $icon = static function (string $name): string {
        return match ($name) {
            'download' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v11"/><path d="m7 11 5 5 5-5"/><path d="M5 21h14"/></svg>',
            'menu' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16"/><path d="M4 12h16"/><path d="M4 17h16"/></svg>',
            'briefcase' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6V4.8A1.8 1.8 0 0 1 9.8 3h4.4A1.8 1.8 0 0 1 16 4.8V6"/><rect x="3" y="6" width="18" height="14" rx="2.4"/><path d="M3 11.5h18"/><path d="M10 11.5v2h4v-2"/></svg>',
            'shield' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 5 6v5.6c0 4.1 2.7 7.9 7 9.4 4.3-1.5 7-5.3 7-9.4V6l-7-3Z"/><path d="m9.2 12 1.8 1.8 3.8-4.3"/></svg>',
            'calendar' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2.4"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/></svg>',
            'calendar-plus' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2.4"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/><path d="M12 14v4"/><path d="M10 16h4"/></svg>',
            'calendar-x' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2.4"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/><path d="m10 14 4 4"/><path d="m14 14-4 4"/></svg>',
            'clock-3' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/><path d="M12 7v5l3 2"/></svg>',
            'globe' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a15 15 0 0 1 0 18"/><path d="M12 3a15 15 0 0 0 0 18"/></svg>',
            'users' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
            'graduation-cap' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m2 9 10-5 10 5-10 5-10-5Z"/><path d="M6 11v4c0 1.3 2.7 3 6 3s6-1.7 6-3v-4"/><path d="M22 9v6"/></svg>',
            'wallet' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-1"/><path d="M3 8h18v8H3z"/><circle cx="16" cy="12" r="1"/></svg>',
            'badge-rupee' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 5h10"/><path d="M6 9h10"/><path d="M8 13h5c1.7 0 3-1.3 3-3s-1.3-3-3-3H8"/><path d="m8 13 6 6"/></svg>',
            'external-link' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14 5h5v5"/><path d="M10 14 19 5"/><path d="M19 14v4a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h4"/></svg>',
            'bookmark' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21 12 16 5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>',
            'share-2' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4"/><path d="m15.3 6.5-6.7 4"/></svg>',
            'spark' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 1.8 4.8L18.6 9l-4.8 1.2L12 15 10.2 10.2 5.4 9l4.8-1.2L12 3Z"/><path d="m18.5 15.5.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7.7-1.8Z"/><path d="m5.5 15.5.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7.7-1.8Z"/></svg>',
            'mock' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="16" rx="2.4"/><path d="M8 8h8"/><path d="M8 12h4"/><path d="m8.5 16 1.4 1.4L15.8 11"/></svg>',
            'target' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="4"/><path d="M12 2v2.2"/><path d="M12 19.8V22"/><path d="M2 12h2.2"/><path d="M19.8 12H22"/></svg>',
            'bell' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6.8 9.5A5.2 5.2 0 0 1 12 4.3a5.2 5.2 0 0 1 5.2 5.2v2.6c0 .9.3 1.8.9 2.5l1 1.3H4.9l1-1.3c.6-.7.9-1.6.9-2.5V9.5Z"/><path d="M10 19a2 2 0 0 0 4 0"/></svg>',
            'layers' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5"/><path d="m3 16 9 5 9-5"/></svg>',
            'trending-up' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17 9 11l4 4 8-8"/><path d="M14 7h7v7"/></svg>',
            'heart-handshake' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8.5 11.5 12 15l3.5-3.5a3.2 3.2 0 1 0-4.5-4.5L12 8l-1-1a3.2 3.2 0 1 0-4.5 4.5Z"/><path d="M5 18h5"/><path d="M14 18h5"/></svg>',
            'link' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.1 0l2.1-2.1a5 5 0 0 0-7.1-7.1L10.8 5"/><path d="M14 11a5 5 0 0 0-7.1 0l-2.1 2.1a5 5 0 0 0 7.1 7.1L13.2 19"/></svg>',
            'map-pin' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-5.4 7-11a7 7 0 1 0-14 0c0 5.6 7 11 7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>',
            'building' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 21V7l6-4 6 4v14"/><path d="M3 21h18"/><path d="M10 10h4"/><path d="M10 14h4"/></svg>',
            'check-circle' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m9 12 2 2 4-4"/></svg>',
            'arrow-right' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m13 5 7 7-7 7"/></svg>',
            default => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/></svg>',
        };
    };
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <title>{{ $metaTitle }}</title>
        <meta name="description" content="{{ $metaDescription }}">
        <link rel="canonical" href="{{ $canonicalUrl }}">
        <meta name="robots" content="{{ $metaRobots ?? 'index, follow' }}">
        <meta property="og:title" content="{{ $ogTitle ?? $metaTitle }}">
        <meta property="og:description" content="{{ $ogDescription ?? $metaDescription }}">
        <meta property="og:type" content="article">
        <meta property="og:url" content="{{ $canonicalUrl }}">
        @if ($logoUrl)
            <meta property="og:image" content="{{ $logoUrl }}">
        @endif
        @if ($faviconUrl)
            <link rel="icon" type="image/png" href="{{ $faviconUrl }}">
        @endif
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
        @viteReactRefresh
        @vite(['resources/js/app.js'])
        @if ($jobPostingSchema)
            <script type="application/ld+json">{!! json_encode($jobPostingSchema, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT) !!}</script>
        @endif
        <style>
            :root {
                color-scheme: light;
                --page-bg: #F7F8FC;
                --surface: #FFFFFF;
                --surface-soft: #FBFAFF;
                --text-primary: #0F172A;
                --text-secondary: #334155;
                --text-muted: #64748B;
                --text-light: #94A3B8;
                --border: #E5E7EB;
                --border-soft: #EEF2F7;
                --purple: #5B21B6;
                --violet: #7C3AED;
                --purple-dark: #4C1D95;
                --purple-soft: #F3E8FF;
                --blue: #2563EB;
                --blue-dark: #1D4ED8;
                --blue-soft: #DBEAFE;
                --green: #10B981;
                --green-dark: #047857;
                --green-soft: #DCFCE7;
                --orange: #F97316;
                --orange-dark: #EA580C;
                --orange-soft: #FFEDD5;
                --red: #EF4444;
                --red-dark: #B91C1C;
                --red-soft: #FEE2E2;
                --yellow-soft: #FEF3C7;
            }

            * {
                box-sizing: border-box;
            }

            html,
            body {
                margin: 0;
                padding: 0;
                background: var(--page-bg);
                color: var(--text-primary);
                font-family: "Poppins", Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
                min-width: 0;
                overflow-x: hidden;
            }

            body,
            h1,
            h2,
            h3,
            h4,
            p,
            a,
            button,
            li,
            th,
            td,
            span {
                word-break: normal;
                overflow-wrap: normal;
                hyphens: none;
            }

            a {
                color: inherit;
                text-decoration: none;
            }

            img,
            svg {
                display: block;
                max-width: 100%;
            }

            button,
            input,
            select,
            textarea {
                font: inherit;
            }

            [x-cloak] {
                display: none !important;
            }

            .job-detail-page {
                width: 100%;
                max-width: 100%;
                min-width: 0;
                overflow-x: clip;
                background: var(--page-bg);
                color: var(--text-primary);
            }

            .job-detail-container {
                width: min(1240px, calc(100% - 40px));
                margin-inline: auto;
                min-width: 0;
            }

            .job-detail-page *:focus-visible {
                outline: 3px solid rgba(124, 58, 237, 0.28);
                outline-offset: 2px;
            }

            .job-navbar {
                position: sticky;
                top: 0;
                z-index: 40;
                background: rgba(255, 255, 255, 0.96);
                backdrop-filter: blur(18px);
                border-bottom: 1px solid rgba(229, 231, 235, 0.9);
            }

            .job-navbar__row {
                height: 74px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 18px;
            }

            .job-brand {
                display: inline-flex;
                align-items: center;
                gap: 10px;
                min-width: 0;
                flex-shrink: 0;
            }

            .job-brand__logo,
            .job-brand__fallback {
                width: 42px;
                height: 42px;
                border-radius: 13px;
                flex-shrink: 0;
            }

            .job-brand__logo {
                object-fit: contain;
                background: #fff;
                box-shadow: 0 12px 26px rgba(37, 99, 235, 0.16);
                padding: 2px;
            }

            .job-brand__fallback {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                color: #fff;
                font-size: 20px;
                font-weight: 900;
                background: linear-gradient(135deg, var(--purple), var(--violet));
            }

            .job-brand__name {
                font-size: 23px;
                font-weight: 900;
                line-height: 1;
                letter-spacing: -0.04em;
                white-space: nowrap;
            }

            .job-brand__name span:last-child {
                color: var(--violet);
            }

            .job-brand__tagline {
                margin-top: 4px;
                font-size: 9px;
                color: var(--text-secondary);
                font-weight: 500;
                white-space: nowrap;
            }

            .job-nav {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 23px;
                flex: 1 1 auto;
                min-width: 0;
            }

            .job-nav__link {
                position: relative;
                font-size: 12.5px;
                font-weight: 700;
                color: var(--text-primary);
                white-space: nowrap;
                padding: 6px 0;
            }

            .job-nav__link--active {
                color: var(--purple);
            }

            .job-nav__link--active::after {
                content: '';
                position: absolute;
                left: 0;
                right: 0;
                bottom: -10px;
                height: 3px;
                border-radius: 999px;
                background: var(--purple);
            }

            .job-navbar__actions {
                display: flex;
                align-items: center;
                gap: 10px;
            }

            .job-download-btn {
                height: 44px;
                min-width: 140px;
                padding: 0 17px;
                border-radius: 11px;
                border: 0;
                background: linear-gradient(135deg, var(--purple), var(--violet));
                color: #fff;
                display: inline-flex;
                align-items: center;
                gap: 8px;
                font-size: 12.5px;
                font-weight: 800;
                white-space: nowrap;
                box-shadow: 0 14px 32px rgba(91, 33, 182, 0.22);
            }

            .job-download-btn svg,
            .job-hero-action svg,
            .job-link-button svg,
            .job-related-link svg,
            .job-inline-meta svg {
                width: 15px;
                height: 15px;
                flex-shrink: 0;
            }

            .job-menu-btn {
                width: 42px;
                height: 42px;
                border-radius: 12px;
                border: 1px solid var(--border);
                background: #fff;
                display: none;
                align-items: center;
                justify-content: center;
                color: var(--text-primary);
            }

            .job-menu-btn svg {
                width: 24px;
                height: 24px;
            }

            .job-mobile-drawer {
                display: none;
                padding-bottom: 12px;
            }

            .job-mobile-drawer__panel {
                padding: 10px;
                border-radius: 18px;
                background: #fff;
                border: 1px solid var(--border);
                box-shadow: 0 16px 36px rgba(15, 23, 42, 0.08);
                display: grid;
                gap: 6px;
            }

            .job-mobile-drawer__link {
                padding: 11px 13px;
                border-radius: 12px;
                font-size: 14px;
                font-weight: 700;
            }

            .job-mobile-drawer__link--active {
                background: var(--purple-soft);
                color: var(--purple);
            }

            .job-main {
                padding: 16px 0 26px;
            }

            .job-breadcrumb {
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 8px;
                margin-top: 18px;
                margin-bottom: 13px;
                font-size: 12px;
                color: var(--text-muted);
            }

            .job-breadcrumb__separator {
                color: var(--text-light);
            }

            .job-hero-card {
                position: relative;
                padding: 4px 0 0;
                border-radius: 0;
                background: transparent;
                border: 0;
                box-shadow: none;
            }

            .job-hero-top {
                display: flex;
                align-items: flex-start;
                justify-content: space-between;
                gap: 20px;
            }

            .job-hero-header {
                min-width: 0;
            }

            .job-category-badge {
                display: inline-flex;
                align-items: center;
                gap: 7px;
                height: 25px;
                padding: 0 9px;
                border-radius: 999px;
                background: var(--purple-soft);
                color: var(--purple);
                font-size: 10px;
                font-weight: 900;
                text-transform: uppercase;
                letter-spacing: 0.6px;
            }

            .job-category-badge svg {
                width: 14px;
                height: 14px;
            }

            .job-hero-title {
                margin: 10px 0 0;
                max-width: 980px;
                font-size: clamp(29px, 3vw, 38px);
                line-height: 1.14;
                font-weight: 900;
                letter-spacing: -0.035em;
                color: var(--text-primary);
                max-width: 900px;
            }

            .job-status-badge {
                height: 30px;
                padding: 0 14px;
                border-radius: 999px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 10.5px;
                font-weight: 900;
                white-space: nowrap;
                flex-shrink: 0;
            }

            .job-status--green {
                background: var(--green-soft);
                color: var(--green-dark);
            }

            .job-status--orange {
                background: var(--orange-soft);
                color: var(--orange-dark);
            }

            .job-status--red {
                background: var(--red-soft);
                color: var(--red-dark);
            }

            .job-status--blue {
                background: var(--blue-soft);
                color: var(--blue-dark);
            }

            .job-inline-meta {
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 10px 12px;
                margin-top: 11px;
                font-size: 12px;
                color: var(--text-muted);
            }

            .job-inline-meta__verified {
                color: var(--green);
                font-weight: 700;
            }

            .job-hero-copy {
                margin-top: 12px;
                max-width: 900px;
                font-size: 13.5px;
                line-height: 1.68;
                color: var(--text-secondary);
            }

            .job-hero-actions {
                display: flex;
                align-items: center;
                flex-wrap: wrap;
                gap: 10px;
                margin-top: 18px;
            }

            .job-hero-action {
                height: 44px;
                padding: 0 17px;
                border-radius: 11px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                font-size: 12px;
                font-weight: 900;
                white-space: nowrap;
                border: 0;
                cursor: pointer;
            }

            .job-hero-action--purple {
                background: linear-gradient(135deg, var(--purple), var(--violet));
                color: #fff;
                box-shadow: 0 14px 28px rgba(91, 33, 182, 0.18);
            }

            .job-hero-action--orange {
                background: linear-gradient(135deg, var(--orange), var(--orange-dark));
                color: #fff;
                box-shadow: 0 14px 28px rgba(249, 115, 22, 0.18);
            }

            .job-hero-action--ghost {
                background: #fff;
                color: var(--text-primary);
                border: 1px solid #D8DEE9;
            }

            .job-summary-grid {
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 14px;
                margin-top: 16px;
            }

            .job-summary-card {
                min-height: 86px;
                padding: 14px 16px;
                border-radius: 15px;
                background: #fff;
                border: 1px solid var(--border);
                box-shadow: 0 10px 28px rgba(15, 23, 42, 0.05);
                display: flex;
                align-items: center;
                gap: 12px;
                min-width: 0;
            }

            .job-summary-card__icon {
                width: 42px;
                height: 42px;
                border-radius: 13px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }

            .job-summary-card__icon svg {
                width: 21px;
                height: 21px;
            }

            .job-summary-card__label {
                font-size: 9.5px;
                font-weight: 800;
                text-transform: uppercase;
                letter-spacing: 0.8px;
                color: var(--text-muted);
            }

            .job-summary-card__value {
                margin-top: 4px;
                font-size: 14.5px;
                font-weight: 900;
                line-height: 1.25;
                color: var(--text-primary);
            }

            .job-summary-card__helper {
                margin-top: 3px;
                font-size: 9.5px;
                color: var(--text-muted);
            }

            .job-content-layout {
                display: grid;
                grid-template-columns: minmax(0, 1fr) 310px;
                gap: 18px;
                align-items: start;
                margin-top: 16px;
            }

            .job-content-column,
            .job-sidebar-column {
                min-width: 0;
                display: grid;
                gap: 12px;
            }

            .job-top-info-grid {
                display: grid;
                grid-template-columns: minmax(0, 1.2fr) minmax(280px, 0.8fr);
                gap: 12px;
                align-items: start;
            }

            .job-overview-card {
                min-height: 175px;
                grid-column: auto;
            }

            .job-overview-card .detail-copy {
                max-width: 740px;
            }

            .job-vacancy-overview-card {
                min-height: 100%;
            }

            .job-sidebar-quick-facts {
                order: 1;
            }

            .detail-section-card {
                background: #fff;
                border: 1px solid var(--border);
                border-radius: 16px;
                padding: 16px;
                box-shadow: 0 10px 28px rgba(15, 23, 42, 0.04);
                min-width: 0;
            }

            .detail-section-title {
                display: flex;
                align-items: center;
                gap: 8px;
                font-size: 15px;
                font-weight: 900;
                line-height: 1.3;
                color: var(--text-primary);
                margin-bottom: 10px;
            }

            .detail-section-title svg {
                width: 18px;
                height: 18px;
                color: var(--purple);
                flex-shrink: 0;
            }

            .detail-copy {
                font-size: 12.5px;
                line-height: 1.65;
                color: var(--text-secondary);
            }

            .detail-copy p {
                margin: 0 0 12px;
            }

            .detail-copy p:last-child {
                margin-bottom: 0;
            }

            .job-overview-table {
                display: grid;
                grid-template-columns: minmax(42%, 175px) minmax(58%, 1fr);
            }

            .job-overview-row {
                display: contents;
            }

            .job-overview-cell {
                min-height: 34px;
                padding: 8px 10px;
                border-bottom: 1px solid var(--border-soft);
                font-size: 10.9px;
                color: var(--text-primary);
            }

            .job-overview-cell--label {
                font-size: 10.4px;
                font-weight: 800;
                color: var(--text-muted);
            }

            .job-quick-facts {
                display: grid;
                gap: 9px;
            }

            .job-quick-facts__item {
                display: grid;
                grid-template-columns: 17px minmax(0, 1fr);
                gap: 8px;
                align-items: start;
                margin-bottom: 9px;
            }

            .job-quick-facts__item svg {
                width: 15px;
                height: 15px;
                color: var(--purple);
                flex-shrink: 0;
                margin-top: 2px;
            }

            .job-quick-facts__label {
                display: block;
                font-size: 8.5px;
                font-weight: 800;
                color: var(--text-muted);
                text-transform: uppercase;
                letter-spacing: 0.5px;
                line-height: 1.25;
            }

            .job-quick-facts__value {
                display: block;
                margin-top: 3px;
                font-size: 10.5px;
                font-weight: 700;
                line-height: 1.4;
                color: var(--text-primary);
            }

            .job-mid-grid {
                display: grid;
                grid-template-columns: minmax(0, 1.25fr) minmax(320px, 0.75fr);
                gap: 12px;
            }

            .job-state-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .job-state-card {
                border-radius: 15px;
                border: 1px solid var(--border-soft);
                background: var(--surface-soft);
                overflow: hidden;
            }

            .job-section-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                margin-bottom: 10px;
            }

            .job-section-link {
                font-size: 10px;
                font-weight: 800;
                color: var(--purple);
                white-space: nowrap;
            }

            .job-state-card__row {
                display: grid;
                grid-template-columns: minmax(0, 1fr) auto;
                gap: 10px;
                align-items: center;
                padding: 8px 11px;
                border-bottom: 1px solid var(--border-soft);
            }

            .job-state-card__row:last-child {
                border-bottom: 0;
            }

            .job-state-card__name {
                font-size: 10.8px;
                font-weight: 700;
                color: var(--text-primary);
            }

            .job-state-card__dept {
                margin-top: 3px;
                font-size: 10px;
                color: var(--text-muted);
                line-height: 1.35;
            }

            .job-state-card__value {
                font-size: 12.5px;
                font-weight: 900;
                color: var(--purple);
                white-space: nowrap;
            }

            .job-category-breakdown {
                display: grid;
                grid-template-columns: repeat(5, minmax(0, 1fr));
                gap: 9px;
            }

            .job-category-breakdown--balanced {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .job-category-tile {
                min-height: 66px;
                padding: 9px;
                border-radius: 12px;
                background: #fff;
                border: 1px solid var(--border);
                text-align: center;
            }

            .job-category-tile__label {
                font-size: 9px;
                font-weight: 800;
                color: var(--text-muted);
            }

            .job-category-tile__value {
                margin-top: 7px;
                font-size: 17px;
                font-weight: 900;
                color: var(--text-primary);
            }

            .job-dates-list {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 0 20px;
            }

            .job-dates-row {
                display: grid;
                grid-template-columns: minmax(0, 1fr) auto;
                gap: 10px;
                min-height: 34px;
                padding: 7px 0;
                border-bottom: 1px solid var(--border-soft);
                align-items: center;
            }

            .job-dates-row__label {
                font-size: 10.5px;
                font-weight: 700;
                color: var(--text-secondary);
            }

            .job-dates-row__value {
                font-size: 10.5px;
                font-weight: 800;
                white-space: nowrap;
            }

            .job-date-tone--red {
                color: var(--red);
            }

            .job-date-tone--blue {
                color: var(--blue-dark);
            }

            .job-date-tone--muted {
                color: var(--text-muted);
            }

            .detail-list,
            .detail-steps,
            .detail-checklist {
                margin: 0;
                padding-left: 18px;
                display: grid;
                gap: 6px;
                font-size: 11.5px;
                line-height: 1.55;
                color: var(--text-secondary);
            }

            .detail-subsection {
                margin-top: 14px;
            }

            .detail-subsection:first-child {
                margin-top: 0;
            }

            .detail-subsection__title {
                margin: 0 0 8px;
                font-size: 12px;
                font-weight: 900;
                color: var(--text-primary);
            }

            .detail-process {
                display: grid;
                gap: 9px;
            }

            .detail-process__item {
                display: grid;
                grid-template-columns: 22px minmax(0, 1fr);
                gap: 10px;
                align-items: start;
            }

            .detail-process__number {
                width: 22px;
                height: 22px;
                border-radius: 999px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                background: var(--purple);
                color: #fff;
                font-size: 9px;
                font-weight: 900;
                margin-top: 1px;
            }

            .detail-process__text {
                font-size: 11.5px;
                line-height: 1.5;
                color: var(--text-secondary);
            }

            .job-document-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 7px 14px;
            }

            .job-document-item {
                display: flex;
                align-items: flex-start;
                gap: 8px;
                font-size: 11.1px;
                line-height: 1.45;
                color: var(--text-secondary);
            }

            .job-document-item svg {
                width: 15px;
                height: 15px;
                flex-shrink: 0;
                color: var(--green);
                margin-top: 1px;
            }

            .job-salary-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 9px;
            }

            .job-salary-tile {
                min-height: 76px;
                padding: 12px;
                border-radius: 13px;
                background: var(--surface-soft);
                border: 1px solid #EDE9FE;
            }

            .job-salary-tile svg {
                width: 22px;
                height: 22px;
                color: var(--purple);
            }

            .job-salary-tile__label {
                margin-top: 9px;
                font-size: 9.5px;
                color: var(--text-muted);
                font-weight: 800;
                text-transform: uppercase;
                letter-spacing: 0.6px;
            }

            .job-salary-tile__value {
                margin-top: 5px;
                font-size: 10.5px;
                font-weight: 800;
                line-height: 1.45;
                color: var(--text-primary);
            }

            .job-links-grid {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 9px;
            }

            .job-detail-feature-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
            }

            .job-detail-feature-grid--bottom {
                grid-template-columns: minmax(0, 1.25fr) minmax(300px, 0.75fr);
            }

            .job-detail-feature-grid .detail-section-card {
                min-height: 170px;
                padding: 15px;
            }

            .job-link-button {
                height: 40px;
                border-radius: 10px;
                border: 1px solid #D8DEE9;
                background: #fff;
                display: inline-flex;
                align-items: center;
                justify-content: space-between;
                gap: 8px;
                padding: 0 12px;
                font-size: 10.5px;
                font-weight: 800;
                white-space: nowrap;
            }

            .job-link-button__copy {
                display: inline-flex;
                align-items: center;
                gap: 7px;
                min-width: 0;
            }

            .job-link-button__copy span {
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .job-prepare-card {
                padding: 16px;
                border-radius: 16px;
                background: #fff;
                border: 1px solid var(--border);
                display: grid;
                grid-template-columns: minmax(0, 1fr) 104px;
                gap: 11px;
                align-items: center;
                order: 2;
            }

            .job-prepare-card__title {
                font-size: 21px;
                line-height: 1.12;
                font-weight: 900;
                color: var(--text-primary);
                margin: 0;
            }

            .job-prepare-card__title span {
                color: var(--purple);
            }

            .job-prepare-card__features {
                margin: 12px 0 0;
                padding: 0;
                list-style: none;
                display: grid;
                gap: 7px;
            }

            .job-prepare-card__feature {
                display: flex;
                align-items: center;
                gap: 8px;
                font-size: 10.5px;
                line-height: 1.35;
                color: var(--text-secondary);
            }

            .job-prepare-card__feature svg {
                width: 14px;
                height: 14px;
                color: var(--violet);
                flex-shrink: 0;
            }

            .job-prepare-card__actions {
                margin-top: 14px;
                display: grid;
                gap: 10px;
                justify-items: start;
            }

            .job-prepare-card__button {
                height: 39px;
                padding: 0 10px;
                border-radius: 10px;
                border: 0;
                background: linear-gradient(135deg, var(--orange), var(--orange-dark));
                color: #fff;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 7px;
                font-size: 10px;
                font-weight: 900;
                white-space: nowrap;
            }

            .job-play-badge {
                width: 122px;
                height: auto;
                object-fit: contain;
                max-height: 38px;
            }

            .job-phone {
                width: 104px;
                height: 224px;
                border-radius: 24px;
                background: #0b0b17;
                padding: 9px;
                position: relative;
                margin-left: auto;
                box-shadow: 0 20px 44px rgba(15, 23, 42, 0.22);
            }

            .job-phone::before {
                content: '';
                position: absolute;
                top: 8px;
                left: 50%;
                transform: translateX(-50%);
                width: 58px;
                height: 13px;
                border-radius: 999px;
                background: #111827;
                z-index: 1;
            }

            .job-phone__screen {
                height: 100%;
                border-radius: 18px;
                background: linear-gradient(180deg, #5B21B6 0%, #6D28D9 40%, #FFFFFF 40.5%, #FFFFFF 100%);
                padding: 17px 10px 10px;
                display: grid;
                gap: 8px;
            }

            .job-phone__headline {
                margin: 0;
                font-size: 8px;
                line-height: 1.4;
                color: #fff;
                font-weight: 700;
            }

            .job-phone__grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 6px;
            }

            .job-phone__tile {
                border-radius: 8px;
                min-height: 34px;
                padding: 5px;
                display: grid;
                place-items: center;
                gap: 3px;
                background: #fff;
                border: 1px solid var(--border-soft);
                color: var(--text-primary);
                font-size: 5.8px;
                font-weight: 700;
                text-align: center;
            }

            .job-phone__tile svg {
                width: 10px;
                height: 10px;
            }

            .job-phone__progress {
                margin-top: auto;
                background: #fff;
                border-radius: 10px;
                padding: 7px;
                border: 1px solid var(--border-soft);
            }

            .job-phone__progress span {
                display: block;
                font-size: 6px;
                color: var(--text-muted);
                font-weight: 700;
            }

            .job-phone__progress strong {
                display: block;
                margin-top: 4px;
                font-size: 6.5px;
                color: var(--text-primary);
                font-weight: 800;
            }

            .job-phone__bar {
                margin-top: 6px;
                height: 5px;
                border-radius: 999px;
                background: #E9D5FF;
                overflow: hidden;
            }

            .job-phone__bar::after {
                content: '';
                display: block;
                width: 72%;
                height: 100%;
                background: linear-gradient(135deg, var(--purple), var(--violet));
            }

            .job-related-list {
                display: grid;
            }

            .job-related-card {
                order: 3;
            }

            .job-related-row {
                display: grid;
                grid-template-columns: auto minmax(0, 1fr) auto;
                gap: 8px;
                align-items: center;
                min-height: 52px;
                padding: 8px 0;
                border-bottom: 1px solid var(--border-soft);
            }

            .job-related-row:last-child {
                border-bottom: 0;
            }

            .job-related-badge {
                height: 20px;
                padding: 0 8px;
                border-radius: 999px;
                background: var(--purple-soft);
                color: var(--purple);
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 8.5px;
                font-weight: 900;
                white-space: nowrap;
            }

            .job-related-title {
                font-size: 10px;
                line-height: 1.35;
                font-weight: 800;
                color: var(--text-primary);
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
            }

            .job-related-meta {
                margin-top: 4px;
                font-size: 9.5px;
                color: var(--text-muted);
            }

            .job-related-link {
                display: inline-flex;
                align-items: center;
                gap: 5px;
                font-size: 9px;
                color: var(--purple);
                font-weight: 800;
                white-space: nowrap;
            }

            .job-source-card {
                background: linear-gradient(135deg, #FBFAFF 0%, #F3E8FF 100%);
                border: 1px solid #DDD6FE;
                border-radius: 15px;
                padding: 15px;
                order: 4;
            }

            .job-source-head {
                display: flex;
                gap: 12px;
                align-items: flex-start;
            }

            .job-source-icon {
                width: 42px;
                height: 42px;
                border-radius: 12px;
                background: #fff;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                color: var(--purple);
                flex-shrink: 0;
            }

            .job-source-icon svg {
                width: 22px;
                height: 22px;
            }

            .job-source-title {
                margin: 0;
                font-size: 13px;
                font-weight: 900;
                color: var(--purple);
            }

            .job-source-copy {
                margin-top: 5px;
                font-size: 10.5px;
                line-height: 1.5;
                color: #475569;
            }

            .job-app-cta {
                margin-top: 18px;
                padding: 24px 28px;
                min-height: 190px;
                border-radius: 22px;
                display: grid;
                grid-template-columns: 160px minmax(0, 1fr) 190px;
                gap: 22px;
                align-items: center;
                background: linear-gradient(135deg, #2E1065 0%, #5B21B6 48%, #F97316 100%);
                color: #fff;
                overflow: hidden;
                box-shadow: 0 24px 56px rgba(91, 33, 182, 0.20);
            }

            .job-app-cta .job-phone {
                width: 150px;
                height: 250px;
                transform: translateY(18px);
            }

            .job-app-cta__title {
                margin: 0;
                font-size: 26px;
                line-height: 1.15;
                font-weight: 900;
            }

            .job-app-cta__copy {
                margin-top: 12px;
                max-width: 600px;
                font-size: 12.5px;
                line-height: 1.55;
                color: rgba(255, 255, 255, 0.90);
            }

            .job-app-cta__features {
                display: grid;
                grid-template-columns: repeat(6, minmax(0, 1fr));
                gap: 10px;
                margin-top: 16px;
            }

            .job-app-cta__feature {
                text-align: center;
                display: grid;
                justify-items: center;
                gap: 8px;
            }

            .job-app-cta__feature-icon {
                width: 36px;
                height: 36px;
                border-radius: 999px;
                border: 1px solid rgba(255, 255, 255, 0.35);
                display: inline-flex;
                align-items: center;
                justify-content: center;
            }

            .job-app-cta__feature-icon svg {
                width: 16px;
                height: 16px;
            }

            .job-app-cta__feature-label {
                font-size: 8.8px;
                line-height: 1.25;
                color: rgba(255, 255, 255, 0.92);
            }

            .job-app-cta__actions {
                display: flex;
                flex-direction: column;
                align-items: stretch;
                gap: 8px;
            }

            .job-app-cta__button {
                width: 100%;
                height: 42px;
                border-radius: 10px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                font-size: 11px;
                font-weight: 900;
                white-space: nowrap;
                position: relative;
                overflow: hidden;
            }

            .job-app-cta__button svg {
                width: 15px;
                height: 15px;
                flex: 0 0 15px;
                stroke-width: 2;
            }

            .job-app-cta__button--download {
                background: linear-gradient(135deg, var(--orange), #FB923C);
                color: #fff;
            }

            .job-app-cta__button--open {
                background: rgba(255, 255, 255, 0.08);
                border: 1px solid rgba(255, 255, 255, 0.5);
                color: #fff;
            }

            .job-app-cta__actions .job-play-badge {
                width: 145px;
                max-height: 44px;
                align-self: center;
                margin-top: 2px;
            }

            .job-disclaimer {
                margin-top: 12px;
                margin-bottom: 26px;
                padding: 13px 16px;
                min-height: 62px;
                border-radius: 14px;
                display: grid;
                grid-template-columns: 38px minmax(0, 1fr);
                gap: 11px;
                align-items: center;
                background: #fff;
                border: 1px solid var(--border);
            }

            .job-disclaimer__icon {
                width: 38px;
                height: 38px;
                border-radius: 12px;
                background: var(--purple-soft);
                color: var(--purple);
                display: inline-flex;
                align-items: center;
                justify-content: center;
            }

            .job-disclaimer__icon svg {
                width: 19px;
                height: 19px;
            }

            .job-disclaimer__copy {
                font-size: 10.9px;
                line-height: 1.5;
                color: var(--text-secondary);
            }

            .job-disclaimer__copy strong {
                font-weight: 900;
            }

            .job-tone-bg-purple { background: var(--purple-soft); }
            .job-tone-bg-blue { background: var(--blue-soft); }
            .job-tone-bg-green { background: var(--green-soft); }
            .job-tone-bg-orange { background: var(--orange-soft); }
            .job-tone-bg-red { background: var(--red-soft); }
            .job-tone-text-purple { color: var(--purple); }
            .job-tone-text-blue { color: var(--blue); }
            .job-tone-text-green { color: var(--green-dark); }
            .job-tone-text-orange { color: var(--orange-dark); }
            .job-tone-text-red { color: var(--red-dark); }

            .job-timeline {
                display: grid;
                gap: 12px;
            }

            .job-timeline-row,
            .job-stage-card,
            .job-answer-release {
                border: 1px solid var(--border-soft);
                border-radius: 18px;
                background: var(--surface-soft);
                padding: 14px 16px;
                min-width: 0;
            }

            .job-timeline-row {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                gap: 16px;
            }

            .job-timeline-row__body,
            .job-answer-release__body {
                min-width: 0;
                display: grid;
                gap: 6px;
            }

            .job-timeline-row__kicker,
            .job-stage-card__kicker,
            .job-answer-release__kicker {
                font-size: 11px;
                font-weight: 800;
                letter-spacing: 0.08em;
                text-transform: uppercase;
                color: var(--violet);
            }

            .job-timeline-row__title,
            .job-stage-card__title,
            .job-answer-release__title {
                font-size: 16px;
                font-weight: 800;
                line-height: 1.3;
                color: var(--text-primary);
            }

            .job-timeline-row__summary,
            .job-stage-card__meta,
            .job-answer-release__meta,
            .job-answer-item__meta {
                font-size: 13px;
                line-height: 1.6;
                color: var(--text-secondary);
            }

            .job-timeline-row__date,
            .job-stage-card__badge,
            .job-answer-release__badge {
                flex-shrink: 0;
                min-height: 32px;
                padding: 6px 12px;
                border-radius: 999px;
                background: #fff;
                border: 1px solid var(--border);
                font-size: 11px;
                font-weight: 800;
                color: var(--text-primary);
                display: inline-flex;
                align-items: center;
                justify-content: center;
                text-align: center;
            }

            .job-timeline-row__current {
                color: var(--green-dark);
                font-weight: 700;
                font-size: 12px;
            }

            .job-stage-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 14px;
            }

            .job-stage-card {
                display: grid;
                gap: 10px;
            }

            .job-stage-card__links,
            .job-answer-release__links,
            .job-answer-item__links {
                display: flex;
                flex-wrap: wrap;
                gap: 8px;
            }

            .job-stage-link,
            .job-answer-link {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-height: 36px;
                padding: 8px 12px;
                border-radius: 12px;
                border: 1px solid var(--border);
                background: #fff;
                color: var(--text-primary);
                font-size: 12px;
                font-weight: 700;
                min-width: 0;
                text-align: center;
            }

            .job-answer-releases {
                display: grid;
                gap: 14px;
            }

            .job-answer-items {
                display: grid;
                gap: 10px;
                margin-top: 12px;
            }

            .job-answer-item {
                border: 1px solid var(--border);
                border-radius: 14px;
                background: #fff;
                padding: 12px 14px;
                display: grid;
                gap: 8px;
            }

            .job-answer-item__title {
                font-size: 13px;
                font-weight: 800;
                color: var(--text-primary);
            }

            @media (max-width: 1280px) {
                .job-detail-container {
                    width: min(1180px, calc(100% - 32px));
                }
            }

            @media (max-width: 1024px) {
                .job-detail-container {
                    width: calc(100% - 28px);
                }

                .job-summary-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }

                .job-content-layout {
                    grid-template-columns: 1fr;
                }

                .job-sidebar-column {
                    order: 2;
                }

                .job-mid-grid {
                    grid-template-columns: 1fr;
                }

                .job-top-info-grid {
                    grid-template-columns: 1fr;
                }

                .job-overview-card {
                    grid-column: auto;
                }

                .job-prepare-card {
                    order: 1;
                }

                .job-sidebar-quick-facts {
                    order: 2;
                }

                .job-related-card {
                    order: 3;
                }

                .job-source-card {
                    order: 4;
                }

                .job-detail-feature-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }

                .job-detail-feature-grid--bottom {
                    grid-template-columns: 1fr;
                }

                .job-app-cta {
                    grid-template-columns: 140px minmax(0, 1fr);
                }

                .job-app-cta__actions {
                    grid-column: 1 / -1;
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    justify-content: stretch;
                }

                .job-app-cta__button {
                    width: 100%;
                }

                .job-app-cta__actions .job-play-badge {
                    grid-column: 1 / -1;
                    justify-self: center;
                }
            }

            @media (max-width: 900px) {
                .job-navbar__row {
                    height: 68px;
                }

                .job-nav,
                .job-navbar__actions .job-download-btn {
                    display: none;
                }

                .job-menu-btn,
                .job-mobile-drawer {
                    display: block;
                }

                .job-menu-btn {
                    display: inline-flex;
                }

                .job-brand__logo,
                .job-brand__fallback {
                    width: 34px;
                    height: 34px;
                }

                .job-brand__name {
                    font-size: 19px;
                }

                .job-main {
                    padding-top: 10px;
                }

                .job-breadcrumb {
                    margin-top: 10px;
                    margin-bottom: 10px;
                    font-size: 11px;
                }

                .job-hero-card {
                    padding: 16px;
                    border-radius: 18px;
                    background: #fff;
                    border: 1px solid var(--border);
                    box-shadow: 0 16px 42px rgba(15, 23, 42, 0.06);
                }

                .job-hero-top {
                    display: grid;
                    gap: 10px;
                }

                .job-hero-title {
                    font-size: 22px;
                }

                .job-hero-copy {
                    font-size: 12.5px;
                }

                .job-hero-actions {
                    display: grid;
                    grid-template-columns: 1fr 1fr;
                    gap: 8px;
                }

                .job-hero-action {
                    width: 100%;
                    height: 40px;
                    font-size: 11px;
                    padding: 0 12px;
                }

                .job-summary-grid {
                    margin-top: 10px;
                    gap: 8px;
                }

                .job-summary-card {
                    min-height: 74px;
                    padding: 11px;
                    border-radius: 14px;
                }

                .job-summary-card__icon {
                    width: 34px;
                    height: 34px;
                    border-radius: 11px;
                }

                .job-summary-card__icon svg {
                    width: 18px;
                    height: 18px;
                }

                .job-summary-card__label {
                    font-size: 8.5px;
                }

                .job-summary-card__value {
                    font-size: 12.5px;
                }

                .detail-section-card {
                    padding: 12px;
                    border-radius: 14px;
                }

                .detail-section-title {
                    font-size: 13px;
                }

                .detail-copy,
                .detail-list,
                .detail-steps,
                .detail-checklist,
                .detail-process__text,
                .job-overview-cell,
                .job-quick-facts__item,
                .job-document-item {
                    font-size: 10.8px;
                    line-height: 1.55;
                }

                .job-overview-table,
                .job-dates-list {
                    grid-template-columns: 1fr;
                }

                .job-stage-grid {
                    grid-template-columns: 1fr;
                }

                .job-timeline-row {
                    flex-direction: column;
                }

                .job-overview-cell {
                    padding: 9px;
                }

                .job-overview-cell--label {
                    background: var(--surface-soft);
                }

                .job-state-grid,
                .job-salary-grid,
                .job-links-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }

                .job-detail-feature-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }

                .job-detail-feature-grid--bottom {
                    grid-template-columns: 1fr;
                }

                .job-category-breakdown {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                    gap: 7px;
                }

                .job-document-grid,
                .job-quick-facts {
                    grid-template-columns: 1fr;
                }

                .job-prepare-card {
                    grid-template-columns: minmax(0, 1fr) 94px;
                    align-items: start;
                }

                .job-prepare-card__title {
                    font-size: 17px;
                }

                .job-prepare-card__button {
                    font-size: 10px;
                    padding: 0 12px;
                }

                .job-play-badge {
                    width: 116px;
                }

                .job-phone {
                    width: 94px;
                    height: 198px;
                }

                .job-app-cta {
                    padding: 15px;
                    border-radius: 17px;
                    grid-template-columns: 100px minmax(0, 1fr);
                    gap: 11px;
                }

                .job-app-cta .job-phone {
                    width: 98px;
                    height: 205px;
                    transform: none;
                }

                .job-app-cta__title {
                    font-size: 18px;
                }

                .job-app-cta__copy {
                    font-size: 10.5px;
                    line-height: 1.45;
                }

                .job-app-cta__features {
                    grid-column: 1 / -1;
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                    gap: 7px;
                }

                .job-app-cta__actions {
                    grid-column: 1 / -1;
                    display: grid;
                    grid-template-columns: 1fr 1fr;
                    gap: 7px;
                }

                .job-app-cta__actions .job-play-badge {
                    width: 128px;
                    grid-column: 1 / -1;
                    justify-self: center;
                }

                .job-disclaimer {
                    margin-top: 10px;
                    padding: 11px;
                    grid-template-columns: 34px minmax(0, 1fr);
                    align-items: start;
                }

                .job-disclaimer__icon {
                    width: 34px;
                    height: 34px;
                }

                .job-disclaimer__copy {
                    font-size: 10px;
                }
            }

            @media (max-width: 640px) {
                .job-detail-container {
                    width: calc(100% - 24px);
                }

                .job-top-info-grid,
                .job-detail-feature-grid,
                .job-links-grid,
                .job-state-grid,
                .job-salary-grid,
                .job-stage-grid {
                    grid-template-columns: 1fr;
                }

                .job-category-breakdown--balanced {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @media (max-width: 380px) {
                .job-detail-container {
                    width: calc(100% - 18px);
                }

                .job-summary-grid,
                .job-state-grid,
                .job-salary-grid,
                .job-links-grid,
                .job-app-cta__actions {
                    grid-template-columns: 1fr;
                }

                .job-category-breakdown {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }

                .job-hero-title {
                    font-size: 20px;
                }
            }
        </style>
    </head>
    <body>
        <div class="job-detail-page" x-data="{ mobileMenuOpen: false }">
            <header class="job-navbar">
                <div class="job-detail-container">
                    <div class="job-navbar__row">
                        <a href="{{ route('home') }}" class="job-brand" aria-label="{{ $brandName }} home">
                            @if ($logoUrl)
                                <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" class="job-brand__logo">
                            @else
                                <span class="job-brand__fallback">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</span>
                            @endif
                            <span>
                                <span class="job-brand__name"><span>Vertex</span><span>Exam</span></span>
                                <span class="job-brand__tagline">Smart Preparation. Real Results.</span>
                            </span>
                        </a>

                        <nav class="job-nav" aria-label="Primary">
                            @foreach ($navLinks as $link)
                                <a href="{{ $link['href'] }}" class="job-nav__link {{ !empty($link['active']) ? 'job-nav__link--active' : '' }}">{{ $link['label'] }}</a>
                            @endforeach
                        </nav>

                        <div class="job-navbar__actions">
                            <a href="{{ $downloadAppUrl }}" target="_blank" rel="noopener noreferrer" class="job-download-btn">
                                {!! $icon('download') !!}
                                <span>Download App</span>
                            </a>
                            <button type="button" class="job-menu-btn" @click="mobileMenuOpen = !mobileMenuOpen" :aria-expanded="mobileMenuOpen.toString()" aria-label="Toggle menu">
                                {!! $icon('menu') !!}
                            </button>
                        </div>
                    </div>

                    <div class="job-mobile-drawer" x-show="mobileMenuOpen" x-cloak>
                        <div class="job-mobile-drawer__panel">
                            @foreach ($navLinks as $link)
                                <a href="{{ $link['href'] }}" class="job-mobile-drawer__link {{ !empty($link['active']) ? 'job-mobile-drawer__link--active' : '' }}">{{ $link['label'] }}</a>
                            @endforeach
                            <a href="{{ $downloadAppUrl }}" target="_blank" rel="noopener noreferrer" class="job-download-btn" style="width:100%; justify-content:center;">
                                {!! $icon('download') !!}
                                <span>Download App</span>
                            </a>
                        </div>
                    </div>
                </div>
            </header>

            <main class="job-main">
                <div class="job-detail-container">
                    <nav class="job-breadcrumb" aria-label="Breadcrumb">
                        @foreach ($breadcrumbItems as $index => $item)
                            @if ($index > 0)
                                <span class="job-breadcrumb__separator">/</span>
                            @endif
                            @if ($loop->last)
                                <span title="{{ $item['label'] }}">{{ $item['label'] }}</span>
                            @else
                                <a href="{{ $item['href'] }}">{{ $item['label'] }}</a>
                            @endif
                        @endforeach
                    </nav>

                    <article class="job-hero-card">
                        <div class="job-hero-top">
                            <div class="job-hero-header">
                                <span class="job-category-badge">
                                    {!! $icon('briefcase') !!}
                                    <span>{{ $vacancy['type_label'] }}</span>
                                </span>
                                <h1 class="job-hero-title">{{ $vacancy['title'] }}</h1>

                                <div class="job-inline-meta">
                                    <span class="job-inline-meta__item">{!! $icon('building') !!}<span>{{ $vacancy['organization'] }}</span></span>
                                    @if (!empty($vacancy['verified']))
                                        <span class="job-inline-meta__verified">{!! $icon('shield') !!}<span>Verified Update</span></span>
                                    @endif
                                    <span>{!! $icon('calendar') !!}<span>Published {{ $vacancy['published_at'] }}</span></span>
                                    <span>{!! $icon('calendar') !!}<span>Updated {{ $vacancy['updated_at'] }}</span></span>
                                </div>

                                <div class="job-hero-copy">
                                    <p>{{ $vacancy['intro'] }}</p>
                                    <p>{{ $vacancy['hero_description'] }}</p>
                                </div>

                                <div class="job-hero-actions">
                                    <a href="{{ $vacancy['official_notification_url'] }}" target="_blank" rel="noopener noreferrer" class="job-hero-action job-hero-action--purple">
                                        {!! $icon('download') !!}
                                        <span>Official Notification</span>
                                    </a>
                                    @if (!empty($vacancy['allow_apply']) && !empty($vacancy['apply_url']))
                                        <a href="{{ $vacancy['apply_url'] }}" target="_blank" rel="noopener noreferrer" class="job-hero-action job-hero-action--orange">
                                            {!! $icon('external-link') !!}
                                            <span>Apply Online</span>
                                        </a>
                                    @endif
                                    @if (config('jobs_alerts.enabled'))
                                        <a href="{{ route('jobs.alerts.manage', array_filter(['recruitment_id' => $vacancy['id'] ?? null])) }}" class="job-hero-action job-hero-action--ghost" title="Follow alerts for this recruitment on this device">
                                            {!! $icon('bell') !!}
                                            <span>Follow Alerts</span>
                                        </a>
                                    @endif
                                    @if (!empty($vacancy['share_enabled']))
                                        <button type="button" class="job-hero-action job-hero-action--ghost" title="Share this vacancy link">
                                            {!! $icon('share-2') !!}
                                            <span>Share</span>
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <span class="job-status-badge job-status--{{ $statusInfo['tone'] }}">{{ $statusInfo['label'] }}</span>
                        </div>

                        <div class="job-summary-grid">
                            @foreach ($vacancy['summary_metrics'] as $metric)
                                @php($tone = $summaryToneClass[$metric['tone']] ?? $summaryToneClass['purple'])
                                <div class="job-summary-card">
                                    <span class="job-summary-card__icon {{ $tone['bg'] }} {{ $tone['text'] }}">{!! $icon($metric['icon']) !!}</span>
                                    <div>
                                        <div class="job-summary-card__label">{{ $metric['label'] }}</div>
                                        <div class="job-summary-card__value">{{ $metric['value'] }}</div>
                                        @if (!empty($metric['helper']))
                                            <div class="job-summary-card__helper">{{ $metric['helper'] }}</div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </article>

                    <div class="job-content-layout">
                        <div class="job-content-column">
                            <div class="job-top-info-grid">
                                @if (!empty($vacancy['overview_paragraphs']))
                                    <section class="detail-section-card job-overview-card">
                                        <h2 class="detail-section-title">{!! $icon('briefcase') !!}<span>Overview</span></h2>
                                        <div class="detail-copy">
                                            @foreach ($vacancy['overview_paragraphs'] as $paragraph)
                                                <p>{{ $paragraph }}</p>
                                            @endforeach
                                        </div>
                                    </section>
                                @endif

                                @if (!empty($vacancy['vacancy_overview']))
                                    <section class="detail-section-card job-vacancy-overview-card">
                                        <h2 class="detail-section-title">{!! $icon('building') !!}<span>Vacancy Overview</span></h2>
                                        <div class="job-overview-table">
                                            @foreach ($vacancy['vacancy_overview'] as $row)
                                                <div class="job-overview-row">
                                                    <div class="job-overview-cell job-overview-cell--label">{{ $row['label'] }}</div>
                                                    <div class="job-overview-cell">{{ $row['value'] }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </section>
                                @endif
                            </div>

                            <div class="job-mid-grid">
                                @if ($geoEntries->isNotEmpty())
                                    <section class="detail-section-card">
                                        <div class="job-section-head">
                                            <h2 class="detail-section-title" style="margin-bottom:0;">{!! $icon('map-pin') !!}<span>{{ $distributionTitle }}</span></h2>
                                        </div>
                                        <div class="job-state-grid">
                                            @foreach ($geoEntries->chunk((int) ceil($geoEntries->count() / 2)) as $chunk)
                                                <div class="job-state-card">
                                                    @foreach ($chunk as $state)
                                                        <div class="job-state-card__row">
                                                            <div>
                                                                <div class="job-state-card__name">{{ $state['state'] }}</div>
                                                                @if (!empty($state['departments']))
                                                                    <div class="job-state-card__dept">{{ $state['departments'] }}</div>
                                                                @endif
                                                            </div>
                                                            <div class="job-state-card__value">{{ $state['vacancies'] }}</div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @endforeach
                                        </div>
                                    </section>
                                @endif

                                @if (!empty($vacancy['category_breakdown']))
                                    <section class="detail-section-card">
                                        <h2 class="detail-section-title">{!! $icon('users') !!}<span>Category-wise Vacancy Breakdown</span></h2>
                                        <div class="{{ $categoryGridClass }}">
                                            @foreach ($vacancy['category_breakdown'] as $category)
                                                <div class="job-category-tile">
                                                    <div class="job-category-tile__label">{{ $category['label'] }}</div>
                                                    <div class="job-category-tile__value">{{ $category['value'] }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </section>
                                @endif
                            </div>

                            @if (!empty($vacancy['important_dates']))
                                <section class="detail-section-card">
                                    <h2 class="detail-section-title">{!! $icon('calendar') !!}<span>Important Dates</span></h2>
                                    <div class="job-dates-list">
                                        @foreach ($vacancy['important_dates'] as $dateRow)
                                            <div class="job-dates-row">
                                                <div class="job-dates-row__label">{{ $dateRow['label'] }}</div>
                                                <div class="job-dates-row__value job-date-tone--{{ $dateRow['tone'] ?? 'muted' }}">{{ $dateRow['date'] }}</div>
                                            </div>
                                        @endforeach
                                    </div>
                                </section>
                            @endif

                            @if (!empty($vacancy['public_timeline']))
                                <section class="detail-section-card">
                                    <h2 class="detail-section-title">{!! $icon('trending-up') !!}<span>Recruitment Timeline</span></h2>
                                    <div class="job-timeline">
                                        @foreach ($vacancy['public_timeline'] as $timelineRow)
                                            <article class="job-timeline-row">
                                                <div class="job-timeline-row__body">
                                                    <div class="job-timeline-row__kicker">{{ $timelineRow['stage_label'] }}</div>
                                                    <div class="job-timeline-row__title">{{ $timelineRow['title'] }}</div>
                                                    @if (!empty($timelineRow['summary']))
                                                        <div class="job-timeline-row__summary">{{ $timelineRow['summary'] }}</div>
                                                    @endif
                                                    @if (!empty($timelineRow['is_current']))
                                                        <div class="job-timeline-row__current">Current public stage</div>
                                                    @endif
                                                </div>
                                                <div class="job-timeline-row__date">
                                                    {{ $timelineRow['date'] ?: 'TBA' }}
                                                </div>
                                            </article>
                                        @endforeach
                                    </div>
                                </section>
                            @endif

                            @if (!empty($vacancy['admit_cards']))
                                <section class="detail-section-card">
                                    <h2 class="detail-section-title">{!! $icon('bookmark') !!}<span>Admit Cards</span></h2>
                                    <div class="job-stage-grid">
                                        @foreach ($vacancy['admit_cards'] as $admitCard)
                                            <article class="job-stage-card">
                                                <div style="display:flex; justify-content:space-between; gap:12px; align-items:flex-start;">
                                                    <div>
                                                        <div class="job-stage-card__kicker">{{ $admitCard['stage'] ?: 'Admit Card' }}</div>
                                                        <div class="job-stage-card__title">{{ $admitCard['title'] }}</div>
                                                    </div>
                                                    <div class="job-stage-card__badge">{{ !empty($admitCard['is_latest']) ? 'Latest' : 'Published' }}</div>
                                                </div>
                                                <div class="job-stage-card__meta">
                                                    Release: {{ $admitCard['release_date'] ?: 'TBA' }}<br>
                                                    Exam: {{ $admitCard['exam_date'] ?: 'TBA' }}
                                                    @if (!empty($admitCard['shift']))
                                                        <br>Shift: {{ $admitCard['shift'] }}
                                                    @endif
                                                    @if (!empty($admitCard['region']))
                                                        <br>Region: {{ $admitCard['region'] }}
                                                    @endif
                                                </div>
                                                <div class="job-stage-card__links">
                                                    @if (!empty($admitCard['admit_card_url']))
                                                        <a href="{{ $admitCard['admit_card_url'] }}" target="_blank" rel="noopener noreferrer" class="job-stage-link">Download Admit Card</a>
                                                    @endif
                                                    @if (!empty($admitCard['exam_city_url']))
                                                        <a href="{{ $admitCard['exam_city_url'] }}" target="_blank" rel="noopener noreferrer" class="job-stage-link">Exam City Slip</a>
                                                    @endif
                                                </div>
                                            </article>
                                        @endforeach
                                    </div>
                                </section>
                            @endif

                            @if (!empty($vacancy['answer_key_releases']))
                                <section class="detail-section-card">
                                    <h2 class="detail-section-title">{!! $icon('link') !!}<span>Answer Keys</span></h2>
                                    <div class="job-answer-releases">
                                        @foreach ($vacancy['answer_key_releases'] as $release)
                                            <article class="job-answer-release">
                                                <div style="display:flex; justify-content:space-between; gap:12px; align-items:flex-start;">
                                                    <div class="job-answer-release__body">
                                                        <div class="job-answer-release__kicker">{{ $release['release_type'] }}</div>
                                                        <div class="job-answer-release__title">{{ $release['release_title'] }}</div>
                                                        <div class="job-answer-release__meta">
                                                            Release: {{ $release['release_date'] ?: 'TBA' }}
                                                            @if (!empty($release['objection_window']))
                                                                <br>Objection Window: {{ $release['objection_window'] }}
                                                            @endif
                                                            @if (!empty($release['objection_fee']))
                                                                <br>Objection Fee: {{ $release['objection_fee'] }}
                                                            @endif
                                                        </div>
                                                    </div>
                                                    <div class="job-answer-release__badge">{{ !empty($release['is_highlighted']) ? 'Highlighted' : 'Published' }}</div>
                                                </div>

                                                <div class="job-answer-release__links">
                                                    @if (!empty($release['official_notice_url']))
                                                        <a href="{{ $release['official_notice_url'] }}" target="_blank" rel="noopener noreferrer" class="job-answer-link">Official Notice</a>
                                                    @endif
                                                    @if (!empty($release['general_answer_key_url']))
                                                        <a href="{{ $release['general_answer_key_url'] }}" target="_blank" rel="noopener noreferrer" class="job-answer-link">Answer Key</a>
                                                    @endif
                                                    @if (!empty($release['response_sheet_url']))
                                                        <a href="{{ $release['response_sheet_url'] }}" target="_blank" rel="noopener noreferrer" class="job-answer-link">Response Sheet</a>
                                                    @endif
                                                    @if (!empty($release['objection_url']))
                                                        <a href="{{ $release['objection_url'] }}" target="_blank" rel="noopener noreferrer" class="job-answer-link">Submit Objection</a>
                                                    @endif
                                                </div>

                                                @if (!empty($release['items']))
                                                    <div class="job-answer-items">
                                                        @foreach ($release['items'] as $item)
                                                            <article class="job-answer-item">
                                                                <div class="job-answer-item__title">
                                                                    {{ $item['exam_date'] ?: 'TBA' }}
                                                                    @if (!empty($item['shift']))
                                                                        • {{ $item['shift'] }}
                                                                    @endif
                                                                    @if (!empty($item['paper']))
                                                                        • {{ $item['paper'] }}
                                                                    @endif
                                                                </div>
                                                                <div class="job-answer-item__meta">
                                                                    @if (!empty($item['session']))
                                                                        Session: {{ $item['session'] }}<br>
                                                                    @endif
                                                                    @if (!empty($item['set_series']))
                                                                        Set: {{ $item['set_series'] }}<br>
                                                                    @endif
                                                                    @if (!empty($item['language']))
                                                                        Language: {{ $item['language'] }}
                                                                    @endif
                                                                </div>
                                                                <div class="job-answer-item__links">
                                                                    @if (!empty($item['answer_key_url']))
                                                                        <a href="{{ $item['answer_key_url'] }}" target="_blank" rel="noopener noreferrer" class="job-answer-link">Download Answer Key</a>
                                                                    @endif
                                                                    @if (!empty($item['response_sheet_url']))
                                                                        <a href="{{ $item['response_sheet_url'] }}" target="_blank" rel="noopener noreferrer" class="job-answer-link">View Response Sheet</a>
                                                                    @endif
                                                                    @if (!empty($item['question_paper_url']))
                                                                        <a href="{{ $item['question_paper_url'] }}" target="_blank" rel="noopener noreferrer" class="job-answer-link">Question Paper</a>
                                                                    @endif
                                                                    @if (!empty($item['objection_url']))
                                                                        <a href="{{ $item['objection_url'] }}" target="_blank" rel="noopener noreferrer" class="job-answer-link">Objection Link</a>
                                                                    @endif
                                                                </div>
                                                            </article>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </article>
                                        @endforeach
                                    </div>
                                </section>
                            @endif

                            @if (!empty($vacancy['result_cards']))
                                <section class="detail-section-card">
                                    <h2 class="detail-section-title">{!! $icon('check-circle') !!}<span>Results &amp; Cut-offs</span></h2>
                                    <div class="job-stage-grid">
                                        @foreach ($vacancy['result_cards'] as $resultCard)
                                            <article class="job-stage-card">
                                                <div style="display:flex; justify-content:space-between; gap:12px; align-items:flex-start;">
                                                    <div>
                                                        <div class="job-stage-card__kicker">{{ $resultCard['result_type'] ?: 'Result' }}</div>
                                                        <div class="job-stage-card__title">{{ $resultCard['title'] }}</div>
                                                    </div>
                                                    <div class="job-stage-card__badge">{{ !empty($resultCard['is_latest']) ? 'Latest' : 'Published' }}</div>
                                                </div>
                                                <div class="job-stage-card__meta">
                                                    Release: {{ $resultCard['release_date'] ?: 'TBA' }}
                                                    @if (!empty($resultCard['next_stage']))
                                                        <br>Next Stage: {{ $resultCard['next_stage'] }}
                                                    @endif
                                                    @if (!empty($resultCard['next_stage_date']))
                                                        <br>Next Stage Date: {{ $resultCard['next_stage_date'] }}
                                                    @endif
                                                </div>
                                                <div class="job-stage-card__links">
                                                    @if (!empty($resultCard['result_url']))
                                                        <a href="{{ $resultCard['result_url'] }}" target="_blank" rel="noopener noreferrer" class="job-stage-link">Check Result</a>
                                                    @endif
                                                    @if (!empty($resultCard['scorecard_url']))
                                                        <a href="{{ $resultCard['scorecard_url'] }}" target="_blank" rel="noopener noreferrer" class="job-stage-link">Download Scorecard</a>
                                                    @endif
                                                    @if (!empty($resultCard['cutoff_url']))
                                                        <a href="{{ $resultCard['cutoff_url'] }}" target="_blank" rel="noopener noreferrer" class="job-stage-link">View Cut-off</a>
                                                    @endif
                                                    @if (!empty($resultCard['merit_list_url']))
                                                        <a href="{{ $resultCard['merit_list_url'] }}" target="_blank" rel="noopener noreferrer" class="job-stage-link">Merit List</a>
                                                    @endif
                                                    @if (!empty($resultCard['waiting_list_url']))
                                                        <a href="{{ $resultCard['waiting_list_url'] }}" target="_blank" rel="noopener noreferrer" class="job-stage-link">Waiting List</a>
                                                    @endif
                                                </div>
                                            </article>
                                        @endforeach
                                    </div>
                                </section>
                            @endif

                            <div class="job-detail-feature-grid">
                                @if (!empty($vacancy['eligibility_sections']))
                                    <section class="detail-section-card">
                                        <h2 class="detail-section-title">{!! $icon('graduation-cap') !!}<span>Eligibility &amp; Criteria</span></h2>
                                        @foreach ($vacancy['eligibility_sections'] as $sectionTitle => $items)
                                            <div class="detail-subsection">
                                                <h3 class="detail-subsection__title">{{ $sectionTitle }}</h3>
                                                <ul class="detail-list">
                                                    @foreach ($items as $item)
                                                        <li>{{ $item }}</li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        @endforeach
                                    </section>
                                @endif

                                @if (!empty($vacancy['selection_process']))
                                    <section class="detail-section-card">
                                        <h2 class="detail-section-title">{!! $icon('check-circle') !!}<span>Selection Process</span></h2>
                                        <div class="detail-process">
                                            @foreach ($vacancy['selection_process'] as $index => $step)
                                                <div class="detail-process__item">
                                                    <span class="detail-process__number">{{ $index + 1 }}</span>
                                                    <div class="detail-process__text">{{ $step }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </section>
                                @endif

                                @if (!empty($vacancy['application_fee']))
                                    <section class="detail-section-card">
                                        <h2 class="detail-section-title">{!! $icon('wallet') !!}<span>Application Fee</span></h2>
                                        <ul class="detail-list">
                                            @foreach ($vacancy['application_fee'] as $item)
                                                <li>{{ $item }}</li>
                                            @endforeach
                                        </ul>
                                    </section>
                                @endif

                                @if (!empty($vacancy['how_to_apply']))
                                    <section class="detail-section-card">
                                        <h2 class="detail-section-title">{!! $icon('link') !!}<span>How to Apply</span></h2>
                                        <ol class="detail-steps">
                                            @foreach ($vacancy['how_to_apply'] as $item)
                                                <li>{{ $item }}</li>
                                            @endforeach
                                        </ol>
                                    </section>
                                @endif
                            </div>

                            <div class="job-detail-feature-grid job-detail-feature-grid--bottom">
                                @if (!empty($vacancy['required_documents']))
                                    <section class="detail-section-card">
                                        <h2 class="detail-section-title">{!! $icon('bookmark') !!}<span>Required Documents</span></h2>
                                        <div class="job-document-grid">
                                            @foreach ($vacancy['required_documents'] as $document)
                                                <div class="job-document-item">
                                                    {!! $icon('check-circle') !!}
                                                    <span>{{ $document }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    </section>
                                @endif

                                @if (!empty($vacancy['salary_benefits']))
                                    <section class="detail-section-card">
                                        <h2 class="detail-section-title">{!! $icon('badge-rupee') !!}<span>Salary &amp; Benefits</span></h2>
                                        <div class="job-salary-grid">
                                            @foreach ($vacancy['salary_benefits'] as $benefit)
                                                <div class="job-salary-tile">
                                                    {!! $icon($benefit['icon']) !!}
                                                    <div class="job-salary-tile__label">{{ $benefit['label'] }}</div>
                                                    <div class="job-salary-tile__value">{{ $benefit['value'] }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </section>
                                @endif
                            </div>

                            @if (!empty($vacancy['important_links']))
                                <section class="detail-section-card">
                                    <h2 class="detail-section-title">{!! $icon('external-link') !!}<span>Important Links</span></h2>
                                    <div class="job-links-grid">
                                        @foreach ($vacancy['important_links'] as $link)
                                            <a
                                                href="{{ $link['url'] }}"
                                                class="job-link-button"
                                                @if(!empty($link['external'])) target="_blank" rel="noopener noreferrer" @endif
                                            >
                                                <span class="job-link-button__copy">
                                                    {!! $icon('link') !!}
                                                    <span>{{ $link['label'] }}</span>
                                                </span>
                                                {!! $icon('external-link') !!}
                                            </a>
                                        @endforeach
                                    </div>
                                </section>
                            @endif
                        </div>

                        <aside class="job-sidebar-column">
                            @if (!empty($vacancy['quick_facts']))
                                <section class="detail-section-card job-sidebar-quick-facts">
                                    <h2 class="detail-section-title">{!! $icon('briefcase') !!}<span>Quick Facts</span></h2>
                                    <div class="job-quick-facts">
                                        @foreach ($vacancy['quick_facts'] as $fact)
                                            <div class="job-quick-facts__item">
                                                {!! $icon('check-circle') !!}
                                                <div>
                                                    <span class="job-quick-facts__label">{{ $fact['label'] }}</span>
                                                    <span class="job-quick-facts__value">{{ $fact['value'] }}</span>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </section>
                            @endif

                            <section class="job-prepare-card detail-section-card" id="job-prepare-card">
                                <div>
                                    <h2 class="job-prepare-card__title">Prepare with <span>VertexExam</span></h2>
                                    <ul class="job-prepare-card__features">
                                        @foreach ($promoFeatures as $feature)
                                            <li class="job-prepare-card__feature">
                                                {!! $icon($feature['icon']) !!}
                                                <span>{{ $feature['label'] }}</span>
                                            </li>
                                        @endforeach
                                    </ul>

                                    <div class="job-prepare-card__actions">
                                        <a href="{{ $openAppUrl }}" class="job-prepare-card__button">
                                            <span>Open VertexExam App</span>
                                            {!! $icon('arrow-right') !!}
                                        </a>
                                        <a href="{{ $downloadAppUrl }}" target="_blank" rel="noopener noreferrer">
                                            <img src="{{ asset('images/google-play-badge.svg') }}" alt="Get it on Google Play" class="job-play-badge">
                                        </a>
                                    </div>
                                </div>

                                <div class="job-phone" aria-hidden="true">
                                    <div class="job-phone__screen">
                                        <p class="job-phone__headline">Hello, Student<br>Ready to boost your preparation today?</p>
                                        <div class="job-phone__grid">
                                            <div class="job-phone__tile">{!! $icon('spark') !!}<span>AI Mentor</span></div>
                                            <div class="job-phone__tile">{!! $icon('mock') !!}<span>Mock Tests</span></div>
                                            <div class="job-phone__tile">{!! $icon('target') !!}<span>Smart Practice</span></div>
                                            <div class="job-phone__tile">{!! $icon('briefcase') !!}<span>PYQ Practice</span></div>
                                        </div>
                                        <div class="job-phone__progress">
                                            <span>Your Progress</span>
                                            <strong>Overall Performance 72%</strong>
                                            <div class="job-phone__bar"></div>
                                        </div>
                                    </div>
                                </div>
                            </section>

                            @if ($relatedUpdates->isNotEmpty())
                                <section class="detail-section-card job-related-card">
                                    <div class="job-section-head">
                                        <h2 class="detail-section-title" style="margin-bottom:0;">{!! $icon('link') !!}<span>Related Updates</span></h2>
                                        <a href="{{ route('jobs.index') }}" class="job-section-link">View All</a>
                                    </div>
                                    <div class="job-related-list">
                                        @foreach ($relatedUpdates as $update)
                                            <div class="job-related-row">
                                                <span class="job-related-badge">{{ $update['type_label'] }}</span>
                                                <div>
                                                    <div class="job-related-title">{{ $update['title'] }}</div>
                                                    <div class="job-related-meta">{{ $update['organization'] }}</div>
                                                </div>
                                                <a href="{{ $update['url'] }}" class="job-related-link">
                                                    <span>View Details</span>
                                                    {!! $icon('arrow-right') !!}
                                                </a>
                                            </div>
                                        @endforeach
                                    </div>
                                </section>
                            @endif

                            <section class="job-source-card">
                                <div class="job-source-head">
                                    <span class="job-source-icon">{!! $icon('shield') !!}</span>
                                    <div>
                                        <h2 class="job-source-title">Official Source Notice</h2>
                                        <div class="job-source-copy">{{ $vacancy['official_notice_text'] }}</div>
                                    </div>
                                </div>
                            </section>
                        </aside>
                    </div>

                    <section class="job-app-cta">
                        <div class="job-phone" aria-hidden="true">
                            <div class="job-phone__screen">
                                <p class="job-phone__headline">Hello, Student<br>Ready to boost your preparation today?</p>
                                <div class="job-phone__grid">
                                    <div class="job-phone__tile">{!! $icon('spark') !!}<span>AI Mentor</span></div>
                                    <div class="job-phone__tile">{!! $icon('mock') !!}<span>Mock Tests</span></div>
                                    <div class="job-phone__tile">{!! $icon('target') !!}<span>Smart Practice</span></div>
                                    <div class="job-phone__tile">{!! $icon('briefcase') !!}<span>PYQ Practice</span></div>
                                </div>
                                <div class="job-phone__progress">
                                    <span>Your Progress</span>
                                    <strong>Overall Performance 72%</strong>
                                    <div class="job-phone__bar"></div>
                                </div>
                            </div>
                        </div>

                        <div>
                            <h2 class="job-app-cta__title">Prepare for this exam with VertexExam</h2>
                            <p class="job-app-cta__copy">Practice mocks, analyze weak topics, recover coverage gaps, and get AI-guided exam preparation with structured tools designed for government exam aspirants.</p>

                            <div class="job-app-cta__features">
                                @foreach ($promoFeatures as $feature)
                                    <div class="job-app-cta__feature">
                                        <span class="job-app-cta__feature-icon">{!! $icon($feature['icon']) !!}</span>
                                        <span class="job-app-cta__feature-label">{{ $feature['label'] }}</span>
                                    </div>
                                @endforeach
                                <div class="job-app-cta__feature">
                                    <span class="job-app-cta__feature-icon">{!! $icon('briefcase') !!}</span>
                                    <span class="job-app-cta__feature-label">PYQ Practice</span>
                                </div>
                            </div>
                        </div>

                        <div class="job-app-cta__actions">
                            <a href="{{ $downloadAppUrl }}" target="_blank" rel="noopener noreferrer" class="job-app-cta__button job-app-cta__button--download">
                                {!! $icon('download') !!}
                                <span>Download App</span>
                            </a>
                            <a href="{{ $openAppUrl }}" class="job-app-cta__button job-app-cta__button--open">
                                <span>Open App</span>
                                {!! $icon('external-link') !!}
                            </a>
                            <a href="{{ $downloadAppUrl }}" target="_blank" rel="noopener noreferrer">
                                <img src="{{ asset('images/google-play-badge.svg') }}" alt="Get it on Google Play" class="job-play-badge">
                            </a>
                        </div>
                    </section>

                    <section class="job-disclaimer" aria-label="Disclaimer">
                        <span class="job-disclaimer__icon">{!! $icon('shield') !!}</span>
                        <p class="job-disclaimer__copy"><strong>Disclaimer:</strong> Job information is provided for student guidance only. Candidates should verify all official details, dates, fee rules, reservation conditions, and links from the official notification or official website before applying.</p>
                    </section>
                </div>
            </main>
        </div>
    </body>
</html>
