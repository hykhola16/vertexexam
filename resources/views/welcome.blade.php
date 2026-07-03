@php
    $brandName = data_get($platformBranding ?? [], 'website_name', 'Vertex Exam');
    $brandTitle = data_get($platformBranding ?? [], 'website_title', 'Vertex Exam | AI Guided Exam Prep');
    $brandTagline = data_get($platformBranding ?? [], 'website_tagline', 'AI Guided Prep');
    $brandDescription = data_get($platformBranding ?? [], 'website_meta_description', 'Vertex Exam helps aspirants move from diagnostic to guided practice, mocks, revision, and progress tracking across web and Android.');
    $logoUrl = data_get($platformBranding ?? [], 'website_logo_url');
    $faviconUrl = data_get($platformBranding ?? [], 'favicon_url');
    $brandInitial = data_get($platformBranding ?? [], 'brand_initial', 'V');
    $trialUrl = auth()->check() ? route('student.app') : route('register');
    $freeUrl = auth()->check() ? route('student.app') : route('register');
    $premiumUrl = auth()->check() ? route('billing.plans') : route('register');
    $loginUrl = auth()->check() ? route('student.app') : route('login');
    $playStoreUrl = 'https://play.google.com/store/apps/details?id=in.vertexexam.app';
    $appDeepLinkUrl = 'vertexexam://open';
    $androidIntentUrl = 'intent://open#Intent;scheme=vertexexam;package=in.vertexexam.app;S.browser_fallback_url='.rawurlencode($playStoreUrl).';end';
    $supportFooterPages = collect($supportFooterPages ?? []);
    $legalFooterPages = collect($legalFooterPages ?? []);
    $landingPlans = collect($landingPlans ?? []);
    $featuredLandingPlan = $landingPlans->first();
    $askViniEnabled = (bool) ($askViniEnabled ?? config('vini.enabled', true));
    $footerPageUrlResolver = $footerPageUrlResolver ?? fn ($page) => '#';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#4C1D95">
        <meta name="msapplication-navbutton-color" content="#4C1D95">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <title>{{ $brandTitle }}</title>
        <meta name="description" content="{{ $brandDescription }}">
        @if ($faviconUrl)
            <link rel="icon" type="image/png" href="{{ $faviconUrl }}">
        @endif
        @include('partials.theme-script')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>
            :root {
                color-scheme: light;
                --landing-bg: #f7f8fc;
                --landing-surface: rgba(255, 255, 255, 0.98);
                --landing-surface-strong: #ffffff;
                --landing-soft: #eef1f7;
                --landing-border: #e7eaf3;
                --landing-text: #101828;
                --landing-muted: #475467;
                --landing-header-text: #ffffff;
                --landing-shadow: 0 10px 30px rgba(16, 24, 40, 0.08);
                --landing-shadow-strong: 0 18px 42px rgba(10, 20, 80, 0.22);
                --landing-hero: linear-gradient(135deg, #0b0f3f 0%, #221e73 64%, #050b2b 100%);
                --landing-hero-card: rgba(255, 255, 255, 0.1);
                --landing-hero-border: rgba(255, 255, 255, 0.16);
                --landing-footer: #07112f;
                --landing-footer-muted: #94a3b8;
                --landing-accent: #6c4dff;
                --landing-accent-dark: #5637e8;
                --landing-accent-blue: #3d8bff;
                --landing-accent-cyan: #36c8ff;
                --landing-accent-green: #22c55e;
                --landing-accent-orange: #f59e0b;
                --landing-ring-track: #e7eaf3;
                --landing-ring-inner: #ffffff;
                --landing-text-strong: var(--text-strong, #111827);
                --landing-text-main: var(--text-main, #334155);
                --landing-text-soft: var(--text-soft, #64748b);
                --landing-ring-text: var(--landing-text-strong);
                --landing-mock-mini-surface: rgba(255, 255, 255, 0.9);
                --landing-mock-mini-label: #667085;
                --landing-mock-mini-value: var(--landing-text-strong);
                --landing-mock-score-tone: #b45309;
                --landing-mock-score-value: var(--landing-text-strong);
            }

            html {
                scroll-behavior: smooth;
                background: #050b2b;
            }

            body {
                background: #050b2b;
                color: var(--landing-text);
            }

            html[data-theme='dark'] {
                color-scheme: dark;
            }

            html[data-theme='dark'] body {
                background: #050b2b;
            }

            html[data-theme='dark'] .landing-shell {
                --landing-bg: #0f172a;
                --landing-surface: rgba(17, 24, 39, 0.94);
                --landing-surface-strong: #141c2f;
                --landing-soft: #1e1b4b;
                --landing-border: rgba(148, 163, 184, 0.26);
                --landing-text: #f8fafc;
                --landing-muted: #d5dfec;
                --landing-shadow: 0 18px 40px rgba(2, 6, 23, 0.5);
                --landing-shadow-strong: 0 28px 80px rgba(2, 6, 23, 0.68);
                --landing-hero-card: rgba(15, 23, 42, 0.48);
                --landing-hero-border: rgba(255, 255, 255, 0.14);
                --landing-footer: #020617;
                --landing-footer-muted: #94a3b8;
                --landing-ring-track: rgba(148, 163, 184, 0.24);
                --landing-ring-inner: #172033;
                --landing-ring-text: #f8fafc;
                --landing-mock-mini-surface: rgba(15, 23, 42, 0.6);
                --landing-mock-mini-label: #cbd5e1;
                --landing-mock-mini-value: #f8fafc;
                --landing-mock-score-tone: #fdba74;
                --landing-mock-score-value: #f8fafc;
            }

            [x-cloak] {
                display: none !important;
            }

            .landing-shell {
                min-height: 100vh;
                background:
                    radial-gradient(circle at top left, rgba(108, 77, 255, 0.16), transparent 24%),
                    radial-gradient(circle at 88% 10%, rgba(61, 139, 255, 0.12), transparent 22%),
                    var(--landing-bg);
                color: var(--landing-text);
            }

            .landing-container {
                width: 100%;
                max-width: 1180px;
                margin: 0 auto;
                padding-left: 16px;
                padding-right: 16px;
            }

            .landing-sticky-header {
                padding-top: env(safe-area-inset-top);
                transition: background-color 160ms ease, box-shadow 160ms ease, border-color 160ms ease;
            }

            .landing-sticky-header[data-scrolled='false'] {
                background: linear-gradient(135deg, rgba(11, 15, 63, 0.98), rgba(34, 30, 115, 0.96));
                border-bottom: 1px solid rgba(255, 255, 255, 0.06);
            }

            .landing-sticky-header[data-scrolled='false'] .landing-nav-link {
                color: rgba(255, 255, 255, 0.86);
            }

            .landing-sticky-header[data-scrolled='false'] .landing-nav-link:hover,
            .landing-sticky-header[data-scrolled='false'] .landing-nav-link:focus-visible {
                color: #ffffff;
            }

            .landing-sticky-header[data-scrolled='true'] {
                background: rgba(248, 250, 252, 0.86);
                border-bottom: 1px solid rgba(229, 231, 235, 0.94);
                box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
                backdrop-filter: blur(18px);
            }

            html[data-theme='dark'] .landing-sticky-header[data-scrolled='true'] {
                background: rgba(15, 23, 42, 0.88);
                border-bottom-color: rgba(148, 163, 184, 0.18);
            }

            .landing-nav-link {
                color: #334155;
                transition: color 160ms ease;
            }

            .landing-nav-link:hover,
            .landing-nav-link:focus-visible {
                color: var(--landing-accent);
            }

            .landing-header-text {
                color: var(--landing-header-text);
            }

            .landing-sticky-header[data-scrolled='true'] .landing-header-text,
            .landing-sticky-header[data-scrolled='true'] .landing-mobile-menu-button,
            .landing-sticky-header[data-scrolled='true'] .landing-brand-kicker {
                color: var(--landing-text);
            }

            .landing-sticky-header[data-scrolled='true'] .landing-brand-sub {
                color: var(--landing-muted);
            }

            .landing-mobile-menu {
                background: var(--landing-surface-strong);
                border: 1px solid var(--landing-border);
                box-shadow: var(--landing-shadow);
            }

            .landing-card {
                background: var(--landing-surface);
                border: 1px solid var(--landing-border);
                box-shadow: var(--landing-shadow);
            }

            .landing-card-strong {
                background: var(--landing-surface-strong);
                border: 1px solid var(--landing-border);
                box-shadow: var(--landing-shadow);
            }

            .landing-soft-card {
                background: var(--landing-soft);
                border: 1px solid rgba(108, 77, 255, 0.1);
            }

            .landing-muted {
                color: var(--landing-muted);
            }

            .landing-footer {
                background: var(--landing-footer);
                color: #ffffff;
            }

            .landing-footer a {
                color: var(--landing-footer-muted);
                transition: color 160ms ease;
            }

            .landing-footer a:hover,
            .landing-footer a:focus-visible {
                color: #ffffff;
            }

            .landing-hero {
                background: var(--landing-hero);
            }

            .landing-hero-panel {
                background: var(--landing-hero-card);
                border: 1px solid var(--landing-hero-border);
                backdrop-filter: blur(18px);
            }

            .landing-primary-cta {
                background: linear-gradient(135deg, #5b5fff, #c04cff);
                color: #ffffff;
                box-shadow: 0 8px 24px rgba(91, 95, 255, 0.28);
            }

            .landing-primary-cta:hover,
            .landing-primary-cta:focus-visible {
                transform: translateY(-1px);
                box-shadow: 0 12px 30px rgba(91, 95, 255, 0.34);
            }

            .landing-light-cta {
                background: #ffffff;
                color: #6c4dff;
                box-shadow: 0 14px 32px rgba(15, 23, 42, 0.14);
            }

            .landing-outline-cta {
                border: 1px solid rgba(255, 255, 255, 0.24);
                background: rgba(255, 255, 255, 0.1);
                color: #ffffff;
            }

            .landing-outline-cta-dark {
                border: 1px solid var(--landing-border);
                background: var(--landing-surface-strong);
                color: var(--landing-text);
            }

            html[data-theme='dark'] .landing-outline-cta-dark {
                background: rgba(15, 23, 42, 0.9);
                box-shadow: 0 12px 26px rgba(2, 6, 23, 0.22);
            }

            html[data-theme='dark'] .landing-card,
            html[data-theme='dark'] .landing-card-strong,
            html[data-theme='dark'] .landing-mock-preview {
                background: linear-gradient(180deg, rgba(19, 28, 47, 0.96), rgba(13, 20, 36, 0.98));
            }

            html[data-theme='dark'] .landing-mobile-menu {
                background: linear-gradient(180deg, rgba(19, 28, 47, 0.98), rgba(13, 20, 36, 0.98));
            }

            .landing-chip-track {
                scrollbar-width: none;
            }

            .landing-chip-track::-webkit-scrollbar {
                display: none;
            }

            .landing-visual-stack {
                position: relative;
                display: grid;
                gap: 12px;
                min-height: auto;
            }

            .landing-visual-main,
            .landing-visual-float,
            .landing-visual-mini {
                position: relative;
                border-radius: 24px;
                background: rgba(255, 255, 255, 0.96);
                color: var(--landing-text-strong);
                border: 1px solid rgba(255, 255, 255, 0.18);
                box-shadow: var(--landing-shadow-strong);
                overflow: hidden;
            }

            .landing-visual-main {
                inset: auto;
                padding: 18px;
            }

            .landing-visual-secondary-grid {
                display: grid;
                gap: 12px;
            }

            .landing-visual-float,
            .landing-visual-mini {
                padding: 14px;
            }

            .landing-visual-bar {
                height: 8px;
                border-radius: 999px;
                background: #e5e7eb;
                overflow: hidden;
            }

            .landing-visual-bar > span {
                display: block;
                height: 100%;
                border-radius: inherit;
            }

            .landing-ring {
                width: 84px;
                height: 84px;
                border-radius: 999px;
                background: conic-gradient(#22c55e 0 73%, var(--landing-ring-track) 73% 100%);
                position: relative;
            }

            .landing-ring::after {
                content: "";
                position: absolute;
                inset: 8px;
                border-radius: inherit;
                background: var(--landing-ring-inner);
            }

            .landing-ring > span {
                position: absolute;
                inset: 0;
                display: grid;
                place-items: center;
                font-size: 18px;
                font-weight: 900;
                color: var(--landing-ring-text);
                z-index: 1;
            }

            .landing-feature-grid {
                display: grid;
                grid-template-columns: minmax(0, 1fr);
                gap: 12px;
            }

            .landing-mock-mini-stat {
                border-radius: 14px;
                background: var(--landing-mock-mini-surface);
                border: 1px solid rgba(148, 163, 184, 0.16);
            }

            .landing-mock-mini-stat-label {
                color: var(--landing-mock-mini-label);
            }

            .landing-mock-mini-stat-value {
                color: var(--landing-mock-mini-value);
            }

            .landing-mock-score-tone {
                color: var(--landing-mock-score-tone);
            }

            .landing-mock-score-value {
                color: var(--landing-mock-score-value);
            }

            .landing-how-grid,
            .landing-pricing-grid,
            .landing-trust-grid,
            .landing-footer-grid {
                display: grid;
                gap: 14px;
            }

            .landing-mock-preview {
                background: linear-gradient(180deg, #ffffff, #f8fafc);
                border: 1px solid var(--landing-border);
                box-shadow: var(--landing-shadow-strong);
            }

            .landing-accordion summary {
                list-style: none;
            }

            .landing-accordion summary::-webkit-details-marker {
                display: none;
            }

            .landing-focus-ring:focus-visible,
            .landing-accordion summary:focus-visible,
            .landing-mobile-menu a:focus-visible,
            .landing-nav-link:focus-visible {
                outline: 2px solid rgba(91, 95, 255, 0.92);
                outline-offset: 2px;
            }

            @media (min-width: 481px) {
                .landing-container {
                    max-width: 820px;
                    padding-left: 24px;
                    padding-right: 24px;
                }

                .landing-visual-secondary-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    align-items: start;
                }

                .landing-feature-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    gap: 14px;
                }

                .landing-how-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    gap: 16px;
                }

                .landing-pricing-grid,
                .landing-trust-grid {
                    gap: 18px;
                }
            }

            @media (min-width: 901px) {
                .landing-container {
                    max-width: 1180px;
                }

                .landing-header-row {
                    height: 76px;
                }

                .landing-feature-grid {
                    grid-template-columns: repeat(4, minmax(0, 1fr));
                    gap: 16px;
                }

                .landing-how-grid {
                    grid-template-columns: repeat(4, minmax(0, 1fr));
                }

                .landing-pricing-grid {
                    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
                }

                .landing-trust-grid {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }

                .landing-footer-grid {
                    grid-template-columns: 1.25fr 1fr 1fr 1fr;
                    gap: 24px;
                }

                .landing-hero {
                    min-height: 620px;
                    padding-top: 80px;
                    padding-bottom: 80px;
                }

                .landing-hero-grid {
                    display: grid;
                    grid-template-columns: 52% 48%;
                    align-items: center;
                    gap: 56px;
                }

                .landing-hero-copy {
                    text-align: left;
                }

                .landing-hero-badge {
                    height: 32px;
                }

                .landing-hero-title {
                    max-width: 620px;
                    font-size: 58px;
                    line-height: 66px;
                    font-weight: 950;
                }

                .landing-hero-subtitle {
                    max-width: 560px;
                    font-size: 18px;
                    line-height: 29px;
                }

                .landing-hero-actions > a {
                    height: 54px;
                }

                .landing-hero-trust {
                    font-size: 13px;
                }

                .landing-hero-visual {
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    min-height: 460px;
                }

                .landing-visual-stack {
                    display: flex;
                    position: relative;
                    align-items: center;
                    justify-content: center;
                    gap: 18px;
                    width: 100%;
                    min-height: 460px;
                    transform: none;
                }

                .landing-visual-stack::before {
                    content: "";
                    position: absolute;
                    inset: 40px 48px;
                    border-radius: 999px;
                    background: radial-gradient(circle, rgba(255, 255, 255, 0.25), transparent 60%);
                    pointer-events: none;
                }

                .landing-visual-secondary-grid {
                    display: grid;
                    width: 164px;
                    gap: 16px;
                    align-content: center;
                }

                .landing-visual-main {
                    position: relative;
                    padding: 24px;
                    width: 252px;
                    min-height: 430px;
                    box-shadow: 0 24px 70px rgba(15, 23, 42, 0.25);
                    z-index: 1;
                }

                .landing-visual-float {
                    position: relative;
                    width: 164px;
                    min-height: 176px;
                    padding: 16px;
                    box-shadow: 0 24px 70px rgba(15, 23, 42, 0.25);
                    z-index: 1;
                }

                .landing-visual-mini {
                    position: relative;
                    width: 164px;
                    min-height: 144px;
                    padding: 16px;
                    box-shadow: 0 24px 70px rgba(15, 23, 42, 0.25);
                    z-index: 1;
                }

                .landing-visual-label {
                    font-size: 12px;
                }

                .landing-visual-copy {
                    font-size: 12px;
                    line-height: 1.45;
                }
            }

            @keyframes landingFloat {
                0%, 100% {
                    transform: translate3d(0, 0, 0);
                }

                50% {
                    transform: translate3d(0, -12px, 0);
                }
            }

            @keyframes landingDrift {
                0% {
                    transform: translate3d(0, 0, 0);
                }

                50% {
                    transform: translate3d(-12px, 10px, 0);
                }

                100% {
                    transform: translate3d(0, 0, 0);
                }
            }

            @keyframes landingPulse {
                0%, 100% {
                    opacity: 0.72;
                    transform: scale(1);
                }

                50% {
                    opacity: 1;
                    transform: scale(1.05);
                }
            }

            .landing-sticky-header .landing-container,
            .landing-hero .landing-container {
                max-width: 1440px;
                padding-left: 20px;
                padding-right: 20px;
            }

            .landing-sticky-header {
                padding-top: env(safe-area-inset-top);
                transition: background-color 180ms ease, border-color 180ms ease, box-shadow 180ms ease;
            }

            .landing-sticky-header[data-scrolled='false'] {
                background: linear-gradient(180deg, rgba(10, 14, 36, 0.24) 0%, rgba(10, 14, 36, 0.04) 72%, rgba(10, 14, 36, 0) 100%);
                border-bottom: 1px solid transparent;
            }

            .landing-sticky-header[data-scrolled='true'] {
                background: rgba(15, 23, 42, 0.68);
                border-bottom: 1px solid rgba(255, 255, 255, 0.1);
                box-shadow: 0 18px 50px rgba(3, 7, 18, 0.24);
                backdrop-filter: blur(20px);
            }

            html[data-theme='dark'] .landing-sticky-header[data-scrolled='true'] {
                background: rgba(2, 6, 23, 0.76);
                border-bottom-color: rgba(255, 255, 255, 0.08);
            }

            .landing-header-row {
                min-height: 64px;
            }

            .landing-nav-link {
                color: rgba(255, 255, 255, 0.82);
                font-size: 14px;
                font-weight: 600;
                transition: color 160ms ease, opacity 160ms ease;
            }

            .landing-nav-link:hover,
            .landing-nav-link:focus-visible {
                color: #ffffff;
                opacity: 1;
            }

            .landing-header-text,
            .landing-mobile-menu-button {
                color: #ffffff;
            }

            .landing-brand-sub {
                color: rgba(255, 255, 255, 0.72);
            }

            .landing-mobile-menu {
                background: rgba(14, 23, 55, 0.92);
                border: 1px solid rgba(255, 255, 255, 0.12);
                box-shadow: 0 32px 70px rgba(9, 14, 38, 0.34);
                backdrop-filter: blur(20px);
            }

            .landing-hero {
                position: relative;
                overflow: hidden;
                min-height: auto;
                padding-top: 24px;
                padding-bottom: 44px;
                background: linear-gradient(135deg, #0b0f3f 0%, #221e73 58%, #050b2b 100%);
                isolation: isolate;
            }

            .landing-hero::before {
                content: "";
                position: absolute;
                right: -18%;
                top: -10%;
                width: 58vw;
                height: 58vw;
                border-radius: 999px;
                background: radial-gradient(circle, rgba(91, 95, 255, 0.25), transparent 60%);
                filter: blur(24px);
                animation: landingPulse 11s ease-in-out infinite;
                pointer-events: none;
            }

            .landing-hero::after {
                content: "";
                position: absolute;
                left: 22%;
                top: 16%;
                width: 42vw;
                height: 42vw;
                border-radius: 999px;
                background: radial-gradient(circle, rgba(54, 200, 255, 0.16), transparent 66%);
                filter: blur(32px);
                animation: landingDrift 16s ease-in-out infinite;
                pointer-events: none;
            }

            .landing-hero-particles {
                position: absolute;
                inset: 0;
                background-image:
                    radial-gradient(rgba(255, 255, 255, 0.24) 1px, transparent 1px),
                    radial-gradient(rgba(255, 255, 255, 0.16) 1px, transparent 1px);
                background-position: 0 0, 24px 32px;
                background-size: 120px 120px, 180px 180px;
                opacity: 0.34;
                mix-blend-mode: screen;
                animation: landingDrift 20s linear infinite;
                pointer-events: none;
            }

            .landing-hero-grid {
                position: relative;
                z-index: 1;
                display: grid;
                gap: 20px;
            }

            .landing-hero-copy {
                text-align: left;
                color: #ffffff;
            }

            .landing-hero-badge {
                display: inline-flex;
                align-items: center;
                gap: 10px;
                min-height: 34px;
                padding: 0 16px;
                border-radius: 999px;
                background: rgba(255, 255, 255, 0.12);
                border: 1px solid rgba(255, 255, 255, 0.12);
                color: #ffffff;
                font-size: 12px;
                font-weight: 700;
                letter-spacing: 0.01em;
                box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.12);
            }

            .landing-hero-badge-icon {
                display: inline-flex;
                width: 16px;
                height: 16px;
                align-items: center;
                justify-content: center;
                color: #36c8ff;
            }

            .landing-hero-title {
                margin-top: 28px;
                max-width: 620px;
                color: #ffffff;
                font-size: 34px;
                line-height: 1.06;
                font-weight: 950;
                letter-spacing: -0.055em;
            }

            .landing-hero-title-accent {
                background: linear-gradient(135deg, #5b5fff 0%, #c04cff 100%);
                -webkit-background-clip: text;
                background-clip: text;
                color: transparent;
            }

            .landing-hero-subtitle {
                margin-top: 26px;
                max-width: 560px;
                color: rgba(255, 255, 255, 0.82);
                font-size: 15px;
                line-height: 1.65;
            }

            .landing-hero-actions {
                display: flex;
                flex-direction: column;
                gap: 14px;
                margin-top: 28px;
            }

            .landing-hero-actions > a {
                width: 100%;
            }

            .landing-hero-primary,
            .landing-hero-secondary,
            .landing-nav-login,
            .landing-nav-trial {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 10px;
                border-radius: 18px;
                transition: transform 180ms ease, box-shadow 180ms ease, background-color 180ms ease, border-color 180ms ease;
            }

            .landing-nav-login,
            .landing-nav-trial {
                height: 42px;
                border-radius: 14px;
                padding-left: 20px;
                padding-right: 20px;
                font-size: 14px;
                font-weight: 800;
            }

            .landing-nav-login {
                background: rgba(255, 255, 255, 0.1);
                border: 1px solid rgba(255, 255, 255, 0.18);
                color: #ffffff;
                box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08);
            }

            .landing-nav-trial {
                padding-left: 22px;
                padding-right: 22px;
                background: linear-gradient(135deg, #5b5fff 0%, #c04cff 100%);
                color: #ffffff;
                box-shadow: 0 18px 38px rgba(91, 95, 255, 0.28);
            }

            .landing-hero-primary {
                min-height: 58px;
                padding: 0 28px;
                background: linear-gradient(135deg, #5b5fff, #c04cff);
                color: #ffffff;
                font-size: 16px;
                font-weight: 900;
                box-shadow: 0 8px 24px rgba(91, 95, 255, 0.28);
            }

            .landing-hero-secondary {
                min-height: 58px;
                padding: 0 26px;
                border: 1px solid rgba(255, 255, 255, 0.18);
                background: rgba(255, 255, 255, 0.08);
                color: #ffffff;
                font-size: 15px;
                font-weight: 700;
                backdrop-filter: blur(18px);
                box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.06);
            }

            .landing-hero-app-open {
                position: relative;
                justify-content: center;
                text-align: center;
                padding-right: 64px;
                padding-left: 24px;
            }

            .landing-hero-app-open-copy {
                display: inline-flex;
                width: 100%;
                align-items: center;
                justify-content: center;
                min-width: 0;
            }

            .landing-hero-app-open-text {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-width: 0;
            }

            .landing-hero-store-badge {
                display: inline-flex;
                width: 30px;
                height: 30px;
                position: absolute;
                top: 50%;
                right: 18px;
                flex-shrink: 0;
                transform: translateY(-50%);
                align-items: center;
                justify-content: center;
                border-radius: 999px;
                background: rgba(255, 255, 255, 0.14);
                border: 1px solid rgba(255, 255, 255, 0.12);
                box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08);
            }

            .landing-hero-store-badge img {
                width: 18px;
                height: 18px;
                display: block;
            }

            .landing-hero-primary:hover,
            .landing-hero-primary:focus-visible,
            .landing-hero-secondary:hover,
            .landing-hero-secondary:focus-visible,
            .landing-nav-login:hover,
            .landing-nav-login:focus-visible,
            .landing-nav-trial:hover,
            .landing-nav-trial:focus-visible {
                transform: translateY(-1px);
            }

            .landing-hero-trust-list {
                display: flex;
                flex-wrap: wrap;
                gap: 10px;
                margin-top: 18px;
                color: rgba(255, 255, 255, 0.82);
                font-size: 13px;
                font-weight: 600;
            }

            .landing-hero-trust-item {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                min-height: 34px;
                padding: 0 14px;
                border-radius: 999px;
                background: rgba(255, 255, 255, 0.1);
                border: 1px solid rgba(255, 255, 255, 0.12);
                box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08);
            }

            .landing-hero-trust-dot {
                width: 14px;
                height: 14px;
                border-radius: 999px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                background: rgba(255, 255, 255, 0.14);
                color: #36c8ff;
                font-size: 10px;
                line-height: 1;
            }

            .landing-hero-visual {
                position: relative;
                z-index: 1;
                display: grid;
                gap: 16px;
            }

            .landing-visual-stage {
                position: relative;
                display: grid;
                gap: 16px;
                justify-items: center;
                width: 100%;
                min-height: auto;
            }

            .landing-visual-glow {
                position: absolute;
                inset: 6% 10%;
                border-radius: 999px;
                background: radial-gradient(circle, rgba(255, 255, 255, 0.18), rgba(91, 95, 255, 0.18) 32%, transparent 68%);
                filter: blur(18px);
                animation: landingPulse 9s ease-in-out infinite;
                pointer-events: none;
                z-index: 1;
            }

            .landing-dashboard-card {
                position: relative;
                width: min(92vw, 340px);
                padding: 22px;
                border-radius: 32px;
                background: rgba(255, 255, 255, 0.94);
                border: 1px solid rgba(255, 255, 255, 0.5);
                box-shadow: 0 40px 90px rgba(0, 0, 0, 0.28);
                color: var(--landing-text-strong);
                overflow: hidden;
                z-index: 2;
            }

            .landing-dashboard-card::before {
                content: "";
                position: absolute;
                inset: auto -18% -24% auto;
                width: 58%;
                height: 38%;
                border-radius: 999px;
                background: radial-gradient(circle, rgba(54, 200, 255, 0.16), transparent 72%);
                pointer-events: none;
            }

            .landing-dashboard-label {
                color: #6c4dff;
                font-size: 11px;
                font-weight: 700;
                letter-spacing: 0.16em;
                text-transform: uppercase;
            }

            .landing-dashboard-title {
                margin-top: 10px;
                color: var(--landing-text-strong);
                font-size: 28px;
                line-height: 1.02;
                font-weight: 900;
                letter-spacing: -0.05em;
                max-width: 210px;
            }

            .landing-dashboard-copy {
                margin-top: 16px;
                color: #64748b;
                font-size: 13px;
                line-height: 20px;
                max-width: 230px;
            }

            .landing-ring {
                width: 84px;
                height: 84px;
                border-radius: 999px;
                background: conic-gradient(#16a34a 0 73%, #e2e8f0 73% 100%);
                position: relative;
                flex-shrink: 0;
                box-shadow: inset 0 0 0 1px rgba(15, 23, 42, 0.06);
            }

            .landing-ring::after {
                content: "";
                position: absolute;
                inset: 8px;
                border-radius: inherit;
                background: #ffffff;
            }

            .landing-ring > span {
                position: absolute;
                inset: 0;
                display: grid;
                place-items: center;
                font-size: 18px;
                font-weight: 900;
                color: var(--landing-text-strong);
                z-index: 1;
            }

            .landing-dashboard-top {
                display: flex;
                align-items: flex-start;
                justify-content: space-between;
                gap: 16px;
            }

            .landing-dashboard-metrics {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
                margin-top: 20px;
            }

            .landing-dashboard-metric {
                border-radius: 20px;
                padding: 14px;
                background: #f8fafc;
                border: 1px solid rgba(148, 163, 184, 0.18);
            }

            .landing-dashboard-metric-label {
                color: #64748b;
                font-size: 11px;
                font-weight: 700;
                letter-spacing: 0.1em;
                text-transform: uppercase;
            }

            .landing-dashboard-metric-value {
                margin-top: 7px;
                color: var(--landing-text-strong);
                font-size: 22px;
                font-weight: 900;
                letter-spacing: -0.04em;
            }

            .landing-dashboard-subjects {
                margin-top: 22px;
                display: grid;
                gap: 12px;
            }

            .landing-dashboard-subject-row {
                display: grid;
                gap: 7px;
            }

            .landing-dashboard-subject-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                color: var(--landing-text-strong);
                font-size: 12px;
                font-weight: 700;
            }

            .landing-dashboard-subject-bar {
                height: 9px;
                border-radius: 999px;
                background: #e5e7eb;
                overflow: hidden;
            }

            .landing-dashboard-subject-bar > span {
                display: block;
                height: 100%;
                width: var(--fill, 0%);
                border-radius: inherit;
                background: var(--bar-color, #16a34a);
            }

            .landing-dashboard-link {
                margin-top: 22px;
                display: inline-flex;
                align-items: center;
                gap: 8px;
                color: #3d8bff;
                font-size: 14px;
                font-weight: 800;
            }

            .landing-float-scroll {
                display: grid;
                gap: 14px;
                width: 100%;
                padding-bottom: 6px;
            }

            .landing-float-card {
                min-width: 0;
                width: 100%;
                border-radius: 28px;
                padding: 18px;
                background: rgba(255, 255, 255, 0.1);
                border: 1px solid rgba(255, 255, 255, 0.14);
                box-shadow: 0 26px 60px rgba(4, 8, 27, 0.22);
                backdrop-filter: blur(20px);
                color: #ffffff;
            }

            .landing-float-card-kicker {
                color: rgba(255, 255, 255, 0.68);
                font-size: 11px;
                font-weight: 700;
                letter-spacing: 0.14em;
                text-transform: uppercase;
            }

            .landing-float-card-title {
                margin-top: 8px;
                font-size: 20px;
                line-height: 1.1;
                font-weight: 800;
                letter-spacing: -0.04em;
            }

            .landing-float-card-copy {
                margin-top: 12px;
                color: rgba(255, 255, 255, 0.82);
                font-size: 13px;
                line-height: 20px;
            }

            .landing-float-pill,
            .landing-community-avatar {
                border-radius: 999px;
            }

            .landing-float-pill {
                display: inline-flex;
                align-items: center;
                gap: 7px;
                min-height: 32px;
                padding: 0 12px;
                background: rgba(255, 255, 255, 0.1);
                color: #ffffff;
                font-size: 12px;
                font-weight: 700;
            }

            .landing-community-avatars {
                display: flex;
                align-items: center;
                margin-top: 14px;
            }

            .landing-community-avatar {
                display: inline-flex;
                width: 34px;
                height: 34px;
                align-items: center;
                justify-content: center;
                margin-left: -10px;
                border: 2px solid rgba(255, 255, 255, 0.9);
                background: linear-gradient(135deg, rgba(250, 204, 21, 0.95), rgba(59, 130, 246, 0.95));
                color: #0f172a;
                font-size: 12px;
                font-weight: 800;
            }

            .landing-community-avatar:first-child {
                margin-left: 0;
            }

            .landing-mobile-nav-cta {
                min-height: 42px;
                justify-content: center;
                border-radius: 14px;
                padding-left: 18px;
                padding-right: 18px;
                font-size: 14px;
                font-weight: 800;
            }

            @media (max-width: 379px) {
                .landing-header-row {
                    gap: 10px;
                }

                .landing-brand-sub {
                    display: none;
                }

                .landing-header-text {
                    font-size: 16px !important;
                }

                .landing-mobile-nav-cta {
                    min-height: 40px;
                    padding-left: 14px;
                    padding-right: 14px;
                    font-size: 13px;
                }
            }

            @media (min-width: 481px) {
                .landing-sticky-header .landing-container,
                .landing-hero .landing-container {
                    padding-left: 40px;
                    padding-right: 40px;
                }

                .landing-hero {
                    min-height: 760px;
                    padding-top: 30px;
                    padding-bottom: 56px;
                }

                .landing-hero-title {
                    font-size: 42px;
                    line-height: 1.1;
                }

                .landing-hero-subtitle {
                    font-size: 16px;
                    line-height: 1.65;
                }

                .landing-hero-actions {
                    flex-direction: row;
                    flex-wrap: wrap;
                }

                .landing-hero-actions > a {
                    width: auto;
                }

                .landing-dashboard-card {
                    width: min(84vw, 300px);
                    min-height: 470px;
                }

                .landing-visual-stage {
                    min-height: 500px;
                }

                .landing-float-scroll {
                    display: flex;
                    gap: 14px;
                    overflow-x: auto;
                    scroll-snap-type: x proximity;
                }

                .landing-float-card {
                    width: auto;
                    min-width: 220px;
                    scroll-snap-align: start;
                }
            }

            @media (min-width: 901px) {
                .landing-sticky-header .landing-container,
                .landing-hero .landing-container {
                    padding-left: 72px;
                    padding-right: 72px;
                }

                .landing-header-row {
                    min-height: 72px;
                }

                .landing-hero {
                    min-height: 860px;
                    padding-top: 56px;
                    padding-bottom: 64px;
                }

                .landing-hero-grid {
                    grid-template-columns: 45% 55%;
                    gap: 36px;
                    align-items: center;
                }

                .landing-hero-title {
                    font-size: 54px;
                    line-height: 1.08;
                }

                .landing-hero-subtitle {
                    font-size: 18px;
                    line-height: 1.7;
                }

                .landing-hero-actions {
                    gap: 16px;
                }

                .landing-hero-visual {
                    min-height: 640px;
                    align-content: center;
                    overflow: visible;
                }

                .landing-visual-stage {
                    display: grid;
                    position: relative;
                    grid-template-columns: 156px 332px 156px;
                    grid-template-rows: 112px 150px 150px 150px;
                    column-gap: 30px;
                    row-gap: 12px;
                    align-items: start;
                    justify-content: center;
                    min-height: 620px;
                    width: min(760px, calc(100% + 72px));
                    margin: 0 auto;
                    overflow: visible;
                }

                .landing-visual-glow {
                    inset: 6% 10%;
                }

                .landing-dashboard-card {
                    position: relative;
                    grid-column: 2;
                    grid-row: 1 / span 4;
                    align-self: center;
                    justify-self: center;
                    width: 332px;
                    min-height: 520px;
                }

                .landing-dashboard-title {
                    font-size: 34px;
                    max-width: 240px;
                }

                .landing-float-scroll {
                    display: contents;
                    z-index: 3;
                }

                .landing-float-card {
                    position: relative;
                    min-width: 160px;
                    width: 148px;
                    padding: 16px;
                    background: rgba(255, 255, 255, 0.94);
                    border-color: rgba(255, 255, 255, 0.52);
                    box-shadow: 0 28px 70px rgba(8, 15, 40, 0.22);
                    backdrop-filter: blur(22px);
                    animation: landingFloat 7.5s ease-in-out infinite;
                    z-index: 3;
                    color: var(--landing-text-strong);
                }

                .landing-float-card-title {
                    font-size: 22px;
                    color: var(--landing-text-strong);
                }

                .landing-float-card-copy {
                    font-size: 12px;
                    line-height: 18px;
                    color: #64748b;
                }

                .landing-float-card-kicker {
                    color: #8b5cf6;
                }

                .landing-float-pill {
                    background: #eef2ff;
                    color: #4338ca;
                }

                .landing-float-card--mentor {
                    grid-column: 1;
                    grid-row: 2 / span 1;
                    justify-self: end;
                    align-self: center;
                    min-height: 204px;
                    transform: translateX(18px) rotate(-2deg);
                    animation-delay: -1.4s;
                }

                .landing-float-card--mock {
                    grid-column: 3;
                    grid-row: 1 / span 2;
                    justify-self: start;
                    align-self: end;
                    min-height: 188px;
                    transform: translateX(-18px) rotate(3deg);
                    animation-delay: -3.6s;
                }

                .landing-float-card--community {
                    grid-column: 3;
                    grid-row: 3 / span 2;
                    justify-self: start;
                    align-self: start;
                    min-height: 182px;
                    transform: translateX(-12px) rotate(3deg);
                    animation-delay: -5.2s;
                }
            }

            @media (min-width: 1280px) {
                .landing-hero-title {
                    font-size: 64px;
                    line-height: 1.08;
                }

                .landing-hero-subtitle {
                    font-size: 19px;
                    line-height: 1.7;
                }
            }

            @media (prefers-reduced-motion: reduce) {
                .landing-hero::before,
                .landing-hero::after,
                .landing-hero-particles,
                .landing-visual-glow,
                .landing-float-card {
                    animation: none !important;
                }
            }
        </style>
    </head>
    <body>
        <div
            x-data="{ menuOpen: false, scrolled: false }"
            x-init="scrolled = window.scrollY > 10; window.addEventListener('scroll', () => { scrolled = window.scrollY > 10; });"
            class="landing-shell"
        >
            <header class="landing-sticky-header sticky top-0 z-50" x-bind:data-scrolled="scrolled ? 'true' : 'false'">
                <div class="landing-container">
                    <div class="landing-header-row flex items-center justify-between gap-3">
                        <a href="{{ url('/') }}" class="landing-focus-ring flex min-w-0 items-center gap-3 rounded-2xl">
                            @if ($logoUrl)
                                <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" class="h-8 w-8 rounded-xl bg-white object-contain p-1 md:h-10 md:w-10 md:rounded-2xl lg:h-11 lg:w-11">
                            @else
                                <span class="grid h-8 w-8 place-items-center rounded-xl bg-white/14 text-sm font-black text-white md:h-10 md:w-10 md:rounded-2xl lg:h-11 lg:w-11">{{ $brandInitial }}</span>
                            @endif
                            <span class="min-w-0">
                                <span class="landing-header-text block truncate text-[17px] font-black uppercase tracking-[0.02em] md:text-[20px] lg:text-[22px]">{{ $brandName }}</span>
                                <span class="landing-brand-sub block text-[10.5px] font-medium md:text-[11px]">AI Govt Exam Preparation</span>
                            </span>
                        </a>

                        <nav class="hidden items-center gap-7 lg:flex">
                            <a href="#features" class="landing-nav-link landing-focus-ring rounded-xl px-1 py-1">Features</a>
                            <a href="#ai-mentor" class="landing-nav-link landing-focus-ring rounded-xl px-1 py-1">AI Mentor</a>
                            <a href="#mock-preview" class="landing-nav-link landing-focus-ring rounded-xl px-1 py-1">Mock Tests</a>
                            <a href="#pricing" class="landing-nav-link landing-focus-ring rounded-xl px-1 py-1">Pricing</a>
                            <a href="#faq" class="landing-nav-link landing-focus-ring rounded-xl px-1 py-1">FAQ</a>
                        </nav>

                        <div class="hidden items-center gap-3 lg:flex">
                            <a href="{{ $loginUrl }}" class="landing-nav-login landing-focus-ring">
                                {{ auth()->check() ? 'Open App' : 'Login' }}
                            </a>
                            <a href="{{ $trialUrl }}" class="landing-nav-trial landing-focus-ring">
                                Start Free Trial
                            </a>
                        </div>

                        <div class="flex items-center gap-2 lg:hidden">
                            <a href="{{ $trialUrl }}" class="landing-nav-trial landing-mobile-nav-cta landing-focus-ring">
                                Start Free
                            </a>
                            <button type="button" x-on:click="menuOpen = !menuOpen" class="landing-mobile-menu-button landing-focus-ring inline-flex h-10 w-10 items-center justify-center rounded-2xl" aria-label="Open navigation menu" x-bind:aria-expanded="menuOpen ? 'true' : 'false'">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="landing-container lg:hidden" x-cloak x-show="menuOpen" x-transition.opacity.origin.top>
                    <div class="landing-mobile-menu mb-4 rounded-[24px] p-4">
                        <div class="grid gap-3">
                            <a href="#features" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-white/90">Features</a>
                            <a href="#ai-mentor" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-white/90">AI Mentor</a>
                            <a href="#mock-preview" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-white/90">Mock Tests</a>
                            <a href="#pricing" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-white/90">Pricing</a>
                            <a href="#faq" x-on:click="menuOpen = false" class="landing-focus-ring rounded-2xl px-3 py-3 text-sm font-semibold text-white/90">FAQ</a>
                        </div>
                        <div class="mt-4 grid gap-3 border-t border-white/10 pt-4">
                            <a href="{{ $loginUrl }}" class="landing-nav-login landing-mobile-nav-cta landing-focus-ring">
                                {{ auth()->check() ? 'Open App' : 'Login' }}
                            </a>
                            <a href="{{ $trialUrl }}" class="landing-nav-trial landing-mobile-nav-cta landing-focus-ring">
                                Start Free Trial
                            </a>
                        </div>
                    </div>
                </div>
            </header>

            <main>
                <section class="landing-hero">
                    <div class="landing-hero-particles"></div>
                    <div class="landing-container relative">
                        <div class="landing-hero-grid">
                            <div class="landing-hero-copy">
                                <div class="landing-hero-badge">
                                    <span class="landing-hero-badge-icon" aria-hidden="true">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                            <path d="M10 1.75l1.56 4.19 4.19 1.56-4.19 1.56L10 13.25l-1.56-4.19-4.19-1.56 4.19-1.56L10 1.75zM15.75 11.5l.94 2.31 2.31.94-2.31.94-.94 2.31-.94-2.31-2.31-.94 2.31-.94.94-2.31zM4.25 11.5l.78 1.97 1.97.78-1.97.78-.78 1.97-.78-1.97-1.97-.78 1.97-.78.78-1.97z"/>
                                        </svg>
                                    </span>
                                    AI-Powered Haryana Exam Prep
                                </div>

                                <h1 class="landing-hero-title">
                                    Prepare Smarter for Govt Exams with <span class="landing-hero-title-accent">AI-Guided Practice</span>
                                </h1>

                                <p class="landing-hero-subtitle">
                                    Vertex Exam helps you identify weak topics, improve accuracy, and prepare smarter with AI Mentor, mock tests, analytics, and guided community support.
                                </p>

                                <div class="landing-hero-actions">
                                    <a href="{{ $trialUrl }}" class="landing-hero-primary landing-focus-ring">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 19c5.5-1 10.5-6 11.5-11.5L19 5l-2.5 2.5C15.5 13 11 17.5 5 19zm0 0l4-4" />
                                        </svg>
                                        Start 2-Day Free Trial
                                    </a>
                                    <a
                                        href="{{ $playStoreUrl }}"
                                        class="landing-hero-secondary landing-hero-app-open landing-focus-ring"
                                        data-open-vertex-app
                                        data-play-store-url="{{ $playStoreUrl }}"
                                        data-app-scheme-url="{{ $appDeepLinkUrl }}"
                                        data-android-intent-url="{{ $androidIntentUrl }}"
                                    >
                                        <span class="landing-hero-app-open-copy">
                                            <span class="landing-hero-app-open-text">Open Vertex Exam App</span>
                                        </span>
                                        <span class="landing-hero-store-badge" aria-hidden="true">
                                            <img src="{{ asset('images/google-play-store.svg') }}" alt="">
                                        </span>
                                    </a>
                                </div>

                                <div class="landing-hero-trust-list">
                                    <span class="landing-hero-trust-item"><span class="landing-hero-trust-dot">✦</span>AI-first practice flow</span>
                                    <span class="landing-hero-trust-item"><span class="landing-hero-trust-dot">✦</span>Haryana exam focus</span>
                                    <span class="landing-hero-trust-item"><span class="landing-hero-trust-dot">✦</span>Live mock analytics</span>
                                    <span class="landing-hero-trust-item"><span class="landing-hero-trust-dot">✦</span>2-day free trial</span>
                                </div>
                            </div>

                            <div class="landing-hero-visual" aria-hidden="true">
                                <div class="landing-visual-stage">
                                    <div class="landing-visual-glow"></div>

                                    <article class="landing-dashboard-card">
                                        <div class="landing-dashboard-top">
                                            <div>
                                                <p class="landing-dashboard-label">AI Target</p>
                                                <h2 class="landing-dashboard-title">Govt Job Recovery Plan</h2>
                                                <p class="landing-dashboard-copy">You're improving well. Keep practicing daily to boost your score.</p>
                                            </div>
                                            <div class="landing-ring"><span>73%</span></div>
                                        </div>

                                        <div class="landing-dashboard-metrics">
                                            <div class="landing-dashboard-metric">
                                                <p class="landing-dashboard-metric-label">Rank</p>
                                                <p class="landing-dashboard-metric-value">#128</p>
                                            </div>
                                            <div class="landing-dashboard-metric">
                                                <p class="landing-dashboard-metric-label">Accuracy</p>
                                                <p class="landing-dashboard-metric-value">81%</p>
                                            </div>
                                            <div class="landing-dashboard-metric">
                                                <p class="landing-dashboard-metric-label">Mock Score</p>
                                                <p class="landing-dashboard-metric-value">68/100</p>
                                            </div>
                                            <div class="landing-dashboard-metric">
                                                <p class="landing-dashboard-metric-label">Daily Goal</p>
                                                <p class="landing-dashboard-metric-value">18 Qs</p>
                                            </div>
                                        </div>

                                        <div class="landing-dashboard-subjects">
                                            <div class="landing-dashboard-subject-row">
                                                <div class="landing-dashboard-subject-head"><span>General Science</span><span>78%</span></div>
                                                <div class="landing-dashboard-subject-bar"><span style="--fill: 78%; --bar-color: #16a34a;"></span></div>
                                            </div>
                                            <div class="landing-dashboard-subject-row">
                                                <div class="landing-dashboard-subject-head"><span>Reasoning</span><span>69%</span></div>
                                                <div class="landing-dashboard-subject-bar"><span style="--fill: 69%; --bar-color: #f59e0b;"></span></div>
                                            </div>
                                            <div class="landing-dashboard-subject-row">
                                                <div class="landing-dashboard-subject-head"><span>Maths</span><span>73%</span></div>
                                                <div class="landing-dashboard-subject-bar"><span style="--fill: 73%; --bar-color: #3d8bff;"></span></div>
                                            </div>
                                            <div class="landing-dashboard-subject-row">
                                                <div class="landing-dashboard-subject-head"><span>Hindi</span><span>64%</span></div>
                                                <div class="landing-dashboard-subject-bar"><span style="--fill: 64%; --bar-color: #36c8ff;"></span></div>
                                            </div>
                                        </div>

                                        <span class="landing-dashboard-link">View Plan <span aria-hidden="true">→</span></span>
                                    </article>

                                    <div class="landing-float-scroll landing-chip-track">
                                        <article class="landing-float-card landing-float-card--mentor">
                                            <p class="landing-float-card-kicker">{{ $askViniEnabled ? 'AI Mentor' : 'AI Mentor · Coming Soon' }}</p>
                                            <h3 class="landing-float-card-title">{{ $askViniEnabled ? 'What should I practice next?' : 'Ask Vini is coming soon' }}</h3>
                                            <div class="mt-4 flex flex-wrap gap-2">
                                                <span class="landing-float-pill">Analogies</span>
                                                <span class="landing-float-pill">Haryana GK</span>
                                            </div>
                                            <p class="landing-float-card-copy">{{ $askViniEnabled ? 'Take one targeted topic test, then a timed mini mock to lift accuracy faster.' : 'The AI mentor experience is intentionally disabled until the feature is enabled by admin.' }}</p>
                                        </article>

                                        <article class="landing-float-card landing-float-card--mock">
                                            <p class="landing-float-card-kicker">Mock Test</p>
                                            <h3 class="landing-float-card-title">Govt Job Mock Test 01</h3>
                                            <p class="landing-float-card-copy">Latest attempt score with AI recovery hints after submission.</p>
                                            <div class="mt-4 inline-flex rounded-full bg-white/12 px-4 py-2 text-sm font-black">68/100</div>
                                        </article>

                                        <article class="landing-float-card landing-float-card--community">
                                            <p class="landing-float-card-kicker">Community</p>
                                            <h3 class="landing-float-card-title">Get answers from mentors</h3>
                                            <p class="landing-float-card-copy">Doubt solving with peers, mentor nudges, and fast concept support.</p>
                                            <div class="landing-community-avatars">
                                                <span class="landing-community-avatar">VK</span>
                                                <span class="landing-community-avatar">RS</span>
                                                <span class="landing-community-avatar">AI</span>
                                            </div>
                                        </article>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section id="ai-mentor" class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">How It Works</p>
                            <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">AI guides your daily preparation</h2>
                            <p class="landing-muted mt-3 text-sm leading-6 md:text-base md:leading-7">Instead of guessing what to study, Vertex Exam shows the next best move from your real performance.</p>
                        </div>

                        <div class="landing-how-grid mt-8 md:mt-10">
                            @foreach ([
                                ['title' => 'Detect Weak Topics', 'copy' => 'Diagnostic and mock performance reveal exactly where you are leaking marks.', 'bg' => 'bg-red-50', 'color' => 'text-red-500', 'icon' => '!'],
                                ['title' => 'Smart Practice Plan', 'copy' => 'Practice recommendations keep your daily effort focused and exam-oriented.', 'bg' => 'bg-violet-50', 'color' => 'text-violet-600', 'icon' => 'P'],
                                ['title' => 'Mock Test Analysis', 'copy' => 'Subject-wise performance, weak areas, and next-step actions appear after every mock.', 'bg' => 'bg-sky-50', 'color' => 'text-sky-600', 'icon' => 'M'],
                                ['title' => 'Ask Vini AI Mentor', 'copy' => $askViniEnabled ? 'Clarify doubts, understand mistakes, and get guided practice suggestions in one place.' : 'Coming Soon: Ask Vini will guide doubt solving and next-step practice from your account.', 'bg' => 'bg-cyan-50', 'color' => 'text-cyan-600', 'icon' => 'AI', 'badge' => $askViniEnabled ? null : 'Coming Soon'],
                            ] as $step)
                                <article class="landing-card rounded-[22px] p-4 md:p-5 lg:min-h-[190px] lg:rounded-[24px] lg:p-6">
                                    <div class="{{ $step['bg'] }} {{ $step['color'] }} grid h-[42px] w-[42px] place-items-center rounded-2xl text-base font-black lg:h-[52px] lg:w-[52px] lg:text-lg">{{ $step['icon'] }}</div>
                                    <div class="mt-4 flex items-start gap-2">
                                        <h3 class="text-[17px] font-black lg:text-xl">{{ $step['title'] }}</h3>
                                        @if (! empty($step['badge']))
                                            <span class="inline-flex shrink-0 rounded-full bg-cyan-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-[0.16em] text-cyan-700">{{ $step['badge'] }}</span>
                                        @endif
                                    </div>
                                    <p class="landing-muted mt-2 text-[13px] leading-6 lg:text-sm lg:leading-7">{{ $step['copy'] }}</p>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section id="features" class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">AI Features</p>
                            <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">Everything an HSSC aspirant needs</h2>
                        </div>

                        <div class="landing-feature-grid mt-8 md:mt-10">
                            @foreach ([
                                ['title' => 'Ask Vini AI Mentor', 'copy' => $askViniEnabled ? 'Ask Vini for guided next steps and concept help.' : 'Ask Vini is coming soon. The card stays visible, but the action is intentionally disabled.', 'bg' => 'bg-cyan-50', 'color' => 'text-cyan-600', 'badge' => $askViniEnabled ? null : 'Coming Soon'],
                                ['title' => 'Smart Practice', 'copy' => 'Practice plans adapt to weak areas and recent tests.', 'bg' => 'bg-cyan-50', 'color' => 'text-cyan-600'],
                                ['title' => 'Full Mock Tests', 'copy' => 'Attempt full exam-like mocks with structured results.', 'bg' => 'bg-sky-50', 'color' => 'text-sky-600'],
                                ['title' => 'Previous Year Questions', 'copy' => 'Use PYQ tests to prepare with actual pattern feel.', 'bg' => 'bg-orange-50', 'color' => 'text-orange-500'],
                                ['title' => 'Community Doubts', 'copy' => 'Ask and solve doubts with aspirants and experts.', 'bg' => 'bg-violet-50', 'color' => 'text-violet-600'],
                                ['title' => 'Performance Analytics', 'copy' => 'See exactly where accuracy and score need work.', 'bg' => 'bg-emerald-50', 'color' => 'text-emerald-600'],
                                ['title' => 'Weak Topic Recovery', 'copy' => 'Recover low-score areas before they hurt your next mock.', 'bg' => 'bg-red-50', 'color' => 'text-red-500'],
                                ['title' => 'Daily Coins / Usage', 'copy' => 'Track plan-based usage with controlled access flows.', 'bg' => 'bg-amber-50', 'color' => 'text-amber-600'],
                            ] as $feature)
                                <article class="landing-card rounded-[20px] p-4 transition duration-200 hover:-translate-y-0.5 hover:shadow-[0_20px_42px_rgba(15,23,42,0.12)] md:p-5 lg:min-h-[150px]">
                                    <div class="{{ $feature['bg'] }} {{ $feature['color'] }} grid h-[34px] w-[34px] place-items-center rounded-2xl text-sm font-black lg:h-10 lg:w-10">•</div>
                                    <div class="mt-4 flex items-start gap-2">
                                        <h3 class="text-base font-black lg:text-base">{{ $feature['title'] }}</h3>
                                        @if (! empty($feature['badge']))
                                            <span class="inline-flex shrink-0 rounded-full bg-cyan-100 px-2.5 py-1 text-[10px] font-black uppercase tracking-[0.16em] text-cyan-700">{{ $feature['badge'] }}</span>
                                        @endif
                                    </div>
                                    <p class="landing-muted mt-2 text-sm leading-6 lg:text-[13px] lg:leading-6">{{ $feature['copy'] }}</p>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section id="mock-preview" class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="grid gap-8 lg:grid-cols-[0.96fr,1.04fr] lg:items-center">
                            <div>
                                <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">Analytics</p>
                                <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">Know exactly where you lost marks</h2>
                                <p class="landing-muted mt-4 text-sm leading-7 md:text-base">Result analysis is not just a score. Vertex highlights subject-wise gaps, weak topics, and what to practice next.</p>
                                <div class="mt-6 grid gap-4">
                                    @foreach ([
                                        'Subject-wise correct / incorrect / unattempted',
                                        'Weak topics highlighted automatically',
                                        'AI insights after every mock',
                                        'Practice weak areas in one tap',
                                    ] as $point)
                                        <div class="landing-card rounded-[20px] p-4">
                                            <div class="flex items-start gap-3">
                                                <span class="mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-full bg-violet-100 text-sm font-black text-violet-700">✓</span>
                                                <p class="text-sm font-semibold leading-6">{{ $point }}</p>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="landing-mock-preview rounded-[24px] p-4 md:p-5 lg:rounded-[28px] lg:p-6">
                                <div class="grid gap-4">
                                    <div class="landing-soft-card rounded-[22px] p-4">
                                        <div class="flex items-start justify-between gap-4">
                                            <div class="landing-ring h-[78px] w-[78px] shrink-0"><span>68%</span></div>
                                            <div class="min-w-0 flex-1">
                                                <p class="landing-mock-score-tone text-sm font-black">Good control with room to improve</p>
                                                <p class="landing-muted mt-1 text-[11px]">Score</p>
                                                <p class="landing-mock-score-value text-[22px] font-black">68 / 100</p>
                                                <div class="mt-3 grid grid-cols-2 gap-2 text-center">
                                                    <div class="landing-mock-mini-stat px-3 py-2">
                                                        <p class="landing-mock-mini-stat-label text-[10px] font-bold uppercase tracking-[0.16em]">Rank</p>
                                                        <p class="landing-mock-mini-stat-value mt-1 text-sm font-black">Not published</p>
                                                    </div>
                                                    <div class="landing-mock-mini-stat px-3 py-2">
                                                        <p class="landing-mock-mini-stat-label text-[10px] font-bold uppercase tracking-[0.16em]">Percentile</p>
                                                        <p class="landing-mock-mini-stat-value mt-1 text-sm font-black">82%</p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="landing-card rounded-[22px] p-4">
                                        <div class="grid grid-cols-2 gap-2 text-center md:grid-cols-4">
                                            @foreach ([
                                                ['label' => 'Attempted', 'value' => '84', 'tone' => 'text-sky-600', 'bg' => 'bg-sky-50'],
                                                ['label' => 'Correct', 'value' => '68', 'tone' => 'text-emerald-600', 'bg' => 'bg-emerald-50'],
                                                ['label' => 'Incorrect', 'value' => '16', 'tone' => 'text-red-600', 'bg' => 'bg-red-50'],
                                                ['label' => 'Unattempted', 'value' => '16', 'tone' => 'text-slate-500', 'bg' => 'bg-slate-100'],
                                            ] as $stat)
                                                <div class="rounded-2xl {{ $stat['bg'] }} px-2 py-3">
                                                    <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">{{ $stat['label'] }}</p>
                                                    <p class="mt-2 text-xl font-black {{ $stat['tone'] }}">{{ $stat['value'] }}</p>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    <div class="landing-card rounded-[22px] p-4">
                                        <div class="flex items-center justify-between gap-3">
                                            <h3 class="text-base font-black">Subject Performance</h3>
                                            <span class="text-xs font-black text-sky-700">7 subjects</span>
                                        </div>
                                        <div class="mt-4 space-y-3">
                                            @foreach ([
                                                ['name' => 'General Science', 'score' => 74, 'correct' => 58, 'incorrect' => 22, 'rest' => 20],
                                                ['name' => 'Reasoning', 'score' => 69, 'correct' => 54, 'incorrect' => 24, 'rest' => 22],
                                                ['name' => 'Haryana GK', 'score' => 52, 'correct' => 42, 'incorrect' => 30, 'rest' => 28],
                                            ] as $subject)
                                                <div>
                                                    <div class="flex items-center justify-between gap-3 text-sm font-semibold">
                                                        <span>{{ $subject['name'] }}</span>
                                                        <span class="{{ $subject['score'] >= 60 ? 'text-sky-700' : 'text-amber-700' }}">{{ $subject['score'] }}%</span>
                                                    </div>
                                                    <div class="landing-visual-bar mt-2">
                                                        <span style="width: {{ $subject['correct'] }}%; background:#16a34a; float:left;"></span>
                                                        <span style="width: {{ $subject['incorrect'] }}%; background:#dc2626; float:left;"></span>
                                                        <span style="width: {{ $subject['rest'] }}%; background:#94a3b8; float:left;"></span>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section id="pricing" class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">Pricing</p>
                            <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">Start free, upgrade when you are ready</h2>
                            <p class="landing-muted mt-3 text-sm leading-6 md:text-base md:leading-7">Trial and free access stay fixed, while premium pricing comes from the live backend plan catalog.</p>
                        </div>

                        <div class="landing-pricing-grid mt-8 md:mt-10">
                            <article class="landing-card rounded-[26px] p-6 lg:min-h-[390px]">
                                <span class="inline-flex rounded-full bg-violet-100 px-3 py-1 text-[11px] font-black uppercase tracking-[0.18em] text-violet-700">Best Start</span>
                                <h3 class="mt-4 text-[22px] font-black lg:text-2xl">2-Day Trial</h3>
                                <div class="mt-4 flex items-end gap-1">
                                    <span class="text-[42px] font-black tracking-[-0.04em] lg:text-[48px]">₹0</span>
                                </div>
                                <p class="landing-muted mt-2 text-sm">Complete free access for 2 days</p>
                                <ul class="mt-6 space-y-3 text-[13.5px] leading-6">
                                    @foreach ([
                                        'All premium features unlocked',
                                        'AI Mentor access',
                                        'Full mock tests',
                                        'Smart practice plan',
                                        'Community doubts',
                                        'Performance analysis',
                                    ] as $item)
                                        <li class="flex items-start gap-3">
                                            <span class="mt-1 text-violet-600">✓</span>
                                            <span>{{ $item }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                                <a href="{{ $trialUrl }}" class="landing-primary-cta landing-focus-ring mt-8 inline-flex h-[46px] w-full items-center justify-center rounded-2xl px-6 text-[13.5px] font-black lg:h-[50px]">
                                    Start Free Trial
                                </a>
                            </article>

                            <article class="landing-card rounded-[26px] p-6 lg:min-h-[390px]">
                                <h3 class="mt-1 text-[22px] font-black lg:text-2xl">Free Plan</h3>
                                <div class="mt-4 flex items-end gap-1">
                                    <span class="text-[42px] font-black tracking-[-0.04em] lg:text-[48px]">₹0</span>
                                </div>
                                <p class="landing-muted mt-2 text-sm">Basic access with limited features</p>
                                <ul class="mt-6 space-y-3 text-[13.5px] leading-6">
                                    @foreach ([
                                        'Limited practice access',
                                        'Some mock tests unlocked',
                                        'Basic community access',
                                        'Limited AI usage',
                                        'Upgrade anytime',
                                    ] as $item)
                                        <li class="flex items-start gap-3">
                                            <span class="mt-1 text-slate-500">✓</span>
                                            <span>{{ $item }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                                <a href="{{ $freeUrl }}" class="landing-outline-cta-dark landing-focus-ring mt-8 inline-flex h-[46px] w-full items-center justify-center rounded-2xl px-6 text-[13.5px] font-black lg:h-[50px]">
                                    Continue Free
                                </a>
                            </article>

                            <article class="landing-card rounded-[26px] border-violet-200 p-6 lg:min-h-[390px]">
                                <span class="inline-flex rounded-full bg-orange-100 px-3 py-1 text-[11px] font-black uppercase tracking-[0.18em] text-orange-700">Most Popular</span>
                                <h3 class="mt-4 text-[22px] font-black lg:text-2xl">{{ $featuredLandingPlan['name'] ?? 'Premium Plan' }}</h3>
                                <div class="mt-4 flex items-end gap-1">
                                    <span class="text-[42px] font-black tracking-[-0.04em] lg:text-[48px]">₹{{ number_format((float) data_get($featuredLandingPlan, 'partner_pricing.final_amount', data_get($featuredLandingPlan, 'discount_price', data_get($featuredLandingPlan, 'price', 0))), 0) }}</span>
                                    <span class="pb-2 text-sm font-semibold text-slate-500">/{{ strtolower($featuredLandingPlan['billing_cycle_label'] ?? 'month') }}</span>
                                </div>
                                <p class="landing-muted mt-2 text-sm">{{ $featuredLandingPlan['duration_label'] ?? 'Live backend premium access' }}</p>
                                <ul class="mt-6 space-y-3 text-[13.5px] leading-6">
                                    @foreach ([
                                        'Unlimited / higher practice access according to backend plan',
                                        'AI-guided weak topic recovery',
                                        'Full mock analysis',
                                        'Priority Ask Vini access',
                                        'Premium study plan',
                                        'Community support',
                                    ] as $item)
                                        <li class="flex items-start gap-3">
                                            <span class="mt-1 text-orange-500">✓</span>
                                            <span>{{ $item }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                                <a href="{{ $premiumUrl }}" class="landing-focus-ring mt-8 inline-flex h-[46px] w-full items-center justify-center rounded-2xl bg-[linear-gradient(135deg,#5b5fff,#c04cff)] px-6 text-[13.5px] font-black text-white shadow-[0_18px_42px_rgba(91,95,255,0.28)] transition hover:-translate-y-0.5 lg:h-[50px]">
                                    Upgrade to {{ $featuredLandingPlan['billing_cycle_label'] ?? 'Premium' }}
                                </a>
                            </article>
                            @foreach ($landingPlans->skip(1) as $extraPlan)
                                @php
                                    $extraPlanAmount = (float) data_get($extraPlan, 'partner_pricing.final_amount', data_get($extraPlan, 'discount_price', data_get($extraPlan, 'price', 0)));
                                    $extraPlanLabel = data_get($extraPlan, 'billing_cycle_label', 'Premium');
                                    $extraPlanFeatures = collect(data_get($extraPlan, 'features', []))->filter()->values();
                                @endphp
                                <article class="landing-card rounded-[26px] p-6 lg:min-h-[390px]">
                                    <span class="inline-flex rounded-full bg-sky-100 px-3 py-1 text-[11px] font-black uppercase tracking-[0.18em] text-sky-700">{{ $extraPlanLabel }}</span>
                                    <h3 class="mt-4 text-[22px] font-black lg:text-2xl">{{ data_get($extraPlan, 'name', 'Premium Plan') }}</h3>
                                    <div class="mt-4 flex items-end gap-1">
                                        <span class="text-[42px] font-black tracking-[-0.04em] lg:text-[48px]">₹{{ number_format($extraPlanAmount, 0) }}</span>
                                        <span class="pb-2 text-sm font-semibold text-slate-500">/{{ strtolower($extraPlanLabel) }}</span>
                                    </div>
                                    <p class="landing-muted mt-2 text-sm">{{ data_get($extraPlan, 'duration_label', 'Live backend premium access') }}</p>
                                    <ul class="mt-6 space-y-3 text-[13.5px] leading-6">
                                        @foreach (($extraPlanFeatures->isNotEmpty() ? $extraPlanFeatures : collect([
                                            'AI-guided weak topic recovery',
                                            'Full mock analysis',
                                            'Priority Ask Vini access',
                                            'Premium study plan',
                                            'Community support',
                                        ])) as $item)
                                            <li class="flex items-start gap-3">
                                                <span class="mt-1 text-sky-500">✓</span>
                                                <span>{{ $item }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <a href="{{ $premiumUrl }}" class="landing-focus-ring mt-8 inline-flex h-[46px] w-full items-center justify-center rounded-2xl bg-[linear-gradient(135deg,#5b5fff,#c04cff)] px-6 text-[13.5px] font-black text-white shadow-[0_18px_42px_rgba(91,95,255,0.28)] transition hover:-translate-y-0.5 lg:h-[50px]">
                                        Upgrade to {{ $extraPlanLabel }}
                                    </a>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">Why VertexExam</p>
                            <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">One focused platform for HSSC preparation</h2>
                        </div>

                        <div class="landing-trust-grid mt-8 md:mt-10">
                            <article class="landing-card rounded-[20px] p-5">
                                <div class="grid h-10 w-10 place-items-center rounded-2xl bg-violet-50 text-xl text-violet-700">◎</div>
                                <h3 class="mt-4 text-lg font-black">HSSC-focused preparation</h3>
                                <p class="landing-muted mt-2 text-sm leading-6">Built around the actual needs of Group D and CET aspirants, not generic exam noise.</p>
                            </article>
                            <article class="landing-card rounded-[20px] p-5">
                                <div class="grid h-10 w-10 place-items-center rounded-2xl bg-cyan-50 text-xl text-cyan-700">AI</div>
                                <h3 class="mt-4 text-lg font-black">AI-guided practice</h3>
                                <p class="landing-muted mt-2 text-sm leading-6">Weak topics, practice recommendations, and mentor nudges make prep more intentional.</p>
                            </article>
                            <article class="landing-card rounded-[20px] p-5">
                                <div class="grid h-10 w-10 place-items-center rounded-2xl bg-sky-50 text-xl text-sky-700">≡</div>
                                <h3 class="mt-4 text-lg font-black">Mock + PYQ + Community</h3>
                                <p class="landing-muted mt-2 text-sm leading-6">Tests, analysis, doubts, and guided practice stay in one connected flow.</p>
                            </article>
                        </div>
                    </div>
                </section>

                <section id="faq" class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="mx-auto max-w-3xl text-center">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">FAQ</p>
                            <h2 class="mt-3 text-[26px] font-black tracking-[-0.04em] md:text-[34px] lg:text-[42px]">Frequently asked questions</h2>
                        </div>

                        <div class="mx-auto mt-8 max-w-[820px] space-y-3 md:mt-10">
                            @foreach ([
                                ['q' => 'Trial kitne din ka hai?', 'a' => 'Trial 2 days ka hai aur isme premium features unlocked rahenge as per current plan configuration.'],
                                ['q' => 'Free plan me kya milega?', 'a' => 'Free plan me limited/basic features milenge. Exact access backend plan configuration ke according rahega.'],
                                ['q' => 'Premium plan ka price?', 'a' => $featuredLandingPlan ? ('Premium plan price live backend plan ke according ₹'.number_format((float) data_get($featuredLandingPlan, 'partner_pricing.final_amount', data_get($featuredLandingPlan, 'discount_price', data_get($featuredLandingPlan, 'price', 0))), 0).' / '.strtolower($featuredLandingPlan['billing_cycle_label'] ?? 'month').' hai.') : 'Premium plan price live backend plan ke according show hoga.'],
                                ['q' => 'Kya AI answer 100% final hota hai?', 'a' => 'AI guidance practice improvement ke liye hai. Final exam preparation me explanations, mock analysis aur manual study bhi important hai.'],
                                ['q' => 'Payment ke baad plan kab active hoga?', 'a' => 'Successful payment ke baad plan account me activate hoga.'],
                            ] as $faq)
                                <details class="landing-accordion landing-card rounded-2xl p-4" x-data="{ open: false }" x-on:toggle="open = $el.open">
                                    <summary class="landing-focus-ring flex min-h-[54px] cursor-pointer items-center justify-between gap-4 rounded-xl text-left text-sm font-black md:text-[15px]" x-bind:aria-expanded="open ? 'true' : 'false'">
                                        <span>{{ $faq['q'] }}</span>
                                        <span class="text-violet-600" x-text="open ? '−' : '+'"></span>
                                    </summary>
                                    <p class="landing-muted pt-2 text-[13px] leading-6 md:text-sm md:leading-7">{{ $faq['a'] }}</p>
                                </details>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section class="py-10 md:py-14 lg:py-16">
                    <div class="landing-container">
                        <div class="landing-card rounded-[28px] px-5 py-8 text-center md:px-8 md:py-10 lg:px-12">
                            <p class="text-sm font-black uppercase tracking-[0.24em] text-violet-700">Get Started</p>
                            <h2 class="mx-auto mt-3 max-w-3xl text-[28px] font-black tracking-[-0.04em] md:text-[38px] lg:text-[46px]">Start your 2-day free trial and let Vertex guide your next study move.</h2>
                            <p class="landing-muted mx-auto mt-4 max-w-2xl text-sm leading-7 md:text-base">Public landing page is only the start. The real value begins when the system sees your baseline and starts recommending what to practice next.</p>
                            <div class="mt-6 flex flex-col justify-center gap-3 md:flex-row">
                                <a href="{{ $trialUrl }}" class="landing-primary-cta landing-focus-ring inline-flex h-12 items-center justify-center rounded-2xl px-6 text-[15px] font-black">Start 2-Day Free Trial</a>
                                <a href="{{ $loginUrl }}" class="landing-outline-cta-dark landing-focus-ring inline-flex h-12 items-center justify-center rounded-2xl px-6 text-[15px] font-black">{{ auth()->check() ? 'Open Dashboard' : 'Login' }}</a>
                            </div>
                        </div>
                    </div>
                </section>
            </main>

            <footer class="landing-footer py-10 md:py-12">
                <div class="landing-container">
                    <div class="landing-footer-grid">
                        <div>
                            <div class="flex items-center gap-3">
                                @if ($logoUrl)
                                    <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" class="h-9 w-9 rounded-2xl bg-white object-contain p-1">
                                @else
                                    <span class="grid h-9 w-9 place-items-center rounded-2xl bg-white/10 text-sm font-black">{{ $brandInitial }}</span>
                                @endif
                                <div>
                                    <p class="text-lg font-black text-white">{{ $brandName }}</p>
                                    <p class="text-xs uppercase tracking-[0.22em] text-slate-400">{{ $brandTagline }}</p>
                                </div>
                            </div>
                            <p class="mt-4 max-w-sm text-sm leading-7 text-slate-400">AI-guided exam preparation for HSSC aspirants who want focused practice, better mock analysis, and a cleaner improvement flow.</p>
                        </div>

                        <div>
                            <p class="text-sm font-black uppercase tracking-[0.2em] text-white">Product</p>
                            <div class="mt-4 grid gap-3 text-sm">
                                <a href="#features">Features</a>
                                <a href="#pricing">Pricing</a>
                                <a href="#mock-preview">Mock Tests</a>
                                <a href="#ai-mentor">AI Mentor</a>
                            </div>
                        </div>

                        <div>
                            <p class="text-sm font-black uppercase tracking-[0.2em] text-white">Support</p>
                            <div class="mt-4 grid gap-3 text-sm">
                                @foreach ($supportFooterPages as $page)
                                    <a href="{{ $footerPageUrlResolver($page) }}">{{ $page->nav_label }}</a>
                                @endforeach
                                <a href="#faq">FAQ</a>
                                <a href="{{ $loginUrl }}">{{ auth()->check() ? 'Dashboard' : 'Login' }}</a>
                            </div>
                        </div>

                        <div>
                            <p class="text-sm font-black uppercase tracking-[0.2em] text-white">Legal</p>
                            <div class="mt-4 grid gap-3 text-sm">
                                @foreach ($legalFooterPages as $page)
                                    <a href="{{ $footerPageUrlResolver($page) }}">{{ $page->nav_label }}</a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </footer>
        </div>
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const trigger = document.querySelector('[data-open-vertex-app]');

                if (!trigger) {
                    return;
                }

                let launchInFlight = false;

                trigger.addEventListener('click', (event) => {
                    const playStoreUrl = trigger.getAttribute('data-play-store-url') || trigger.href;
                    const appSchemeUrl = trigger.getAttribute('data-app-scheme-url') || 'vertexexam://open';
                    const androidIntentUrl = trigger.getAttribute('data-android-intent-url') || appSchemeUrl;
                    const userAgent = navigator.userAgent || '';
                    const isAndroid = /Android/i.test(userAgent);
                    const isMobile = /Android|iPhone|iPad|iPod/i.test(userAgent);

                    if (!isMobile) {
                        return;
                    }

                    event.preventDefault();

                    if (launchInFlight) {
                        return;
                    }

                    launchInFlight = true;

                    let appOpened = false;
                    let fallbackTimer = null;
                    let releaseTimer = null;

                    const cleanup = () => {
                        document.removeEventListener('visibilitychange', handleVisibilityChange);
                        window.removeEventListener('pagehide', markOpened);
                        window.removeEventListener('blur', markOpened);

                        if (fallbackTimer) {
                            window.clearTimeout(fallbackTimer);
                            fallbackTimer = null;
                        }
                    };

                    const releaseLock = () => {
                        if (releaseTimer) {
                            window.clearTimeout(releaseTimer);
                        }

                        releaseTimer = window.setTimeout(() => {
                            launchInFlight = false;
                        }, 200);
                    };

                    const markOpened = () => {
                        appOpened = true;
                        cleanup();
                        releaseLock();
                    };

                    const handleVisibilityChange = () => {
                        if (document.visibilityState === 'hidden') {
                            markOpened();
                        }
                    };

                    document.addEventListener('visibilitychange', handleVisibilityChange);
                    window.addEventListener('pagehide', markOpened, { once: true });
                    window.addEventListener('blur', markOpened, { once: true });

                    fallbackTimer = window.setTimeout(() => {
                        cleanup();
                        releaseLock();

                        if (!appOpened) {
                            window.location.href = playStoreUrl;
                        }
                    }, isAndroid ? 1400 : 1600);

                    window.location.href = isAndroid ? androidIntentUrl : appSchemeUrl;
                });
            });
        </script>
    </body>
</html>
