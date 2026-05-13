<x-layouts.admin title="Taxonomy Bulk Questions" eyebrow="Content System" heading="Bulk Question Entry" subheading="Upload exam-wise JSON or CSV, preview every row, fix exact errors, and import only valid taxonomy questions.">
    <div class="grid gap-6 xl:grid-cols-[0.95fr,1.05fr]">
        <section class="admin-card">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold text-white">JSON scheme</p>
                    <p class="mt-1 text-sm text-slate-300">Upload questions exam-wise so taxonomy can be matched or auto-created from exam, subject, master topic, and category topic. Optional slug fields can be added when you want exact slug control.</p>
                </div>
                <a href="{{ route('admin.taxonomy.categories.index') }}" class="secondary-cta">Open Categories</a>
            </div>

            <pre class="mt-5 overflow-x-auto rounded-3xl border border-white/10 bg-slate-950/70 p-4 text-xs leading-6 text-slate-200"><code>{{ $schemaTemplate }}</code></pre>

            <div class="mt-5 rounded-3xl border border-white/10 bg-white/5 p-4">
                <p class="text-sm font-semibold text-white">CSV header</p>
                <p class="mt-1 text-xs leading-6 text-slate-300">{{ $csvTemplateHeader }}</p>
            </div>

            <div class="mt-5 grid gap-3 md:grid-cols-2">
                @foreach ([
                    'English subject: only English fields allowed. Hindi fields must stay blank.',
                    'Hindi subject: only Hindi fields allowed. English fields must stay blank.',
                    'All other subjects: English and Hindi question, options, and explanation are all required.',
                    'question_uid best format: EXAM-SUBJECT-TOPIC-001. Example: SSC-CGL-GS-CELL-001 or HSSC-GD-HIST-045.',
                    'If exam or topic path does not exist, the importer will create it during final import.',
                    'Same question is skipped automatically if question_uid already exists or the same question text is already stored.',
                    'Preview shows exact row errors so only clean rows are imported.',
                ] as $rule)
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">
                        {{ $rule }}
                    </div>
                @endforeach
            </div>
        </section>

        <section class="admin-card">
            <p class="text-sm font-semibold text-white">Upload for preview</p>
            <p class="mt-1 text-sm text-slate-300">The file is not imported immediately. First a row-by-row preview is generated, then you can edit, delete, and finally import only valid rows.</p>

            @if ($errors->any())
                <div class="mt-4 rounded-2xl border border-rose-400/25 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">
                    <p class="font-semibold">Upload validation failed.</p>
                    <ul class="mt-2 space-y-1">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.taxonomy.questions.bulk.store') }}" enctype="multipart/form-data" class="mt-5 space-y-4">
                @csrf

                <div class="grid gap-4 md:grid-cols-2">
                    <label class="rounded-2xl border border-white/10 bg-white/5 p-4 text-sm text-slate-200">
                        <span class="flex items-center gap-3">
                            <input
                                type="radio"
                                name="import_mode"
                                value="questions_only"
                                class="h-4 w-4 border-white/20 bg-slate-950 text-orange-400"
                                @checked(old('import_mode', 'questions_only') === 'questions_only')
                            >
                            <span class="font-semibold text-white">Questions Only</span>
                        </span>
                        <span class="mt-2 block text-sm text-slate-300">Preview and import questions into the taxonomy bank only.</span>
                    </label>

                    <label class="rounded-2xl border border-orange-400/25 bg-orange-500/10 p-4 text-sm text-slate-100">
                        <span class="flex items-center gap-3">
                            <input
                                type="radio"
                                name="import_mode"
                                value="pyq_with_mock"
                                class="h-4 w-4 border-white/20 bg-slate-950 text-orange-400"
                                @checked(old('import_mode') === 'pyq_with_mock')
                            >
                            <span class="font-semibold text-white">PYQ Import + Auto Mock</span>
                        </span>
                        <span class="mt-2 block text-sm text-orange-50">After successful import, a fixed-order PYQ mock is also created from the valid rows.</span>
                    </label>
                </div>

                <div id="pyq-config-panel" class="rounded-[28px] border border-orange-400/25 bg-orange-500/10 p-5">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-semibold text-white">PYQ Mock Configuration</p>
                            <p class="mt-1 text-sm text-orange-50">Every valid row needs a unique <code>question_uid</code>, and all valid rows must belong to one exam only.</p>
                        </div>
                        <div class="rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3 text-xs text-slate-200">
                            Preview validates the mock rules before import is allowed.
                        </div>
                    </div>

                    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <label class="block text-sm text-slate-100 md:col-span-2">
                            <span>Mock Title</span>
                            <input class="admin-input mt-2 w-full" type="text" name="mock_title" value="{{ old('mock_title') }}" placeholder="e.g. SSC CGL 2025 Tier 1 Shift 2">
                        </label>

                        <label class="block text-sm text-slate-100">
                            <span>Time (minutes)</span>
                            <input class="admin-input mt-2 w-full" type="number" min="1" name="duration_minutes" value="{{ old('duration_minutes') }}" placeholder="e.g. 60">
                        </label>

                        <label class="block text-sm text-slate-100">
                            <span>Marks Per Question</span>
                            <input class="admin-input mt-2 w-full" type="number" min="0.01" step="0.01" name="mark_per_question" value="{{ old('mark_per_question') }}" placeholder="e.g. 2">
                        </label>
                    </div>

                    <div class="mt-4 grid gap-4 lg:grid-cols-[0.95fr,0.95fr,1.1fr]">
                        <div class="block text-sm text-slate-100">
                            <span>Negative Marking</span>
                            <label class="mt-2 flex min-h-[44px] items-center gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                                <input
                                    id="negative-mark-enabled"
                                    name="negative_mark_enabled"
                                    value="1"
                                    type="checkbox"
                                    class="h-4 w-4 border-white/20 bg-slate-950 text-orange-400"
                                    @checked(old('negative_mark_enabled'))
                                >
                                <span class="text-sm text-slate-100">Deduct marks for wrong answers</span>
                            </label>
                        </div>

                        <label class="block text-sm text-slate-100">
                            <span>Deduct Per Wrong</span>
                            <input
                                id="negative-mark-input"
                                class="admin-input mt-2 w-full"
                                type="number"
                                min="0"
                                step="0.01"
                                name="negative_mark"
                                value="{{ old('negative_mark') }}"
                                placeholder="e.g. 0.50"
                            >
                        </label>

                        <label class="block text-sm text-slate-100">
                            <span>Deduct Per Unattempted</span>
                            <input class="admin-input mt-2 w-full" type="number" min="0" step="0.01" name="unselected_penalty" value="{{ old('unselected_penalty') }}" placeholder="e.g. 0">
                        </label>
                    </div>

                    <label class="mt-4 block text-sm text-slate-100">
                        <span>Comment</span>
                        <textarea class="admin-input mt-2 min-h-[104px] w-full" name="comment" placeholder="Internal note or paper reference">{{ old('comment') }}</textarea>
                    </label>
                </div>

                <div class="grid gap-4 2xl:grid-cols-[0.9fr,1.1fr]">
                    <label class="block min-w-0 text-sm text-slate-200">
                        <span>Upload CSV or JSON File</span>
                        <input class="admin-input mt-2 block w-full min-w-0 max-w-full overflow-hidden file:mr-4 file:rounded-2xl file:border-0 file:bg-orange-500 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-orange-400" style="min-width:0;max-width:100%;" type="file" name="payload_file" accept=".csv,.json,.txt,application/json,text/csv">
                        <span class="mt-2 block break-all text-xs leading-6 text-slate-400">CSV must use the exact headers shown on the left. If both file and JSON are provided, the file is used first.</span>
                    </label>

                    <label class="block min-w-0 text-sm text-slate-200">
                        <span>JSON payload</span>
                        <textarea class="admin-input mt-2 block min-h-[420px] w-full min-w-0 max-w-full font-mono text-xs" style="min-width:0;max-width:100%;" name="json_payload" spellcheck="false">{{ old('json_payload', '') }}</textarea>
                        <span class="mt-2 block text-xs text-slate-400">Paste a JSON array of question objects when you are not uploading a file. Keep <code>question_uid</code> stable when the source question already has a code; for normal question uploads it can stay blank, but for PYQ uploads you should fill it.</span>
                    </label>
                </div>

                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="primary-cta">Generate Preview</button>
                    <a href="{{ route('admin.taxonomy.questions.index') }}" class="secondary-cta">Open Question List</a>
                </div>
            </form>
        </section>
    </div>

    @if ($previewBatch)
        <section class="admin-card mt-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <p class="text-sm font-semibold text-white">Preview summary</p>
                    <p class="mt-1 text-sm text-slate-300">Review exact counts before import. Rows with errors or duplicates stay out of the final import.</p>
                </div>

                <div class="flex flex-wrap gap-3">
                    <form method="POST" action="{{ route('admin.taxonomy.questions.bulk.commit') }}">
                        @csrf
                        <button type="submit" class="primary-cta" @disabled(!($previewBatch['can_commit'] ?? false))>
                            Import Valid Rows
                        </button>
                    </form>
                </div>
            </div>

            <div class="mt-5 grid gap-3 md:grid-cols-4">
                @foreach ([
                    ['label' => 'Total', 'value' => data_get($previewBatch, 'summary.total', 0), 'tone' => 'text-white'],
                    ['label' => 'Correct / Ready', 'value' => data_get($previewBatch, 'summary.ready', 0), 'tone' => 'text-emerald-200'],
                    ['label' => 'Skipped / Duplicate', 'value' => data_get($previewBatch, 'summary.duplicates', 0), 'tone' => 'text-amber-200'],
                    ['label' => 'Errors', 'value' => data_get($previewBatch, 'summary.errors', 0), 'tone' => 'text-rose-200'],
                ] as $stat)
                    <div class="rounded-3xl border border-white/10 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">{{ $stat['label'] }}</p>
                        <p class="mt-2 text-2xl font-semibold {{ $stat['tone'] }}">{{ $stat['value'] }}</p>
                    </div>
                @endforeach
            </div>

            @if (! empty($previewBatch['global_errors']))
                <div class="mt-5 rounded-2xl border border-rose-400/25 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">
                    <p class="font-semibold">Import is blocked until these batch-level issues are fixed.</p>
                    <ul class="mt-2 space-y-1">
                        @foreach ($previewBatch['global_errors'] as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="mt-6 space-y-4">
                @foreach (($previewBatch['rows'] ?? []) as $rowIndex => $row)
                    @php
                        $form = $row['form'] ?? [];
                        $status = $row['status'] ?? 'error';
                        $statusClasses = match ($status) {
                            'ready' => 'border-emerald-400/25 bg-emerald-500/10 text-emerald-100',
                            'duplicate' => 'border-amber-400/25 bg-amber-500/10 text-amber-100',
                            default => 'border-rose-400/25 bg-rose-500/10 text-rose-100',
                        };
                    @endphp

                    <div class="rounded-[28px] border border-white/10 bg-slate-950/40 p-5">
                        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                            <div>
                                <div class="flex flex-wrap items-center gap-3">
                                    <span class="rounded-full border border-white/10 bg-white/5 px-3 py-1 text-xs font-semibold text-slate-200">Question {{ $row['row_number'] }}</span>
                                    <span class="rounded-full border px-3 py-1 text-xs font-semibold {{ $statusClasses }}">{{ ucfirst($status) }}</span>
                                    <span class="rounded-full border border-white/10 bg-white/5 px-3 py-1 text-xs font-semibold text-slate-200">{{ $row['language_label'] ?? 'Language rule' }}</span>
                                </div>
                                <p class="mt-3 text-base font-semibold text-white">{{ $row['display_question'] ?? 'Untitled question' }}</p>
                                <p class="mt-2 text-sm text-slate-300">
                                    {{ data_get($row, 'taxonomy_path.exam', '-') }}
                                    /
                                    {{ data_get($row, 'taxonomy_path.subject', '-') }}
                                    /
                                    {{ data_get($row, 'taxonomy_path.master_topic', '-') }}
                                    /
                                    {{ data_get($row, 'taxonomy_path.category_topic', '-') }}
                                </p>
                            </div>

                            <form method="POST" action="{{ route('admin.taxonomy.questions.bulk.preview.destroy', $rowIndex) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="secondary-cta">Delete Row</button>
                            </form>
                        </div>

                        <div class="mt-4 flex flex-wrap gap-2">
                            @foreach ([
                                'exam' => 'New exam',
                                'subject' => 'New subject',
                                'master_topic' => 'New master topic',
                                'category_topic' => 'New category',
                            ] as $flag => $label)
                                @if (data_get($row, "will_create.$flag"))
                                    <span class="rounded-full border border-cyan-400/25 bg-cyan-500/10 px-3 py-1 text-xs font-semibold text-cyan-100">{{ $label }}</span>
                                @endif
                            @endforeach

                            @if (filled($row['duplicate_reason'] ?? null))
                                <span class="rounded-full border border-amber-400/25 bg-amber-500/10 px-3 py-1 text-xs font-semibold text-amber-100">{{ $row['duplicate_reason'] }}</span>
                            @endif
                        </div>

                        @if (! empty($row['errors']))
                            <div class="mt-4 rounded-2xl border border-rose-400/25 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">
                                <p class="font-semibold">Exact row errors</p>
                                <ul class="mt-2 space-y-1">
                                    @foreach ($row['errors'] as $message)
                                        <li>{{ $message }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <details class="mt-4 rounded-3xl border border-white/10 bg-white/5 p-4">
                            <summary class="cursor-pointer text-sm font-semibold text-white">Edit this preview row</summary>

                            <form method="POST" action="{{ route('admin.taxonomy.questions.bulk.preview.update', $rowIndex) }}" class="mt-4 space-y-4">
                                @csrf
                                @method('PUT')

                                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                                    <label class="block text-sm text-slate-200">
                                        <span>Question UID</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="question_uid" value="{{ $form['question_uid'] ?? '' }}">
                                    </label>
                                    <label class="block text-sm text-slate-200">
                                        <span>Exam</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="exam" value="{{ $form['exam'] ?? '' }}">
                                    </label>
                                    <label class="block text-sm text-slate-200">
                                        <span>Subject</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="subject" value="{{ $form['subject'] ?? '' }}">
                                    </label>
                                    <label class="block text-sm text-slate-200">
                                        <span>Master Topic</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="master_topic" value="{{ $form['master_topic'] ?? '' }}">
                                    </label>
                                </div>

                                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                                    <label class="block text-sm text-slate-200">
                                        <span>Category Topic</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="category_topic" value="{{ $form['category_topic'] ?? '' }}">
                                    </label>
                                    <label class="block text-sm text-slate-200">
                                        <span>Exam Slug</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="exam_slug" value="{{ $form['exam_slug'] ?? '' }}">
                                    </label>
                                    <label class="block text-sm text-slate-200">
                                        <span>Subject Slug</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="subject_slug" value="{{ $form['subject_slug'] ?? '' }}">
                                    </label>
                                    <label class="block text-sm text-slate-200">
                                        <span>Master Topic Slug</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="master_topic_slug" value="{{ $form['master_topic_slug'] ?? '' }}">
                                    </label>
                                </div>

                                <div class="grid gap-4 md:grid-cols-2">
                                    <label class="block text-sm text-slate-200">
                                        <span>Category Slug</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="category_slug" value="{{ $form['category_slug'] ?? '' }}">
                                    </label>
                                    <label class="block text-sm text-slate-200">
                                        <span>Correct Option</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="correct_option" value="{{ $form['correct_option'] ?? '' }}">
                                    </label>
                                </div>

                                <div class="grid gap-4 md:grid-cols-2">
                                    <label class="block text-sm text-slate-200">
                                        <span>Question English</span>
                                        <textarea class="admin-input mt-2 min-h-[96px] w-full" name="question_text_en">{{ $form['question_text_en'] ?? '' }}</textarea>
                                    </label>
                                    <label class="block text-sm text-slate-200">
                                        <span>Question Hindi</span>
                                        <textarea class="admin-input mt-2 min-h-[96px] w-full" name="question_text_hi">{{ $form['question_text_hi'] ?? '' }}</textarea>
                                    </label>
                                </div>

                                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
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
                                            <input class="admin-input mt-2 w-full" type="text" name="{{ $field }}" value="{{ $form[$field] ?? '' }}">
                                        </label>
                                    @endforeach
                                </div>

                                <div class="grid gap-4 md:grid-cols-2">
                                    <label class="block text-sm text-slate-200">
                                        <span>Explanation English</span>
                                        <textarea class="admin-input mt-2 min-h-[96px] w-full" name="explanation_en">{{ $form['explanation_en'] ?? '' }}</textarea>
                                    </label>
                                    <label class="block text-sm text-slate-200">
                                        <span>Explanation Hindi</span>
                                        <textarea class="admin-input mt-2 min-h-[96px] w-full" name="explanation_hi">{{ $form['explanation_hi'] ?? '' }}</textarea>
                                    </label>
                                </div>

                                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                                    <label class="block text-sm text-slate-200">
                                        <span>Difficulty</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="difficulty" value="{{ $form['difficulty'] ?? '' }}">
                                    </label>
                                    <label class="block text-sm text-slate-200">
                                        <span>Source</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="source" value="{{ $form['source'] ?? '' }}">
                                    </label>
                                    <label class="block text-sm text-slate-200">
                                        <span>Tag</span>
                                        <input class="admin-input mt-2 w-full" type="text" name="tag" value="{{ $form['tag'] ?? '' }}">
                                    </label>
                                    <label class="block text-sm text-slate-200">
                                        <span>Is Active</span>
                                        <select class="admin-input mt-2 w-full" name="is_active">
                                            <option value="true" @selected(($form['is_active'] ?? 'true') === 'true')>true</option>
                                            <option value="false" @selected(($form['is_active'] ?? 'true') === 'false')>false</option>
                                        </select>
                                    </label>
                                </div>

                                <div class="flex flex-wrap gap-3">
                                    <button type="submit" class="primary-cta">Update Preview Row</button>
                                </div>
                            </form>
                        </details>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <section class="admin-card mt-6">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-white">Recent question entries</p>
                <p class="mt-1 text-sm text-slate-300">Latest questions stored through the taxonomy question table.</p>
            </div>
            <a href="{{ route('admin.taxonomy.questions.index') }}" class="secondary-cta">Manage All Questions</a>
        </div>

        <div class="mt-5 overflow-x-auto">
            <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                <thead>
                    <tr class="text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                        <th class="px-4 py-3">ID</th>
                        <th class="px-4 py-3">Subject</th>
                        <th class="px-4 py-3">Master Topic</th>
                        <th class="px-4 py-3">Category</th>
                        <th class="px-4 py-3">Question</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @forelse ($recentQuestions as $question)
                        <tr>
                            <td class="px-4 py-3 font-mono text-xs text-orange-200">{{ $question->id }}</td>
                            <td class="px-4 py-3">{{ $question->categoryTopic?->masterTopic?->subject?->name }}</td>
                            <td class="px-4 py-3">{{ $question->categoryTopic?->masterTopic?->name }}</td>
                            <td class="px-4 py-3">{{ $question->categoryTopic?->name }}</td>
                            <td class="px-4 py-3">{{ \Illuminate\Support\Str::limit($question->question_text, 110) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-slate-300">No taxonomy questions imported yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <script>
        (() => {
            const panel = document.getElementById('pyq-config-panel');
            const radios = Array.from(document.querySelectorAll('input[name="import_mode"]'));
            const negativeCheckbox = document.getElementById('negative-mark-enabled');
            const negativeInput = document.getElementById('negative-mark-input');

            if (!panel || radios.length === 0) {
                return;
            }

            const syncPanel = () => {
                const mode = radios.find((input) => input.checked)?.value || 'questions_only';
                const enabled = mode === 'pyq_with_mock';

                panel.classList.toggle('hidden', !enabled);

                if (negativeInput) {
                    negativeInput.toggleAttribute('disabled', !enabled || !negativeCheckbox?.checked);
                }
            };

            radios.forEach((input) => input.addEventListener('change', syncPanel));
            negativeCheckbox?.addEventListener('change', syncPanel);
            syncPanel();
        })();
    </script>
</x-layouts.admin>
