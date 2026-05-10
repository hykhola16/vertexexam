<x-layouts.admin title="Taxonomy Category Topics" eyebrow="Content System" heading="Category Topics" subheading="Manage the live category-topic buckets used by taxonomy questions, imports, analytics, and practice distribution.">
    @php
        $showCategoryTopicForm = $editingCategoryTopic || $errors->any();
    @endphp

    <div class="space-y-6">
        <section class="admin-card">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="max-w-2xl">
                    <p class="text-sm font-semibold text-white">Category topic table</p>
                    <p class="mt-1 text-sm text-slate-300">Keep the category topic list visible and open the form only when you need to add or edit a category topic.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <button
                        type="button"
                        class="secondary-cta"
                        data-toggle-target="category-topic-form-panel"
                        data-toggle-label-open="{{ $editingCategoryTopic ? 'Hide Category Topic Form' : 'Create Category Topic' }}"
                        data-toggle-label-closed="{{ $editingCategoryTopic ? 'Hide Category Topic Form' : 'Create Category Topic' }}"
                        aria-expanded="{{ $showCategoryTopicForm ? 'true' : 'false' }}"
                    >
                        {{ $editingCategoryTopic ? 'Hide Category Topic Form' : 'Create Category Topic' }}
                    </button>
                    @if ($editingCategoryTopic)
                        <a href="{{ route('admin.taxonomy.categories.index', ['exam_id' => $filters['exam_id'] ?? '', 'subject_id' => $filters['subject_id'] ?? '', 'master_topic_id' => $filters['master_topic_id'] ?? '', 'search' => $filters['search'] ?? '']) }}" class="primary-cta">Close Edit</a>
                    @endif
                </div>
            </div>
        </section>

        <section class="admin-card">
            <form method="GET" action="{{ route('admin.taxonomy.categories.index') }}" class="grid gap-4 md:grid-cols-5">
                <label class="block text-sm text-slate-200">
                    <span>Exam</span>
                    <select class="admin-input mt-2 w-full" name="exam_id">
                        <option value="">All exams</option>
                        @foreach ($exams as $exam)
                            <option value="{{ $exam->id }}" @selected((string) ($filters['exam_id'] ?? '') === (string) $exam->id)>{{ $exam->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm text-slate-200">
                    <span>Subject</span>
                    <select class="admin-input mt-2 w-full" name="subject_id">
                        <option value="">All subjects</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject->id }}" @selected((string) ($filters['subject_id'] ?? '') === (string) $subject->id)>{{ $subject->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm text-slate-200">
                    <span>Master Topic</span>
                    <select class="admin-input mt-2 w-full" name="master_topic_id">
                        <option value="">All master topics</option>
                        @foreach ($masterTopics as $masterTopic)
                            <option value="{{ $masterTopic->id }}" @selected((string) ($filters['master_topic_id'] ?? '') === (string) $masterTopic->id)>{{ $masterTopic->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm text-slate-200">
                    <span>Search</span>
                    <input class="admin-input mt-2 w-full" type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Category, slug, master topic, subject">
                </label>
                <div class="flex items-end gap-3">
                    <button type="submit" class="primary-cta">Apply</button>
                    <a href="{{ route('admin.taxonomy.categories.index') }}" class="secondary-cta">Reset</a>
                </div>
            </form>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-slate-300">
                <p>Showing {{ $categoryTopics->firstItem() ?? 0 }}-{{ $categoryTopics->lastItem() ?? 0 }} of <span class="font-semibold text-white">{{ $categoryTopics->total() }}</span> category topics.</p>
                @if (!empty($filters))
                    <p>Active filters/search are applied to this list.</p>
                @endif
            </div>

            <div class="mt-4">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">All Subject Totals</p>
                <div class="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                    @foreach ($allSubjectCategoryCounts as $subjectName => $count)
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">{{ $subjectName }}</p>
                            <p class="mt-2 text-lg font-semibold text-white">{{ $count }} categories</p>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-4">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Current List Totals</p>
                <div class="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                    @foreach ($subjectCategoryCounts as $subjectName => $count)
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">{{ $subjectName }}</p>
                            <p class="mt-2 text-lg font-semibold text-white">{{ $count }} categories</p>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-5 overflow-x-auto">
                <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                            <th class="px-4 py-3">Exam</th>
                            <th class="px-4 py-3">Subject</th>
                            <th class="px-4 py-3">Master Topic</th>
                            <th class="px-4 py-3">Category Topic</th>
                            <th class="px-4 py-3">Category Slug</th>
                            <th class="px-4 py-3">Type</th>
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($categoryTopics as $categoryTopic)
                            <tr>
                                <td class="px-4 py-3">{{ $categoryTopic->masterTopic?->subject?->exam?->name }}</td>
                                <td class="px-4 py-3">{{ $categoryTopic->masterTopic?->subject?->name }}</td>
                                <td class="px-4 py-3">{{ $categoryTopic->masterTopic?->name }}</td>
                                <td class="px-4 py-3">{{ $categoryTopic->name }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-orange-200">{{ $categoryTopic->slug }}</td>
                                <td class="px-4 py-3">{{ $categoryTopic->is_uc ? 'UC' : 'Standard' }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-2">
                                        <a class="secondary-cta" href="{{ route('admin.taxonomy.categories.index', ['exam_id' => $filters['exam_id'] ?? '', 'subject_id' => $filters['subject_id'] ?? '', 'master_topic_id' => $filters['master_topic_id'] ?? '', 'search' => $filters['search'] ?? '', 'edit' => $categoryTopic->id]) }}">Edit</a>
                                        <a class="secondary-cta" href="{{ route('admin.taxonomy.questions.index', ['category_topic_id' => $categoryTopic->id]) }}">Questions</a>
                                        <form method="POST" action="{{ route('admin.taxonomy.categories.destroy', $categoryTopic) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="primary-cta" onclick="return confirm('Remove this new taxonomy category topic?')">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-6 text-center text-slate-300">No category topics matched this filter or search.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-5">
                {{ $categoryTopics->links() }}
            </div>
        </section>

        <section id="category-topic-form-panel" class="admin-card" @if (! $showCategoryTopicForm) hidden @endif>
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <p class="text-sm font-semibold text-white">{{ $editingCategoryTopic ? 'Edit category topic' : 'Create category topic' }}</p>
                    <p class="mt-1 text-sm text-slate-300">{{ $editingCategoryTopic ? 'Update the selected category topic without leaving the table.' : 'Category slug will later be used as the secondary import key for JSON question mapping.' }}</p>
                </div>
                <button
                    type="button"
                    class="secondary-cta"
                    data-toggle-target="category-topic-form-panel"
                    data-toggle-label-open="{{ $editingCategoryTopic ? 'Hide Category Topic Form' : 'Hide Create Form' }}"
                    data-toggle-label-closed="{{ $editingCategoryTopic ? 'Hide Category Topic Form' : 'Create Category Topic' }}"
                    aria-expanded="{{ $showCategoryTopicForm ? 'true' : 'false' }}"
                >
                    {{ $editingCategoryTopic ? 'Hide Category Topic Form' : 'Hide Create Form' }}
                </button>
            </div>

            <form method="POST" action="{{ $editingCategoryTopic ? route('admin.taxonomy.categories.update', $editingCategoryTopic) : route('admin.taxonomy.categories.store') }}" class="mt-5 grid gap-4 xl:grid-cols-[1fr,1fr]">
                @csrf
                @if ($editingCategoryTopic)
                    @method('PUT')
                @endif

                <label class="block text-sm text-slate-200">
                    <span>Master Topic</span>
                    <select class="admin-input mt-2 w-full" name="taxonomy_master_topic_id" required>
                        <option value="">Select master topic</option>
                        @foreach ($masterTopics as $masterTopic)
                            <option value="{{ $masterTopic->id }}" @selected((string) old('taxonomy_master_topic_id', $editingCategoryTopic?->taxonomy_master_topic_id) === (string) $masterTopic->id)>{{ $masterTopic->subject?->name }} -> {{ $masterTopic->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Category Topic</span>
                    <input class="admin-input mt-2 w-full" type="text" name="name" value="{{ old('name', $editingCategoryTopic?->name) }}" required>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Category Slug</span>
                    <input class="admin-input mt-2 w-full font-mono" type="text" name="slug" value="{{ old('slug', $editingCategoryTopic?->slug) }}" placeholder="Auto-generated if left blank">
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Description</span>
                    <textarea class="admin-input mt-2 w-full" name="description" rows="3">{{ old('description', $editingCategoryTopic?->description) }}</textarea>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Pattern Description</span>
                    <textarea class="admin-input mt-2 w-full" name="pattern_description" rows="5">{{ old('pattern_description', $editingCategoryTopic?->pattern_description) }}</textarea>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Sort Order</span>
                    <input class="admin-input mt-2 w-full" type="number" min="0" name="sort_order" value="{{ old('sort_order', $editingCategoryTopic?->sort_order ?? 0) }}">
                </label>

                <div class="xl:col-span-2 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-wrap gap-4">
                        <label class="inline-flex items-center gap-3 text-sm text-slate-200">
                            <input type="checkbox" name="is_uc" value="1" @checked(old('is_uc', $editingCategoryTopic?->is_uc ?? false))>
                            <span>UC category</span>
                        </label>
                        <label class="inline-flex items-center gap-3 text-sm text-slate-200">
                            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editingCategoryTopic?->is_active ?? true))>
                            <span>Active in the live tree</span>
                        </label>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <button type="submit" class="primary-cta">{{ $editingCategoryTopic ? 'Update Category Topic' : 'Create Category Topic' }}</button>
                        @if ($editingCategoryTopic)
                            <a href="{{ route('admin.taxonomy.categories.index', ['exam_id' => $filters['exam_id'] ?? '', 'subject_id' => $filters['subject_id'] ?? '', 'master_topic_id' => $filters['master_topic_id'] ?? '', 'search' => $filters['search'] ?? '']) }}" class="secondary-cta">Clear</a>
                        @endif
                    </div>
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
