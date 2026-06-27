<x-layouts.admin title="Create AI Job" eyebrow="AI Questions" heading="Create AI Job" subheading="Choose an exam, add subject rule books, and let the system split targets evenly across that subject's active categories.">
    <section class="admin-card">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h3 class="text-lg font-semibold text-white">Step 1: Select Exam</h3>
                <p class="mt-2 text-sm text-slate-300">Exam select hote hi uske active subjects niche aa jayenge. Har enabled subject ke liye target aur rule text dena hoga.</p>
            </div>
            <a href="{{ route('admin.ai-questions.index') }}" class="secondary-cta">Back to Jobs</a>
        </div>

        <form method="GET" class="mt-5 grid gap-4 md:grid-cols-[1fr,auto]">
            <label class="admin-filter-field">
                <span>Exam</span>
                <select class="admin-input" name="exam_id" required>
                    <option value="">Select exam</option>
                    @foreach ($exams as $exam)
                        <option value="{{ $exam->id }}" @selected(($selectedExam?->id ?? null) === $exam->id)>{{ $exam->name }}</option>
                    @endforeach
                </select>
            </label>
            <div class="flex items-end">
                <button class="primary-cta">Load Subjects</button>
            </div>
        </form>
    </section>

    @if ($selectedExam)
        <section class="admin-card" style="margin-top:18px;">
            <div class="grid gap-4 md:grid-cols-4">
                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Active Provider</p>
                    <p class="mt-2 text-lg font-semibold text-white">{{ strtoupper($aiQuestionSettings['active_provider'] ?? 'gemini') }}</p>
                </div>
                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Model</p>
                    <p class="mt-2 text-lg font-semibold text-white">{{ ($aiQuestionSettings['active_provider'] ?? 'gemini') === 'openai' ? ($aiQuestionSettings['openai_model'] ?? 'n/a') : ($aiQuestionSettings['gemini_model'] ?? 'n/a') }}</p>
                </div>
                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Prompt Version</p>
                    <p class="mt-2 text-lg font-semibold text-white">{{ $aiQuestionSettings['prompt_version'] ?? 'v1' }}</p>
                </div>
                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Options Rule</p>
                    <p class="mt-2 text-sm text-slate-200">4 options generate honge. Optional 5th option bank-import layer handle karegi.</p>
                </div>
            </div>
        </section>

        <section class="admin-card" style="margin-top:18px;">
            <form method="POST" action="{{ route('admin.ai-questions.store') }}" class="space-y-5">
                @csrf
                <input type="hidden" name="taxonomy_exam_id" value="{{ $selectedExam->id }}">

                @if ($errors->any())
                    <div class="bulk-entry-alert bulk-entry-alert--danger">
                        <p class="bulk-entry-alert__title">AI job create nahi ho payi.</p>
                        <ul class="bulk-entry-alert__list">
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                    <label class="admin-filter-field xl:col-span-2">
                        <span>Job Name</span>
                        <input class="admin-input" type="text" name="job_name" value="{{ old('job_name', $selectedExam->name.' AI Job') }}" required>
                        @error('job_name')
                            <span class="text-xs font-semibold text-rose-300">{{ $message }}</span>
                        @enderror
                    </label>
                    <label class="admin-filter-field">
                        <span>Language Mode</span>
                        <select class="admin-input" name="language_mode">
                            <option value="bilingual" @selected(old('language_mode', 'bilingual') === 'bilingual')>Bilingual</option>
                            <option value="english" @selected(old('language_mode') === 'english')>English</option>
                            <option value="hindi" @selected(old('language_mode') === 'hindi')>Hindi</option>
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Ground Search</span>
                        <select class="admin-input" name="ground_search">
                            <option value="1" @selected(old('ground_search', '1') === '1')>Yes</option>
                            <option value="0" @selected(old('ground_search') === '0')>No</option>
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Explanation</span>
                        <select class="admin-input" name="explanation_mode">
                            <option value="required" @selected(old('explanation_mode', 'required') === 'required')>Required</option>
                            <option value="optional" @selected(old('explanation_mode') === 'optional')>Optional</option>
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Options Count</span>
                        <input class="admin-input" type="number" name="options_count" value="4" readonly>
                    </label>
                </div>

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <label class="admin-filter-field">
                        <span>Batch Size</span>
                        <input class="admin-input" type="number" min="1" max="20" name="batch_size" value="{{ old('batch_size', 20) }}" required>
                    </label>
                    <label class="admin-filter-field">
                        <span>Cooldown Seconds</span>
                        <input class="admin-input" type="number" min="0" max="600" name="cooldown_seconds" value="{{ old('cooldown_seconds', 30) }}" required>
                    </label>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-300 xl:col-span-2">
                        Planning rule: enabled subject ka target uske active categories me evenly split hoga. Example: 1000 target and 50 active categories = 20 per category.
                    </div>
                </div>

                <div class="overflow-x-auto rounded-2xl border border-white/8">
                    <table class="admin-table w-full">
                        <thead>
                            <tr>
                                <th>Enable</th>
                                <th>Subject</th>
                                <th>Target Questions</th>
                                <th>Rule Text</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($selectedExam->subjects as $subject)
                                <tr>
                                    <td>
                                        <input type="hidden" name="subject_plans[{{ $subject->id }}][taxonomy_subject_id]" value="{{ $subject->id }}">
                                        <input type="checkbox" name="subject_plans[{{ $subject->id }}][enabled]" value="1" @checked(old('subject_plans.'.$subject->id.'.enabled'))>
                                    </td>
                                    <td>
                                        <div class="font-semibold text-white">{{ $subject->name }}</div>
                                        <div class="text-xs text-slate-400">{{ $subject->slug }}</div>
                                    </td>
                                    <td>
                                        <input class="admin-input" type="number" min="1" name="subject_plans[{{ $subject->id }}][target_questions]" value="{{ old('subject_plans.'.$subject->id.'.target_questions') }}" placeholder="1000">
                                        @error('subject_plans.'.$subject->id.'.target_questions')
                                            <p class="mt-2 text-xs font-semibold text-rose-300">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td>
                                        <textarea class="admin-input" name="subject_plans[{{ $subject->id }}][rule_text]" rows="4" placeholder="Paste subject rule book, category hints, difficulty notes, and exam-specific constraints.">{{ old('subject_plans.'.$subject->id.'.rule_text') }}</textarea>
                                        @error('subject_plans.'.$subject->id.'.rule_text')
                                            <p class="mt-2 text-xs font-semibold text-rose-300">{{ $message }}</p>
                                        @enderror
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-wrap gap-3">
                    <button class="primary-cta">Create AI Job</button>
                    <a href="{{ route('admin.settings.index') }}#ai-questions" class="secondary-cta">Open Settings</a>
                </div>
            </form>
        </section>
    @endif
</x-layouts.admin>
