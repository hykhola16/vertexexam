@php
    $brandName = data_get($platformBranding ?? [], 'website_name', 'Vertex Exam');
    $logoUrl = data_get($platformBranding ?? [], 'website_logo_url');
    $faviconUrl = data_get($platformBranding ?? [], 'favicon_url');
    $brandDescription = 'Latest Haryana government jobs, results, admit cards, answer keys, and verified exam updates with preparation support from VertexExam.';
    $categoryMeta = [
        'all' => ['label' => 'All Updates', 'icon' => 'grid', 'color' => 'purple'],
        'job-vacancy' => ['label' => 'Job Vacancy', 'icon' => 'briefcase', 'color' => 'purple'],
        'result' => ['label' => 'Result', 'icon' => 'trophy', 'color' => 'green'],
        'admit-card' => ['label' => 'Admit Card', 'icon' => 'id-card', 'color' => 'blue'],
        'answer-key' => ['label' => 'Answer Key', 'icon' => 'key', 'color' => 'orange'],
    ];
    $quickCategoryLabels = [
        'job-vacancy' => 'Job Vacancy',
        'result' => 'Results',
        'admit-card' => 'Admit Cards',
        'answer-key' => 'Answer Keys',
    ];
    $statusMeta = [
        'open' => ['label' => 'Open', 'tone' => 'green'],
        'released' => ['label' => 'Released', 'tone' => 'green'],
        'upcoming' => ['label' => 'Upcoming', 'tone' => 'blue'],
        'closing-soon' => ['label' => 'Closing Soon', 'tone' => 'orange'],
        'closed' => ['label' => 'Closed', 'tone' => 'red'],
    ];
    $typeQuery = request('type', 'all');
    $statusQuery = request('status', 'all');
    $departmentQuery = request('department', 'all');
    $searchQuery = request('search', '');
    $latestPaginator = $latestUpdatesPaginator ?? null;
    $icon = static function (string $name): string {
        return match ($name) {
            'download' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v11"/><path d="m7 11 5 5 5-5"/><path d="M5 21h14"/></svg>',
            'menu' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16"/><path d="M4 12h16"/><path d="M4 17h16"/></svg>',
            'grid' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="3.5" width="7" height="7" rx="1.8"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.8"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.8"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.8"/></svg>',
            'briefcase' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6V4.8A1.8 1.8 0 0 1 9.8 3h4.4A1.8 1.8 0 0 1 16 4.8V6"/><rect x="3" y="6" width="18" height="14" rx="2.4"/><path d="M3 11.5h18"/><path d="M10 11.5v2h4v-2"/></svg>',
            'trophy' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3h8v2.8A4 4 0 0 1 12 9.8a4 4 0 0 1-4-4V3Z"/><path d="M6 5H4.8A1.8 1.8 0 0 0 3 6.8v.4A3.8 3.8 0 0 0 6.8 11H8"/><path d="M18 5h1.2A1.8 1.8 0 0 1 21 6.8v.4A3.8 3.8 0 0 1 17.2 11H16"/><path d="M12 10v4.2"/><path d="M8.2 21h7.6"/><path d="M9.4 17h5.2v4H9.4z"/></svg>',
            'id-card' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2.4"/><circle cx="8.2" cy="10" r="2.1"/><path d="M5.8 15.2c.9-1.6 4-1.6 4.9 0"/><path d="M13 9h5"/><path d="M13 12h5"/><path d="M13 15h3.2"/></svg>',
            'key' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="15" r="4"/><path d="M11 12 21 2"/><path d="M16 4h4v4"/><path d="M14 6h4v4"/></svg>',
            'shield' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 5 6v5.6c0 4.1 2.7 7.9 7 9.4 4.3-1.5 7-5.3 7-9.4V6l-7-3Z"/><path d="m9.2 12 1.8 1.8 3.8-4.3"/></svg>',
            'spark' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 1.8 4.8L18.6 9l-4.8 1.2L12 15 10.2 10.2 5.4 9l4.8-1.2L12 3Z"/><path d="m18.5 15.5.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7.7-1.8Z"/><path d="m5.5 15.5.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7.7-1.8Z"/></svg>',
            'mock' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="16" rx="2.4"/><path d="M8 8h8"/><path d="M8 12h4"/><path d="m8.5 16 1.4 1.4L15.8 11"/></svg>',
            'target' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="4"/><path d="M12 2v2.2"/><path d="M12 19.8V22"/><path d="M2 12h2.2"/><path d="M19.8 12H22"/></svg>',
            'bell' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6.8 9.5A5.2 5.2 0 0 1 12 4.3a5.2 5.2 0 0 1 5.2 5.2v2.6c0 .9.3 1.8.9 2.5l1 1.3H4.9l1-1.3c.6-.7.9-1.6.9-2.5V9.5Z"/><path d="M10 19a2 2 0 0 0 4 0"/></svg>',
            'search' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg>',
            'arrow-right' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m13 5 7 7-7 7"/></svg>',
            'arrow-down' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="m5 12 7 7 7-7"/></svg>',
            'calendar' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2.4"/><path d="M8 3v4"/><path d="M16 3v4"/><path d="M3 10h18"/></svg>',
            'home' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m4 11.5 8-6 8 6"/><path d="M6.5 10.6V20h11V10.6"/></svg>',
            default => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/></svg>',
        };
    };
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <title>Jobs & Exam Updates | {{ $brandName }}</title>
        <meta name="description" content="{{ $brandDescription }}">
        @if ($faviconUrl)
            <link rel="icon" type="image/png" href="{{ $faviconUrl }}">
        @endif
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
        @viteReactRefresh
        @vite(['resources/js/app.js'])
        <style>
            :root {
                color-scheme: light;
                --jobs-bg: #F7F8FC;
                --jobs-white: #FFFFFF;
                --jobs-text: #0F172A;
                --jobs-secondary: #475569;
                --jobs-muted: #64748B;
                --jobs-light-muted: #94A3B8;
                --jobs-border: #E5E7EB;
                --jobs-soft-border: #EEF2F7;
                --jobs-purple: #5B21B6;
                --jobs-purple-secondary: #7C3AED;
                --jobs-purple-dark: #4C1D95;
                --jobs-purple-soft: #F3E8FF;
                --jobs-indigo: #4F46E5;
                --jobs-blue: #2563EB;
                --jobs-blue-soft: #DBEAFE;
                --jobs-orange: #F97316;
                --jobs-orange-dark: #EA580C;
                --jobs-orange-soft: #FFEDD5;
                --jobs-green: #10B981;
                --jobs-green-dark: #047857;
                --jobs-green-soft: #DCFCE7;
                --jobs-red: #EF4444;
                --jobs-red-soft: #FEE2E2;
                --jobs-shadow: 0 18px 42px rgba(15, 23, 42, 0.08);
                --jobs-soft-shadow: 0 16px 38px rgba(15, 23, 42, 0.06);
                --jobs-page-width: 1240px;
            }

            * {
                box-sizing: border-box;
            }

            html,
            body {
                margin: 0;
                padding: 0;
                min-width: 0;
                max-width: 100%;
                overflow-x: hidden;
                background: var(--jobs-bg);
                color: var(--jobs-text);
                font-family: 'Poppins', Inter, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            }

            body {
                word-break: normal;
                overflow-wrap: normal;
            }

            a,
            button,
            input,
            select {
                font: inherit;
            }

            a {
                color: inherit;
                text-decoration: none;
            }

            img,
            svg {
                max-width: 100%;
                display: block;
            }

            .jobs-shell h1,
            .jobs-shell h2,
            .jobs-shell h3,
            .jobs-shell h4,
            .jobs-shell a,
            .jobs-shell button,
            .jobs-shell label,
            .jobs-shell span,
            .jobs-shell th,
            .jobs-shell td,
            .jobs-shell .badge,
            .jobs-shell .jobs-nav__link,
            .jobs-shell .jobs-btn,
            .jobs-shell .jobs-section__link,
            .jobs-shell .jobs-download-btn,
            .jobs-shell .jobs-table-type,
            .jobs-shell .jobs-play-badge {
                word-break: normal;
                overflow-wrap: normal;
                hyphens: none;
            }

            [x-cloak] {
                display: none !important;
            }

            .sr-only {
                position: absolute;
                width: 1px;
                height: 1px;
                padding: 0;
                margin: -1px;
                overflow: hidden;
                clip: rect(0, 0, 0, 0);
                white-space: nowrap;
                border: 0;
            }

            .jobs-shell {
                min-height: 100vh;
                background:
                    radial-gradient(circle at 0% 0%, rgba(124, 58, 237, 0.08), transparent 24%),
                    radial-gradient(circle at 100% 18%, rgba(249, 115, 22, 0.08), transparent 26%),
                    var(--jobs-bg);
            }

            .jobs-container {
                width: min(1240px, calc(100% - 40px));
                margin: 0 auto;
                padding: 0;
                min-width: 0;
            }

            .jobs-navbar {
                position: sticky;
                top: 0;
                z-index: 30;
                background: #FFFFFF;
                backdrop-filter: blur(18px);
                border-bottom: 1px solid rgba(229, 231, 235, 0.88);
            }

            .jobs-navbar__row {
                height: 76px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 22px;
                min-width: 0;
            }

            .jobs-brand {
                display: inline-flex;
                align-items: center;
                gap: 12px;
                min-width: 205px;
                flex-shrink: 0;
            }

            .jobs-brand__logo {
                width: 44px;
                height: 44px;
                border-radius: 14px;
                object-fit: contain;
                background: #fff;
                box-shadow: 0 12px 28px rgba(37, 99, 235, 0.18);
                padding: 2px;
                flex-shrink: 0;
            }

            .jobs-brand__fallback {
                width: 44px;
                height: 44px;
                border-radius: 14px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                background: linear-gradient(135deg, var(--jobs-purple), var(--jobs-purple-secondary));
                color: #fff;
                font-size: 20px;
                font-weight: 900;
                flex-shrink: 0;
            }

            .jobs-brand__copy {
                min-width: 0;
            }

            .jobs-brand__name {
                font-size: 24px;
                font-weight: 900;
                line-height: 1;
                letter-spacing: -0.04em;
                white-space: nowrap;
            }

            .jobs-brand__name span:first-child {
                color: #111111;
            }

            .jobs-brand__name span:last-child {
                color: var(--jobs-purple-secondary);
            }

            .jobs-brand__tagline {
                margin-top: 4px;
                font-size: 9.5px;
                font-weight: 500;
                color: var(--jobs-secondary);
                white-space: nowrap;
            }

            .jobs-nav {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 22px;
                flex: 1 1 auto;
                min-width: 0;
                flex-wrap: nowrap;
            }

            .jobs-nav__link {
                position: relative;
                font-size: 13px;
                font-weight: 700;
                color: var(--jobs-text);
                padding: 8px 0;
                line-height: 1;
                white-space: nowrap;
                transition: color 160ms ease;
            }

            .jobs-nav__link:hover,
            .jobs-nav__link:focus-visible {
                color: var(--jobs-purple);
            }

            .jobs-nav__link--active {
                color: var(--jobs-purple);
            }

            .jobs-nav__link--active::after {
                content: '';
                position: absolute;
                left: 0;
                right: 0;
                bottom: -8px;
                height: 3px;
                border-radius: 999px;
                background: var(--jobs-purple);
            }

            .jobs-navbar__actions {
                display: flex;
                align-items: center;
                gap: 12px;
            }

            .jobs-download-btn {
                min-width: 142px;
                height: 46px;
                padding: 0 18px;
                border-radius: 12px;
                border: 0;
                background: linear-gradient(135deg, var(--jobs-purple), var(--jobs-purple-secondary));
                color: #fff;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                font-size: 13.5px;
                font-weight: 800;
                white-space: nowrap;
                box-shadow: 0 14px 30px rgba(91, 33, 182, 0.22);
            }

            .jobs-download-btn svg,
            .jobs-search-btn svg,
            .jobs-action-link svg,
            .jobs-load-more svg {
                width: 16px;
                height: 16px;
                flex-shrink: 0;
            }

            .jobs-mobile-menu-button {
                display: none;
                width: 44px;
                height: 44px;
                border-radius: 12px;
                border: 1px solid var(--jobs-soft-border);
                background: #fff;
                color: var(--jobs-text);
                align-items: center;
                justify-content: center;
                box-shadow: 0 10px 24px rgba(15, 23, 42, 0.06);
            }

            .jobs-mobile-menu-button svg {
                width: 26px;
                height: 26px;
            }

            .jobs-mobile-drawer {
                display: none;
                padding: 0 0 14px;
            }

            .jobs-mobile-drawer__panel {
                background: #fff;
                border: 1px solid var(--jobs-border);
                border-radius: 20px;
                box-shadow: var(--jobs-soft-shadow);
                padding: 10px;
                display: grid;
                gap: 6px;
            }

            .jobs-mobile-drawer__link {
                padding: 12px 14px;
                border-radius: 14px;
                font-size: 14px;
                font-weight: 700;
                color: var(--jobs-text);
            }

            .jobs-mobile-drawer__link--active {
                background: var(--jobs-purple-soft);
                color: var(--jobs-purple);
            }

            .jobs-main {
                padding: 12px 0 24px;
            }

            .jobs-stack {
                display: grid;
                grid-template-columns: minmax(0, 1fr);
                gap: 0;
                min-width: 0;
            }

            .jobs-hero {
                position: relative;
                overflow: hidden;
                margin-top: 0;
                border-radius: 28px;
                padding: 36px 38px;
                min-height: 410px;
                display: grid;
                grid-template-columns: minmax(0, 1.25fr) minmax(360px, 0.75fr);
                gap: 30px;
                align-items: center;
                background: linear-gradient(135deg, #FFFFFF 0%, #F7EEFF 42%, #FFF1E7 100%);
                border: 1px solid #EDE9FE;
                box-shadow: 0 24px 60px rgba(15, 23, 42, 0.08);
            }

            .jobs-hero::before {
                content: '';
                position: absolute;
                inset: 18% 8% auto auto;
                width: 164px;
                height: 164px;
                border-radius: 999px;
                background: radial-gradient(circle, rgba(249, 115, 22, 0.18), transparent 68%);
                opacity: 0.9;
                pointer-events: none;
            }

            .jobs-hero::after {
                content: '';
                position: absolute;
                right: 30%;
                top: 23%;
                width: 180px;
                height: 160px;
                background-image: radial-gradient(rgba(124, 58, 237, 0.18) 1.1px, transparent 1.1px);
                background-size: 14px 14px;
                opacity: 0.55;
                transform: rotate(8deg);
                pointer-events: none;
            }

            .jobs-hero__content,
            .jobs-hero__promo,
            .jobs-category-tabs,
            .jobs-filter-card,
            .jobs-section,
            .jobs-cta,
            .jobs-disclaimer {
                min-width: 0;
                max-width: 100%;
            }

            .jobs-pill {
                display: inline-flex;
                align-items: center;
                height: 30px;
                padding: 0 13px;
                border-radius: 999px;
                background: var(--jobs-purple-soft);
                color: var(--jobs-purple);
                font-size: 12px;
                font-weight: 800;
                margin-bottom: 18px;
                white-space: nowrap;
            }

            .jobs-hero__title {
                margin: 0;
                max-width: 650px;
                font-size: clamp(40px, 4vw, 48px);
                line-height: 1.08;
                font-weight: 900;
                letter-spacing: -0.04em;
                color: var(--jobs-text);
            }

            .jobs-hero__title span {
                color: var(--jobs-purple);
            }

            .jobs-hero__intro {
                min-width: 0;
            }

            .jobs-hero__phone-mobile {
                display: none;
            }

            .jobs-hero__subtitle {
                margin: 18px 0 0;
                max-width: 640px;
                font-size: 16px;
                line-height: 1.72;
                color: #334155;
            }

            .jobs-quick-badges {
                margin-top: 26px;
                display: grid;
                grid-template-columns: repeat(5, minmax(0, 1fr));
                gap: 12px;
            }

            .jobs-quick-badge {
                min-height: 72px;
                border-radius: 16px;
                background: rgba(255, 255, 255, 0.85);
                border: 1px solid var(--jobs-soft-border);
                box-shadow: 0 10px 22px rgba(15, 23, 42, 0.04);
                display: grid;
                grid-template-columns: 36px minmax(0, 1fr);
                align-items: center;
                justify-content: flex-start;
                gap: 10px;
                padding: 10px;
                font-size: 12px;
                font-weight: 700;
                line-height: 1.25;
                color: var(--jobs-text);
                text-align: left;
            }

            .jobs-quick-badge__icon,
            .jobs-tab__icon,
            .jobs-card__icon,
            .jobs-mobile-update__icon,
            .jobs-disclaimer__icon,
            .jobs-cta-feature__icon {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }

            .jobs-quick-badge__icon {
                width: 36px;
                height: 36px;
                border-radius: 12px;
            }

            .jobs-quick-badge__icon svg {
                width: 24px;
                height: 24px;
            }

            .jobs-hero__promo {
                width: 100%;
                min-width: 360px;
                max-width: 420px;
                justify-self: end;
                background: #fff;
                border: 1px solid var(--jobs-border);
                border-radius: 26px;
                padding: 26px;
                box-shadow: 0 24px 55px rgba(15, 23, 42, 0.12);
                display: grid;
                grid-template-columns: minmax(0, 1fr) 145px;
                gap: 18px;
                align-items: center;
            }

            .jobs-promo__aside {
                display: grid;
                justify-items: center;
                gap: 12px;
                align-content: center;
            }

            .jobs-promo__actions {
                margin-top: 18px;
                display: grid;
                gap: 10px;
                width: 100%;
                justify-items: start;
            }

            .jobs-alerts-btn {
                min-height: 46px;
                padding: 0 18px;
                border-radius: 14px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                background: linear-gradient(135deg, var(--jobs-violet), var(--jobs-purple));
                color: #fff;
                font-size: 13px;
                font-weight: 800;
                box-shadow: 0 16px 28px rgba(91, 33, 182, 0.18);
            }

            .jobs-promo__title {
                margin: 0;
                font-size: 25px;
                line-height: 1.15;
                font-weight: 900;
                color: var(--jobs-text);
            }

            .jobs-promo__title span {
                color: var(--jobs-purple);
            }

            .jobs-promo__features {
                display: grid;
                gap: 11px;
                margin: 18px 0 0;
                padding: 0;
                list-style: none;
            }

            .jobs-promo__feature {
                display: flex;
                align-items: center;
                gap: 10px;
                font-size: 13.5px;
                line-height: 1.4;
                font-weight: 500;
                color: var(--jobs-text);
            }

            .jobs-promo__feature svg {
                width: 18px;
                height: 18px;
                color: var(--jobs-purple-secondary);
                flex-shrink: 0;
            }

            .jobs-play-badge {
                display: block;
                width: 145px;
                height: auto;
                margin-top: 12px;
                object-fit: contain;
            }

            .jobs-phone {
                width: 145px;
                height: 265px;
                border-radius: 28px;
                background: #0b0b17;
                padding: 9px;
                box-shadow: 0 24px 50px rgba(15, 23, 42, 0.28);
                position: relative;
                margin-left: auto;
            }

            .jobs-phone::before {
                content: '';
                position: absolute;
                left: 50%;
                top: 8px;
                transform: translateX(-50%);
                width: 70px;
                height: 16px;
                border-radius: 999px;
                background: #111827;
                z-index: 2;
            }

            .jobs-phone__screen {
                height: 100%;
                border-radius: 22px;
                background: linear-gradient(180deg, #5B21B6 0%, #6D28D9 38%, #FFFFFF 38.5%, #FFFFFF 100%);
                padding: 20px 12px 12px;
                display: grid;
                grid-template-rows: auto auto 1fr auto;
                gap: 10px;
                overflow: hidden;
            }

            .jobs-phone__headline {
                color: #fff;
                font-size: 10px;
                line-height: 1.45;
                font-weight: 700;
                margin: 0;
            }

            .jobs-phone__mini-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 8px;
            }

            .jobs-phone__mini-card {
                border-radius: 10px;
                background: rgba(255, 255, 255, 0.98);
                border: 1px solid #EEF2F7;
                min-height: 44px;
                padding: 6px;
                display: grid;
                place-items: center;
                gap: 3px;
                color: var(--jobs-text);
                font-size: 6.5px;
                font-weight: 700;
                text-align: center;
            }

            .jobs-phone__mini-card svg {
                width: 12px;
                height: 12px;
            }

            .jobs-phone__progress {
                margin-top: auto;
                border-radius: 12px;
                background: #fff;
                border: 1px solid #EEF2F7;
                padding: 8px;
            }

            .jobs-phone__progress span {
                display: block;
                font-size: 7px;
                color: var(--jobs-muted);
                font-weight: 700;
            }

            .jobs-phone__progress strong {
                display: block;
                margin-top: 4px;
                font-size: 7.5px;
                font-weight: 800;
                color: var(--jobs-text);
            }

            .jobs-phone__bar {
                margin-top: 6px;
                height: 6px;
                border-radius: 999px;
                background: #E9D5FF;
                overflow: hidden;
            }

            .jobs-phone__bar::after {
                content: '';
                display: block;
                width: 72%;
                height: 100%;
                background: linear-gradient(135deg, var(--jobs-purple), var(--jobs-purple-secondary));
            }

            .jobs-category-tabs,
            .jobs-filter-card,
            .jobs-table-shell {
                background: #fff;
                border: 1px solid var(--jobs-border);
                box-shadow: var(--jobs-soft-shadow);
            }

            .jobs-category-tabs {
                margin-top: 16px;
                border-radius: 22px;
                padding: 7px;
                min-height: 66px;
                display: grid;
                grid-template-columns: repeat(5, 1fr);
                gap: 0;
            }

            .jobs-tab {
                min-width: 0;
                height: 52px;
                border-radius: 15px;
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 9px;
                font-size: 13.5px;
                font-weight: 800;
                color: var(--jobs-text);
                background: transparent;
                text-align: center;
                padding: 0 10px;
                white-space: nowrap;
            }

            .jobs-tab__icon {
                width: 20px;
                height: 20px;
            }

            .jobs-tab__icon svg {
                width: 20px;
                height: 20px;
            }

            .jobs-tab__label {
                display: block;
                color: inherit;
                line-height: 1.2;
                text-align: center;
            }

            .jobs-tab--active {
                background: linear-gradient(135deg, var(--jobs-purple), #6D28D9);
                color: #fff;
                box-shadow: 0 14px 28px rgba(91, 33, 182, 0.25);
            }

            .jobs-filter-card {
                margin-top: 14px;
                border-radius: 22px;
                padding: 17px;
            }

            .jobs-filter-form {
                display: grid;
                grid-template-columns: minmax(280px, 1.6fr) minmax(145px, 0.75fr) minmax(175px, 0.9fr) minmax(130px, 0.65fr) 170px;
                gap: 13px;
                align-items: end;
                min-width: 0;
            }

            .jobs-field {
                min-width: 0;
            }

            .jobs-field__label {
                display: block;
                margin-bottom: 5px;
                font-size: 10.5px;
                color: var(--jobs-muted);
                font-weight: 700;
                white-space: nowrap;
            }

            .jobs-input,
            .jobs-select {
                width: 100%;
                height: 50px;
                border-radius: 12px;
                border: 1px solid #CBD5E1;
                background: #fff;
                padding: 0 14px;
                font-size: 13.5px;
                color: var(--jobs-text);
                outline: none;
                transition: border-color 160ms ease, box-shadow 160ms ease;
                min-width: 0;
            }

            .jobs-input:focus,
            .jobs-select:focus {
                border-color: var(--jobs-purple-secondary);
                box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.10);
            }

            .jobs-input::placeholder {
                color: var(--jobs-light-muted);
            }

            .jobs-search-field {
                position: relative;
            }

            .jobs-search-field__icon {
                position: absolute;
                right: 14px;
                top: 50%;
                transform: translateY(-50%);
                color: var(--jobs-light-muted);
                width: 18px;
                height: 18px;
                pointer-events: none;
            }

            .jobs-search-field__icon svg {
                width: 18px;
                height: 18px;
            }

            .jobs-input--search {
                padding-right: 42px;
            }

            .jobs-search-btn {
                width: 100%;
                height: 50px;
                border-radius: 13px;
                border: 0;
                background: linear-gradient(135deg, var(--jobs-purple), var(--jobs-purple-secondary));
                color: #fff;
                font-size: 13.5px;
                font-weight: 900;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                white-space: nowrap;
                box-shadow: 0 14px 28px rgba(91, 33, 182, 0.22);
            }

            .jobs-section {
                min-width: 0;
            }

            .jobs-section__header {
                margin-top: 24px;
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 16px;
                width: 100%;
            }

            .jobs-section__title {
                margin: 0;
                font-size: 22px;
                font-weight: 900;
                color: var(--jobs-text);
            }

            .jobs-section__link {
                display: inline-flex;
                align-items: center;
                gap: 7px;
                font-size: 13.5px;
                font-weight: 800;
                color: var(--jobs-purple);
                white-space: nowrap;
                flex-shrink: 0;
            }

            .jobs-featured-grid {
                margin-top: 14px;
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 18px;
                min-width: 0;
            }

            .jobs-card {
                position: relative;
                overflow: hidden;
                min-height: 330px;
                background: #fff;
                border: 1px solid var(--jobs-border);
                border-radius: 22px;
                padding: 18px;
                box-shadow: var(--jobs-shadow);
                display: flex;
                flex-direction: column;
                justify-content: space-between;
                min-width: 0;
            }

            .jobs-card__status {
                position: absolute;
                top: 16px;
                right: 16px;
                height: 23px;
                padding: 0 8px;
                border-radius: 999px;
                font-size: 9.5px;
                font-weight: 900;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                text-transform: uppercase;
                white-space: nowrap;
            }

            .jobs-card__icon {
                width: 46px;
                height: 46px;
                border-radius: 14px;
                margin-bottom: 12px;
            }

            .jobs-card__icon svg,
            .jobs-mobile-update__icon svg,
            .jobs-disclaimer__icon svg,
            .jobs-cta-feature__icon svg {
                width: 24px;
                height: 24px;
            }

            .jobs-card__badge,
            .jobs-table-type,
            .jobs-mobile-update__badge {
                height: 23px;
                padding: 0 8px;
                border-radius: 999px;
                font-size: 9.5px;
                font-weight: 900;
                text-transform: uppercase;
                letter-spacing: 0.3px;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                white-space: nowrap;
            }

            .jobs-card__title {
                margin: 12px 0 0;
                font-size: 16.5px;
                font-weight: 900;
                line-height: 1.35;
                color: var(--jobs-text);
                display: -webkit-box;
                -webkit-line-clamp: 3;
                -webkit-box-orient: vertical;
                overflow: hidden;
            }

            .jobs-card__org {
                margin-top: 7px;
                font-size: 12.5px;
                line-height: 1.45;
                color: var(--jobs-secondary);
                font-weight: 500;
            }

            .jobs-card__meta {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
                margin-top: 16px;
            }

            .jobs-meta-item {
                min-width: 0;
            }

            .jobs-meta-item__line {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                font-size: 10.5px;
                color: var(--jobs-muted);
                font-weight: 700;
            }

            .jobs-meta-item__line svg {
                width: 15px;
                height: 15px;
            }

            .jobs-meta-item__value {
                margin-top: 5px;
                font-size: 12px;
                line-height: 1.35;
                font-weight: 800;
                color: var(--jobs-text);
            }

            .jobs-meta-item__value--important {
                color: var(--jobs-red);
            }

            .jobs-card__description {
                margin-top: 14px;
                min-height: 58px;
                font-size: 12.5px;
                line-height: 1.55;
                color: #334155;
                display: -webkit-box;
                -webkit-line-clamp: 3;
                -webkit-box-orient: vertical;
                overflow: hidden;
            }

            .jobs-card__mobile-date {
                display: none;
            }

            .jobs-card__actions {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 9px;
                margin-top: 16px;
            }

            .jobs-btn {
                height: 40px;
                border-radius: 10px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                text-align: center;
                font-size: 11.5px;
                font-weight: 900;
                padding: 0 10px;
                line-height: 1;
                white-space: nowrap;
            }

            .jobs-btn--outline {
                background: #fff;
                border: 1.5px solid currentColor;
            }

            .jobs-btn--fill {
                border: 0;
                color: #fff;
            }

            .jobs-table-shell {
                margin-top: 14px;
                border-radius: 22px;
                overflow: hidden;
            }

            .jobs-table-wrap {
                overflow-x: auto;
            }

            .jobs-table {
                width: 100%;
                border-collapse: collapse;
                table-layout: fixed;
            }

            .jobs-table th {
                height: 48px;
                background: #F8F7FF;
                font-size: 9.5px;
                letter-spacing: 0.8px;
                text-transform: uppercase;
                color: var(--jobs-muted);
                font-weight: 900;
                text-align: left;
                padding: 0 14px;
            }

            .jobs-table td {
                padding: 12px 14px;
                font-size: 12px;
                line-height: 1.4;
                border-bottom: 1px solid var(--jobs-soft-border);
                vertical-align: middle;
            }

            .jobs-table tbody tr:hover {
                background: #FBFAFF;
            }

            .jobs-table__title {
                font-weight: 800;
                color: var(--jobs-text);
            }

            .jobs-table__org {
                color: var(--jobs-secondary);
                font-weight: 500;
            }

            .jobs-table__date {
                font-weight: 800;
                color: var(--jobs-red);
            }

            .jobs-action-link {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                color: var(--jobs-purple);
                font-size: 12px;
                font-weight: 900;
                white-space: nowrap;
            }

            .jobs-load-more {
                margin: 16px auto 0;
                height: 42px;
                padding: 0 22px;
                border-radius: 12px;
                border: 1.5px solid var(--jobs-purple-secondary);
                color: var(--jobs-purple);
                background: #fff;
                font-size: 12.5px;
                font-weight: 900;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                white-space: nowrap;
            }

            .jobs-pagination {
                margin-top: 18px;
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 12px;
                flex-wrap: wrap;
            }

            .jobs-pagination__status {
                font-size: 13px;
                font-weight: 700;
                color: var(--jobs-secondary);
            }

            .jobs-mobile-latest {
                display: none;
                margin-top: 14px;
            }

            .jobs-mobile-update {
                background: #fff;
                border: 1px solid var(--jobs-soft-border);
                border-radius: 16px;
                padding: 11px 12px;
                margin-bottom: 0;
                display: grid;
                grid-template-columns: 40px minmax(0, 1fr) auto;
                gap: 10px;
                align-items: center;
                min-height: 88px;
                min-width: 0;
                border-bottom: 1px solid var(--jobs-soft-border);
            }

            .jobs-mobile-update__icon {
                width: 40px;
                height: 40px;
                border-radius: 12px;
            }

            .jobs-mobile-update__content {
                min-width: 0;
            }

            .jobs-mobile-update__title {
                font-size: 12.5px;
                font-weight: 900;
                line-height: 1.35;
                color: var(--jobs-text);
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
            }

            .jobs-mobile-update__org {
                margin-top: 4px;
                font-size: 10.5px;
                color: var(--jobs-secondary);
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .jobs-mobile-update__meta {
                display: flex;
                flex-wrap: wrap;
                gap: 7px;
                margin-top: 6px;
                align-items: center;
            }

            .jobs-mobile-update__date {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                font-size: 9.5px;
                font-weight: 700;
                color: var(--jobs-red);
            }

            .jobs-mobile-update__date svg {
                width: 14px;
                height: 14px;
            }

            .jobs-mobile-update__action {
                display: inline-flex;
                align-items: center;
                gap: 4px;
                color: var(--jobs-purple);
                font-size: 10.5px;
                font-weight: 900;
                white-space: nowrap;
                align-self: center;
            }

            .jobs-cta {
                margin-top: 24px;
                border-radius: 28px;
                padding: 28px 32px;
                min-height: 220px;
                background: linear-gradient(135deg, #2E1065 0%, #5B21B6 45%, #F97316 100%);
                color: #fff;
                display: grid;
                grid-template-columns: 180px minmax(0, 1fr) 210px;
                gap: 26px;
                align-items: center;
                overflow: hidden;
                box-shadow: 0 24px 60px rgba(91, 33, 182, 0.22);
            }

            .jobs-cta .jobs-phone {
                width: 172px;
                height: 250px;
                margin-left: 0;
                transform: translateY(22px);
            }

            .jobs-cta__title {
                margin: 0;
                font-size: 29px;
                line-height: 1.15;
                font-weight: 900;
            }

            .jobs-cta__copy {
                margin-top: 14px;
                font-size: 14.5px;
                line-height: 1.55;
                color: rgba(255, 255, 255, 0.88);
                max-width: 620px;
            }

            .jobs-cta__features {
                display: grid;
                grid-template-columns: repeat(5, minmax(0, 1fr));
                gap: 14px;
                margin-top: 20px;
            }

            .jobs-cta-feature {
                display: grid;
                justify-items: center;
                gap: 10px;
                text-align: center;
                min-width: 0;
            }

            .jobs-cta-feature__icon {
                width: 40px;
                height: 40px;
                border-radius: 999px;
                border: 1px solid rgba(255, 255, 255, 0.35);
            }

            .jobs-cta-feature__label {
                font-size: 10.5px;
                line-height: 1.3;
                font-weight: 600;
                color: rgba(255, 255, 255, 0.88);
            }

            .jobs-cta__actions {
                display: grid;
                justify-content: end;
                gap: 12px;
            }

            .jobs-cta__actions .jobs-play-badge {
                width: 150px;
                margin-top: 4px;
            }

            .jobs-disclaimer {
                margin-top: 16px;
                background: #fff;
                border: 1px solid var(--jobs-border);
                border-radius: 18px;
                padding: 14px 18px;
                min-height: 62px;
                display: flex;
                align-items: center;
                gap: 13px;
                box-shadow: 0 12px 26px rgba(15, 23, 42, 0.04);
            }

            .jobs-disclaimer__icon {
                width: 38px;
                height: 38px;
                border-radius: 12px;
                background: var(--jobs-purple-soft);
                color: var(--jobs-purple);
            }

            .jobs-disclaimer__text {
                font-size: 12px;
                line-height: 1.55;
                color: #334155;
            }

            .jobs-disclaimer__text strong {
                font-weight: 800;
            }

            .jobs-empty {
                border-radius: 18px;
                border: 1px dashed var(--jobs-border);
                background: rgba(255, 255, 255, 0.8);
                padding: 20px;
                font-size: 14px;
                color: var(--jobs-secondary);
                text-align: center;
            }

            .jobs-bottom-nav {
                display: none;
            }

            .jobs-color--purple {
                color: var(--jobs-purple);
            }

            .jobs-color--blue {
                color: var(--jobs-blue);
            }

            .jobs-color--green {
                color: var(--jobs-green);
            }

            .jobs-color--orange {
                color: var(--jobs-orange);
            }

            .jobs-bg--purple {
                background: var(--jobs-purple-soft);
            }

            .jobs-bg--blue {
                background: var(--jobs-blue-soft);
            }

            .jobs-bg--green {
                background: var(--jobs-green-soft);
            }

            .jobs-bg--orange {
                background: var(--jobs-orange-soft);
            }

            .jobs-status--green {
                background: var(--jobs-green-soft);
                color: var(--jobs-green-dark);
            }

            .jobs-status--blue {
                background: var(--jobs-blue-soft);
                color: #1D4ED8;
            }

            .jobs-status--orange {
                background: var(--jobs-orange-soft);
                color: var(--jobs-orange-dark);
            }

            .jobs-status--red {
                background: var(--jobs-red-soft);
                color: var(--jobs-red);
            }

            .jobs-btn--purple {
                color: var(--jobs-purple);
            }

            .jobs-btn--blue {
                color: var(--jobs-blue);
            }

            .jobs-btn--green {
                color: var(--jobs-green-dark);
            }

            .jobs-btn--orange {
                color: var(--jobs-orange-dark);
            }

            .jobs-btn--fill.jobs-btn--purple {
                background: linear-gradient(135deg, var(--jobs-purple), var(--jobs-purple-secondary));
                color: #fff;
            }

            .jobs-btn--fill.jobs-btn--blue {
                background: linear-gradient(135deg, var(--jobs-blue), #1D4ED8);
                color: #fff;
            }

            .jobs-btn--fill.jobs-btn--green {
                background: linear-gradient(135deg, var(--jobs-green), #059669);
                color: #fff;
            }

            .jobs-btn--fill.jobs-btn--orange {
                background: linear-gradient(135deg, var(--jobs-orange), var(--jobs-orange-dark));
                color: #fff;
            }

            .jobs-table col:nth-child(1) { width: 150px; }
            .jobs-table col:nth-child(2) { width: 280px; }
            .jobs-table col:nth-child(3) { width: 250px; }
            .jobs-table col:nth-child(4) { width: 140px; }
            .jobs-table col:nth-child(5) { width: 120px; }
            .jobs-table col:nth-child(6) { width: 125px; }

            @media (max-width: 1180px) {
                .jobs-hero {
                    padding: 32px;
                    grid-template-columns: minmax(0, 1.08fr) minmax(320px, 0.92fr);
                }

                .jobs-hero__promo {
                    min-width: 320px;
                    padding: 24px;
                    grid-template-columns: minmax(0, 1fr) 132px;
                }

                .jobs-featured-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }

                .jobs-filter-form {
                    grid-template-columns: minmax(240px, 1.4fr) repeat(3, minmax(150px, 1fr)) 170px;
                }
            }

            @media (max-width: 1100px) {
                .jobs-container {
                    width: min(1240px, calc(100% - 32px));
                }

                .jobs-nav {
                    gap: 14px;
                }

                .jobs-nav__link {
                    font-size: 12px;
                }

                .jobs-download-btn {
                    min-width: 136px;
                }

                .jobs-featured-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }

                .jobs-cta {
                    grid-template-columns: 170px minmax(0, 1fr) 190px;
                }
            }

            @media (max-width: 960px) {
                .jobs-hero {
                    grid-template-columns: minmax(0, 1fr);
                    min-height: auto;
                }

                .jobs-hero__promo {
                    min-width: 0;
                    justify-self: stretch;
                    max-width: none;
                }

                .jobs-filter-form {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }

                .jobs-filter-form > .jobs-field:first-child {
                    grid-column: 1 / -1;
                }

                .jobs-cta {
                    grid-template-columns: minmax(0, 1fr);
                    justify-items: start;
                }

                .jobs-cta .jobs-phone {
                    transform: none;
                }

                .jobs-cta__actions {
                    justify-content: start;
                }
            }

            @media (max-width: 900px) {
                .jobs-container {
                    width: calc(100% - 28px);
                }

                .jobs-main {
                    padding-bottom: calc(78px + env(safe-area-inset-bottom));
                }

                .jobs-navbar__row {
                    height: 70px;
                    gap: 10px;
                }

                .jobs-nav,
                .jobs-navbar__actions .jobs-download-btn {
                    display: none;
                }

                .jobs-mobile-menu-button {
                    display: inline-flex;
                }

                .jobs-mobile-drawer {
                    display: block;
                }

                .jobs-brand__logo,
                .jobs-brand__fallback {
                    width: 38px;
                    height: 38px;
                    border-radius: 12px;
                }

                .jobs-brand__name {
                    font-size: 20px;
                }

                .jobs-brand__tagline {
                    font-size: 8.5px;
                }

                .jobs-brand {
                    min-width: 0;
                    max-width: calc(100% - 54px);
                    gap: 10px;
                    flex: 1 1 auto;
                }

                .jobs-brand__copy {
                    min-width: 0;
                    overflow: hidden;
                }

                .jobs-brand__name,
                .jobs-brand__tagline {
                    overflow: hidden;
                    text-overflow: ellipsis;
                }

                .jobs-navbar__actions {
                    flex-shrink: 0;
                    min-width: auto;
                    margin-left: auto;
                }

                .jobs-stack {
                    gap: 18px;
                }

                .jobs-hero {
                    width: 100%;
                    max-width: 100%;
                    margin-top: 8px;
                    border-radius: 22px;
                    padding: 18px 12px 18px;
                    gap: 16px;
                }

                .jobs-hero__content,
                .jobs-hero__intro {
                    width: 100%;
                    max-width: 100%;
                }

                .jobs-hero__intro > div:first-child {
                    min-width: 0;
                }

                .jobs-pill {
                    height: 26px;
                    padding: 0 10px;
                    font-size: 10.5px;
                    margin-bottom: 12px;
                }

                .jobs-hero__intro {
                    display: grid;
                    grid-template-columns: minmax(0, 1fr) 92px;
                    gap: 10px;
                    align-items: start;
                }

                .jobs-hero__phone-mobile {
                    display: block;
                    margin-top: 28px;
                }

                .jobs-hero__phone-mobile .jobs-phone {
                    width: 88px;
                    height: 186px;
                    margin-left: auto;
                }

                .jobs-hero__phone-mobile .jobs-phone::before {
                    width: 52px;
                    height: 12px;
                }

                .jobs-hero__title {
                    font-size: 28px;
                    line-height: 1.16;
                }

                .jobs-hero__subtitle {
                    margin-top: 12px;
                    font-size: 13.5px;
                    line-height: 1.65;
                    max-width: 100%;
                }

                .jobs-quick-badges {
                    gap: 7px;
                    margin-top: 18px;
                }

                .jobs-quick-badge {
                    min-width: 0;
                    min-height: 84px;
                    display: flex;
                    flex-direction: column;
                    gap: 8px;
                    padding: 9px 4px;
                    font-size: 10.5px;
                    line-height: 1.25;
                    text-align: center;
                }

                .jobs-quick-badge__icon {
                    width: 30px;
                    height: 30px;
                    border-radius: 10px;
                }

                .jobs-quick-badge__icon svg {
                    width: 20px;
                    height: 20px;
                }

                .jobs-hero__promo {
                    margin-top: 16px;
                    width: 100%;
                    padding: 16px;
                    grid-template-columns: minmax(0, 1fr) 128px;
                    gap: 12px;
                    min-width: 0;
                }

                .jobs-promo__title {
                    font-size: 18px;
                    line-height: 1.25;
                }

                .jobs-promo__features {
                    gap: 8px;
                    margin-top: 11px;
                }

                .jobs-promo__feature {
                    font-size: 11.5px;
                    line-height: 1.35;
                    font-weight: 600;
                }

                .jobs-promo__feature svg {
                    width: 14px;
                    height: 14px;
                }

                .jobs-promo__aside {
                    align-self: stretch;
                    justify-content: center;
                    gap: 11px;
                }

                .jobs-play-badge {
                    width: 126px;
                    max-height: 40px;
                    margin-top: 0;
                }

                .jobs-promo__aside > .jobs-phone {
                    display: none;
                }

                .jobs-category-tabs {
                    margin-top: 16px;
                    margin-inline: 0;
                    padding: 0;
                    display: grid;
                    grid-template-columns: repeat(5, minmax(0, 1fr));
                    gap: 6px;
                    min-height: auto;
                    background: transparent;
                    box-shadow: none;
                    border: 0;
                }

                .jobs-tab {
                    min-width: 0;
                    width: auto;
                    height: 76px;
                    flex-direction: column;
                    gap: 7px;
                    border-radius: 14px;
                    background: #fff;
                    border: 1px solid var(--jobs-soft-border);
                    box-shadow: 0 12px 24px rgba(15, 23, 42, 0.05);
                    font-size: 10.5px;
                    font-weight: 700;
                    line-height: 1.2;
                    padding: 8px 4px;
                    white-space: normal;
                }

                .jobs-tab__label {
                    min-height: 24px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }

                .jobs-tab__icon,
                .jobs-tab__icon svg {
                    width: 21px;
                    height: 21px;
                }

                .jobs-tab--active {
                    border: 0;
                    box-shadow: 0 10px 22px rgba(91, 33, 182, 0.22);
                }

                .jobs-filter-card {
                    padding: 14px;
                    border-radius: 18px;
                }

                .jobs-filter-form {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    gap: 10px;
                }

                .jobs-filter-form > .jobs-field:first-child {
                    grid-column: 1 / -1;
                }

                .jobs-section__header {
                    margin-top: 22px;
                    flex-wrap: wrap;
                }

                .jobs-section__title {
                    font-size: 18px;
                }

                .jobs-featured-grid {
                    gap: 12px;
                }

                .jobs-card {
                    min-height: 224px;
                    border-radius: 16px;
                    padding: 12px;
                }

                .jobs-card__icon {
                    width: 42px;
                    height: 42px;
                    border-radius: 14px;
                    margin-bottom: 10px;
                }

                .jobs-card__icon svg {
                    width: 22px;
                    height: 22px;
                }

                .jobs-card__title {
                    font-size: 13.5px;
                }

                .jobs-card__org {
                    font-size: 10.5px;
                    display: -webkit-box;
                    -webkit-line-clamp: 2;
                    -webkit-box-orient: vertical;
                    overflow: hidden;
                }

                .jobs-card__meta {
                    display: none;
                }

                .jobs-card__description {
                    display: none;
                }

                .jobs-card__mobile-date {
                    display: block;
                    margin-top: 10px;
                }

                .jobs-card__mobile-date-label {
                    font-size: 9.5px;
                    color: var(--jobs-muted);
                    font-weight: 700;
                }

                .jobs-card__mobile-date-value {
                    margin-top: 4px;
                    font-size: 10.5px;
                    font-weight: 800;
                    color: var(--jobs-red);
                }

                .jobs-card__actions .jobs-btn {
                    height: 34px;
                    font-size: 9.5px;
                    padding: 0 5px;
                    border-radius: 8px;
                }

                .jobs-card__badge,
                .jobs-card__status {
                    font-size: 8.5px;
                    height: 20px;
                }

                .jobs-card__actions .jobs-btn:last-child {
                    font-size: 8.8px;
                }

                .jobs-table-shell {
                    display: none;
                }

                .jobs-mobile-latest {
                    display: block;
                    margin-top: 12px;
                    border-radius: 16px;
                    overflow: hidden;
                    background: #fff;
                    border: 1px solid var(--jobs-border);
                }

                .jobs-cta {
                    margin-top: 20px;
                    border-radius: 18px;
                    padding: 16px;
                    gap: 13px;
                    grid-template-columns: 108px minmax(0, 1fr);
                }

                .jobs-cta .jobs-phone {
                    width: 104px;
                    height: 214px;
                }

                .jobs-cta__title {
                    font-size: 19px;
                }

                .jobs-cta__copy {
                    margin-top: 7px;
                    font-size: 11.5px;
                    line-height: 1.45;
                }

                .jobs-cta__features {
                    grid-column: 1 / -1;
                    gap: 6px;
                    margin-top: 12px;
                }

                .jobs-cta-feature__icon {
                    width: 30px;
                    height: 30px;
                }

                .jobs-cta-feature__icon svg {
                    width: 15px;
                    height: 15px;
                }

                .jobs-cta-feature__label {
                    font-size: 8px;
                }

                .jobs-cta__actions {
                    grid-column: 1 / -1;
                    width: 100%;
                    justify-content: center;
                }

                .jobs-cta__actions .jobs-play-badge {
                    width: 132px;
                    margin-top: 10px;
                    justify-self: center;
                }

                .jobs-disclaimer {
                    margin-top: 12px;
                    border-radius: 14px;
                    padding: 12px;
                    align-items: flex-start;
                }

                .jobs-disclaimer__text {
                    font-size: 10.5px;
                }

                .jobs-bottom-nav {
                    position: fixed;
                    left: 0;
                    right: 0;
                    bottom: 0;
                    z-index: 40;
                    height: 66px;
                    background: rgba(255, 255, 255, 0.98);
                    border-top: 1px solid var(--jobs-border);
                    display: grid;
                    grid-template-columns: repeat(5, minmax(0, 1fr));
                    padding-bottom: env(safe-area-inset-bottom);
                }

                .jobs-bottom-nav__link {
                    display: grid;
                    place-items: center;
                    gap: 4px;
                    font-size: 9.5px;
                    color: var(--jobs-secondary);
                    font-weight: 600;
                    padding-top: 7px;
                }

                .jobs-bottom-nav__link svg {
                    width: 20px;
                    height: 20px;
                }

                .jobs-bottom-nav__link--active {
                    color: var(--jobs-purple);
                    font-weight: 800;
                }
            }

            @media (max-width: 520px) {
                .jobs-container {
                    width: calc(100% - 24px);
                }

                .jobs-featured-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @media (max-width: 390px) {
                .jobs-category-tabs {
                    display: flex;
                    overflow-x: auto;
                    gap: 8px;
                    scrollbar-width: none;
                }

                .jobs-tab {
                    min-width: 74px;
                }
            }

            @media (max-width: 380px) {
                .jobs-container {
                    width: calc(100% - 20px);
                }

                .jobs-brand {
                    max-width: calc(100% - 48px);
                }

                .jobs-hero__intro {
                    grid-template-columns: minmax(0, 1fr);
                    gap: 12px;
                }

                .jobs-hero__phone-mobile {
                    margin-top: 0;
                    justify-self: start;
                }

                .jobs-hero__phone-mobile .jobs-phone {
                    width: 78px;
                    height: 170px;
                    margin-left: 0;
                }

                .jobs-featured-grid {
                    grid-template-columns: 1fr;
                }

                .jobs-filter-form {
                    grid-template-columns: 1fr;
                }

                .jobs-hero__title {
                    font-size: 26px;
                    max-width: 100%;
                }

                .jobs-hero {
                    padding-inline: 10px;
                }

                .jobs-hero__content,
                .jobs-hero__intro,
                .jobs-quick-badges {
                    min-width: 0;
                }

                .jobs-quick-badges {
                    display: grid;
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    overflow: visible;
                    gap: 8px;
                }

                .jobs-quick-badge {
                    min-width: 0;
                }

                .jobs-promo__aside .jobs-play-badge {
                    width: 114px;
                }
            }
        </style>
    </head>
    <body>
        <div class="jobs-shell" x-data="{ mobileMenuOpen: false }">
            <header class="jobs-navbar">
                <div class="jobs-container">
                    <div class="jobs-navbar__row">
                        <a href="{{ route('home') }}" class="jobs-brand" aria-label="{{ $brandName }} home">
                            @if ($logoUrl)
                                <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" class="jobs-brand__logo">
                            @endif
                            @if (! $logoUrl)
                                <span class="jobs-brand__fallback">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</span>
                            @endif
                            <span class="jobs-brand__copy">
                                <span class="jobs-brand__name"><span>Vertex</span><span>Exam</span></span>
                                <span class="jobs-brand__tagline">Smart Preparation. Real Results.</span>
                            </span>
                        </a>

                        <nav class="jobs-nav" aria-label="Primary">
                            @foreach ($navLinks as $link)
                                <a href="{{ $link['href'] }}" class="jobs-nav__link {{ !empty($link['active']) ? 'jobs-nav__link--active' : '' }}">
                                    {{ $link['label'] }}
                                </a>
                            @endforeach
                        </nav>

                        <div class="jobs-navbar__actions">
                            <button type="button" class="jobs-mobile-menu-button" @click="mobileMenuOpen = !mobileMenuOpen" :aria-expanded="mobileMenuOpen.toString()" aria-label="Toggle menu">
                                {!! $icon('menu') !!}
                            </button>
                        </div>
                    </div>

                    <div class="jobs-mobile-drawer" x-show="mobileMenuOpen" x-cloak>
                        <div class="jobs-mobile-drawer__panel">
                            @foreach ($navLinks as $link)
                                <a href="{{ $link['href'] }}" class="jobs-mobile-drawer__link {{ !empty($link['active']) ? 'jobs-mobile-drawer__link--active' : '' }}">
                                    {{ $link['label'] }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            </header>

            <main class="jobs-main">
                <div class="jobs-container">
                    <div class="jobs-stack">
                        <section class="jobs-hero" aria-labelledby="jobs-hero-title">
                            <div class="jobs-hero__content">
                                <div class="jobs-hero__intro">
                                    <div>
                                        <span class="jobs-pill">#1 Platform for Haryana Exams</span>
                                        <h1 id="jobs-hero-title" class="jobs-hero__title">Latest Haryana Govt<br><span>Jobs</span> &amp; Exam Updates</h1>
                                        <p class="jobs-hero__subtitle">Find verified Haryana job vacancies, results, admit cards, answer keys, HSSC updates, Haryana Police recruitment, CET notifications, important dates, and preparation support in one place.</p>
                                    </div>

                                    <div class="jobs-hero__phone-mobile" aria-hidden="true">
                                        <div class="jobs-phone">
                                            <div class="jobs-phone__screen">
                                                <p class="jobs-phone__headline">Hello, Student<br>Ready to boost your preparation today?</p>
                                                <div class="jobs-phone__mini-grid">
                                                    <div class="jobs-phone__mini-card">{!! $icon('spark') !!}<span>AI Mentor</span></div>
                                                    <div class="jobs-phone__mini-card">{!! $icon('mock') !!}<span>Mock Tests</span></div>
                                                    <div class="jobs-phone__mini-card">{!! $icon('target') !!}<span>Smart Practice</span></div>
                                                    <div class="jobs-phone__mini-card">{!! $icon('key') !!}<span>PYQ Practice</span></div>
                                                </div>
                                                <div class="jobs-phone__progress">
                                                    <span>Your Progress</span>
                                                    <strong>Overall Performance 72%</strong>
                                                    <div class="jobs-phone__bar"></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="jobs-quick-badges" aria-label="Update categories">
                                    @foreach (collect($categories)->where('key', '!=', 'all') as $category)
                                        @php($meta = $categoryMeta[$category['key']])
                                        <div class="jobs-quick-badge">
                                            <span class="jobs-quick-badge__icon jobs-bg--{{ $meta['color'] }} jobs-color--{{ $meta['color'] }}">{!! $icon($meta['icon']) !!}</span>
                                            <span>{{ $quickCategoryLabels[$category['key']] ?? $meta['label'] }}</span>
                                        </div>
                                    @endforeach
                                    <div class="jobs-quick-badge">
                                        <span class="jobs-quick-badge__icon jobs-bg--purple jobs-color--purple">{!! $icon('shield') !!}</span>
                                        <span>Verified Updates</span>
                                    </div>
                                </div>
                            </div>

                            <aside class="jobs-hero__promo" aria-label="App promotion">
                                <div>
                                    <h2 class="jobs-promo__title">Prepare with <span>VertexExam</span></h2>
                                    <ul class="jobs-promo__features">
                                        @foreach ($promoFeatures as $feature)
                                            <li class="jobs-promo__feature">
                                                {!! $icon($feature['icon']) !!}
                                                <span>{{ $feature['label'] }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>

                                <div class="jobs-promo__aside">
                                    @if (config('jobs_alerts.enabled'))
                                        <div class="jobs-promo__actions">
                                            <a href="{{ route('jobs.alerts.manage') }}" class="jobs-alerts-btn">Get Job Alerts</a>
                                        </div>
                                    @endif
                                    <a href="{{ $downloadAppUrl }}" target="_blank" rel="noreferrer" class="jobs-play-badge" aria-label="Get it on Google Play">
                                        <img src="{{ asset('images/google-play-badge.svg') }}" alt="Get it on Google Play">
                                    </a>
                                    <div class="jobs-phone" aria-hidden="true">
                                        <div class="jobs-phone__screen">
                                            <p class="jobs-phone__headline">Hello, Student<br>Ready to boost your preparation today?</p>
                                            <div class="jobs-phone__mini-grid">
                                                <div class="jobs-phone__mini-card">{!! $icon('spark') !!}<span>AI Mentor</span></div>
                                                <div class="jobs-phone__mini-card">{!! $icon('mock') !!}<span>Mock Tests</span></div>
                                                <div class="jobs-phone__mini-card">{!! $icon('target') !!}<span>Smart Practice</span></div>
                                                <div class="jobs-phone__mini-card">{!! $icon('key') !!}<span>PYQ Practice</span></div>
                                            </div>
                                            <div class="jobs-phone__progress">
                                                <span>Your Progress</span>
                                                <strong>Overall Performance 72%</strong>
                                                <div class="jobs-phone__bar"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </aside>
                        </section>

                        <section aria-label="Update type tabs">
                            <div class="jobs-category-tabs">
                                <?php foreach ($categories as $category): ?>
                                    <a href="<?= e($category['href']) ?>" class="jobs-tab <?= !empty($category['active']) ? 'jobs-tab--active' : '' ?>">
                                        <span class="jobs-tab__icon">{!! $icon($category['icon']) !!}</span>
                                        <span class="jobs-tab__label"><?= e($category['label']) ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </section>

                        <section class="jobs-filter-card" aria-label="Search and filters">
                            <form method="GET" action="{{ route('jobs.index') }}" class="jobs-filter-form">
                                <div class="jobs-field">
                                    <label class="jobs-field__label sr-only" for="jobs-search">Search updates</label>
                                    <div class="jobs-search-field">
                                        <input id="jobs-search" type="text" name="search" value="{{ $searchQuery }}" class="jobs-input jobs-input--search" placeholder="Search job, result, admit card, answer key...">
                                        <span class="jobs-search-field__icon">{!! $icon('search') !!}</span>
                                    </div>
                                </div>

                                <div class="jobs-field">
                                    <label class="jobs-field__label" for="jobs-type">Update Type</label>
                                    <select id="jobs-type" name="type" class="jobs-select">
                                        <?php foreach ($categories as $category): ?>
                                            <option value="<?= e($category['key']) ?>" <?= $typeQuery === $category['key'] ? 'selected' : '' ?>><?= e($category['label']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="jobs-field">
                                    <label class="jobs-field__label" for="jobs-department">Exam / Department</label>
                                    <select id="jobs-department" name="department" class="jobs-select">
                                        <option value="all" <?= $departmentQuery === 'all' ? 'selected' : '' ?>>All</option>
                                        <?php foreach ($departments as $department): ?>
                                            <option value="<?= e($department) ?>" <?= $departmentQuery === $department ? 'selected' : '' ?>><?= e($department) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="jobs-field">
                                    <label class="jobs-field__label" for="jobs-status">Status</label>
                                    <select id="jobs-status" name="status" class="jobs-select">
                                        <option value="all" <?= $statusQuery === 'all' ? 'selected' : '' ?>>All</option>
                                        <?php foreach ($statusMeta as $statusKey => $status): ?>
                                            <option value="<?= e($statusKey) ?>" <?= $statusQuery === $statusKey ? 'selected' : '' ?>><?= e($status['label']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="jobs-field">
                                    <button type="submit" class="jobs-search-btn">
                                        {!! $icon('search') !!}
                                        <span>Search Updates</span>
                                    </button>
                                </div>
                            </form>
                        </section>

                        <section class="jobs-section" aria-labelledby="featured-updates-title">
                            <div class="jobs-section__header">
                                <h2 id="featured-updates-title" class="jobs-section__title">Featured Updates</h2>
                                <a href="#latest-updates" class="jobs-section__link">
                                    <span>View All</span>
                                    {!! $icon('arrow-right') !!}
                                </a>
                            </div>

                            <?php if ($featuredUpdates->isNotEmpty()): ?>
                                <div class="jobs-featured-grid">
                                    <?php foreach ($featuredUpdates as $update): ?>
                                        <?php
                                            $typeInfo = $categoryMeta[$update['type']];
                                            $statusInfo = $statusMeta[$update['status']];
                                        ?>
                                        <article class="jobs-card" id="update-<?= e($update['slug']) ?>">
                                            <span class="jobs-card__status jobs-status--<?= e($statusInfo['tone']) ?>"><?= e($statusInfo['label']) ?></span>

                                            <div>
                                                <span class="jobs-card__icon jobs-bg--<?= e($typeInfo['color']) ?> jobs-color--<?= e($typeInfo['color']) ?>">{!! $icon($typeInfo['icon']) !!}</span>
                                                <span class="jobs-card__badge jobs-bg--<?= e($typeInfo['color']) ?> jobs-color--<?= e($typeInfo['color']) ?>"><?= e($typeInfo['label']) ?></span>
                                                <h3 class="jobs-card__title"><?= e($update['title']) ?></h3>
                                                <p class="jobs-card__org"><?= e($update['organization']) ?></p>

                                                <div class="jobs-card__meta">
                                                    <div class="jobs-meta-item">
                                                        <span class="jobs-meta-item__line">{!! $icon('calendar') !!}<span><?= e($update['meta_label']) ?></span></span>
                                                        <div class="jobs-meta-item__value"><?= e($update['meta_value']) ?></div>
                                                    </div>
                                                    <div class="jobs-meta-item">
                                                        <span class="jobs-meta-item__line">{!! $icon('calendar') !!}<span><?= e($update['important_label']) ?></span></span>
                                                        <div class="jobs-meta-item__value jobs-meta-item__value--important"><?= e($update['important_value']) ?></div>
                                                    </div>
                                                </div>

                                                <div class="jobs-card__mobile-date">
                                                    <div class="jobs-card__mobile-date-label"><?= e($update['important_label']) ?></div>
                                                    <div class="jobs-card__mobile-date-value"><?= e($update['important_value']) ?></div>
                                                </div>

                                                <p class="jobs-card__description"><?= e($update['description']) ?></p>
                                            </div>

                                            <div class="jobs-card__actions">
                                                <a href="<?= e($update['detail_url']) ?>" class="jobs-btn jobs-btn--outline jobs-btn--<?= e($typeInfo['color']) ?>">View Details</a>
                                                <a href="<?= e($update['primary_url']) ?>" class="jobs-btn jobs-btn--fill jobs-btn--<?= e($typeInfo['color']) ?>"><?= e($update['primary_cta']) ?></a>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($featuredUpdates->isEmpty()): ?>
                                <div class="jobs-empty">No featured updates matched your current filters.</div>
                            <?php endif; ?>
                        </section>

                        <section class="jobs-section" id="latest-updates" aria-labelledby="latest-updates-title">
                            <div class="jobs-section__header">
                                <h2 id="latest-updates-title" class="jobs-section__title">Latest Updates</h2>
                                <a href="{{ $latestPaginator && $latestPaginator->hasPages() ? $latestPaginator->url($latestPaginator->lastPage()).'#latest-updates' : ($latestUpdatesTotal > $latestUpdates->count() && $loadMoreUrl ? $loadMoreUrl : '#latest-updates') }}" class="jobs-section__link">
                                    <span>View All</span>
                                    {!! $icon('arrow-right') !!}
                                </a>
                            </div>

                            <?php if ($latestUpdates->isNotEmpty()): ?>
                                <div class="jobs-table-shell">
                                    <div class="jobs-table-wrap">
                                        <table class="jobs-table">
                                            <colgroup>
                                                <col><col><col><col><col><col>
                                            </colgroup>
                                            <thead>
                                                <tr>
                                                    <th>Type</th>
                                                    <th>Update Title</th>
                                                    <th>Organization / Department</th>
                                                    <th>Important Date</th>
                                                    <th>Status</th>
                                                    <th>Action</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($latestUpdates as $update): ?>
                                                    <?php
                                                        $typeInfo = $categoryMeta[$update['type']];
                                                        $statusInfo = $statusMeta[$update['status']];
                                                    ?>
                                                    <tr id="update-<?= e($update['slug']) ?>-table">
                                                        <td>
                                                            <span class="jobs-table-type jobs-bg--<?= e($typeInfo['color']) ?> jobs-color--<?= e($typeInfo['color']) ?>">
                                                                {!! $icon($typeInfo['icon']) !!}
                                                                <span><?= e($typeInfo['label']) ?></span>
                                                            </span>
                                                        </td>
                                                        <td class="jobs-table__title"><?= e($update['title']) ?></td>
                                                        <td class="jobs-table__org"><?= e($update['organization']) ?></td>
                                                        <td class="jobs-table__date"><?= e($update['important_value']) ?></td>
                                                        <td><span class="jobs-card__status jobs-status--<?= e($statusInfo['tone']) ?>" style="position: static;"><?= e($statusInfo['label']) ?></span></td>
                                                        <td>
                                                            <a href="<?= e($update['detail_url']) ?>" class="jobs-action-link">
                                                                <span>View Details</span>
                                                                {!! $icon('arrow-right') !!}
                                                            </a>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <div class="jobs-mobile-latest">
                                    <?php foreach ($latestUpdates as $update): ?>
                                        <?php
                                            $typeInfo = $categoryMeta[$update['type']];
                                            $statusInfo = $statusMeta[$update['status']];
                                        ?>
                                        <article class="jobs-mobile-update" id="update-<?= e($update['slug']) ?>-mobile">
                                            <span class="jobs-mobile-update__icon jobs-bg--<?= e($typeInfo['color']) ?> jobs-color--<?= e($typeInfo['color']) ?>">{!! $icon($typeInfo['icon']) !!}</span>
                                            <div class="jobs-mobile-update__content">
                                                <span class="jobs-mobile-update__badge jobs-bg--<?= e($typeInfo['color']) ?> jobs-color--<?= e($typeInfo['color']) ?>"><?= e($typeInfo['label']) ?></span>
                                                <div class="jobs-mobile-update__title"><?= e($update['title']) ?></div>
                                                <div class="jobs-mobile-update__org"><?= e($update['organization']) ?></div>
                                                <div class="jobs-mobile-update__meta">
                                                    <span class="jobs-mobile-update__date">{!! $icon('calendar') !!}<span><?= e($update['important_value']) ?></span></span>
                                                    <span class="jobs-card__status jobs-status--<?= e($statusInfo['tone']) ?>" style="position: static;"><?= e($statusInfo['label']) ?></span>
                                                </div>
                                            </div>
                                            <a href="<?= e($update['detail_url']) ?>" class="jobs-mobile-update__action">
                                                <span>View Details</span>
                                                {!! $icon('arrow-right') !!}
                                            </a>
                                        </article>
                                    <?php endforeach; ?>
                                </div>

                                <?php if ($latestPaginator && $latestPaginator->hasPages()): ?>
                                    <div class="jobs-pagination">
                                        @if ($latestPaginator->onFirstPage())
                                            <span class="jobs-load-more" style="opacity:.55; pointer-events:none;">Previous</span>
                                        @else
                                            <a href="{{ $latestPaginator->previousPageUrl() }}#latest-updates" class="jobs-load-more">Previous</a>
                                        @endif

                                        <span class="jobs-pagination__status">Page {{ $latestPaginator->currentPage() }} of {{ $latestPaginator->lastPage() }}</span>

                                        @if ($latestPaginator->hasMorePages())
                                            <a href="{{ $latestPaginator->nextPageUrl() }}#latest-updates" class="jobs-load-more">Next</a>
                                        @else
                                            <span class="jobs-load-more" style="opacity:.55; pointer-events:none;">Next</span>
                                        @endif
                                    </div>
                                <?php elseif ($latestUpdatesTotal > $latestUpdates->count() && $loadMoreUrl): ?>
                                    <div style="display: flex; justify-content: center;">
                                        <a href="<?= e($loadMoreUrl) ?>" class="jobs-load-more">
                                            <span>Load More Updates</span>
                                            {!! $icon('arrow-down') !!}
                                        </a>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if ($latestUpdates->isEmpty()): ?>
                                <div class="jobs-empty">No updates matched your search. Try changing the category or filters.</div>
                            <?php endif; ?>
                        </section>

                        <section class="jobs-cta" aria-label="App download call to action">
                            <div class="jobs-phone" aria-hidden="true">
                                <div class="jobs-phone__screen">
                                    <p class="jobs-phone__headline">Hello, Student<br>Ready to boost your preparation today?</p>
                                    <div class="jobs-phone__mini-grid">
                                        <div class="jobs-phone__mini-card">{!! $icon('spark') !!}<span>AI Mentor</span></div>
                                        <div class="jobs-phone__mini-card">{!! $icon('mock') !!}<span>Mock Tests</span></div>
                                        <div class="jobs-phone__mini-card">{!! $icon('target') !!}<span>Smart Practice</span></div>
                                        <div class="jobs-phone__mini-card">{!! $icon('key') !!}<span>PYQ Practice</span></div>
                                    </div>
                                    <div class="jobs-phone__progress">
                                        <span>Your Progress</span>
                                        <strong>Overall Performance 72%</strong>
                                        <div class="jobs-phone__bar"></div>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <h2 class="jobs-cta__title">Prepare for these updates<br>with VertexExam</h2>
                                <p class="jobs-cta__copy">Use AI Mentor, mock tests, PYQ practice, smart practice, and weak-topic recovery to prepare for Haryana exams.</p>

                                <div class="jobs-cta__features">
                                    <?php foreach ($promoFeatures as $feature): ?>
                                        <div class="jobs-cta-feature">
                                            <span class="jobs-cta-feature__icon">{!! $icon($feature['icon']) !!}</span>
                                            <span class="jobs-cta-feature__label"><?= e($feature['label']) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="jobs-cta__actions">
                                <a href="{{ $downloadAppUrl }}" target="_blank" rel="noreferrer" class="jobs-play-badge" aria-label="Get it on Google Play">
                                    <img src="{{ asset('images/google-play-badge.svg') }}" alt="Get it on Google Play">
                                </a>
                            </div>
                        </section>

                        <section class="jobs-disclaimer" id="jobs-disclaimer" aria-label="Disclaimer">
                            <span class="jobs-disclaimer__icon">{!! $icon('shield') !!}</span>
                            <p class="jobs-disclaimer__text"><strong>Disclaimer:</strong> Job vacancy, result, admit card, and answer key information is provided for student guidance only. Candidates should verify all details from the official notification or official website before applying.</p>
                        </section>
                    </div>
                </div>
            </main>

            <nav class="jobs-bottom-nav" aria-label="Mobile bottom navigation">
                <a href="{{ route('home') }}" class="jobs-bottom-nav__link">
                    {!! $icon('home') !!}
                    <span>Home</span>
                </a>
                <a href="{{ url('/#courses') }}" class="jobs-bottom-nav__link">
                    {!! $icon('briefcase') !!}
                    <span>Courses</span>
                </a>
                <a href="{{ url('/#mock-tests') }}" class="jobs-bottom-nav__link">
                    {!! $icon('mock') !!}
                    <span>Mock Tests</span>
                </a>
                <a href="{{ route('jobs.index') }}" class="jobs-bottom-nav__link jobs-bottom-nav__link--active">
                    {!! $icon('grid') !!}
                    <span>Jobs</span>
                </a>
                <button type="button" class="jobs-bottom-nav__link" @click="mobileMenuOpen = !mobileMenuOpen" style="border: 0; background: transparent;">
                    {!! $icon('menu') !!}
                    <span>Menu</span>
                </button>
            </nav>
        </div>
    </body>
</html>
