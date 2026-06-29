<x-layouts.admin
    title="Expert Mock Detail"
    eyebrow="Assessment System"
    heading="{{ $mock->name }}"
    subheading="Upload, preview, edit, and attach fixed-order questions into this expert mock without creating duplicate question-bank rows."
>
    @php
        $planLabels = ['trial' => 'Trial', 'free' => 'Free', 'premium' => 'Premium'];
        $allowedPlans = collect(data_get($mock->meta, 'allowed_plan_types', []))
            ->map(fn ($plan) => $planLabels[$plan] ?? ucfirst((string) $plan))
            ->all();
        $adminActive = (bool) data_get($mock->meta, 'admin_active', true);
        $statusLabel = $mock->is_active ? 'Live' : ($adminActive ? 'Draft' : 'Inactive');
    @endphp
    <div class="space-y-6">
        <div class="admin-card border border-amber-300/40 bg-slate-950/85">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs uppercase tracking-[0.2em] text-amber-100">Expert Mock Workspace</p>
                    <p class="mt-2 text-sm text-slate-100">Yeh page exact paper-order expert mocks ke liye hai. Upload ke time question bank duplicate milne par wahi question update hoga aur isi mock me reused rahega.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('admin.taxonomy.expert-mocks.index', ['edit' => $mock->id]) }}" class="secondary-cta">Edit Metadata</a>
                    <form method="POST" action="{{ route('admin.taxonomy.mocks.destroy', $mock) }}" onsubmit="return confirm('Delete this expert mock and its linked attempts? This action cannot be undone.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="secondary-cta">Delete Mock</button>
                    </form>
                    <a href="{{ route('admin.taxonomy.expert-mocks.index') }}" class="secondary-cta">Back to Workspace</a>
                </div>
            </div>
        </div>

        <section class="grid gap-4 lg:grid-cols-4">
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Type</p>
                <p class="mt-3 text-xl font-semibold text-white">Expert Mock</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Questions / Time</p>
                <p class="mt-3 text-xl font-semibold text-white">{{ $mock->total_questions }} / {{ data_get($mock->meta, 'max_questions', $mock->total_questions) }} | {{ $mock->duration_minutes }} min</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Student View</p>
                <p class="mt-3 text-xl font-semibold text-white">{{ data_get($mock->meta, 'student_view_mode') === 'random' ? 'Random Order' : 'Fixed Expert Series' }}</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Status</p>
                <p class="mt-3 text-xl font-semibold text-white">{{ $statusLabel }}</p>
            </div>
        </section>

        <section class="grid gap-6 xl:grid-cols-[1fr,0.82fr]">
            <div class="admin-card">
                <p class="text-sm font-semibold text-white">Upload Questions Into This Expert Mock</p>
                <p class="mt-2 text-sm text-slate-300">JSON paste ya CSV/XLSX upload se preview banao. Existing question bank match milne par row duplicate block nahi hogi; same question update hoga aur is mock me link hoga.</p>

                <div class="mt-6">
                    @include('admin.taxonomy.partials.question-import-form', [
                        'formRouteName' => 'admin.taxonomy.mocks.questions.import.store',
                        'formRouteParameters' => ['taxonomyMock' => $mock],
                        'showImportModeSwitcher' => false,
                        'importDefaults' => $mockImportDefaults,
                        'title' => 'Upload Questions Into This Expert Mock',
                        'subtitle' => 'The same preview, edit, delete, and row validation flow from bulk import is reused here, but duplicate question-bank rows are overwritten and linked instead of recreated.',
                        'downloadLinks' => [
                            ['label' => 'Download Expert Sample Excel', 'href' => route('admin.taxonomy.mocks.questions.import.sample-excel', ['taxonomyMock' => $mock])],
                        ],
                        'pyqTitle' => 'Expert Mock Configuration',
                        'pyqSubtitle' => 'These scoring values stay attached to the current expert mock while new questions are appended in exact paper order.',
                        'pyqNote' => 'Internal upload duplicates are still blocked in preview. Existing question-bank matches are updated and reused.',
                        'secondaryRouteName' => 'admin.taxonomy.expert-mocks.index',
                        'secondaryLabel' => 'Back to Expert Workspace',
                        'submitLabel' => 'Preview For This Expert Mock',
                        'panelId' => 'expert-config-panel-'.$mock->id,
                        'negativeCheckboxId' => 'expert-negative-mark-enabled-'.$mock->id,
                        'negativeInputId' => 'expert-negative-mark-input-'.$mock->id,
                    ])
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
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Target</p>
                        <p class="mt-2 text-sm text-slate-200">{{ $mock->total_questions }} uploaded out of {{ data_get($mock->meta, 'max_questions', $mock->total_questions) }} max questions</p>
                    </div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Student Access</p>
                        <p class="mt-2 text-sm text-slate-200">{{ implode(', ', $allowedPlans) ?: 'All plans' }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Scoring</p>
                        <p class="mt-2 text-sm text-slate-200">
                            {{ data_get($mock->meta, 'mark_per_question', 1) }} marks
                            @if (data_get($mock->meta, 'negative_mark_enabled'))
                                | -{{ data_get($mock->meta, 'negative_mark', 0) }} wrong
                            @endif
                            | -{{ data_get($mock->meta, 'unselected_penalty', 0) }} unattempted
                        </p>
                    </div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Comment</p>
                        <p class="mt-2 text-sm text-slate-200">{{ $mock->comment ?: 'No internal comment added.' }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Creator</p>
                        <p class="mt-2 text-sm text-slate-200">{{ $mock->creator?->name ?: 'System / Admin' }}</p>
                    </div>
                </div>
            </div>
        </section>

        @include('admin.taxonomy.partials.question-import-preview', [
            'previewBatch' => $previewBatch,
            'commitRouteName' => 'admin.taxonomy.mocks.questions.import.commit',
            'updatePreviewRouteName' => 'admin.taxonomy.mocks.questions.import.preview.update',
            'destroyPreviewRouteName' => 'admin.taxonomy.mocks.questions.import.preview.destroy',
            'previewRouteParameters' => ['taxonomyMock' => $mock],
            'previewTitle' => 'Expert Mock Preview',
            'previewSubtitle' => 'Review rows before import. Existing question-bank matches will be updated and linked into this mock, while same-upload duplicates remain blocked.',
            'commitButtonLabel' => 'Append Valid Rows Into This Expert Mock',
        ])

        <section class="admin-card">
            @if ($errors->has('question_identifier'))
                <div class="mb-5 rounded-2xl border border-rose-400/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">
                    {{ $errors->first('question_identifier') }}
                </div>
            @endif

            <form method="GET" action="{{ route('admin.taxonomy.expert-mocks.show', $mock) }}" class="grid gap-4 md:grid-cols-[1fr,0.55fr,auto]">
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
                    <a href="{{ route('admin.taxonomy.expert-mocks.show', $mock) }}" class="secondary-cta">Clear</a>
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
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($mockQuestions as $mockQuestion)
                            @php
                                $question = $mockQuestion->question;
                                $isFirstPosition = (int) $mockQuestion->position <= 1;
                                $isLastPosition = (int) $mockQuestion->position >= (int) $mock->total_questions;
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
                                <td class="px-4 py-3">
                                    <div class="flex min-w-[230px] flex-col gap-3">
                                        <div class="flex gap-2">
                                            <form method="POST" action="{{ route('admin.taxonomy.expert-mocks.questions.move', ['taxonomyMock' => $mock, 'taxonomyMockQuestion' => $mockQuestion]) }}">
                                                @csrf
                                                <input type="hidden" name="direction" value="up">
                                                <button type="submit" class="secondary-cta px-3 py-2 text-xs" @disabled($isFirstPosition)>Move Up</button>
                                            </form>

                                            <form method="POST" action="{{ route('admin.taxonomy.expert-mocks.questions.move', ['taxonomyMock' => $mock, 'taxonomyMockQuestion' => $mockQuestion]) }}">
                                                @csrf
                                                <input type="hidden" name="direction" value="down">
                                                <button type="submit" class="secondary-cta px-3 py-2 text-xs" @disabled($isLastPosition)>Move Down</button>
                                            </form>
                                        </div>

                                        <form method="POST" action="{{ route('admin.taxonomy.expert-mocks.questions.replace', ['taxonomyMock' => $mock, 'taxonomyMockQuestion' => $mockQuestion]) }}" class="space-y-2">
                                            @csrf
                                            @method('PUT')
                                            <label class="block text-xs text-slate-300">
                                                <span>Replace by Question ID / UID</span>
                                                <input
                                                    type="text"
                                                    name="question_identifier"
                                                    class="admin-input mt-2 w-full text-sm"
                                                    placeholder="e.g. 145 or HSSC-HIS-001"
                                                >
                                            </label>
                                            <button type="submit" class="secondary-cta w-full justify-center px-3 py-2 text-xs">Replace Link</button>
                                        </form>

                                        <form method="POST" action="{{ route('admin.taxonomy.expert-mocks.questions.destroy', ['taxonomyMock' => $mock, 'taxonomyMockQuestion' => $mockQuestion]) }}" onsubmit="return confirm('Remove this question from the expert mock? Paper order will be resequenced.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="secondary-cta w-full justify-center border-rose-400/30 text-rose-100 hover:border-rose-300/50">Remove</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-slate-400">Abhi is expert mock me koi question attached nahi hai.</td>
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
