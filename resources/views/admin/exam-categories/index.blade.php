<x-layouts.admin title="Exam Categories" eyebrow="Homepage Cards" heading="Exam Categories" subheading="Link homepage cards to real exams, or leave them unlinked to keep them in Coming Soon mode.">
    @php
        $showForm = $editingCategory || $errors->any();
    @endphp

    <div class="space-y-6">
        <section class="admin-card">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="max-w-2xl">
                    <p class="text-sm font-semibold text-white">Separate homepage cards</p>
                    <p class="mt-1 text-sm text-slate-300">Each homepage card can optionally point to a taxonomy exam. Linked cards can be switched from the student profile, while unlinked cards stay in Coming Soon state.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <button
                        type="button"
                        class="secondary-cta"
                        data-toggle-target="exam-category-form-panel"
                        data-toggle-label-open="{{ $editingCategory ? 'Hide Category Form' : 'Create Category Card' }}"
                        data-toggle-label-closed="{{ $editingCategory ? 'Hide Category Form' : 'Create Category Card' }}"
                        aria-expanded="{{ $showForm ? 'true' : 'false' }}"
                    >
                        {{ $editingCategory ? 'Hide Category Form' : 'Create Category Card' }}
                    </button>
                    @if ($editingCategory)
                        <a href="{{ route('admin.exam-categories.index') }}" class="primary-cta">Close Edit</a>
                    @endif
                </div>
            </div>
        </section>

        <section class="admin-card">
            <div class="mb-5 rounded-2xl border border-sky-400/25 bg-sky-500/10 px-4 py-3 text-sm text-sky-100">
                Choose an optional linked exam from the created exam list. If you leave it blank, the card stays Coming Soon on the student side.
            </div>

            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold text-white">Homepage card list</p>
                    <p class="mt-1 text-sm text-slate-300">Current exam cards shown to students on web and mobile home.</p>
                </div>
                <span class="rounded-full bg-sky-500/15 px-3 py-1 text-xs uppercase tracking-[0.2em] text-sky-200">{{ $categories->total() }} total</span>
            </div>

            <div class="mt-5 overflow-x-auto">
                <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                            <th class="px-4 py-3">Logo</th>
                            <th class="px-4 py-3">Name</th>
                            <th class="px-4 py-3">Subtext</th>
                            <th class="px-4 py-3">Linked Exam</th>
                            <th class="px-4 py-3">State</th>
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($categories as $category)
                            <tr>
                                <td class="px-4 py-3">
                                    @if ($category->logoUrl())
                                        <div class="flex h-16 w-16 items-center justify-center rounded-2xl border border-white/10 bg-white/5 p-2">
                                            <img src="{{ $category->logoUrl() }}" alt="{{ $category->name }} logo" class="max-h-full max-w-full object-contain">
                                        </div>
                                    @else
                                        <div class="flex h-16 w-16 items-center justify-center rounded-2xl border border-dashed border-white/15 bg-white/5 text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-400">
                                            Logo
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-medium text-white">{{ $category->name }}</td>
                                <td class="px-4 py-3 text-slate-300">{{ $category->subtitle ?: 'No subtext set' }}</td>
                                <td class="px-4 py-3 text-slate-300">
                                    @if ($category->exam)
                                        <div class="flex flex-col gap-1">
                                            <span class="font-medium text-white">{{ $category->exam->name }}</span>
                                            <span class="text-xs uppercase tracking-[0.16em] text-slate-400">
                                                {{ $category->exam->slug }}
                                                @unless ($category->exam->is_active)
                                                    <span class="text-amber-300">(Inactive)</span>
                                                @endunless
                                            </span>
                                        </div>
                                    @else
                                        <span class="rounded-full bg-amber-500/15 px-3 py-1 text-xs uppercase tracking-[0.16em] text-amber-200">Not linked</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-white/10 px-3 py-1 text-xs uppercase tracking-[0.18em] text-sky-200">
                                        {{ $category->exam ? ($category->state === 'current' ? 'Current Exam' : 'Active Exam') : 'Coming Soon' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-2">
                                        <a class="secondary-cta" href="{{ route('admin.exam-categories.index', ['edit' => $category->id]) }}">Edit</a>
                                        <form method="POST" action="{{ route('admin.exam-categories.destroy', $category) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="primary-cta" onclick="return confirm('Delete this exam category card?')">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-6 text-center text-slate-300">No homepage exam category cards yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-5">
                {{ $categories->links() }}
            </div>
        </section>

        <section id="exam-category-form-panel" class="admin-card" @if (! $showForm) hidden @endif>
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <p class="text-sm font-semibold text-white">{{ $editingCategory ? 'Edit homepage card' : 'Create homepage card' }}</p>
                    <p class="mt-1 text-sm text-slate-300">Only the homepage exam category display is controlled from here.</p>
                </div>
                <button
                    type="button"
                    class="secondary-cta"
                    data-toggle-target="exam-category-form-panel"
                    data-toggle-label-open="{{ $editingCategory ? 'Hide Category Form' : 'Hide Create Form' }}"
                    data-toggle-label-closed="{{ $editingCategory ? 'Hide Category Form' : 'Create Category Card' }}"
                    aria-expanded="{{ $showForm ? 'true' : 'false' }}"
                >
                    {{ $editingCategory ? 'Hide Category Form' : 'Hide Create Form' }}
                </button>
            </div>

            <form method="POST" action="{{ $editingCategory ? route('admin.exam-categories.update', $editingCategory) : route('admin.exam-categories.store') }}" enctype="multipart/form-data" class="mt-5 grid gap-4 xl:grid-cols-[1fr,1fr]">
                @csrf
                @if ($editingCategory)
                    @method('PUT')
                @endif

                <label class="block text-sm text-slate-200">
                    <span>Name</span>
                    <input class="admin-input mt-2 w-full" type="text" name="name" value="{{ old('name', $editingCategory?->name) }}" required>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Subtext</span>
                    <input class="admin-input mt-2 w-full" type="text" name="subtitle" value="{{ old('subtitle', $editingCategory?->subtitle) }}" placeholder="Text shown below the main name">
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Linked Exam (optional)</span>
                    <select class="admin-input mt-2 w-full" name="taxonomy_exam_id">
                        <option value="">No exam link - Coming Soon</option>
                        @foreach ($exams as $exam)
                            <option value="{{ $exam->id }}" @selected((string) old('taxonomy_exam_id', $editingCategory?->taxonomy_exam_id) === (string) $exam->id)>
                                {{ $exam->name }}@if (! $exam->is_active) (Inactive) @endif
                            </option>
                        @endforeach
                    </select>
                    <p class="mt-2 text-xs text-slate-400">If you keep this blank, the homepage card will remain Coming Soon and will not open exam switching.</p>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>State</span>
                    <select class="admin-input mt-2 w-full" name="state" required>
                        <option value="current" @selected(old('state', $editingCategory?->state) === 'current')>Current Exam</option>
                        <option value="active" @selected(old('state', $editingCategory?->state) === 'active')>Active Exam</option>
                        <option value="coming" @selected(old('state', $editingCategory?->state ?? 'coming') === 'coming')>Coming Soon</option>
                    </select>
                    <p class="mt-2 text-xs text-slate-400">If no exam is linked, the card will save as Coming Soon automatically.</p>
                </label>

                <div class="block text-sm text-slate-200">
                    <span>Logo</span>
                    <div class="mt-2 rounded-3xl border border-white/10 bg-white/5 p-4">
                        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                            <div class="flex items-center gap-4">
                                @if ($editingCategory?->logoUrl())
                                    <div class="flex h-20 w-20 items-center justify-center rounded-3xl border border-white/10 bg-white p-3">
                                        <img src="{{ $editingCategory->logoUrl() }}" alt="{{ $editingCategory->name }} logo" class="max-h-full max-w-full object-contain">
                                    </div>
                                @else
                                    <div class="flex h-20 w-20 items-center justify-center rounded-3xl border border-dashed border-white/15 bg-white/5 text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">
                                        Logo
                                    </div>
                                @endif

                                <div class="max-w-xl space-y-1">
                                    <p class="text-sm font-medium text-white">Responsive logo placeholder</p>
                                    <p class="text-xs text-slate-300">Upload PNG or WebP only. Existing legacy SVG logos should be replaced with raster images for secure web and mobile rendering.</p>
                                </div>
                            </div>

                            <div class="w-full max-w-sm">
                                <input class="admin-input w-full" type="file" name="logo_image" accept=".png,.webp,image/png,image/webp">
                            </div>
                        </div>

                        @if ($editingCategory?->logoUrl())
                            <label class="mt-4 inline-flex items-center gap-3 text-sm text-slate-200">
                                <input type="hidden" name="remove_logo" value="0">
                                <input type="checkbox" name="remove_logo" value="1" @checked(old('remove_logo', false))>
                                <span>Remove current logo and show the default placeholder</span>
                            </label>
                        @else
                            <input type="hidden" name="remove_logo" value="0">
                        @endif
                    </div>
                </div>

                <div class="xl:col-span-2 flex flex-wrap gap-3">
                    <button type="submit" class="primary-cta">{{ $editingCategory ? 'Update Card' : 'Create Card' }}</button>
                    @if ($editingCategory)
                        <a href="{{ route('admin.exam-categories.index') }}" class="secondary-cta">Clear</a>
                    @endif
                </div>
            </form>
        </section>
    </div>

    <script>
        (() => {
            document.querySelectorAll('[data-toggle-target]').forEach((button) => {
                button.addEventListener('click', () => {
                    const targetId = button.getAttribute('data-toggle-target');
                    const panel = targetId ? document.getElementById(targetId) : null;
                    if (!panel) {
                        return;
                    }

                    const isHidden = panel.hasAttribute('hidden');
                    if (isHidden) {
                        panel.removeAttribute('hidden');
                        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    } else {
                        panel.setAttribute('hidden', 'hidden');
                    }

                    const nextExpanded = isHidden ? 'true' : 'false';
                    document.querySelectorAll(`[data-toggle-target="${targetId}"]`).forEach((toggle) => {
                        toggle.setAttribute('aria-expanded', nextExpanded);
                        const openLabel = toggle.getAttribute('data-toggle-label-open');
                        const closedLabel = toggle.getAttribute('data-toggle-label-closed');
                        toggle.textContent = isHidden ? (openLabel || 'Hide Form') : (closedLabel || 'Open Form');
                    });
                });
            });
        })();
    </script>
</x-layouts.admin>
