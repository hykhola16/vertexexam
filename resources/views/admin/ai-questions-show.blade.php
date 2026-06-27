<x-layouts.admin title="AI Job" eyebrow="AI Questions" heading="{{ $job->job_name }}" subheading="Review category allocations, generate the next sequential batch, approve cleaned questions, and send only approved rows into the question bank.">
    @php
        $isPaused = $job->status === 'paused';
    @endphp
    <section class="admin-card">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <p class="text-xs uppercase tracking-[0.2em] text-slate-400">{{ $job->exam?->name ?? 'Exam Missing' }}</p>
                <p class="mt-2 text-sm text-slate-300">Provider: <strong class="text-white">{{ data_get($job->meta, 'active_provider', 'n/a') }}</strong> | Model: <strong class="text-white">{{ data_get($job->meta, 'active_model', 'n/a') }}</strong> | Ground Search: <strong class="text-white">{{ data_get($job->meta, 'ground_search', true) ? 'Yes' : 'No' }}</strong> | Status: <strong class="text-white">{{ str_replace('_', ' ', Str::title($job->status)) }}</strong></p>
            </div>
            <div class="flex flex-wrap gap-3">
                @if ($isPaused)
                    <form method="POST" action="{{ route('admin.ai-questions.resume', $job) }}">
                        @csrf
                        <button class="primary-cta">Resume Job</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.ai-questions.pause', $job) }}">
                        @csrf
                        <button class="secondary-cta">Pause Job</button>
                    </form>
                    <form method="POST" action="{{ route('admin.ai-questions.run-next-batch', $job) }}">
                        @csrf
                        <button class="primary-cta">Run Next Batch</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('admin.ai-questions.import-approved', $job) }}">
                    @csrf
                    <button class="secondary-cta">Send Approved To Bank</button>
                </form>
                <a href="{{ route('admin.ai-questions.export', [$job, 'xlsx']) }}" class="secondary-cta">Export XLSX</a>
                <a href="{{ route('admin.ai-questions.export', [$job, 'json']) }}" class="secondary-cta">Export JSON</a>
                <a href="{{ route('admin.ai-questions.export-review', [$job, 'xlsx']) }}" class="secondary-cta">Review XLSX</a>
                <a href="{{ route('admin.ai-questions.export-review', [$job, 'json']) }}" class="secondary-cta">Review JSON</a>
                <a href="{{ route('admin.ai-questions.create', ['exam_id' => $job->taxonomy_exam_id]) }}" class="secondary-cta">New Job</a>
                <form method="POST" action="{{ route('admin.ai-questions.destroy', $job) }}" onsubmit="return confirm('Delete this AI Questions job and all generated batches, questions, and review data?');">
                    @csrf
                    @method('DELETE')
                    <x-danger-button>Delete Job</x-danger-button>
                </form>
            </div>
        </div>

        <div class="mt-5 grid gap-3 md:grid-cols-5">
            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Target</p>
                <p class="mt-2 text-lg font-semibold text-white">{{ $job->target_total_questions }}</p>
            </div>
            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Generated</p>
                <p class="mt-2 text-lg font-semibold text-white">{{ $job->generated_total_questions }}</p>
            </div>
            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Approved</p>
                <p class="mt-2 text-lg font-semibold text-white">{{ $job->approved_total_questions }}</p>
            </div>
            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Flagged</p>
                <p class="mt-2 text-lg font-semibold text-white">{{ $job->flagged_total_questions }}</p>
            </div>
            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Imported</p>
                <p class="mt-2 text-lg font-semibold text-white">{{ $job->imported_total_questions }}</p>
            </div>
        </div>
    </section>

    <section class="admin-card" style="margin-top:18px;">
        <form method="GET" class="grid gap-4 md:grid-cols-4">
            <label class="admin-filter-field">
                <span>Subject</span>
                <select class="admin-input" name="subject_id">
                    <option value="">All Subjects</option>
                    @foreach ($job->subjects as $jobSubject)
                        <option value="{{ $jobSubject->taxonomy_subject_id }}" @selected(($filters['subject_id'] ?? null) == $jobSubject->taxonomy_subject_id)>{{ $jobSubject->subject?->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="admin-filter-field">
                <span>Category Focus</span>
                <select class="admin-input" name="category_job_id">
                    <option value="">Auto Select</option>
                    @foreach ($job->subjects as $jobSubject)
                        @foreach ($jobSubject->categories as $category)
                            <option value="{{ $category->id }}" @selected(($filters['category_job_id'] ?? null) == $category->id)>{{ $jobSubject->subject?->name }} / {{ $category->masterTopic?->name }} / {{ $category->categoryTopic?->name }}</option>
                        @endforeach
                    @endforeach
                </select>
            </label>
            <label class="admin-filter-field">
                <span>Question Status</span>
                <select class="admin-input" name="question_status">
                    @foreach ($questionStatusOptions as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['question_status'] ?? 'all') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="admin-filter-field">
                <span>Search</span>
                <input class="admin-input" type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Question text or tag">
            </label>
            <div class="flex flex-wrap gap-3 md:col-span-4">
                <button class="primary-cta">Apply</button>
                <a href="{{ route('admin.ai-questions.show', $job) }}" class="secondary-cta">Reset</a>
            </div>
        </form>
    </section>

    <section class="grid gap-5 xl:grid-cols-[1.1fr,0.9fr]" style="margin-top:18px;">
        <div class="space-y-5">
            <section class="admin-card overflow-x-auto">
                <h3 class="text-lg font-semibold text-white">Subject Plan</h3>
                <table class="admin-table mt-4 w-full">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Status</th>
                            <th>Target</th>
                            <th>Generated</th>
                            <th>Approved</th>
                            <th>Imported</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($job->subjects as $jobSubject)
                            <tr>
                                <td>{{ $jobSubject->subject?->name }}</td>
                                <td>{{ str_replace('_', ' ', Str::title($jobSubject->status)) }}</td>
                                <td>{{ $jobSubject->target_questions }}</td>
                                <td>{{ $jobSubject->generated_questions }}</td>
                                <td>{{ $jobSubject->approved_questions }}</td>
                                <td>{{ $jobSubject->imported_questions }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>

            <section class="admin-card overflow-x-auto">
                <h3 class="text-lg font-semibold text-white">Category Allocation</h3>
                <table class="admin-table mt-4 w-full">
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Master Topic</th>
                            <th>Category</th>
                            <th>Allocated</th>
                            <th>Generated</th>
                            <th>Approved</th>
                            <th>Imported</th>
                            <th>Open</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($job->subjects as $jobSubject)
                            @foreach ($jobSubject->categories as $category)
                                <tr>
                                    <td>{{ $jobSubject->subject?->name }}</td>
                                    <td>{{ $category->masterTopic?->name }}</td>
                                    <td>{{ $category->categoryTopic?->name }}</td>
                                    <td>{{ $category->allocated_questions }}</td>
                                    <td>{{ $category->generated_questions }}</td>
                                    <td>{{ $category->approved_questions }}</td>
                                    <td>{{ $category->imported_questions }}</td>
                                    <td>
                                        <a class="secondary-cta" href="{{ route('admin.ai-questions.show', ['aiQuestionJob' => $job, 'category_job_id' => $category->id, 'subject_id' => $jobSubject->taxonomy_subject_id, 'question_status' => $filters['question_status'] ?? 'all', 'search' => $filters['search'] ?? '']) }}">Open</a>
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </section>
        </div>

        <div class="space-y-5">
            @if ($selectedCategory)
                <section class="admin-card">
                    <h3 class="text-lg font-semibold text-white">Category Focus</h3>
                    <p class="mt-2 text-sm text-slate-300">{{ $selectedCategory->jobSubject?->subject?->name }} / {{ $selectedCategory->masterTopic?->name }} / {{ $selectedCategory->categoryTopic?->name }}</p>
                    <p class="mt-2 text-sm text-slate-300">Allocated {{ $selectedCategory->allocated_questions }}, generated {{ $selectedCategory->generated_questions }}, approved {{ $selectedCategory->approved_questions }}, imported {{ $selectedCategory->imported_questions }}.</p>

                    <form method="POST" action="{{ route('admin.ai-questions.categories.approve-ready', [$job, $selectedCategory]) }}" class="mt-4">
                        @csrf
                        <button class="secondary-cta">Approve All Clean Questions In This Category</button>
                    </form>

                    <form method="POST" action="{{ route('admin.ai-questions.categories.update', [$job, $selectedCategory]) }}" class="mt-5 space-y-4">
                        @csrf
                        @method('PUT')
                        <label class="admin-filter-field">
                            <span>Category Rule Text</span>
                            <textarea class="admin-input" name="category_rule_text" rows="5" required>{{ old('category_rule_text', $selectedCategory->category_rule_text) }}</textarea>
                        </label>
                        <button class="primary-cta">Update Category Rule</button>
                    </form>
                </section>

                <section class="admin-card">
                    <h3 class="text-lg font-semibold text-white">Manual JSON Batch</h3>
                    <p class="mt-2 text-sm text-slate-300">NotebookLM ya kisi aur tool se generated JSON yahan paste karke isi category me review queue bana sakte ho.</p>

                    <form method="POST" action="{{ route('admin.ai-questions.categories.manual-batches.store', [$job, $selectedCategory]) }}" class="mt-5 space-y-4">
                        @csrf
                        <label class="admin-filter-field">
                            <span>Questions JSON</span>
                            <textarea class="admin-input" name="json_payload" rows="12" placeholder='{"questions":[{"question_text_en":"","question_text_hi":"","option_a_en":"","option_b_en":"","option_c_en":"","option_d_en":"","option_a_hi":"","option_b_hi":"","option_c_hi":"","option_d_hi":"","correct_option":"A","explanation_en":"","explanation_hi":"","difficulty":"easy","source_name":"AI Generated","tag":"sample"}]}' required>{{ old('json_payload') }}</textarea>
                        </label>
                        <button class="primary-cta">Save Manual Batch</button>
                    </form>
                </section>
            @else
                <section class="admin-card">
                    <p class="text-sm text-slate-300">Kisi category ko open karke uska rule text, manual batch, aur review queue manage kar sakte ho.</p>
                </section>
            @endif

            <section class="admin-card">
                <h3 class="text-lg font-semibold text-white">Recent Batches</h3>
                <div class="mt-4 space-y-3">
                    @forelse ($recentBatches as $batch)
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-300">
                            <p class="font-semibold text-white">Batch #{{ $batch->batch_number }} | {{ $batch->jobSubject?->subject?->name }} / {{ $batch->categoryTopic?->name }}</p>
                            <p class="mt-2">Status: {{ str_replace('_', ' ', Str::title($batch->status)) }} | Requested: {{ $batch->requested_question_count }} | Generated: {{ $batch->generated_question_count }} | Flagged: {{ $batch->flagged_question_count }}</p>
                            @if ($batch->error_message)
                                <p class="mt-2 text-rose-300">{{ $batch->error_message }}</p>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-slate-300">No batches yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </section>

    @if ($selectedCategory && $selectedCategoryQuestions)
        <section class="space-y-5" style="margin-top:18px;">
            @foreach ($selectedCategoryQuestions as $question)
                <article class="admin-card">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Question #{{ $question->id }} | Row {{ $question->row_number }}</p>
                            <p class="mt-2 text-sm text-slate-300">Status: <strong class="text-white">{{ str_replace('_', ' ', Str::title($question->status)) }}</strong> | Difficulty: <strong class="text-white">{{ $question->difficulty ?: 'n/a' }}</strong> | Tag: <strong class="text-white">{{ $question->tag ?: 'n/a' }}</strong></p>
                        </div>
                        <div class="flex flex-wrap gap-3">
                            <form method="POST" action="{{ route('admin.ai-questions.questions.approve', [$job, $question]) }}">
                                @csrf
                                <button class="secondary-cta">Approve</button>
                            </form>
                            <form method="POST" action="{{ route('admin.ai-questions.questions.flag', [$job, $question]) }}">
                                @csrf
                                <input type="hidden" name="review_notes" value="Flagged from review list.">
                                <button class="secondary-cta">Flag</button>
                            </form>
                        </div>
                    </div>

                    @if (($question->validation_flags ?? []) !== [])
                        <div class="mt-4 rounded-2xl border border-amber-400/25 bg-amber-500/10 px-4 py-3 text-sm text-amber-100">
                            {{ collect($question->validation_flags)->implode(' | ') }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('admin.ai-questions.questions.update', [$job, $question]) }}" class="mt-5 space-y-4">
                        @csrf
                        @method('PUT')

                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="admin-filter-field">
                                <span>Question EN</span>
                                <textarea class="admin-input" name="question_text_en" rows="3">{{ $question->question_text_en }}</textarea>
                            </label>
                            <label class="admin-filter-field">
                                <span>Question HI</span>
                                <textarea class="admin-input" name="question_text_hi" rows="3">{{ $question->question_text_hi }}</textarea>
                            </label>
                        </div>

                        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                            <label class="admin-filter-field"><span>Option A EN</span><input class="admin-input" type="text" name="option_a_en" value="{{ $question->option_a_en }}"></label>
                            <label class="admin-filter-field"><span>Option B EN</span><input class="admin-input" type="text" name="option_b_en" value="{{ $question->option_b_en }}"></label>
                            <label class="admin-filter-field"><span>Option C EN</span><input class="admin-input" type="text" name="option_c_en" value="{{ $question->option_c_en }}"></label>
                            <label class="admin-filter-field"><span>Option D EN</span><input class="admin-input" type="text" name="option_d_en" value="{{ $question->option_d_en }}"></label>
                            <label class="admin-filter-field"><span>Option A HI</span><input class="admin-input" type="text" name="option_a_hi" value="{{ $question->option_a_hi }}"></label>
                            <label class="admin-filter-field"><span>Option B HI</span><input class="admin-input" type="text" name="option_b_hi" value="{{ $question->option_b_hi }}"></label>
                            <label class="admin-filter-field"><span>Option C HI</span><input class="admin-input" type="text" name="option_c_hi" value="{{ $question->option_c_hi }}"></label>
                            <label class="admin-filter-field"><span>Option D HI</span><input class="admin-input" type="text" name="option_d_hi" value="{{ $question->option_d_hi }}"></label>
                        </div>

                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="admin-filter-field">
                                <span>Explanation EN</span>
                                <textarea class="admin-input" name="explanation_en" rows="3">{{ $question->explanation_en }}</textarea>
                            </label>
                            <label class="admin-filter-field">
                                <span>Explanation HI</span>
                                <textarea class="admin-input" name="explanation_hi" rows="3">{{ $question->explanation_hi }}</textarea>
                            </label>
                        </div>

                        <div class="grid gap-4 md:grid-cols-4">
                            <label class="admin-filter-field">
                                <span>Correct Option</span>
                                <select class="admin-input" name="correct_option">
                                    @foreach (['A', 'B', 'C', 'D'] as $option)
                                        <option value="{{ $option }}" @selected($question->correct_option === $option)>{{ $option }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="admin-filter-field">
                                <span>Difficulty</span>
                                <select class="admin-input" name="difficulty">
                                    @foreach (['easy', 'medium', 'hard'] as $difficulty)
                                        <option value="{{ $difficulty }}" @selected($question->difficulty === $difficulty)>{{ ucfirst($difficulty) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="admin-filter-field">
                                <span>Source</span>
                                <input class="admin-input" type="text" name="source_name" value="{{ $question->source_name }}">
                            </label>
                            <label class="admin-filter-field">
                                <span>Tag</span>
                                <input class="admin-input" type="text" name="tag" value="{{ $question->tag }}">
                            </label>
                        </div>

                        <label class="admin-filter-field">
                            <span>Review Notes</span>
                            <textarea class="admin-input" name="review_notes" rows="2">{{ $question->review_notes }}</textarea>
                        </label>

                        <button class="primary-cta">Update Question</button>
                    </form>
                </article>
            @endforeach

            {{ $selectedCategoryQuestions->links() }}
        </section>
    @endif
</x-layouts.admin>
