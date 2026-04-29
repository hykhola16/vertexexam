<x-layouts.admin title="Taxonomy V2 Bulk Questions" eyebrow="Parallel Workspace" heading="V2 Bulk Question Entry" subheading="Import bilingual questions into the separate taxonomy tree only. Existing live mock, mentor, and student logic stays untouched for now.">
    <div class="grid gap-6 xl:grid-cols-[0.95fr,1.05fr]">
        <section class="admin-card">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold text-white">JSON scheme</p>
                    <p class="mt-1 text-sm text-slate-300">Use this array-of-objects structure. You can leave optional language fields as <code>""</code> or omit them, but every <code>category_slug</code> must already exist in Taxonomy V2.</p>
                </div>
                <a href="{{ route('admin.taxonomy.categories.index') }}" class="secondary-cta">Open V2 Categories</a>
            </div>

            <pre class="mt-5 overflow-x-auto rounded-3xl border border-white/10 bg-slate-950/70 p-4 text-xs leading-6 text-slate-200"><code>{{ $schemaTemplate }}</code></pre>

            <div class="mt-5 grid gap-3 md:grid-cols-3">
                @foreach ([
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
            <p class="text-sm font-semibold text-white">Bulk question JSON</p>
            <p class="mt-1 text-sm text-slate-300">This importer resolves each entry through <code>category_slug</code> and validates only the JSON format and required types. If even one slug is missing, the whole batch is rejected and nothing is imported.</p>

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

            <form method="POST" action="{{ route('admin.taxonomy.questions.bulk.store') }}" class="mt-5 space-y-4">
                @csrf

                <label class="block text-sm text-slate-200">
                    <span>JSON payload</span>
                    <textarea class="admin-input mt-2 min-h-[420px] w-full font-mono text-xs" name="json_payload" spellcheck="false" required>{{ old('json_payload', $schemaTemplate) }}</textarea>
                </label>

                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="primary-cta">Import Into V2 Questions</button>
                    <a href="{{ route('admin.taxonomy.questions.index') }}" class="secondary-cta">Open V2 Question List</a>
                </div>
            </form>
        </section>
    </div>

    <section class="admin-card mt-6">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-white">Recent V2 question entries</p>
                <p class="mt-1 text-sm text-slate-300">Latest questions stored through the separate taxonomy-v2 question table.</p>
            </div>
            <a href="{{ route('admin.taxonomy.questions.index') }}" class="secondary-cta">Manage All V2 Questions</a>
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
                            <td colspan="5" class="px-4 py-6 text-center text-slate-300">No V2 bulk questions imported yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.admin>
