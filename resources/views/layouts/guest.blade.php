<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @php
            $authBrandLogoUrl = data_get($platformBranding ?? [], 'app_logo_url')
                ?: data_get($platformBranding ?? [], 'website_logo_url');
        @endphp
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
        @vite(['resources/css/app.css', 'resources/js/auth-shell.js'])
        @php($isPremiumAuthRoute = request()->routeIs('login') || request()->routeIs('register'))
        @if ($isPremiumAuthRoute)
            <style>
                .vertex-auth-page,
                .vertex-auth-shell {
                    --vertex-auth-text-strong: #111827;
                    --vertex-auth-text-main: #334155;
                    --vertex-auth-text-soft: #64748b;
                    color-scheme: light;
                }

                .vertex-auth-page {
                    min-height: 100vh;
                    background:
                        radial-gradient(circle at 0% 0%, rgba(124, 58, 237, 0.12), transparent 30%),
                        radial-gradient(circle at 100% 18%, rgba(37, 99, 235, 0.12), transparent 28%),
                        linear-gradient(180deg, #f8fafc 0%, #eef2ff 55%, #f8fafc 100%);
                    color: var(--vertex-auth-text-strong);
                    font-family: 'Poppins', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
                }

                .vertex-auth-shell {
                    width: 100%;
                    max-width: 1400px;
                    margin: 0 auto;
                    padding: 14px;
                    display: grid;
                    gap: 18px;
                }

                .vertex-auth-brand-panel,
                .vertex-auth-form-card {
                    background: rgba(255, 255, 255, 0.94);
                    border: 1px solid #e5e7eb;
                    box-shadow: 0 24px 70px rgba(15, 23, 42, 0.08);
                }

                .vertex-auth-brand-panel {
                    position: relative;
                    overflow: hidden;
                    border-radius: 26px;
                    padding: 24px;
                    background:
                        radial-gradient(circle at top right, rgba(124, 58, 237, 0.08), transparent 28%),
                        linear-gradient(145deg, #ffffff 0%, #f5f3ff 100%);
                }

                .vertex-auth-brand-panel::before {
                    content: '';
                    position: absolute;
                    inset: auto -12% -12% auto;
                    width: 180px;
                    height: 180px;
                    border-radius: 999px;
                    background: radial-gradient(circle, rgba(124, 58, 237, 0.12), transparent 70%);
                    pointer-events: none;
                }

                .vertex-auth-brand-row {
                    display: flex;
                    align-items: center;
                    gap: 14px;
                    position: relative;
                    z-index: 1;
                }

                .vertex-auth-logo {
                    display: block;
                    max-width: 100%;
                    max-height: 100%;
                    flex: 0 0 auto;
                    width: 50px;
                    height: 50px;
                    border-radius: 18px;
                    object-fit: contain;
                    padding: 2px;
                    background: #ffffff;
                    box-shadow: 0 14px 30px rgba(76, 29, 149, 0.18);
                }

                .vertex-auth-logo-fallback {
                    width: 50px;
                    height: 50px;
                    border-radius: 18px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    background: linear-gradient(135deg, #4c1d95, #7c3aed, #2563eb);
                    color: #ffffff;
                    font-size: 1rem;
                    font-weight: 800;
                    box-shadow: 0 14px 30px rgba(76, 29, 149, 0.24);
                }

                .vertex-auth-brand-copy {
                    min-width: 0;
                }

                .vertex-auth-brand-name {
                    font-size: 13px;
                    font-weight: 800;
                    letter-spacing: 0.12em;
                    text-transform: uppercase;
                    color: var(--vertex-auth-text-strong);
                }

                .vertex-auth-brand-tagline {
                    margin-top: 4px;
                    font-size: 12px;
                    font-weight: 600;
                    color: #64748b;
                }

                .vertex-auth-hero-title {
                    position: relative;
                    z-index: 1;
                    margin-top: 24px;
                    max-width: 620px;
                    font-size: 37px;
                    line-height: 1.08;
                    font-weight: 800;
                    letter-spacing: -0.045em;
                    color: var(--vertex-auth-text-strong);
                }

                .vertex-auth-hero-highlight {
                    background: linear-gradient(135deg, #4c1d95 0%, #7c3aed 58%, #2563eb 100%);
                    -webkit-background-clip: text;
                    background-clip: text;
                    color: transparent;
                }

                .vertex-auth-hero-copy {
                    position: relative;
                    z-index: 1;
                    margin-top: 14px;
                    max-width: 580px;
                    font-size: 15px;
                    line-height: 1.8;
                    font-weight: 500;
                    color: #64748b;
                }

                .vertex-auth-feature-grid {
                    position: relative;
                    z-index: 1;
                    margin-top: 22px;
                    display: grid;
                    gap: 14px;
                }

                .vertex-auth-feature-card {
                    min-height: 134px;
                    border-radius: 22px;
                    padding: 20px;
                    border: 1px solid rgba(229, 231, 235, 0.92);
                    box-shadow: 0 14px 34px rgba(15, 23, 42, 0.04);
                }

                .vertex-auth-feature-card--purple {
                    background: linear-gradient(145deg, #f5f3ff 0%, #ede9fe 100%);
                }

                .vertex-auth-feature-card--green {
                    background: linear-gradient(145deg, #ecfeff 0%, #d1fae5 100%);
                }

                .vertex-auth-feature-icon {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    width: 44px;
                    height: 44px;
                    border-radius: 16px;
                    background: rgba(255, 255, 255, 0.75);
                    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.82);
                }

                .vertex-auth-feature-icon svg {
                    width: 20px;
                    height: 20px;
                }

                .vertex-auth-feature-card--purple .vertex-auth-feature-icon {
                    color: #6d28d9;
                }

                .vertex-auth-feature-card--green .vertex-auth-feature-icon {
                    color: #059669;
                }

                .vertex-auth-feature-title {
                    margin-top: 16px;
                    font-size: 15px;
                    font-weight: 800;
                    color: var(--vertex-auth-text-strong);
                }

                .vertex-auth-feature-copy {
                    margin-top: 8px;
                    font-size: 13.5px;
                    line-height: 1.7;
                    font-weight: 500;
                    color: #64748b;
                }

                .vertex-auth-form-wrap {
                    width: 100%;
                }

                .vertex-auth-form-card {
                    border-radius: 24px;
                    padding: 22px;
                    box-shadow: 0 18px 44px rgba(15, 23, 42, 0.1);
                }

                .vertex-auth-form-card .field-control {
                    width: 100%;
                    height: 56px;
                    border-radius: 16px;
                    border: 1px solid #e5e7eb;
                    background: #ffffff;
                    padding: 0 18px;
                    color: var(--vertex-auth-text-strong);
                    font-size: 15px;
                    font-weight: 500;
                    box-shadow: none;
                    transition: border-color 160ms ease, box-shadow 160ms ease, transform 160ms ease;
                }

                .vertex-auth-form-card input,
                .vertex-auth-form-card textarea,
                .vertex-auth-form-card select,
                .vertex-auth-country-display,
                .vertex-auth-legal {
                    color-scheme: light;
                }

                .vertex-auth-form-card .field-control::placeholder {
                    color: #94a3b8;
                }

                .vertex-auth-form-card .field-control:focus {
                    border-color: #7c3aed;
                    box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.11);
                }

                .vertex-auth-form-card .field-control.border-red-500,
                .vertex-auth-form-card .field-control.is-invalid,
                .vertex-auth-form-card .vertex-auth-country-display.is-invalid,
                .vertex-auth-form-card .vertex-auth-legal.is-invalid {
                    border-color: #dc2626;
                    background: #fef2f2;
                }

                .vertex-auth-kicker {
                    font-size: 12px;
                    font-weight: 800;
                    letter-spacing: 0.28em;
                    text-transform: uppercase;
                    color: #7c3aed;
                }

                .vertex-auth-title {
                    margin-top: 10px;
                    font-size: 30px;
                    line-height: 1.12;
                    font-weight: 800;
                    letter-spacing: -0.04em;
                    color: var(--vertex-auth-text-strong);
                }

                .vertex-auth-subtitle {
                    margin-top: 10px;
                    font-size: 14px;
                    line-height: 1.75;
                    font-weight: 500;
                    color: #64748b;
                }

                .vertex-auth-form {
                    margin-top: 20px;
                    display: grid;
                    gap: 16px;
                }

                .vertex-auth-field {
                    display: grid;
                    gap: 8px;
                }

                .vertex-auth-label {
                    font-size: 11px;
                    font-weight: 800;
                    letter-spacing: 0.18em;
                    text-transform: uppercase;
                    color: #64748b;
                }

                .vertex-auth-input-wrap {
                    position: relative;
                }

                .vertex-auth-input-wrap .field-control {
                    padding-right: 78px;
                }

                .vertex-auth-toggle {
                    position: absolute;
                    right: 16px;
                    top: 50%;
                    transform: translateY(-50%);
                    border: 0;
                    background: transparent;
                    font-size: 12px;
                    font-weight: 800;
                    color: #4c1d95;
                    cursor: pointer;
                }

                .vertex-auth-toggle:focus-visible,
                .vertex-auth-link:focus-visible,
                .vertex-auth-link-secondary:focus-visible,
                .vertex-auth-submit:focus-visible {
                    outline: none;
                    box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.12);
                }

                .vertex-auth-phone-grid,
                .vertex-auth-password-grid {
                    display: grid;
                    gap: 10px;
                }

                .vertex-auth-phone-grid {
                    grid-template-columns: minmax(0, 36%) minmax(0, 64%);
                }

                .vertex-auth-country-display {
                    height: 56px;
                    border-radius: 16px;
                    border: 1px solid #e5e7eb;
                    background: #ffffff;
                    padding: 0 16px;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 10px;
                    font-size: 14px;
                    font-weight: 700;
                    color: var(--vertex-auth-text-strong);
                }

                .vertex-auth-country-flag {
                    display: inline-flex;
                    align-items: center;
                    gap: 8px;
                    min-width: 0;
                }

                .vertex-auth-country-code {
                    color: #4c1d95;
                }

                .vertex-auth-remember-row {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 12px;
                    flex-wrap: wrap;
                    margin-top: 2px;
                }

                .vertex-auth-remember {
                    display: inline-flex;
                    align-items: center;
                    gap: 10px;
                    font-size: 14px;
                    font-weight: 500;
                    color: #64748b;
                }

                .vertex-auth-remember input,
                .vertex-auth-legal input {
                    width: 20px;
                    height: 20px;
                    border-radius: 6px;
                    border: 1px solid #cbd5e1;
                    accent-color: #7c3aed;
                    flex-shrink: 0;
                }

                .vertex-auth-link,
                .vertex-auth-link-secondary {
                    transition: color 160ms ease, opacity 160ms ease;
                }

                .vertex-auth-link {
                    color: #7c3aed;
                    font-weight: 700;
                }

                .vertex-auth-link:hover {
                    color: #4c1d95;
                }

                .vertex-auth-link-secondary {
                    color: #64748b;
                    font-size: 13px;
                    font-weight: 600;
                }

                .vertex-auth-link-secondary:hover {
                    color: var(--vertex-auth-text-strong);
                }

                .vertex-auth-legal {
                    display: flex;
                    align-items: flex-start;
                    gap: 12px;
                    border-radius: 16px;
                    border: 1px solid #e5e7eb;
                    background: #f8fafc;
                    padding: 14px;
                    font-size: 13px;
                    line-height: 1.7;
                    font-weight: 500;
                    color: #475569;
                }

                .vertex-auth-legal a {
                    color: #4c1d95;
                    font-weight: 700;
                }

                .vertex-auth-submit {
                    width: 100%;
                    height: 56px;
                    border: 0;
                    border-radius: 16px;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    gap: 10px;
                    background: linear-gradient(135deg, #7c3aed 0%, #2563eb 100%);
                    color: #ffffff;
                    font-size: 16px;
                    font-weight: 800;
                    box-shadow: 0 16px 34px rgba(109, 40, 217, 0.2);
                    transition: transform 160ms ease, box-shadow 160ms ease, filter 160ms ease, opacity 160ms ease;
                }

                .vertex-auth-submit:hover {
                    transform: translateY(-1px) scale(1.01);
                    box-shadow: 0 18px 38px rgba(109, 40, 217, 0.24);
                    filter: brightness(1.02);
                }

                .vertex-auth-submit:active {
                    transform: scale(0.99);
                }

                .vertex-auth-submit:disabled {
                    opacity: 0.75;
                    cursor: not-allowed;
                    transform: none;
                    box-shadow: none;
                    filter: none;
                }

                .vertex-auth-spinner {
                    width: 16px;
                    height: 16px;
                    border-radius: 999px;
                    border: 2px solid rgba(255, 255, 255, 0.38);
                    border-top-color: #ffffff;
                    animation: vertex-auth-spin 0.8s linear infinite;
                    display: none;
                }

                .vertex-auth-submit.is-loading .vertex-auth-spinner {
                    display: inline-flex;
                }

                .vertex-auth-links {
                    margin-top: 18px;
                    text-align: center;
                    display: grid;
                    gap: 8px;
                }

                .vertex-auth-links-primary {
                    font-size: 13px;
                    font-weight: 500;
                    color: #64748b;
                }

                .vertex-auth-links-secondary {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    gap: 14px;
                    flex-wrap: wrap;
                    font-size: 12px;
                    color: #94a3b8;
                }

                .vertex-auth-local-credentials {
                    margin-top: 18px;
                    border-radius: 18px;
                    border: 1px solid #e5e7eb;
                    background: #f8fafc;
                    padding: 14px 16px;
                    font-size: 12px;
                    line-height: 1.75;
                    color: #64748b;
                }

                .vertex-auth-local-credentials summary {
                    cursor: pointer;
                    font-weight: 700;
                    color: var(--vertex-auth-text-strong);
                    list-style: none;
                }

                .vertex-auth-local-credentials summary::-webkit-details-marker {
                    display: none;
                }

                .vertex-auth-status {
                    margin-top: 16px;
                    border-radius: 16px;
                    font-size: 13px;
                    line-height: 1.65;
                }

                .vertex-auth-form-card .text-sm.text-red-600,
                .vertex-auth-form-card .text-sm.text-red-500,
                .vertex-auth-form-card .text-sm.text-rose-600,
                .vertex-auth-form-card .text-sm.text-rose-500,
                .vertex-auth-form-card .text-red-600,
                .vertex-auth-form-card .text-red-500 {
                    font-size: 12px !important;
                    line-height: 1.5 !important;
                    color: #dc2626 !important;
                }

                .vertex-auth-form-card .space-y-1 > * + * {
                    margin-top: 4px;
                }

                :root[data-theme='dark'] .vertex-auth-page,
                :root[data-theme='dark'] .vertex-auth-page * {
                    color-scheme: light;
                }

                :root[data-theme='dark'] .vertex-auth-brand-panel,
                :root[data-theme='dark'] .vertex-auth-form-card,
                :root[data-theme='dark'] .vertex-auth-feature-card,
                :root[data-theme='dark'] .vertex-auth-country-display,
                :root[data-theme='dark'] .vertex-auth-legal,
                :root[data-theme='dark'] .vertex-auth-form-card .field-control {
                    background-color: #ffffff;
                    color: var(--vertex-auth-text-strong);
                    border-color: #e5e7eb;
                }

                @keyframes vertex-auth-spin {
                    to {
                        transform: rotate(360deg);
                    }
                }

                @media (min-width: 640px) {
                    .vertex-auth-shell {
                        padding: 20px;
                    }

                    .vertex-auth-feature-grid {
                        grid-template-columns: repeat(2, minmax(0, 1fr));
                    }
                }

                @media (min-width: 768px) {
                    .vertex-auth-form-card {
                        padding: 28px;
                    }

                    .vertex-auth-title {
                        font-size: 34px;
                    }

                    .vertex-auth-password-grid {
                        grid-template-columns: repeat(2, minmax(0, 1fr));
                        gap: 16px;
                    }
                }

                @media (min-width: 1024px) {
                    .vertex-auth-shell {
                        min-height: 100vh;
                        padding: 32px;
                        gap: 28px;
                        grid-template-columns: minmax(0, 1.08fr) minmax(420px, 0.92fr);
                        align-items: center;
                    }

                    .vertex-auth-brand-panel {
                        border-radius: 32px;
                        padding: 48px;
                        min-height: 760px;
                    }

                    .vertex-auth-logo,
                    .vertex-auth-logo-fallback {
                        width: 54px;
                        height: 54px;
                        border-radius: 20px;
                    }

                    .vertex-auth-hero-title {
                        margin-top: 34px;
                        font-size: 56px;
                    }

                    .vertex-auth-hero-copy {
                        margin-top: 18px;
                        font-size: 18px;
                    }

                    .vertex-auth-feature-grid {
                        margin-top: 32px;
                        grid-template-columns: repeat(2, minmax(240px, 260px));
                    }

                    .vertex-auth-feature-card {
                        min-height: 180px;
                        border-radius: 24px;
                        padding: 24px;
                    }

                    .vertex-auth-form-wrap {
                        display: flex;
                        justify-content: center;
                    }

                    .vertex-auth-form-card {
                        width: 100%;
                        max-width: 540px;
                        border-radius: 32px;
                        padding: 42px;
                    }

                    .vertex-auth-kicker {
                        font-size: 13px;
                    }

                    .vertex-auth-title {
                        font-size: 42px;
                    }

                    .vertex-auth-subtitle {
                        font-size: 15px;
                    }

                    .vertex-auth-form {
                        gap: 18px;
                    }

                    .vertex-auth-form-card .field-control,
                    .vertex-auth-country-display,
                    .vertex-auth-submit {
                        height: 60px;
                        border-radius: 18px;
                        font-size: 16px;
                    }

                    .vertex-auth-phone-grid {
                        grid-template-columns: minmax(0, 34%) minmax(0, 66%);
                    }

                    .vertex-auth-submit {
                        font-size: 17px;
                    }
                }
            </style>
        @endif
    </head>
    <body class="marketing-shell student-body">
        @if ($isPremiumAuthRoute)
            <div class="vertex-auth-page">
                <div class="vertex-auth-shell">
                    <section class="vertex-auth-brand-panel">
                        <div class="vertex-auth-brand-row">
                            @if ($authBrandLogoUrl)
                                <img src="{{ $authBrandLogoUrl }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="vertex-auth-logo" width="50" height="50" decoding="async">
                            @else
                                <div class="vertex-auth-logo-fallback">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</div>
                            @endif
                            <div class="vertex-auth-brand-copy">
                                <p class="vertex-auth-brand-name">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</p>
                                <p class="vertex-auth-brand-tagline">AI-Powered Govt Exam Preparation</p>
                            </div>
                        </div>

                        <h1 class="vertex-auth-hero-title">Premium exam prep with a <span class="vertex-auth-hero-highlight">guided</span> <span class="vertex-auth-hero-highlight">AI</span> study engine.</h1>
                        <p class="vertex-auth-hero-copy">Structured practice, mock intelligence, revision automation, readiness scoring, and AI-guided preparation built for competitive exams.</p>

                        <div class="vertex-auth-feature-grid">
                            <article class="vertex-auth-feature-card vertex-auth-feature-card--purple">
                                <span class="vertex-auth-feature-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 2.5l2.4 5.6 6 .5-4.5 4 1.3 5.9L12 15.4 6.8 18.5l1.3-5.9-4.5-4 6-.5L12 2.5z"></path>
                                    </svg>
                                </span>
                                <p class="vertex-auth-feature-title">AI-guided preparation</p>
                                <p class="vertex-auth-feature-copy">Weak-topic targeting, mock analysis and structured improvement plans.</p>
                            </article>

                            <article class="vertex-auth-feature-card vertex-auth-feature-card--green">
                                <span class="vertex-auth-feature-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M4 16l4-4 3 3 5-7 4 3"></path>
                                        <path d="M20 8v5h-5"></path>
                                    </svg>
                                </span>
                                <p class="vertex-auth-feature-title">Smart study workflow</p>
                                <p class="vertex-auth-feature-copy">Practice, revision, streaks and recovery flows built into one system.</p>
                            </article>
                        </div>
                    </section>

                    <section class="vertex-auth-form-wrap">
                        <div class="vertex-auth-form-card">
                            {{ $slot }}
                        </div>
                    </section>
                </div>
            </div>
        @else
            {{ $slot }}
        @endif
    </body>
</html>
