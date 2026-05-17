<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ? $title.' | '.data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') : data_get($platformBranding ?? [], 'website_name', 'Vertex Exam').' Admin' }}</title>
        @if (data_get($platformBranding ?? [], 'favicon_url'))
            <link rel="icon" type="image/png" href="{{ data_get($platformBranding, 'favicon_url') }}">
        @endif
        @include('partials.theme-script')
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="admin-shell">
        @php
            $pendingAccountDeletionCount = rescue(
                fn () => \Illuminate\Support\Facades\Schema::hasTable('account_deletion_requests')
                    ? \App\Models\AccountDeletionRequest::query()
                        ->where('status', 'pending')
                        ->count()
                    : 0,
                0,
                report: false,
            );
            $openAndroidErrorCount = rescue(
                fn () => \Illuminate\Support\Facades\Schema::hasTable('mobile_app_error_reports')
                    ? \App\Models\MobileAppErrorReport::query()
                        ->whereNull('reviewed_at')
                        ->count()
                    : 0,
                0,
                report: false,
            );
            $items = [
                ['route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'label' => 'Dashboard'],
                ['route' => 'admin.taxonomy.dashboard', 'active' => 'admin.taxonomy.*', 'label' => 'Content Taxonomy'],
                ['route' => 'admin.taxonomy.exams.index', 'active' => 'admin.taxonomy.exams.*|admin.exams.*|admin.subjects.*', 'label' => 'Exams'],
                ['route' => 'admin.taxonomy.subjects.index', 'active' => 'admin.taxonomy.subjects.*', 'label' => 'Subjects'],
                ['route' => 'admin.taxonomy.master-topics.index', 'active' => 'admin.taxonomy.master-topics.*|admin.topics.*', 'label' => 'Master Topics'],
                ['route' => 'admin.taxonomy.categories.index', 'active' => 'admin.taxonomy.categories.*', 'label' => 'Category Topics'],
                ['route' => 'admin.taxonomy.questions.index', 'active' => 'admin.taxonomy.questions.index|admin.taxonomy.questions.store|admin.taxonomy.questions.update|admin.taxonomy.questions.destroy|admin.questions.*', 'label' => 'Questions'],
                ['route' => 'admin.taxonomy.questions.bulk.index', 'active' => 'admin.taxonomy.questions.bulk.*|admin.question-imports.*', 'label' => 'Bulk Questions'],
                ['route' => 'admin.taxonomy.mocks.index', 'active' => 'admin.taxonomy.mocks.index|admin.taxonomy.mocks.edit|admin.taxonomy.mocks.store|admin.taxonomy.mocks.update|admin.mocks.*', 'label' => 'Mock Builder'],
                ['route' => 'admin.taxonomy.mocks.registry', 'active' => 'admin.taxonomy.mocks.registry|admin.taxonomy.mocks.show', 'label' => 'Mock List'],
                ['route' => 'admin.footer-section.index', 'active' => 'admin.footer-section.*', 'label' => 'Footer Section'],
                ['route' => 'admin.students.index', 'active' => 'admin.students.*', 'label' => 'Students'],
                ['route' => 'admin.orders.index', 'active' => 'admin.orders.*', 'label' => 'Orders'],
                ['route' => 'admin.account-deletions.index', 'active' => 'admin.account-deletions.*', 'label' => 'Account Deletions', 'badge' => $pendingAccountDeletionCount > 0 ? $pendingAccountDeletionCount : null],
                ['route' => 'admin.mail.index', 'active' => 'admin.mail.*', 'label' => 'Mail'],
                ['route' => 'admin.notifications.index', 'active' => 'admin.notifications.*', 'label' => 'Notifications'],
                ['route' => 'admin.home-banners.index', 'active' => 'admin.home-banners.*', 'label' => 'Home Banners'],
                ['route' => 'admin.android-errors.index', 'active' => 'admin.android-errors.*', 'label' => 'Android Errors', 'badge' => $openAndroidErrorCount > 0 ? $openAndroidErrorCount : null],
                ['route' => 'admin.community.index', 'active' => 'admin.community.*', 'label' => 'Community'],
                ['route' => 'admin.pricing.index', 'active' => 'admin.pricing.*', 'label' => 'Pricing'],
                ['route' => 'admin.referrals.index', 'active' => 'admin.referrals.*', 'label' => 'Referrals'],
                ['route' => 'admin.settings.index', 'active' => 'admin.settings.*', 'label' => 'Settings'],
            ];

            if (request()->user()?->isSuperAdmin()) {
                $items[] = ['route' => 'admin.system-health.index', 'active' => 'admin.system-health.*', 'label' => 'System Health'];
            }

            $items = array_values(array_filter(
                $items,
                fn (array $item) => \Illuminate\Support\Facades\Route::has($item['route'])
            ));
        @endphp

        <div class="admin-shell-frame mx-auto flex min-h-screen max-w-[1500px] gap-6 px-4 py-4 lg:px-6">
            <aside class="admin-side-nav hidden w-72 shrink-0 rounded-[34px] border border-white/8 bg-slate-950/75 p-5 xl:block">
                <div class="mb-8 flex items-center gap-3">
                    @if (data_get($platformBranding ?? [], 'website_logo_url'))
                        <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="h-12 w-12 rounded-2xl bg-white object-contain p-1">
                    @else
                        <div class="brand-orb h-12 w-12">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</div>
                    @endif
                    <div>
                        <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</p>
                        <p class="text-lg font-semibold text-white">Admin Console</p>
                    </div>
                </div>

                <nav class="space-y-2 text-sm">
                    @foreach ($items as $item)
                        @php
                            $patterns = explode('|', $item['active']);
                            $isActive = false;
                            foreach ($patterns as $pattern) {
                                if (request()->routeIs($pattern)) {
                                    $isActive = true;
                                    break;
                                }
                            }
                        @endphp
                        <a href="{{ route($item['route']) }}" class="block rounded-2xl px-4 py-3 {{ $isActive ? 'bg-orange-500 text-white' : 'bg-white/5 text-slate-200 hover:bg-white/10' }}">
                            <span class="flex items-center justify-between gap-3">
                                <span>{{ $item['label'] }}</span>
                                @if (!empty($item['badge']))
                                    <span class="rounded-full border border-white/15 bg-white/10 px-2 py-0.5 text-[10px] font-semibold text-white">{{ $item['badge'] }}</span>
                                @endif
                            </span>
                        </a>
                    @endforeach
                </nav>
            </aside>

            <main class="admin-shell-main min-w-0 flex-1">
                <div class="admin-top-nav admin-card mb-4 xl:hidden">
                    <div class="mb-4 flex items-center gap-3">
                        @if (data_get($platformBranding ?? [], 'website_logo_url'))
                            <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="h-11 w-11 rounded-2xl bg-white object-contain p-1">
                        @else
                            <div class="brand-orb h-11 w-11">{{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}</div>
                        @endif
                        <div class="min-w-0">
                            <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">{{ data_get($platformBranding ?? [], 'website_name', 'Vertex Exam') }}</p>
                            <p class="truncate text-lg font-semibold text-white">Admin Console</p>
                        </div>
                    </div>
                    <nav class="admin-top-nav__track">
                        @foreach ($items as $item)
                            @php
                                $patterns = explode('|', $item['active']);
                                $isActive = false;
                                foreach ($patterns as $pattern) {
                                    if (request()->routeIs($pattern)) {
                                        $isActive = true;
                                        break;
                                    }
                                }
                            @endphp
                            <a href="{{ route($item['route']) }}" class="admin-top-nav__link {{ $isActive ? 'admin-top-nav__link--active' : '' }}">
                                {{ $item['label'] }}@if (!empty($item['badge'])) ({{ $item['badge'] }}) @endif
                            </a>
                        @endforeach
                    </nav>
                </div>

                <div class="admin-page-header admin-card mb-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <p class="text-xs uppercase tracking-[0.28em] text-orange-300/70">{{ $eyebrow ?? 'Workspace' }}</p>
                        <h1 class="mt-2 text-3xl font-semibold text-white">{{ $heading ?? 'Admin' }}</h1>
                        @if (!empty($subheading))
                            <p class="mt-2 text-sm text-slate-300">{{ $subheading }}</p>
                        @endif
                    </div>
                    <div class="admin-page-header__actions flex items-center gap-3">
                        <button type="button" data-theme-toggle class="theme-toggle-btn">
                            <span class="theme-toggle-btn__state" data-theme-toggle-state>Light</span>
                            <span data-theme-toggle-label>Dark mode</span>
                        </button>
                        <a href="{{ route('student.app') }}" class="secondary-cta">Open Student App</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="primary-cta">Logout</button>
                        </form>
                    </div>
                </div>

                @if (session('status'))
                    <div class="mb-6 rounded-2xl border border-emerald-400/25 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-100">
                        {{ session('status') }}
                    </div>
                @endif

                {{ $slot }}
            </main>
        </div>
        <script>
            (() => {
                const selector = 'select.admin-input:not([multiple]):not([size])';
                const instances = new WeakMap();

                const closeAll = (except = null) => {
                    document.querySelectorAll('.admin-select--open').forEach((wrapper) => {
                        if (wrapper !== except) {
                            wrapper.classList.remove('admin-select--open');
                            const menu = wrapper.querySelector('.admin-select__menu');
                            const trigger = wrapper.querySelector('.admin-select__trigger');
                            if (menu) {
                                menu.hidden = true;
                            }
                            if (trigger) {
                                trigger.setAttribute('aria-expanded', 'false');
                            }
                        }
                    });
                };

                const enhanceSelect = (select) => {
                    if (!(select instanceof HTMLSelectElement) || instances.has(select) || select.dataset.adminSelectIgnore === 'true') {
                        return;
                    }

                    const wrapper = document.createElement('div');
                    wrapper.className = 'admin-select';

                    select.className
                        .split(/\s+/)
                        .filter((className) => className && className !== 'admin-input')
                        .forEach((className) => wrapper.classList.add(className));

                    select.parentNode.insertBefore(wrapper, select);
                    wrapper.appendChild(select);
                    select.classList.add('admin-select__native');
                    select.tabIndex = -1;

                    const trigger = document.createElement('button');
                    trigger.type = 'button';
                    trigger.className = 'admin-select__trigger';
                    trigger.setAttribute('aria-haspopup', 'listbox');
                    trigger.setAttribute('aria-expanded', 'false');

                    const value = document.createElement('span');
                    value.className = 'admin-select__value';

                    const caret = document.createElement('span');
                    caret.className = 'admin-select__caret';
                    caret.innerHTML = '<svg viewBox="0 0 20 20" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m5 7.5 5 5 5-5"></path></svg>';

                    trigger.appendChild(value);
                    trigger.appendChild(caret);

                    const menu = document.createElement('div');
                    menu.className = 'admin-select__menu';
                    menu.hidden = true;
                    menu.setAttribute('role', 'listbox');

                    wrapper.appendChild(trigger);
                    wrapper.appendChild(menu);

                    const state = {
                        select,
                        wrapper,
                        trigger,
                        menu,
                        value,
                        optionButtons: [],
                    };

                    const updateValue = () => {
                        const current = select.options[select.selectedIndex] ?? null;
                        const label = current ? current.textContent.trim() : '';
                        const isPlaceholder = !current || current.value === '';
                        value.textContent = label || 'Select option';
                        value.classList.toggle('admin-select__value--placeholder', isPlaceholder);
                        trigger.disabled = select.disabled;
                    };

                    const syncSelection = () => {
                        state.optionButtons.forEach((button) => {
                            const selected = button.dataset.value === select.value;
                            button.classList.toggle('admin-select__option--selected', selected);
                            button.setAttribute('aria-selected', selected ? 'true' : 'false');
                        });
                        updateValue();
                    };

                    const buildOptions = () => {
                        menu.innerHTML = '';
                        state.optionButtons = [];

                        Array.from(select.options).forEach((option) => {
                            const button = document.createElement('button');
                            button.type = 'button';
                            button.className = 'admin-select__option';
                            button.dataset.value = option.value;
                            button.setAttribute('role', 'option');
                            button.textContent = option.textContent.trim();
                            button.disabled = option.disabled;

                            button.addEventListener('click', () => {
                                select.value = option.value;
                                select.dispatchEvent(new Event('change', { bubbles: true }));
                                closeAll();
                                syncSelection();
                                trigger.focus();
                            });

                            button.addEventListener('keydown', (event) => {
                                if (!['ArrowDown', 'ArrowUp', 'Home', 'End', 'Escape'].includes(event.key)) {
                                    return;
                                }

                                event.preventDefault();

                                const enabled = state.optionButtons.filter((item) => !item.disabled);
                                const currentIndex = enabled.indexOf(button);

                                if (event.key === 'Escape') {
                                    closeAll();
                                    trigger.focus();
                                    return;
                                }

                                let next = button;
                                if (event.key === 'ArrowDown' && currentIndex < enabled.length - 1) {
                                    next = enabled[currentIndex + 1];
                                } else if (event.key === 'ArrowUp' && currentIndex > 0) {
                                    next = enabled[currentIndex - 1];
                                } else if (event.key === 'Home') {
                                    next = enabled[0] ?? button;
                                } else if (event.key === 'End') {
                                    next = enabled.at(-1) ?? button;
                                }

                                next.focus();
                            });

                            menu.appendChild(button);
                            state.optionButtons.push(button);
                        });

                        syncSelection();
                    };

                    const openMenu = () => {
                        if (trigger.disabled) {
                            return;
                        }

                        closeAll(wrapper);
                        wrapper.classList.add('admin-select--open');
                        menu.hidden = false;
                        trigger.setAttribute('aria-expanded', 'true');

                        const selected = state.optionButtons.find((button) => button.dataset.value === select.value && !button.disabled)
                            ?? state.optionButtons.find((button) => !button.disabled);

                        selected?.focus();
                    };

                    const toggleMenu = () => {
                        if (wrapper.classList.contains('admin-select--open')) {
                            closeAll();
                        } else {
                            openMenu();
                        }
                    };

                    trigger.addEventListener('click', toggleMenu);
                    trigger.addEventListener('keydown', (event) => {
                        if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            openMenu();
                        }
                    });

                    select.addEventListener('change', syncSelection);

                    const observer = new MutationObserver(() => {
                        buildOptions();
                    });

                    observer.observe(select, {
                        childList: true,
                        subtree: true,
                        attributes: true,
                    });

                    const form = select.closest('form');
                    if (form) {
                        form.addEventListener('reset', () => {
                            requestAnimationFrame(() => {
                                syncSelection();
                            });
                        });
                    }

                    if (select.id && window.CSS?.escape) {
                        document.querySelectorAll(`label[for="${window.CSS.escape(select.id)}"]`).forEach((label) => {
                            label.addEventListener('click', (event) => {
                                event.preventDefault();
                                trigger.focus();
                            });
                        });
                    }

                    instances.set(select, { observer });
                    buildOptions();
                };

                const scan = (root = document) => {
                    root.querySelectorAll(selector).forEach(enhanceSelect);
                };

                document.addEventListener('click', (event) => {
                    if (!(event.target instanceof Element) || !event.target.closest('.admin-select')) {
                        closeAll();
                    }
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape') {
                        closeAll();
                    }
                });

                scan();

                const bodyObserver = new MutationObserver((mutations) => {
                    mutations.forEach((mutation) => {
                        mutation.addedNodes.forEach((node) => {
                            if (node instanceof Element) {
                                if (node.matches?.(selector)) {
                                    enhanceSelect(node);
                                }
                                scan(node);
                            }
                        });
                    });
                });

                bodyObserver.observe(document.body, {
                    childList: true,
                    subtree: true,
                });
            })();
        </script>
    </body>
</html>
