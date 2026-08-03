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
        @vite(['resources/js/pages/jobs-index.js'])

    </head>
    <body>
        <div class="jobs-shell" x-data="{ mobileMenuOpen: false }">
            <header class="jobs-navbar">
                <div class="jobs-container">
                    <div class="jobs-navbar__row">
                        <a href="{{ route('home') }}" class="jobs-brand" aria-label="{{ $brandName }} home">
                            @if ($logoUrl)
                                <img src="{{ $logoUrl }}" alt="{{ $brandName }} logo" class="jobs-brand__logo" width="44" height="44" decoding="async">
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
                                        <img src="{{ asset('images/google-play-badge.svg') }}" alt="Get it on Google Play" width="135" height="40" loading="lazy" decoding="async">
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
                                    <img src="{{ asset('images/google-play-badge.svg') }}" alt="Get it on Google Play" width="135" height="40" loading="lazy" decoding="async">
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
