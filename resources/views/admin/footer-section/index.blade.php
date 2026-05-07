<x-layouts.admin title="Footer Section" eyebrow="Website Footer" heading="Footer Section" subheading="Manage footer sub-screens, edit raw HTML, and decide which pages appear under Support or Legal on the landing page footer.">
    @php
        $supportCount = $pages->where('footer_section', 'support')->count();
        $legalCount = $pages->where('footer_section', 'legal')->count();
    @endphp

    <div class="grid gap-6 xl:grid-cols-[0.95fr,1.05fr]">
        <section class="admin-card">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold text-white">Footer Sub Screens</p>
                    <p class="mt-1 text-sm text-slate-300">Click any sub-screen to open its HTML workspace. Use Add More to create additional footer pages.</p>
                </div>
                <a href="{{ route('admin.footer-section.index', ['create' => 1]) }}" class="primary-cta">Add More Sub Screen</a>
            </div>

            <div class="mt-5 grid gap-3 md:grid-cols-2">
                <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">
                    Support pages: <span class="font-semibold text-white">{{ $supportCount }}</span>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">
                    Legal pages: <span class="font-semibold text-white">{{ $legalCount }}</span>
                </div>
            </div>

            <div class="mt-5 space-y-3">
                @foreach ($pages as $page)
                    @php
                        $isSelected = $selectedPage && $selectedPage->is($page);
                        $publicUrl = $publicUrlResolver($page);
                    @endphp
                    <article class="rounded-[24px] border {{ $isSelected ? 'border-orange-400/45 bg-orange-500/10' : 'border-white/10 bg-white/5' }} p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold text-white">{{ $page->title }}</p>
                                <p class="mt-1 text-xs uppercase tracking-[0.18em] text-slate-400">{{ strtoupper($page->footer_section) }} | {{ $page->nav_label }}</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if ($page->is_system)
                                    <span class="rounded-full border border-emerald-400/25 bg-emerald-500/10 px-3 py-1 text-[11px] uppercase tracking-[0.18em] text-emerald-100">System</span>
                                @endif
                                @if ($page->show_in_footer)
                                    <span class="rounded-full border border-sky-400/25 bg-sky-500/10 px-3 py-1 text-[11px] uppercase tracking-[0.18em] text-sky-100">Footer Live</span>
                                @endif
                            </div>
                        </div>

                        <div class="mt-4 flex flex-wrap gap-3 text-sm">
                            <a href="{{ route('admin.footer-section.index', ['page' => $page->slug]) }}" class="secondary-cta">Open Workspace</a>
                            <a href="{{ $publicUrl }}" target="_blank" rel="noreferrer" class="secondary-cta">Preview Public Page</a>
                            @if (! $page->is_system)
                                <form method="POST" action="{{ route('admin.footer-section.destroy', $page) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="primary-cta" onclick="return confirm('Delete this custom footer sub-screen?')">Delete</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        <section class="admin-card">
            @if ($creatingNew)
                <div>
                    <p class="text-sm font-semibold text-white">Add More Sub Screen</p>
                    <p class="mt-1 text-sm text-slate-300">Create a new footer page, choose whether it belongs under Support or Legal, and write the full HTML that should render publicly.</p>
                </div>

                <form method="POST" action="{{ route('admin.footer-section.store') }}" class="mt-5 space-y-4">
                    @csrf

                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="admin-filter-field">
                            <span>Screen Title</span>
                            <input class="admin-input" type="text" name="title" value="{{ old('title') }}" required>
                        </label>
                        <label class="admin-filter-field">
                            <span>Footer Link Label</span>
                            <input class="admin-input" type="text" name="nav_label" value="{{ old('nav_label') }}" required>
                        </label>
                    </div>

                    <div class="grid gap-4 md:grid-cols-3">
                        <label class="admin-filter-field">
                            <span>Slug</span>
                            <input class="admin-input" type="text" name="slug" value="{{ old('slug') }}" placeholder="Auto-generated if left blank">
                        </label>
                        <label class="admin-filter-field">
                            <span>Footer Column</span>
                            <select class="admin-input" name="footer_section">
                                <option value="support" @selected(old('footer_section') === 'support')>Support</option>
                                <option value="legal" @selected(old('footer_section', 'legal') === 'legal')>Legal</option>
                            </select>
                        </label>
                        <label class="admin-filter-field">
                            <span>Sort Order</span>
                            <input class="admin-input" type="number" min="0" name="sort_order" value="{{ old('sort_order', 100) }}">
                        </label>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="checkbox-inline">
                            <input type="checkbox" name="show_in_footer" value="1" @checked(old('show_in_footer', true))>
                            Show this page in the landing footer
                        </label>
                        <label class="checkbox-inline">
                            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))>
                            Keep this page publicly active
                        </label>
                    </div>

                    <label class="admin-filter-field">
                        <span>HTML Workspace</span>
                        <textarea class="admin-input min-h-[420px] font-mono text-xs" name="html_content" spellcheck="false" required>{{ old('html_content', "<div class=\"space-y-5 text-sm leading-7 text-slate-300\">\n    <div>\n        <p class=\"text-xs uppercase tracking-[0.3em] text-orange-300/70\">Footer Page</p>\n        <h2 class=\"mt-3 text-3xl font-semibold text-white\">New Footer Page</h2>\n        <p class=\"mt-2\">Write your HTML content here.</p>\n    </div>\n</div>") }}</textarea>
                    </label>

                    <div class="flex flex-wrap gap-3">
                        <button type="submit" class="primary-cta">Create Sub Screen</button>
                        <a href="{{ route('admin.footer-section.index') }}" class="secondary-cta">Cancel</a>
                    </div>
                </form>
            @elseif ($selectedPage)
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-white">{{ $selectedPage->title }}</p>
                        <p class="mt-1 text-sm text-slate-300">Edit the public HTML below. Whatever HTML you save here will be rendered on the public page.</p>
                    </div>
                    <a href="{{ $publicUrlResolver($selectedPage) }}" target="_blank" rel="noreferrer" class="secondary-cta">Preview Public Page</a>
                </div>

                <form method="POST" action="{{ route('admin.footer-section.update', $selectedPage) }}" class="mt-5 space-y-4">
                    @csrf
                    @method('PUT')

                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="admin-filter-field">
                            <span>Screen Title</span>
                            <input class="admin-input" type="text" name="title" value="{{ old('title', $selectedPage->title) }}" required>
                        </label>
                        <label class="admin-filter-field">
                            <span>Footer Link Label</span>
                            <input class="admin-input" type="text" name="nav_label" value="{{ old('nav_label', $selectedPage->nav_label) }}" required>
                        </label>
                    </div>

                    <div class="grid gap-4 md:grid-cols-3">
                        <label class="admin-filter-field">
                            <span>Slug</span>
                            <input class="admin-input" type="text" name="slug" value="{{ old('slug', $selectedPage->slug) }}" @disabled($selectedPage->is_system)>
                        </label>
                        <label class="admin-filter-field">
                            <span>Footer Column</span>
                            <select class="admin-input" name="footer_section">
                                <option value="support" @selected(old('footer_section', $selectedPage->footer_section) === 'support')>Support</option>
                                <option value="legal" @selected(old('footer_section', $selectedPage->footer_section) === 'legal')>Legal</option>
                            </select>
                        </label>
                        <label class="admin-filter-field">
                            <span>Sort Order</span>
                            <input class="admin-input" type="number" min="0" name="sort_order" value="{{ old('sort_order', $selectedPage->sort_order) }}">
                        </label>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="checkbox-inline">
                            <input type="checkbox" name="show_in_footer" value="1" @checked(old('show_in_footer', $selectedPage->show_in_footer))>
                            Show this page in the landing footer
                        </label>
                        <label class="checkbox-inline">
                            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $selectedPage->is_active)) @disabled($selectedPage->is_system)>
                            Keep this page publicly active
                        </label>
                    </div>

                    @if ($selectedPage->is_system)
                        <div class="rounded-2xl border border-amber-400/25 bg-amber-500/10 px-4 py-3 text-sm text-amber-100">
                            This is a system footer page. Slug and public availability stay locked, but you can edit the HTML and footer placement.
                        </div>
                    @endif

                    <label class="admin-filter-field">
                        <span>HTML Workspace</span>
                        <textarea class="admin-input min-h-[460px] font-mono text-xs" name="html_content" spellcheck="false" required>{{ old('html_content', $selectedPage->html_content) }}</textarea>
                    </label>

                    <button type="submit" class="primary-cta">Save Footer Page</button>
                </form>
            @else
                <div class="rounded-2xl border border-dashed border-white/15 px-5 py-8 text-center text-sm text-slate-300">
                    No footer sub-screen selected yet. Pick one from the left, or create a new one.
                </div>
            @endif
        </section>
    </div>
</x-layouts.admin>
