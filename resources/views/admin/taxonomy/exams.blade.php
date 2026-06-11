<x-layouts.admin title="Taxonomy Exams" eyebrow="Content System" heading="Exams" subheading="Create and maintain the live exam list that feeds taxonomy subjects, questions, mocks, PYQ imports, and the student mock flow.">
    @php
        $showExamForm = $editingExam || $errors->any();
    @endphp

    <div class="space-y-6">
        <section class="admin-card">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="max-w-2xl">
                    <p class="text-sm font-semibold text-white">Exam table</p>
                    <p class="mt-1 text-sm text-slate-300">Independent exam records for the live taxonomy tree. Open the form only when you want to add a new exam or edit an existing one.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <button
                        type="button"
                        class="secondary-cta"
                        data-toggle-target="exam-form-panel"
                        data-toggle-label-open="{{ $editingExam ? 'Hide Exam Form' : 'Create Exam' }}"
                        data-toggle-label-closed="{{ $editingExam ? 'Hide Exam Form' : 'Create Exam' }}"
                        aria-expanded="{{ $showExamForm ? 'true' : 'false' }}"
                    >
                        {{ $editingExam ? 'Hide Exam Form' : 'Create Exam' }}
                    </button>
                    @if ($editingExam)
                        <a href="{{ route('admin.taxonomy.exams.index') }}" class="primary-cta">Close Edit</a>
                    @endif
                </div>
            </div>
        </section>

        <section class="admin-card">
            <div class="mb-5 rounded-2xl border border-emerald-400/25 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-100">
                Only exams maintained here should be used for taxonomy subjects, bulk imports, mock builder, and PYQ auto-mock imports across the live admin content pipeline.
            </div>

            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold text-white">Exam table</p>
                    <p class="mt-1 text-sm text-slate-300">Independent exam records for the new taxonomy tree.</p>
                </div>
                <span class="rounded-full bg-sky-500/15 px-3 py-1 text-xs uppercase tracking-[0.2em] text-sky-200">{{ $exams->total() }} total</span>
            </div>

            <div class="mt-5 overflow-x-auto">
                <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                            <th class="px-4 py-3">Name</th>
                            <th class="px-4 py-3">Slug</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">5th Option</th>
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($exams as $exam)
                            <tr>
                                <td class="px-4 py-3">{{ $exam->name }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-orange-200">{{ $exam->slug }}</td>
                                <td class="px-4 py-3">{{ $exam->is_active ? 'Active' : 'Inactive' }}</td>
                                <td class="px-4 py-3">{{ $exam->supports_optional_fifth_option ? 'Enabled' : 'Disabled' }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-2">
                                        <a class="secondary-cta" href="{{ route('admin.taxonomy.exams.index', ['edit' => $exam->id]) }}">Edit</a>
                                        <form method="POST" action="{{ route('admin.taxonomy.exams.destroy', $exam) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="primary-cta" onclick="return confirm('Remove this new taxonomy exam?')">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-6 text-center text-slate-300">No new taxonomy exams yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-5">
                {{ $exams->links() }}
            </div>
        </section>

        <section id="exam-form-panel" class="admin-card" @if (! $showExamForm) hidden @endif>
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <p class="text-sm font-semibold text-white">{{ $editingExam ? 'Edit exam' : 'Create exam' }}</p>
                    <p class="mt-1 text-sm text-slate-300">{{ $editingExam ? 'Update the selected exam record without leaving the table.' : 'Create a new exam only when you need it. This keeps the list workspace clean and focused.' }}</p>
                </div>
                <button
                    type="button"
                    class="secondary-cta"
                    data-toggle-target="exam-form-panel"
                    data-toggle-label-open="{{ $editingExam ? 'Hide Exam Form' : 'Hide Create Form' }}"
                    data-toggle-label-closed="{{ $editingExam ? 'Hide Exam Form' : 'Create Exam' }}"
                    aria-expanded="{{ $showExamForm ? 'true' : 'false' }}"
                >
                    {{ $editingExam ? 'Hide Exam Form' : 'Hide Create Form' }}
                </button>
            </div>

            <form method="POST" action="{{ $editingExam ? route('admin.taxonomy.exams.update', $editingExam) : route('admin.taxonomy.exams.store') }}" class="mt-5 grid gap-4 xl:grid-cols-[1fr,1fr]">
                @csrf
                @if ($editingExam)
                    @method('PUT')
                @endif

                <label class="block text-sm text-slate-200">
                    <span>Name</span>
                    <input class="admin-input mt-2 w-full" type="text" name="name" value="{{ old('name', $editingExam?->name) }}" required>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Slug</span>
                    <input class="admin-input mt-2 w-full" type="text" name="slug" value="{{ old('slug', $editingExam?->slug) }}" placeholder="Auto-generated if left blank">
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Description</span>
                    <textarea class="admin-input mt-2 w-full" name="description" rows="4">{{ old('description', $editingExam?->description) }}</textarea>
                </label>

                <div class="xl:col-span-2 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
                        <label class="inline-flex items-center gap-3 text-sm text-slate-200">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editingExam?->is_active ?? true))>
                            <span>Active in the live tree</span>
                        </label>
                        <label class="inline-flex items-center gap-3 text-sm text-slate-200">
                            <input type="hidden" name="supports_optional_fifth_option" value="0">
                            <input type="checkbox" name="supports_optional_fifth_option" value="1" @checked(old('supports_optional_fifth_option', $editingExam?->supports_optional_fifth_option ?? true))>
                            <span>Enable 5th option as "Not attempted"</span>
                        </label>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <button type="submit" class="primary-cta">{{ $editingExam ? 'Update Exam' : 'Create Exam' }}</button>
                        @if ($editingExam)
                            <a href="{{ route('admin.taxonomy.exams.index') }}" class="secondary-cta">Clear</a>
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
