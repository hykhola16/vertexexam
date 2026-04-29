<x-layouts.admin title="Taxonomy V2 Master Topics" eyebrow="Parallel Workspace" heading="New Master Topics" subheading="Define the parent topics for the new hierarchy. Each master topic automatically receives a UC category bucket in this workspace.">
    <div class="grid gap-6 xl:grid-cols-[1.2fr,0.8fr]">
        <section class="admin-card">
            <form method="GET" action="{{ route('admin.taxonomy.master-topics.index') }}" class="grid gap-4 md:grid-cols-4">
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
                <div class="flex items-end gap-3 md:col-span-2">
                    <button type="submit" class="primary-cta">Apply</button>
                    <a href="{{ route('admin.taxonomy.master-topics.index') }}" class="secondary-cta">Reset</a>
                </div>
            </form>

            <div class="mt-5 overflow-x-auto">
                <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                            <th class="px-4 py-3">Exam</th>
                            <th class="px-4 py-3">Subject</th>
                            <th class="px-4 py-3">Master Topic</th>
                            <th class="px-4 py-3">Slug</th>
                            <th class="px-4 py-3">Categories</th>
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($masterTopics as $masterTopic)
                            <tr>
                                <td class="px-4 py-3">{{ $masterTopic->subject?->exam?->name }}</td>
                                <td class="px-4 py-3">{{ $masterTopic->subject?->name }}</td>
                                <td class="px-4 py-3">{{ $masterTopic->name }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-orange-200">{{ $masterTopic->slug }}</td>
                                <td class="px-4 py-3">{{ $masterTopic->categoryTopics->count() }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-2">
                                        <a class="secondary-cta" href="{{ route('admin.taxonomy.master-topics.index', ['exam_id' => $filters['exam_id'] ?? '', 'subject_id' => $filters['subject_id'] ?? '', 'edit' => $masterTopic->id]) }}">Edit</a>
                                        <a class="secondary-cta" href="{{ route('admin.taxonomy.categories.index', ['master_topic_id' => $masterTopic->id]) }}">Categories</a>
                                        <form method="POST" action="{{ route('admin.taxonomy.master-topics.destroy', $masterTopic) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="primary-cta" onclick="return confirm('Remove this new taxonomy master topic?')">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-6 text-center text-slate-300">No master topics matched this filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-5">
                {{ $masterTopics->links() }}
            </div>
        </section>

        <section class="admin-card">
            <p class="text-sm font-semibold text-white">{{ $editingMasterTopic ? 'Edit master topic' : 'Create master topic' }}</p>
            <p class="mt-1 text-sm text-slate-300">A UC category bucket is created automatically when a master topic is added.</p>

            <form method="POST" action="{{ $editingMasterTopic ? route('admin.taxonomy.master-topics.update', $editingMasterTopic) : route('admin.taxonomy.master-topics.store') }}" class="mt-5 space-y-4">
                @csrf
                @if ($editingMasterTopic)
                    @method('PUT')
                @endif

                <label class="block text-sm text-slate-200">
                    <span>Subject</span>
                    <select class="admin-input mt-2 w-full" name="taxonomy_subject_id" required>
                        <option value="">Select subject</option>
                        @foreach ($subjects as $subject)
                            <option value="{{ $subject->id }}" @selected((string) old('taxonomy_subject_id', $editingMasterTopic?->taxonomy_subject_id) === (string) $subject->id)>{{ $subject->exam?->name }} -> {{ $subject->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Master Topic</span>
                    <input class="admin-input mt-2 w-full" type="text" name="name" value="{{ old('name', $editingMasterTopic?->name) }}" required>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Slug</span>
                    <input class="admin-input mt-2 w-full" type="text" name="slug" value="{{ old('slug', $editingMasterTopic?->slug) }}" placeholder="Auto-generated if left blank">
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Description</span>
                    <textarea class="admin-input mt-2 w-full" name="description" rows="4">{{ old('description', $editingMasterTopic?->description) }}</textarea>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Sort Order</span>
                    <input class="admin-input mt-2 w-full" type="number" min="0" name="sort_order" value="{{ old('sort_order', $editingMasterTopic?->sort_order ?? 0) }}">
                </label>

                <label class="inline-flex items-center gap-3 text-sm text-slate-200">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editingMasterTopic?->is_active ?? true))>
                    <span>Active in the new tree</span>
                </label>

                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="primary-cta">{{ $editingMasterTopic ? 'Update Master Topic' : 'Create Master Topic' }}</button>
                    @if ($editingMasterTopic)
                        <a href="{{ route('admin.taxonomy.master-topics.index', ['exam_id' => $filters['exam_id'] ?? '', 'subject_id' => $filters['subject_id'] ?? '']) }}" class="secondary-cta">Clear</a>
                    @endif
                </div>
            </form>
        </section>
    </div>
</x-layouts.admin>
