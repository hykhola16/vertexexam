<x-layouts.admin title="Taxonomy Subjects" eyebrow="Content System" heading="Subjects" subheading="Attach subjects to the live exam tree so mock building, taxonomy questions, and student-facing flows stay aligned.">
    @php
        $showSubjectForm = $editingSubject || $errors->any();
    @endphp

    <div class="space-y-6">
        <section class="admin-card">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="max-w-2xl">
                    <p class="text-sm font-semibold text-white">Subject table</p>
                    <p class="mt-1 text-sm text-slate-300">Keep the subject list visible by default and open the form only when you need to add or edit a subject.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <button
                        type="button"
                        class="secondary-cta"
                        data-toggle-target="subject-form-panel"
                        data-toggle-label-open="{{ $editingSubject ? 'Hide Subject Form' : 'Create Subject' }}"
                        data-toggle-label-closed="{{ $editingSubject ? 'Hide Subject Form' : 'Create Subject' }}"
                        aria-expanded="{{ $showSubjectForm ? 'true' : 'false' }}"
                    >
                        {{ $editingSubject ? 'Hide Subject Form' : 'Create Subject' }}
                    </button>
                    @if ($editingSubject)
                        <a href="{{ route('admin.taxonomy.subjects.index', ['exam_id' => $filters['exam_id'] ?? '']) }}" class="primary-cta">Close Edit</a>
                    @endif
                </div>
            </div>
        </section>

        <section class="admin-card">
            <form method="GET" action="{{ route('admin.taxonomy.subjects.index') }}" class="grid gap-4 md:grid-cols-[1fr_auto]">
                <label class="block text-sm text-slate-200">
                    <span>Filter by exam</span>
                    <select class="admin-input mt-2 w-full" name="exam_id">
                        <option value="">All exams</option>
                        @foreach ($exams as $exam)
                            <option value="{{ $exam->id }}" @selected((string) ($filters['exam_id'] ?? '') === (string) $exam->id)>{{ $exam->name }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="flex items-end gap-3">
                    <button type="submit" class="primary-cta">Apply</button>
                    <a href="{{ route('admin.taxonomy.subjects.index') }}" class="secondary-cta">Reset</a>
                </div>
            </form>

            <div class="mt-5 overflow-x-auto">
                <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                            <th class="px-4 py-3">Exam</th>
                            <th class="px-4 py-3">Subject</th>
                            <th class="px-4 py-3">Slug</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($subjects as $subject)
                            <tr>
                                <td class="px-4 py-3">{{ $subject->exam?->name }}</td>
                                <td class="px-4 py-3">{{ $subject->name }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-orange-200">{{ $subject->slug }}</td>
                                <td class="px-4 py-3">{{ $subject->is_active ? 'Active' : 'Inactive' }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-2">
                                        <a class="secondary-cta" href="{{ route('admin.taxonomy.subjects.index', ['exam_id' => $filters['exam_id'] ?? '', 'edit' => $subject->id]) }}">Edit</a>
                                        <form method="POST" action="{{ route('admin.taxonomy.subjects.destroy', $subject) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="primary-cta" onclick="return confirm('Remove this new taxonomy subject?')">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-6 text-center text-slate-300">No subjects matched this filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-5">
                {{ $subjects->links() }}
            </div>
        </section>

        <section id="subject-form-panel" class="admin-card" @if (! $showSubjectForm) hidden @endif>
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <p class="text-sm font-semibold text-white">{{ $editingSubject ? 'Edit subject' : 'Create subject' }}</p>
                    <p class="mt-1 text-sm text-slate-300">{{ $editingSubject ? 'Update the selected subject without leaving the table.' : 'Create a subject only when you need to expand the live exam tree.' }}</p>
                </div>
                <button
                    type="button"
                    class="secondary-cta"
                    data-toggle-target="subject-form-panel"
                    data-toggle-label-open="{{ $editingSubject ? 'Hide Subject Form' : 'Hide Create Form' }}"
                    data-toggle-label-closed="{{ $editingSubject ? 'Hide Subject Form' : 'Create Subject' }}"
                    aria-expanded="{{ $showSubjectForm ? 'true' : 'false' }}"
                >
                    {{ $editingSubject ? 'Hide Subject Form' : 'Hide Create Form' }}
                </button>
            </div>

            <form method="POST" action="{{ $editingSubject ? route('admin.taxonomy.subjects.update', $editingSubject) : route('admin.taxonomy.subjects.store') }}" class="mt-5 grid gap-4 xl:grid-cols-[1fr,1fr]">
                @csrf
                @if ($editingSubject)
                    @method('PUT')
                @endif

                <label class="block text-sm text-slate-200">
                    <span>Exam</span>
                    <select class="admin-input mt-2 w-full" name="taxonomy_exam_id" required>
                        <option value="">Select exam</option>
                        @foreach ($exams as $exam)
                            <option value="{{ $exam->id }}" @selected((string) old('taxonomy_exam_id', $editingSubject?->taxonomy_exam_id) === (string) $exam->id)>{{ $exam->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Subject</span>
                    <input class="admin-input mt-2 w-full" type="text" name="name" value="{{ old('name', $editingSubject?->name) }}" required>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Slug</span>
                    <input class="admin-input mt-2 w-full" type="text" name="slug" value="{{ old('slug', $editingSubject?->slug) }}" placeholder="Auto-generated if left blank">
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Description</span>
                    <textarea class="admin-input mt-2 w-full" name="description" rows="4">{{ old('description', $editingSubject?->description) }}</textarea>
                </label>

                <div class="xl:col-span-2 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <label class="inline-flex items-center gap-3 text-sm text-slate-200">
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editingSubject?->is_active ?? true))>
                        <span>Active in the live tree</span>
                    </label>

                    <div class="flex flex-wrap gap-3">
                        <button type="submit" class="primary-cta">{{ $editingSubject ? 'Update Subject' : 'Create Subject' }}</button>
                        @if ($editingSubject)
                            <a href="{{ route('admin.taxonomy.subjects.index', ['exam_id' => $filters['exam_id'] ?? '']) }}" class="secondary-cta">Clear</a>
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
