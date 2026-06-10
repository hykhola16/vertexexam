<x-layouts.admin title="Taxonomy Mock Preview" eyebrow="Assessment System" heading="{{ $mock->name }}" subheading="Preview a saved live taxonomy mock with pulled questions from the current taxonomy question bank.">
    <div class="space-y-6">
        <div class="admin-card border border-amber-400/25 bg-amber-500/10">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs uppercase tracking-[0.2em] text-amber-200">Live Taxonomy Layer</p>
                    <p class="mt-2 text-sm text-amber-50">Yeh preview current taxonomy mock data dikhata hai jo admin mock workflow aur student delivery ke saath aligned hai.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    @if ($mock->mock_type !== 'pyq')
                        <a href="{{ route('admin.taxonomy.mocks.edit', $mock) }}" class="secondary-cta">Edit Mock</a>
                    @else
                        <span class="secondary-cta pointer-events-none opacity-80">PYQ stays fixed-order</span>
                    @endif
                    <form method="POST" action="{{ route('admin.taxonomy.mocks.destroy', $mock) }}" onsubmit="return confirm('Delete this mock and its linked attempts/performance records? This action cannot be undone.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="secondary-cta">Delete Mock</button>
                    </form>
                    <a href="{{ route('admin.taxonomy.mocks.registry') }}" class="secondary-cta">Back to List</a>
                </div>
            </div>
        </div>

        <section class="grid gap-4 lg:grid-cols-4">
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Type</p>
                <p class="mt-3 text-xl font-semibold text-white">{{ $mock->mock_type === 'pyq' ? 'PYQ Mock' : ucfirst($mock->mock_type).' Mock' }}</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Questions / Time</p>
                <p class="mt-3 text-xl font-semibold text-white">{{ $mock->total_questions }} / {{ $mock->duration_minutes }} min</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Order Mode</p>
                <p class="mt-3 text-xl font-semibold text-white">{{ $mock->order_mode === 'fixed' ? 'Fixed Paper Order' : ($mock->order_mode === 'subject_ordered' ? 'Subject-wise Order' : 'Random Shuffle') }}</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Created</p>
                <p class="mt-3 text-xl font-semibold text-white">{{ $mock->created_at?->format('d M Y') }}</p>
            </div>
        </section>

        <section class="grid gap-6 xl:grid-cols-[1fr,0.85fr]">
            <div class="admin-card">
                <p class="text-sm font-semibold text-white">Builder Summary</p>
                <div class="mt-4 space-y-4">
                    @foreach (data_get($mock->builder_payload, 'subjects', []) as $subject)
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                            <p class="font-semibold text-white">{{ data_get($subject, 'subject_name') }} ({{ data_get($subject, 'question_count') }})</p>
                            <p class="mt-2 text-xs text-slate-300">
                                Difficulty: Easy {{ data_get($subject, 'difficulty_targets.easy', 0) }},
                                Medium {{ data_get($subject, 'difficulty_targets.medium', 0) }},
                                Hard {{ data_get($subject, 'difficulty_targets.hard', 0) }},
                                Open {{ data_get($subject, 'difficulty_targets.other', 0) }}
                            </p>

                            @if (count(data_get($subject, 'masters', [])))
                                <ul class="mt-3 space-y-2 text-sm text-slate-300">
                                    @foreach (data_get($subject, 'masters', []) as $master)
                                        <li>
                                            {{ data_get($master, 'master_topic_name') }} ({{ data_get($master, 'question_count') }})
                                            @if (count(data_get($master, 'categories', [])))
                                                <div class="mt-1 text-xs text-slate-400">
                                                    {{ collect(data_get($master, 'categories', []))->map(fn ($category) => data_get($category, 'category_name').' ('.data_get($category, 'question_count').')')->implode(', ') }}
                                                </div>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="mt-3 text-sm text-slate-400">No manual master topic override. Entire subject was pulled from random master-topic mix.</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="admin-card">
                <p class="text-sm font-semibold text-white">Mock Notes</p>
                <div class="mt-4 space-y-4">
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Exam</p>
                        <p class="mt-2 text-sm text-white">{{ $mock->exam?->name }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Comment</p>
                        <p class="mt-2 text-sm text-slate-200">{{ $mock->comment ?: 'No comment added.' }}</p>
                    </div>
                    @if ($mock->mock_type === 'pyq')
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Import Mode</p>
                            <p class="mt-2 text-sm text-slate-200">Bulk question JSON created this PYQ mock in fixed paper order.</p>
                        </div>
                    @endif
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Creator</p>
                        <p class="mt-2 text-sm text-slate-200">{{ $mock->creator?->name ?: 'System / Admin' }}</p>
                    </div>
                </div>
            </div>
        </section>

        @if ($mock->mock_type === 'pyq')
            <section class="space-y-6">
                @include('admin.taxonomy.partials.question-import-form', [
                    'formRouteName' => 'admin.taxonomy.mocks.questions.import.store',
                    'formRouteParameters' => ['taxonomyMock' => $mock],
                    'showImportModeSwitcher' => false,
                    'importDefaults' => $mockImportDefaults,
                    'title' => 'Upload Questions Into This PYQ Mock',
                    'subtitle' => 'Append more PYQ questions into this exact paper without creating a second mock. The same preview, duplicate checks, and row editing rules from the bulk importer are available here.',
                    'downloadLinks' => [
                        ['label' => 'Download PYQ Sample Excel', 'href' => route('admin.taxonomy.mocks.questions.import.sample-excel', ['taxonomyMock' => $mock])],
                    ],
                    'pyqTitle' => 'Existing PYQ Mock Configuration',
                    'pyqSubtitle' => 'The imported rows must belong to the same exam as this mock, and every valid row should carry a stable question_uid.',
                    'pyqNote' => 'On final import, questions are appended in fixed paper order at the end of this existing PYQ mock.',
                    'secondaryRouteName' => 'admin.taxonomy.questions.bulk.index',
                    'secondaryLabel' => 'Open Bulk Import Workspace',
                    'submitLabel' => 'Preview For This Mock',
                    'panelId' => 'pyq-config-panel-'.$mock->id,
                    'negativeCheckboxId' => 'negative-mark-enabled-'.$mock->id,
                    'negativeInputId' => 'negative-mark-input-'.$mock->id,
                ])

                @include('admin.taxonomy.partials.question-import-preview', [
                    'previewBatch' => $previewBatch,
                    'commitRouteName' => 'admin.taxonomy.mocks.questions.import.commit',
                    'updatePreviewRouteName' => 'admin.taxonomy.mocks.questions.import.preview.update',
                    'destroyPreviewRouteName' => 'admin.taxonomy.mocks.questions.import.preview.destroy',
                    'previewRouteParameters' => ['taxonomyMock' => $mock],
                    'previewTitle' => 'Existing PYQ Mock Preview',
                    'previewSubtitle' => 'Preview, edit, and validate rows before they are appended into this fixed-order PYQ paper.',
                    'commitButtonLabel' => 'Append Valid Rows Into This Mock',
                ])
            </section>
        @endif

        <section class="admin-card">
            <form method="GET" action="{{ route('admin.taxonomy.mocks.show', $mock) }}" class="grid gap-4 md:grid-cols-[1fr,0.55fr,auto]">
                <label class="block text-sm text-slate-200">
                    <span>Search Questions</span>
                    <input name="search" value="{{ $filters['search'] ?? '' }}" class="admin-input mt-2 w-full" type="text" placeholder="Search by ID, UID, text, or source">
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Difficulty</span>
                    <select name="difficulty" class="admin-input mt-2 w-full">
                        <option value="">All Difficulties</option>
                        @foreach (['easy', 'medium', 'hard'] as $difficulty)
                            <option value="{{ $difficulty }}" @selected(($filters['difficulty'] ?? '') === $difficulty)>{{ ucfirst($difficulty) }}</option>
                        @endforeach
                    </select>
                </label>

                <div class="flex items-end gap-3">
                    <button type="submit" class="primary-cta">Apply</button>
                    <a href="{{ route('admin.taxonomy.mocks.show', $mock) }}" class="secondary-cta">Clear</a>
                </div>
            </form>

            <div class="mt-5 overflow-x-auto">
                <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                            <th class="px-4 py-3">Pos</th>
                            <th class="px-4 py-3">Question ID</th>
                            <th class="px-4 py-3">Subject / Master / Category</th>
                            <th class="px-4 py-3">Difficulty</th>
                            <th class="px-4 py-3">Question</th>
                            <th class="px-4 py-3">Source</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($mockQuestions as $mockQuestion)
                            @php
                                $question = $mockQuestion->question;
                            @endphp
                            <tr class="align-top">
                                <td class="px-4 py-3 font-semibold text-white">{{ $mockQuestion->position }}</td>
                                <td class="px-4 py-3">
                                    <div class="text-white">{{ $question?->id }}</div>
                                    @if ($question?->question_uid)
                                        <div class="mt-1 text-xs text-slate-400">{{ $question->question_uid }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-300">
                                    <div>{{ $question?->categoryTopic?->masterTopic?->subject?->name }}</div>
                                    <div class="mt-1 text-xs text-slate-400">{{ $question?->categoryTopic?->masterTopic?->name }}</div>
                                    <div class="mt-1 text-xs text-orange-200">{{ $question?->categoryTopic?->name }}</div>
                                </td>
                                <td class="px-4 py-3">{{ $question?->difficulty ?: 'n/a' }}</td>
                                <td class="px-4 py-3 max-w-[520px]">
                                    <div class="line-clamp-4">{{ $question?->question_text }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div>{{ $question?->source_name ?: 'n/a' }}</div>
                                    @if (data_get($mockQuestion->selection_meta, 'source_type'))
                                        <div class="mt-1 text-xs text-slate-400">{{ data_get($mockQuestion->selection_meta, 'source_type') }}</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-slate-400">No questions matched the current filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-5">
                {{ $mockQuestions->links() }}
            </div>
        </section>
    </div>
</x-layouts.admin>
