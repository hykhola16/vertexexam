<x-layouts.admin title="Taxonomy V2 Exams" eyebrow="Parallel Workspace" heading="New Exams" subheading="Create and maintain the separate exam list for the new hierarchy. These V2 exams feed taxonomy subjects, V2 questions, V2 mocks, PYQ mocks, and the student mock page flow.">
    <div class="grid gap-6 xl:grid-cols-[1.15fr,0.85fr]">
        <section class="admin-card">
            <div class="mb-5 rounded-2xl border border-emerald-400/25 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-100">
                Only exams created on this V2 page should be used for new taxonomy subjects, bulk imports, mock builder, and PYQ auto-mock imports. Legacy V1 exams do not power the V2 mock pipeline.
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
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($exams as $exam)
                            <tr>
                                <td class="px-4 py-3">{{ $exam->name }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-orange-200">{{ $exam->slug }}</td>
                                <td class="px-4 py-3">{{ $exam->is_active ? 'Active' : 'Inactive' }}</td>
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
                                <td colspan="4" class="px-4 py-6 text-center text-slate-300">No new taxonomy exams yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-5">
                {{ $exams->links() }}
            </div>
        </section>

        <section class="admin-card">
            <p class="text-sm font-semibold text-white">{{ $editingExam ? 'Edit exam' : 'Create exam' }}</p>
            <form method="POST" action="{{ $editingExam ? route('admin.taxonomy.exams.update', $editingExam) : route('admin.taxonomy.exams.store') }}" class="mt-5 space-y-4">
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

                <label class="inline-flex items-center gap-3 text-sm text-slate-200">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editingExam?->is_active ?? true))>
                    <span>Active in the new tree</span>
                </label>

                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="primary-cta">{{ $editingExam ? 'Update Exam' : 'Create Exam' }}</button>
                    @if ($editingExam)
                        <a href="{{ route('admin.taxonomy.exams.index') }}" class="secondary-cta">Clear</a>
                    @endif
                </div>
            </form>
        </section>
    </div>
</x-layouts.admin>
