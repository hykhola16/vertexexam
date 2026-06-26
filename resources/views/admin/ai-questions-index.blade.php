<x-layouts.admin title="AI Questions" eyebrow="Admin Workspace" heading="AI Questions" subheading="Plan subject-wise AI jobs, generate in controlled batches, review category output, and push approved questions into the taxonomy bank.">
    <section class="admin-card">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h3 class="text-lg font-semibold text-white">Job Workspace</h3>
                <p class="mt-2 text-sm text-slate-300">Parallel generation intentionally disabled. Each batch runs subject-wise and category-wise in sequence.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('admin.ai-questions.create') }}" class="primary-cta">Create AI Job</a>
                <a href="{{ route('admin.settings.index') }}#ai-questions" class="secondary-cta">AI Question Settings</a>
            </div>
        </div>
    </section>

    <section class="admin-card" style="margin-top:18px;">
        <form method="GET" class="grid gap-4 md:grid-cols-4">
            <label class="admin-filter-field">
                <span>Exam</span>
                <select class="admin-input" name="exam_id">
                    <option value="">All Exams</option>
                    @foreach ($exams as $exam)
                        <option value="{{ $exam->id }}" @selected(($filters['exam_id'] ?? null) == $exam->id)>{{ $exam->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="admin-filter-field">
                <span>Status</span>
                <select class="admin-input" name="status">
                    <option value="">All Statuses</option>
                    @foreach ($statusOptions as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="admin-filter-field md:col-span-2">
                <span>Search</span>
                <input class="admin-input" type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Job name or exam">
            </label>
            <div class="flex flex-wrap gap-3 md:col-span-4">
                <button class="primary-cta">Apply</button>
                <a href="{{ route('admin.ai-questions.index') }}" class="secondary-cta">Reset</a>
            </div>
        </form>
    </section>

    <section class="grid gap-5 xl:grid-cols-2" style="margin-top:18px;">
        @forelse ($jobs as $job)
            <article class="admin-card">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p class="text-xs uppercase tracking-[0.2em] text-slate-400">{{ $job->exam?->name ?? 'Exam Missing' }}</p>
                        <h3 class="mt-2 text-lg font-semibold text-white">{{ $job->job_name }}</h3>
                        <p class="mt-2 text-sm text-slate-300">Status: <strong class="text-white">{{ str_replace('_', ' ', Str::title($job->status)) }}</strong></p>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <a href="{{ route('admin.ai-questions.show', $job) }}" class="primary-cta">Open Job</a>
                    </div>
                </div>

                <div class="mt-5 grid gap-3 md:grid-cols-4">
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
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Imported</p>
                        <p class="mt-2 text-lg font-semibold text-white">{{ $job->imported_total_questions }}</p>
                    </div>
                </div>

                <div class="mt-5 flex flex-wrap gap-5 text-sm text-slate-300">
                    <span>Provider: <strong class="text-white">{{ data_get($job->meta, 'active_provider', 'n/a') }}</strong></span>
                    <span>Model: <strong class="text-white">{{ data_get($job->meta, 'active_model', 'n/a') }}</strong></span>
                    <span>Batch Size: <strong class="text-white">{{ $job->batch_size }}</strong></span>
                    <span>Cooldown: <strong class="text-white">{{ $job->cooldown_seconds }}s</strong></span>
                </div>
            </article>
        @empty
            <div class="admin-card xl:col-span-2">
                <p class="text-sm text-slate-300">No AI question jobs found yet. Create the first one from this workspace.</p>
            </div>
        @endforelse
    </section>

    <div style="margin-top:18px;">
        {{ $jobs->links() }}
    </div>
</x-layouts.admin>
