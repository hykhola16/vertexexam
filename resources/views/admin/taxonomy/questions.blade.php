<x-layouts.admin title="Taxonomy Questions" eyebrow="Content System" heading="Questions" subheading="Store live questions against the taxonomy category-topic tree so mocks, practice, and analytics stay on the same content graph.">
    @php
        $questionScope = $filters['scope'] ?? 'bank';
        $isBinView = $questionScope === 'bin';
        $showQuestionForm = ! $isBinView && ($editingQuestion || $errors->any());
        $editingPayload = $editingQuestion?->payload ?? [];
        $categoryTopicOptionalFifthOptionMap = $categoryTopics
            ->mapWithKeys(fn ($categoryTopic) => [
                (string) $categoryTopic->id => (bool) $categoryTopic->masterTopic?->subject?->exam?->supports_optional_fifth_option,
            ])
            ->all();
        $editingSupportsOptionalFifthOption = (bool) $editingQuestion?->categoryTopic?->masterTopic?->subject?->exam?->supports_optional_fifth_option;
        $editingDiagramPath = data_get($editingPayload, 'diagram_path');
        $editingDiagramUrl = $editingDiagramPath ? \Illuminate\Support\Facades\Storage::disk('public')->url($editingDiagramPath) : null;
        $editingDiagramSizeBytes = (int) data_get($editingPayload, 'diagram_size_bytes', 0);
        $editingDiagramWidth = (int) data_get($editingPayload, 'diagram_width', 0);
        $editingDiagramHeight = (int) data_get($editingPayload, 'diagram_height', 0);
        $selectedQuestionIds = collect(old('question_ids', []))
            ->map(fn ($id) => (string) $id)
            ->all();
        $baseFilterRouteParams = [
            'exam_id' => $filters['exam_id'] ?? '',
            'subject_id' => $filters['subject_id'] ?? '',
            'master_topic_id' => $filters['master_topic_id'] ?? '',
            'category_topic_id' => $filters['category_topic_id'] ?? '',
            'question_type' => $filters['question_type'] ?? 'all',
            'search' => $filters['search'] ?? '',
            'scope' => $questionScope,
        ];
        $bankRouteParams = array_merge($baseFilterRouteParams, ['scope' => 'bank']);
        $binRouteParams = array_merge($baseFilterRouteParams, ['scope' => 'bin']);
        $bulkFormId = $isBinView ? 'bulk-bin-question-form' : 'bulk-question-delete-form';
    @endphp

    <div class="space-y-6">
        <section class="admin-card">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="max-w-2xl">
                    <p class="text-sm font-semibold text-white">Question table</p>
                    <p class="mt-1 text-sm text-slate-300">
                        {{ $isBinView ? 'Bin me moved questions review karo, restore karo, ya permanently delete karo.' : 'Keep the question list visible and open the form only when you need to add or edit a question.' }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('admin.taxonomy.questions.index', $bankRouteParams) }}" class="{{ $isBinView ? 'secondary-cta' : 'primary-cta' }}">
                        Question Bank ({{ $questionCounts['bank'] ?? 0 }})
                    </a>
                    <a href="{{ route('admin.taxonomy.questions.index', $binRouteParams) }}" class="{{ $isBinView ? 'primary-cta' : 'secondary-cta' }}">
                        Bin ({{ $questionCounts['bin'] ?? 0 }})
                    </a>
                    @unless ($isBinView)
                        <button
                            type="button"
                            class="secondary-cta"
                            data-toggle-target="question-form-panel"
                            data-toggle-label-open="{{ $editingQuestion ? 'Hide Question Form' : 'Create Question' }}"
                            data-toggle-label-closed="{{ $editingQuestion ? 'Hide Question Form' : 'Create Question' }}"
                            aria-expanded="{{ $showQuestionForm ? 'true' : 'false' }}"
                        >
                            {{ $editingQuestion ? 'Hide Question Form' : 'Create Question' }}
                        </button>
                    @endunless
                    @if ($editingQuestion && ! $isBinView)
                        <a href="{{ route('admin.taxonomy.questions.index', $baseFilterRouteParams) }}" class="primary-cta">Close Edit</a>
                    @endif
                </div>
            </div>
        </section>

        <section class="admin-card">
            <form method="GET" action="{{ route('admin.taxonomy.questions.index') }}" class="grid gap-4 md:grid-cols-7">
                <input type="hidden" name="scope" value="{{ $questionScope }}">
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
                    <span>Category Topic</span>
                    <select class="admin-input mt-2 w-full" name="category_topic_id">
                        <option value="">All categories</option>
                        @foreach ($categoryTopics as $categoryTopic)
                            <option value="{{ $categoryTopic->id }}" @selected((string) ($filters['category_topic_id'] ?? '') === (string) $categoryTopic->id)>{{ $categoryTopic->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm text-slate-200">
                    <span>Question Type</span>
                    <select class="admin-input mt-2 w-full" name="question_type">
                        @foreach ($questionTypes as $type)
                            <option value="{{ $type['value'] }}" @selected(($filters['question_type'] ?? 'all') === $type['value'])>{{ $type['label'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm text-slate-200">
                    <span>Search</span>
                    <input class="admin-input mt-2 w-full" type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="ID, UID, question, category">
                </label>
                <div class="flex items-end gap-3">
                    <button type="submit" class="primary-cta">Apply</button>
                    <a href="{{ route('admin.taxonomy.questions.index', ['scope' => $questionScope]) }}" class="secondary-cta">Reset</a>
                </div>
            </form>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-slate-300">
                <p>
                    Showing {{ $questions->firstItem() ?? 0 }}-{{ $questions->lastItem() ?? 0 }} of
                    <span class="font-semibold text-white">{{ $questions->total() }}</span>
                    {{ $isBinView ? 'bin questions' : 'questions' }}.
                </p>
                <div class="flex flex-wrap items-center gap-3">
                    @if (!empty(array_filter($filters)))
                        <p>Active filters/search are applied to this list.</p>
                    @endif
                    <a href="{{ route('admin.taxonomy.questions.export.excel', $baseFilterRouteParams) }}" class="secondary-cta">Export Excel</a>
                </div>
            </div>

            <form method="POST" action="{{ $isBinView ? route('admin.taxonomy.questions.bulk-restore') : route('admin.taxonomy.questions.bulk-delete') }}" id="{{ $bulkFormId }}" class="mt-4 rounded-[24px] border {{ $isBinView ? 'border-sky-400/20 bg-sky-500/5' : 'border-orange-400/20 bg-orange-500/5' }} p-4">
                @csrf
                @foreach ($baseFilterRouteParams as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach

                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <p class="text-sm font-semibold text-white">{{ $isBinView ? 'Bin actions' : 'Bulk delete' }}</p>
                        <p class="mt-1 text-sm text-slate-300">
                            {{ $isBinView ? 'Current page ke selected bin questions ko restore ya permanently delete karo. Select all sirf is page ke visible rows par apply hoga.' : 'Current page ke selected questions ko ek saath bin me move karo. Select all sirf is page ke visible rows par apply hoga.' }}
                        </p>
                        @error('question_ids')
                            <p class="mt-2 text-sm text-rose-300">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="rounded-full border border-white/10 bg-white/5 px-3 py-2 text-xs font-semibold text-slate-200" data-selected-question-count>0 selected</span>
                        @if ($isBinView)
                            <button type="submit" class="secondary-cta disabled:cursor-not-allowed disabled:opacity-60" data-bulk-restore-button disabled>Restore Selected</button>
                            <button type="submit" class="primary-cta disabled:cursor-not-allowed disabled:opacity-60" data-bulk-delete-button disabled formaction="{{ route('admin.taxonomy.questions.bulk-force-delete') }}" onclick="return confirm('Selected questions permanently delete karne hain?')">Delete Permanently</button>
                        @else
                            <button type="submit" class="primary-cta disabled:cursor-not-allowed disabled:opacity-60" data-bulk-delete-button disabled onclick="return confirm('Selected questions bin me move karne hain?')">Move Selected To Bin</button>
                        @endif
                    </div>
                </div>
            </form>

            <div class="mt-5 overflow-x-auto">
                <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                            <th class="px-4 py-3">
                                <input type="checkbox" class="h-4 w-4 rounded border-white/20 bg-slate-950/60 text-orange-400 focus:ring-orange-400/40" data-question-select-all aria-label="Select all questions on this page">
                            </th>
                            <th class="px-4 py-3">ID</th>
                            <th class="px-4 py-3">UID</th>
                            <th class="px-4 py-3">Category</th>
                            <th class="px-4 py-3">Master Topic</th>
                            <th class="px-4 py-3">Type</th>
                            <th class="px-4 py-3">Question</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse ($questions as $question)
                            <tr>
                                <td class="px-4 py-3 align-top">
                                    <input
                                        type="checkbox"
                                        name="question_ids[]"
                                        value="{{ $question->id }}"
                                        form="{{ $bulkFormId }}"
                                        class="h-4 w-4 rounded border-white/20 bg-slate-950/60 text-orange-400 focus:ring-orange-400/40"
                                        data-question-select-item
                                        @checked(in_array((string) $question->id, $selectedQuestionIds, true))
                                        aria-label="Select question {{ $question->id }}"
                                    >
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-300">{{ $question->id }}</td>
                                <td class="px-4 py-3 font-mono text-xs text-orange-200">{{ $question->question_uid ?: 'Auto only' }}</td>
                                <td class="px-4 py-3">{{ $question->categoryTopic?->name }}</td>
                                <td class="px-4 py-3">{{ $question->categoryTopic?->masterTopic?->name }}</td>
                                <td class="px-4 py-3">
                                    @if ($question->is_pyq)
                                        <span class="inline-flex items-center rounded-full border border-orange-400/30 bg-orange-500/10 px-3 py-1 text-xs font-semibold text-orange-100">
                                            PYQ{{ $question->pyq_year ? ' · '.$question->pyq_year : '' }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center rounded-full border border-white/10 bg-white/5 px-3 py-1 text-xs font-semibold text-slate-300">
                                            Regular
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="space-y-1">
                                        <p>{{ \Illuminate\Support\Str::limit($question->question_text, 110) }}</p>
                                        @if ($question->source_name)
                                            <p class="text-xs text-slate-400">{{ $question->source_name }}</p>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    {{ $isBinView ? 'Deleted '.optional($question->deleted_at)->format('d M Y h:i A') : ($question->is_active ? 'Active' : 'Inactive') }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-2">
                                        @if ($isBinView)
                                            <form method="POST" action="{{ route('admin.taxonomy.questions.restore', $question->id) }}">
                                                @csrf
                                                @foreach ($baseFilterRouteParams as $key => $value)
                                                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                                @endforeach
                                                <button type="submit" class="secondary-cta">Restore</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.taxonomy.questions.force-delete', $question->id) }}">
                                                @csrf
                                                @foreach ($baseFilterRouteParams as $key => $value)
                                                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                                @endforeach
                                                <button type="submit" class="primary-cta" onclick="return confirm('Is question ko permanently delete karna hai?')">Delete Permanently</button>
                                            </form>
                                        @else
                                            <a class="secondary-cta" href="{{ route('admin.taxonomy.questions.index', array_merge($baseFilterRouteParams, ['edit' => $question->id])) }}">Edit</a>
                                            <form method="POST" action="{{ route('admin.taxonomy.questions.destroy', $question) }}">
                                                @csrf
                                                @method('DELETE')
                                                @foreach ($baseFilterRouteParams as $key => $value)
                                                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                                @endforeach
                                                <button type="submit" class="primary-cta" onclick="return confirm('Is question ko bin me move karna hai?')">Move To Bin</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-4 py-6 text-center text-slate-300">No questions matched this filter or search.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-5">
                {{ $questions->links() }}
            </div>
        </section>

        @unless ($isBinView)
        <section id="question-form-panel" class="admin-card" @if (! $showQuestionForm) hidden @endif>
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <p class="text-sm font-semibold text-white">{{ $editingQuestion ? 'Edit question' : 'Create question' }}</p>
                    <p class="mt-1 text-sm text-slate-300">{{ $editingQuestion ? 'Update the selected question without leaving the table.' : 'This is the live question workspace for taxonomy-driven content and bulk-import output.' }}</p>
                </div>
                <button
                    type="button"
                    class="secondary-cta"
                    data-toggle-target="question-form-panel"
                    data-toggle-label-open="{{ $editingQuestion ? 'Hide Question Form' : 'Hide Create Form' }}"
                    data-toggle-label-closed="{{ $editingQuestion ? 'Hide Question Form' : 'Create Question' }}"
                    aria-expanded="{{ $showQuestionForm ? 'true' : 'false' }}"
                >
                    {{ $editingQuestion ? 'Hide Question Form' : 'Hide Create Form' }}
                </button>
            </div>

            <form method="POST" action="{{ $editingQuestion ? route('admin.taxonomy.questions.update', $editingQuestion) : route('admin.taxonomy.questions.store') }}" enctype="multipart/form-data" class="mt-5 space-y-4">
                @csrf
                @if ($editingQuestion)
                    @method('PUT')
                @endif

                <label class="block text-sm text-slate-200">
                    <span>Category Topic</span>
                    <select class="admin-input mt-2 w-full" name="taxonomy_category_topic_id" required>
                        <option value="">Select category topic</option>
                        @foreach ($categoryTopics as $categoryTopic)
                            <option value="{{ $categoryTopic->id }}" @selected((string) old('taxonomy_category_topic_id', $editingQuestion?->taxonomy_category_topic_id) === (string) $categoryTopic->id)>{{ $categoryTopic->masterTopic?->subject?->name }} -> {{ $categoryTopic->masterTopic?->name }} -> {{ $categoryTopic->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Question UID</span>
                    <input class="admin-input mt-2 w-full font-mono" type="text" name="question_uid" value="{{ old('question_uid', $editingQuestion?->question_uid) }}" placeholder="Optional stable external identifier">
                </label>

                <label class="block text-sm text-slate-200">
                    <span>Question Text</span>
                    <textarea class="admin-input mt-2 w-full" name="question_text" rows="6" required>{{ old('question_text', $editingQuestion?->question_text) }}</textarea>
                </label>

                <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-white">Structured Payload Fields</p>
                            <p class="mt-1 text-sm text-slate-300">Yahan bilingual question copy, options, correct option, explanation, aur tag directly save hote hain. Agar selected exam me 5th option enabled hai tab Option E field bhi visible hogi.</p>
                        </div>
                        <div class="rounded-2xl border border-sky-400/20 bg-sky-500/10 px-4 py-3 text-xs text-sky-100">
                            Matching keys in Payload JSON ko ye structured fields override karenge.
                        </div>
                    </div>

                    <div class="mt-4 grid gap-4 lg:grid-cols-2">
                        <label class="block text-sm text-slate-200">
                            <span>Question Text (EN)</span>
                            <textarea class="admin-input mt-2 w-full" name="question_text_en" rows="4">{{ old('question_text_en', $editingPayload['question_text_en'] ?? '') }}</textarea>
                        </label>
                        <label class="block text-sm text-slate-200">
                            <span>Question Text (HI)</span>
                            <textarea class="admin-input mt-2 w-full" name="question_text_hi" rows="4">{{ old('question_text_hi', $editingPayload['question_text_hi'] ?? '') }}</textarea>
                        </label>
                    </div>

                    <div class="mt-4 grid gap-4 lg:grid-cols-2">
                        @foreach ([
                            'option_a_en' => 'Option A (EN)',
                            'option_b_en' => 'Option B (EN)',
                            'option_c_en' => 'Option C (EN)',
                            'option_d_en' => 'Option D (EN)',
                            'option_a_hi' => 'Option A (HI)',
                            'option_b_hi' => 'Option B (HI)',
                            'option_c_hi' => 'Option C (HI)',
                            'option_d_hi' => 'Option D (HI)',
                        ] as $field => $label)
                            <label class="block text-sm text-slate-200">
                                <span>{{ $label }}</span>
                                <input class="admin-input mt-2 w-full" type="text" name="{{ $field }}" value="{{ old($field, $editingPayload[$field] ?? '') }}">
                            </label>
                        @endforeach
                    </div>

                    <div class="mt-4 grid gap-4 lg:grid-cols-2" data-option-e-panel @if (! $editingSupportsOptionalFifthOption) hidden @endif>
                        <label class="block text-sm text-slate-200">
                            <span>Option E (EN)</span>
                            <input class="admin-input mt-2 w-full" type="text" name="option_e_en" value="{{ old('option_e_en', $editingPayload['option_e_en'] ?? ($editingSupportsOptionalFifthOption ? \App\Support\Mocks\MockExamRules::NOT_ATTEMPTED_TEXT_EN : '')) }}" readonly @disabled(! $editingSupportsOptionalFifthOption)>
                        </label>
                        <label class="block text-sm text-slate-200">
                            <span>Option E (HI)</span>
                            <input class="admin-input mt-2 w-full" type="text" name="option_e_hi" value="{{ old('option_e_hi', $editingPayload['option_e_hi'] ?? ($editingSupportsOptionalFifthOption ? \App\Support\Mocks\MockExamRules::NOT_ATTEMPTED_TEXT_HI : '')) }}" readonly @disabled(! $editingSupportsOptionalFifthOption)>
                        </label>
                    </div>

                    <p class="mt-3 text-xs text-slate-400" data-option-e-copy>
                        Selected exam me 5th option enabled hoga to yahan Option E = Not attempted / अप्रयासित support ke saath visible rahega.
                    </p>

                    <div class="mt-4 grid gap-4 lg:grid-cols-2">
                        <label class="block text-sm text-slate-200">
                            <span>Correct Option</span>
                            <select class="admin-input mt-2 w-full" name="correct_option">
                                <option value="">Select correct option</option>
                                @foreach (['A', 'B', 'C', 'D'] as $optionKey)
                                    <option value="{{ $optionKey }}" @selected(old('correct_option', $editingPayload['correct_option'] ?? '') === $optionKey)>{{ $optionKey }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block text-sm text-slate-200">
                            <span>Tag</span>
                            <input class="admin-input mt-2 w-full" type="text" name="tag" value="{{ old('tag', $editingPayload['tag'] ?? '') }}" placeholder="Optional internal tag">
                        </label>
                    </div>

                    <div class="mt-4 grid gap-4 lg:grid-cols-2">
                        <label class="block text-sm text-slate-200">
                            <span>Explanation (EN)</span>
                            <textarea class="admin-input mt-2 w-full" name="explanation_en" rows="4">{{ old('explanation_en', $editingPayload['explanation_en'] ?? '') }}</textarea>
                        </label>
                        <label class="block text-sm text-slate-200">
                            <span>Explanation (HI)</span>
                            <textarea class="admin-input mt-2 w-full" name="explanation_hi" rows="4">{{ old('explanation_hi', $editingPayload['explanation_hi'] ?? '') }}</textarea>
                        </label>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <label class="block text-sm text-slate-200">
                        <span>Language</span>
                        <input class="admin-input mt-2 w-full" type="text" name="language" value="{{ old('language', $editingQuestion?->language ?? 'english') }}" required>
                    </label>
                    <label class="block text-sm text-slate-200">
                        <span>Difficulty</span>
                        <input class="admin-input mt-2 w-full" type="text" name="difficulty" value="{{ old('difficulty', $editingQuestion?->difficulty) }}" placeholder="Optional">
                    </label>
                </div>

                <label class="block text-sm text-slate-200">
                    <span>Source</span>
                    <input class="admin-input mt-2 w-full" type="text" name="source_name" value="{{ old('source_name', $editingQuestion?->source_name) }}">
                </label>

                <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_220px]">
                    <label class="inline-flex items-center gap-3 rounded-[20px] border border-orange-400/20 bg-orange-500/5 px-4 py-4 text-sm text-slate-100">
                        <input type="checkbox" name="is_pyq" value="1" data-pyq-toggle @checked(old('is_pyq', $editingQuestion?->is_pyq ?? false))>
                        <span>Mark this question as PYQ</span>
                    </label>
                    <label class="block text-sm text-slate-200">
                        <span>PYQ Year</span>
                        <input
                            class="admin-input mt-2 w-full"
                            type="number"
                            name="pyq_year"
                            min="1990"
                            max="{{ now()->year + 1 }}"
                            value="{{ old('pyq_year', $editingQuestion?->pyq_year) }}"
                            placeholder="e.g. 2023"
                            data-pyq-year
                        >
                    </label>
                </div>

                <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-white">Question Diagram</p>
                            <p class="mt-1 text-sm text-slate-300">Accepted formats: PNG, JPG, JPEG, GIF, WEBP. Best upload size is <code>1200 x 800 px</code> for landscape diagrams or <code>900 x 1200 px</code> for portrait diagrams, with a minimum readable size around <code>800 x 600 px</code>. Keep labels large, use high contrast, and avoid extra empty margins. Upload file size can be up to 12 MB, and the server converts every diagram to <code>.webp</code>, keeps the long side at or below <code>2000px</code>, and compresses the final file below <code>50 KB</code>.</p>
                        </div>
                        <div class="rounded-2xl border border-emerald-400/20 bg-emerald-500/10 px-4 py-3 text-xs text-emerald-100">
                            Best results: clean high-contrast diagrams with readable labels and minimal empty space.
                        </div>
                    </div>

                    <label class="mt-4 block text-sm text-slate-200">
                        <span>Upload Diagram</span>
                        <input class="admin-input mt-2 w-full" type="file" name="diagram" accept=".png,.jpg,.jpeg,.gif,.webp" data-diagram-input>
                    </label>
                    <p class="mt-2 text-xs text-slate-400" data-diagram-file-meta>No file selected yet.</p>

                    @if ($editingDiagramUrl)
                        <div class="mt-4 rounded-2xl border border-white/8 bg-slate-950/60 p-4">
                            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Current Diagram</p>
                            <img src="{{ $editingDiagramUrl }}" alt="Current question diagram" class="mt-3 max-h-64 rounded-xl border border-white/10 bg-white object-contain p-2">
                            <p class="mt-3 text-xs text-slate-400">
                                Stored as WEBP
                                @if ($editingDiagramWidth > 0 && $editingDiagramHeight > 0)
                                    · {{ $editingDiagramWidth }} x {{ $editingDiagramHeight }} px
                                @endif
                                @if ($editingDiagramSizeBytes > 0)
                                    · {{ number_format($editingDiagramSizeBytes / 1024, 1) }} KB
                                @endif
                            </p>
                        </div>
                    @endif
                </div>

                <label class="block text-sm text-slate-200">
                    <span>Payload JSON</span>
                    <textarea class="admin-input mt-2 w-full font-mono" name="payload" rows="5">{{ old('payload', $editingQuestion?->payload ? json_encode($editingQuestion->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '') }}</textarea>
                </label>

                <label class="inline-flex items-center gap-3 text-sm text-slate-200">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editingQuestion?->is_active ?? true))>
                    <span>Active in the new tree</span>
                </label>

                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="primary-cta">{{ $editingQuestion ? 'Update Question' : 'Create Question' }}</button>
                    @if ($editingQuestion)
                        <a href="{{ route('admin.taxonomy.questions.index', $baseFilterRouteParams) }}" class="secondary-cta">Clear</a>
                    @endif
                </div>
            </form>
        </section>
        @endunless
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

            const diagramInput = document.querySelector('[data-diagram-input]');
            const diagramMeta = document.querySelector('[data-diagram-file-meta]');
            if (diagramInput && diagramMeta) {
                diagramInput.addEventListener('change', () => {
                    const file = diagramInput.files && diagramInput.files[0] ? diagramInput.files[0] : null;
                    if (!file) {
                        diagramMeta.textContent = 'No file selected yet.';

                        return;
                    }

                    const kb = file.size / 1024;
                    const mb = kb / 1024;
                    const sizeText = mb >= 1 ? `${mb.toFixed(2)} MB` : `${kb.toFixed(1)} KB`;
                    diagramMeta.textContent = `Selected: ${file.name} (${sizeText}). It will be converted to .webp and compressed below 50 KB after upload.`;
                });
            }

            const pyqToggle = document.querySelector('[data-pyq-toggle]');
            const pyqYearInput = document.querySelector('[data-pyq-year]');
            const categoryTopicSelect = document.querySelector('[name="taxonomy_category_topic_id"]');
            const optionEPanel = document.querySelector('[data-option-e-panel]');
            const optionECopy = document.querySelector('[data-option-e-copy]');
            const categoryTopicOptionalFifthOptionMap = @json($categoryTopicOptionalFifthOptionMap);
            const defaultOptionEEn = @json(\App\Support\Mocks\MockExamRules::NOT_ATTEMPTED_TEXT_EN);
            const defaultOptionEHi = @json(\App\Support\Mocks\MockExamRules::NOT_ATTEMPTED_TEXT_HI);
            const syncPyqYearState = () => {
                if (!pyqToggle || !pyqYearInput) {
                    return;
                }

                pyqYearInput.disabled = !pyqToggle.checked;
                pyqYearInput.required = pyqToggle.checked;
                if (!pyqToggle.checked) {
                    pyqYearInput.value = '';
                }
            };

            if (pyqToggle && pyqYearInput) {
                syncPyqYearState();
                pyqToggle.addEventListener('change', syncPyqYearState);
            }

            const syncOptionEState = () => {
                if (!categoryTopicSelect || !optionEPanel) {
                    return;
                }

                const selectedCategoryTopicId = categoryTopicSelect.value || '';
                const supportsOptionalFifthOption = Boolean(categoryTopicOptionalFifthOptionMap[selectedCategoryTopicId]);
                const optionEInputs = optionEPanel.querySelectorAll('input, textarea, select');
                const optionEEnInput = optionEPanel.querySelector('[name="option_e_en"]');
                const optionEHiInput = optionEPanel.querySelector('[name="option_e_hi"]');

                if (supportsOptionalFifthOption) {
                    optionEPanel.removeAttribute('hidden');
                } else {
                    optionEPanel.setAttribute('hidden', 'hidden');
                }

                optionEInputs.forEach((input) => {
                    input.disabled = !supportsOptionalFifthOption;
                });

                if (supportsOptionalFifthOption) {
                    if (optionEEnInput) {
                        optionEEnInput.value = defaultOptionEEn;
                    }

                    if (optionEHiInput) {
                        optionEHiInput.value = defaultOptionEHi;
                    }
                }

                if (optionECopy) {
                    optionECopy.textContent = supportsOptionalFifthOption
                        ? 'Selected exam me 5th option enabled hai, isliye Option E fields active hain.'
                        : 'Selected exam me 5th option enabled nahi hai, isliye Option E fields abhi hidden hain.';
                }
            };

            if (categoryTopicSelect && optionEPanel) {
                syncOptionEState();
                categoryTopicSelect.addEventListener('change', syncOptionEState);
            }

            const bulkActionButtons = Array.from(document.querySelectorAll('[data-bulk-delete-button], [data-bulk-restore-button]'));
            const selectedCountBadge = document.querySelector('[data-selected-question-count]');
            const selectAllCheckbox = document.querySelector('[data-question-select-all]');
            const questionCheckboxes = Array.from(document.querySelectorAll('[data-question-select-item]'));
            const syncBulkSelectionState = () => {
                if (bulkActionButtons.length === 0 || !selectedCountBadge) {
                    return;
                }

                const selectedCount = questionCheckboxes.filter((input) => input.checked).length;
                selectedCountBadge.textContent = `${selectedCount} selected`;
                bulkActionButtons.forEach((button) => {
                    button.disabled = selectedCount === 0;
                });

                if (!selectAllCheckbox) {
                    return;
                }

                selectAllCheckbox.checked = questionCheckboxes.length > 0 && selectedCount === questionCheckboxes.length;
                selectAllCheckbox.indeterminate = selectedCount > 0 && selectedCount < questionCheckboxes.length;
            };

            if (selectAllCheckbox) {
                selectAllCheckbox.addEventListener('change', () => {
                    questionCheckboxes.forEach((input) => {
                        input.checked = selectAllCheckbox.checked;
                    });

                    syncBulkSelectionState();
                });
            }

            questionCheckboxes.forEach((input) => {
                input.addEventListener('change', syncBulkSelectionState);
            });

            syncBulkSelectionState();
        })();
    </script>
</x-layouts.admin>
