<x-layouts.admin title="Taxonomy Bulk Questions" eyebrow="Content System" heading="Bulk Question Entry" subheading="Import bilingual questions directly into the live taxonomy tree used by the current admin, mock, and student experience.">
    <div class="grid gap-6 xl:grid-cols-[0.95fr,1.05fr]">
        <section class="admin-card">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold text-white">JSON scheme</p>
                    <p class="mt-1 text-sm text-slate-300">Use this array-of-objects structure. You can leave optional language fields as <code>""</code> or omit them, but every <code>category_slug</code> must already exist in the live taxonomy catalog.</p>
                </div>
                <a href="{{ route('admin.taxonomy.categories.index') }}" class="secondary-cta">Open Categories</a>
            </div>

            <pre class="mt-5 overflow-x-auto rounded-3xl border border-white/10 bg-slate-950/70 p-4 text-xs leading-6 text-slate-200"><code>{{ $schemaTemplate }}</code></pre>

            <div class="mt-5 grid gap-3 md:grid-cols-3">
                @foreach ([
                    'question_uid stays optional for normal imports, but becomes required when PYQ auto mock mode is selected',
                    'correct_option is stored as an uppercase string',
                    'difficulty is stored as lowercase text',
                    'is_active accepts true/false, and also "yes" which auto-converts to true',
                ] as $rule)
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">
                        {{ $rule }}
                    </div>
                @endforeach
            </div>
        </section>

        <section class="admin-card">
            <p class="text-sm font-semibold text-white">Bulk question import</p>
            <p class="mt-1 text-sm text-slate-300">You can paste the existing JSON array here, or upload a <code>.json</code> / <code>.csv</code> file. CSV must use the same field names as the JSON object keys, and every <code>category_slug</code> must already exist in the live taxonomy catalog.</p>

            @if ($errors->any())
                <div class="mt-4 rounded-2xl border border-rose-400/25 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">
                    <p class="font-semibold">Import validation failed.</p>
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
                        <span class="mt-2 block text-sm text-slate-300">JSON sirf live taxonomy question bank me import hoga. Koi mock create nahi hoga.</span>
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
                        <span class="mt-2 block text-sm text-orange-50">Questions apni category me import honge aur isi JSON array order me ek fixed-order PYQ mock bhi ban jayega.</span>
                    </label>
                </div>

                <div id="pyq-config-panel" class="rounded-[28px] border border-orange-400/25 bg-orange-500/10 p-5">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-semibold text-white">PYQ Mock Configuration</p>
                            <p class="mt-1 text-sm text-orange-50">Yeh fields tab use hongi jab PYQ auto mock mode selected ho. JSON ke har row me <code>question_uid</code> filled hona chahiye.</p>
                        </div>
                        <div class="rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3 text-xs text-slate-200">
                            Fixed paper order preserved from the uploaded JSON array.
                        </div>
                    </div>

                    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <label class="block text-sm text-slate-100 md:col-span-2">
                            <span>Mock Title</span>
                            <input class="admin-input mt-2 w-full" type="text" name="mock_title" value="{{ old('mock_title') }}" placeholder="e.g. HSSC Group D 2023 Shift 2">
                        </label>

                        <div class="block text-sm text-slate-100">
                            <span>Mock Type</span>
                            <div class="mt-2 flex min-h-[44px] items-center rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3 text-sm font-semibold text-white">
                                PYQ (Auto)
                            </div>
                        </div>

                        <label class="block text-sm text-slate-100">
                            <span>Time (minutes)</span>
                            <input class="admin-input mt-2 w-full" type="number" min="1" name="duration_minutes" value="{{ old('duration_minutes') }}" placeholder="e.g. 90">
                        </label>

                        <label class="block text-sm text-slate-100">
                            <span>Marks Per Question</span>
                            <input class="admin-input mt-2 w-full" type="number" min="0.01" step="0.01" name="mark_per_question" value="{{ old('mark_per_question') }}" placeholder="e.g. 1">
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
                                placeholder="e.g. 0.25"
                            >
                        </label>

                        <label class="block text-sm text-slate-100">
                            <span>Deduct Per Unattempted</span>
                            <input class="admin-input mt-2 w-full" type="number" min="0" step="0.01" name="unselected_penalty" value="{{ old('unselected_penalty') }}" placeholder="e.g. 1">
                        </label>
                    </div>

                    <label class="mt-4 block text-sm text-slate-100">
                        <span>Comment</span>
                        <textarea class="admin-input mt-2 min-h-[104px] w-full" name="comment" placeholder="Internal note, paper details, shift note, ya review instruction.">{{ old('comment') }}</textarea>
                    </label>
                </div>

                <div class="grid gap-4 2xl:grid-cols-[0.9fr,1.1fr]">
                    <label class="block min-w-0 text-sm text-slate-200">
                        <span>Upload CSV or JSON File</span>
                        <input class="admin-input mt-2 block w-full min-w-0 max-w-full overflow-hidden file:mr-4 file:rounded-2xl file:border-0 file:bg-orange-500 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-orange-400" style="min-width:0;max-width:100%;" type="file" name="payload_file" accept=".csv,.json,.txt,application/json,text/csv">
                        <span class="mt-2 block break-all text-xs leading-6 text-slate-400">CSV header example: <code>question_uid,question_text_en,option_a_en,option_b_en,option_c_en,option_d_en,correct_option,category_slug,difficulty,source,tag,is_active</code></span>
                    </label>

                    <label class="block min-w-0 text-sm text-slate-200">
                        <span>JSON payload</span>
                        <textarea class="admin-input mt-2 block min-h-[420px] w-full min-w-0 max-w-full font-mono text-xs" style="min-width:0;max-width:100%;" name="json_payload" spellcheck="false">{{ old('json_payload', '') }}</textarea>
                        <span class="mt-2 block text-xs text-slate-400">Either paste JSON here, or upload a file above. If both are provided, uploaded file will be used.</span>
                    </label>
                </div>

                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="primary-cta">Import Into Questions</button>
                    <a href="{{ route('admin.taxonomy.questions.index') }}" class="secondary-cta">Open Question List</a>
                </div>
            </form>
        </section>
    </div>

    <section class="admin-card mt-6">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-white">Recent question entries</p>
                <p class="mt-1 text-sm text-slate-300">Latest questions stored through the live taxonomy question table.</p>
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
                            <td colspan="5" class="px-4 py-6 text-center text-slate-300">No bulk questions imported yet.</td>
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
                negativeInput.toggleAttribute('disabled', !enabled || !negativeCheckbox?.checked);
            };

            radios.forEach((input) => input.addEventListener('change', syncPanel));
            negativeCheckbox?.addEventListener('change', syncPanel);
            syncPanel();
        })();
    </script>
</x-layouts.admin>
