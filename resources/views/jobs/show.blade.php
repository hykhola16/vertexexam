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
        @vite(['resources/js/pages/jobs-show.js'])
        @if ($jobPostingSchema)
            <script type="application/ld+json">{!! json_encode($jobPostingSchema, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT) !!}</script>
        @endif

    </head>
    <body>
        <div class="job-detail-page" x-data="{ mobileMenuOpen: false }">
            <header class="job-navbar">
                <div class="job-detail-container">
                    <div class="job-navbar__row">
                        <a href="{{ route('home') }}" class="job-brand" aria-label="{{ $brandName }} home">
                            @if ($logoUrl)
                                <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" class="job-brand__logo" width="42" height="42" decoding="async">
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
                                                                        - {{ $item['shift'] }}
                                                                    @endif
                                                                    @if (!empty($item['paper']))
                                                                        - {{ $item['paper'] }}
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
                                            <img src="{{ asset('images/google-play-badge.svg') }}" alt="Get it on Google Play" class="job-play-badge" width="135" height="40" loading="lazy" decoding="async">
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
                                <img src="{{ asset('images/google-play-badge.svg') }}" alt="Get it on Google Play" class="job-play-badge" width="135" height="40" loading="lazy" decoding="async">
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
