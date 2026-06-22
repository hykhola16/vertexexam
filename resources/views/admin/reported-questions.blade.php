<x-layouts.admin
    title="Reported Questions"
    eyebrow="Assessment System"
    heading="Reported Questions"
    subheading="Review question issues raised by students from submitted solution screens across web and mobile."
>
    <div class="space-y-6">
        <section class="grid gap-4 md:grid-cols-3">
            <div class="admin-card">
                <p class="text-xs font-semibold uppercase tracking-[0.24em] text-rose-300/75">Open Questions</p>
                <p class="mt-2 text-3xl font-semibold text-white">{{ $stats['open_questions'] }}</p>
                <p class="mt-2 text-sm text-slate-300">Unique questions still waiting for admin review.</p>
            </div>
            <div class="admin-card">
                <p class="text-xs font-semibold uppercase tracking-[0.24em] text-amber-300/75">Open Reports</p>
                <p class="mt-2 text-3xl font-semibold text-white">{{ $stats['open_reports'] }}</p>
                <p class="mt-2 text-sm text-slate-300">Total submitted reports currently open in the inbox.</p>
            </div>
            <div class="admin-card">
                <p class="text-xs font-semibold uppercase tracking-[0.24em] text-sky-300/75">Students Reported</p>
                <p class="mt-2 text-3xl font-semibold text-white">{{ $stats['reported_students'] }}</p>
                <p class="mt-2 text-sm text-slate-300">Distinct students who have reported at least one question.</p>
            </div>
        </section>

        <section class="admin-card">
            <form method="GET" action="{{ route('admin.reported-questions.index') }}" class="grid gap-4 md:grid-cols-[0.9fr,0.9fr,1.4fr,auto]">
                <label class="block text-sm text-slate-200">
                    <span>Status</span>
                    <select class="admin-input mt-2 w-full" name="status">
                        @foreach (['open' => 'Open', 'reviewed' => 'Reviewed', 'all' => 'All'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? 'open') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm text-slate-200">
                    <span>Issue Type</span>
                    <select class="admin-input mt-2 w-full" name="issue_type">
                        <option value="all" @selected(($filters['issue_type'] ?? 'all') === 'all')>All issue types</option>
                        @foreach ($issueOptions as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['issue_type'] ?? 'all') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm text-slate-200">
                    <span>Search</span>
                    <input
                        class="admin-input mt-2 w-full"
                        type="text"
                        name="search"
                        value="{{ $filters['search'] ?? '' }}"
                        placeholder="Question ID, UID, text, student, topic"
                    >
                </label>
                <div class="flex items-end gap-3">
                    <button type="submit" class="primary-cta">Apply</button>
                    <a href="{{ route('admin.reported-questions.index') }}" class="secondary-cta">Reset</a>
                </div>
            </form>

            <div class="mt-4 text-sm text-slate-300">
                Showing {{ $groupedReports->firstItem() ?? 0 }}-{{ $groupedReports->lastItem() ?? 0 }} of {{ $groupedReports->total() }} grouped reported questions.
            </div>
        </section>

        @forelse ($reportGroups as $group)
            @php
                $question = $group['question'];
                $latestReport = $group['latest_report'];
                $snapshot = (array) ($latestReport?->question_snapshot ?? []);
                $questionText = trim((string) (data_get($snapshot, 'question_text_en') ?: data_get($snapshot, 'question_text') ?: $question?->question_text));
                $questionTextHindi = trim((string) data_get($snapshot, 'question_text_hi', ''));
                $options = collect(data_get($snapshot, 'options', []))->filter(fn ($option) => filled(data_get($option, 'option_text')) || filled(data_get($option, 'option_text_en')) || filled(data_get($option, 'option_text_hi')));
                $diagramUrl = trim((string) data_get($snapshot, 'diagram.url', ''));
                $openCount = $group['reports']->where('status', \App\Models\TaxonomyQuestionReport::STATUS_OPEN)->count();
                $editHref = $question
                    ? route('admin.taxonomy.questions.index', ['search' => $question->question_uid ?: $question->id, 'edit' => $question->id])
                    : null;
            @endphp

            <section class="admin-card space-y-5">
                <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full border border-rose-400/25 bg-rose-500/10 px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em] text-rose-100">
                                {{ $group['student_count'] }} student{{ $group['student_count'] === 1 ? '' : 's' }} reported
                            </span>
                            <span class="rounded-full border border-white/10 bg-white/5 px-3 py-1 text-xs font-semibold text-slate-200">
                                {{ $group['total_reports'] }} report{{ $group['total_reports'] === 1 ? '' : 's' }}
                            </span>
                            <span class="rounded-full border border-amber-400/20 bg-amber-500/10 px-3 py-1 text-xs font-semibold text-amber-100">
                                {{ $openCount }} open
                            </span>
                            @if ($group['last_reported_at'])
                                <span class="text-xs text-slate-400">Last reported {{ $group['last_reported_at']->diffForHumans() }}</span>
                            @endif
                        </div>

                        <div>
                            <p class="text-xs uppercase tracking-[0.2em] text-slate-400">
                                Question #{{ $question?->id ?? data_get($snapshot, 'id', 'N/A') }}
                                @if ($question?->question_uid)
                                    · {{ $question->question_uid }}
                                @elseif (filled(data_get($snapshot, 'metadata.question_uid')))
                                    · {{ data_get($snapshot, 'metadata.question_uid') }}
                                @endif
                            </p>
                            <h2 class="mt-2 text-xl font-semibold text-white">{{ $questionText !== '' ? $questionText : 'Question text not available.' }}</h2>
                            @if ($questionTextHindi !== '')
                                <p class="mt-2 text-sm leading-7 text-slate-300">{{ $questionTextHindi }}</p>
                            @endif
                            <p class="mt-3 text-sm text-slate-400">
                                {{ $question?->categoryTopic?->masterTopic?->subject?->exam?->name ?: data_get($snapshot, 'exam.name', 'Exam not available') }}
                                · {{ $question?->categoryTopic?->masterTopic?->subject?->name ?: data_get($snapshot, 'subject.name', 'Subject not available') }}
                                · {{ $question?->categoryTopic?->masterTopic?->name ?: data_get($snapshot, 'topic.name', 'Topic not available') }}
                                · {{ $question?->categoryTopic?->name ?: data_get($snapshot, 'metadata.category_topic_name', 'Category not available') }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        @if ($editHref)
                            <a href="{{ $editHref }}" class="secondary-cta">Open in Questions & Edit</a>
                        @endif
                        @if ($question)
                            <form method="POST" action="{{ route('admin.reported-questions.status', $question) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ $openCount > 0 ? \App\Models\TaxonomyQuestionReport::STATUS_REVIEWED : \App\Models\TaxonomyQuestionReport::STATUS_OPEN }}">
                                <button type="submit" class="primary-cta">
                                    {{ $openCount > 0 ? 'Mark Reviewed' : 'Reopen Reports' }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap gap-2">
                    @foreach ($issueOptions as $issueValue => $label)
                        @if (!empty($group['issue_counts'][$issueValue]))
                            <span class="rounded-full border border-white/10 bg-white/5 px-3 py-1 text-xs font-semibold text-slate-200">
                                {{ $label }} · {{ $group['issue_counts'][$issueValue] }}
                            </span>
                        @endif
                    @endforeach
                </div>

                @if ($diagramUrl !== '')
                    <div class="rounded-[24px] border border-white/10 bg-slate-950/40 p-4">
                        <p class="text-sm font-semibold text-white">Question Diagram</p>
                        <img src="{{ $diagramUrl }}" alt="Reported question diagram" class="mt-3 max-h-72 rounded-2xl border border-white/10 bg-white/5 object-contain">
                    </div>
                @endif

                @if ($options->isNotEmpty())
                    <div class="rounded-[24px] border border-white/10 bg-slate-950/40 p-4">
                        <p class="text-sm font-semibold text-white">Options</p>
                        <div class="mt-3 grid gap-3 md:grid-cols-2">
                            @foreach ($options as $option)
                                @php
                                    $optionPrimary = trim((string) (data_get($option, 'option_text') ?: data_get($option, 'option_text_en', '')));
                                    $optionHindi = trim((string) data_get($option, 'option_text_hi', ''));
                                @endphp
                                <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">{{ data_get($option, 'option_key', '?') }}</p>
                                    <p class="mt-2 text-sm text-white">{{ $optionPrimary }}</p>
                                    @if ($optionHindi !== '')
                                        <p class="mt-1 text-xs leading-6 text-slate-300">{{ $optionHindi }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="space-y-3">
                    <p class="text-sm font-semibold text-white">Student Reports</p>
                    @foreach ($group['reports'] as $report)
                        <div class="rounded-[24px] border border-white/10 bg-white/[0.03] p-4">
                            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-sm font-semibold text-white">{{ $report->user?->name ?: 'Unknown student' }}</p>
                                        <span class="rounded-full border border-white/10 bg-white/5 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-300">
                                            {{ $issueOptions[$report->issue_type] ?? $report->issue_type }}
                                        </span>
                                        <span class="rounded-full border border-white/10 bg-white/5 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-300">
                                            {{ strtoupper($report->reported_via ?: 'unknown') }}
                                        </span>
                                        <span class="rounded-full border border-white/10 bg-white/5 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-[0.16em] text-slate-300">
                                            {{ strtoupper($report->status) }}
                                        </span>
                                    </div>
                                    <p class="mt-2 text-xs text-slate-400">
                                        {{ $report->created_at?->format('d M Y, h:i A') }}
                                        @if ($report->reviewed_at)
                                            · Reviewed {{ $report->reviewed_at->format('d M Y, h:i A') }} by {{ $report->reviewer?->name ?: 'Admin' }}
                                        @endif
                                    </p>
                                </div>
                                @if ($report->user?->email)
                                    <p class="text-xs text-slate-400">{{ $report->user->email }}</p>
                                @endif
                            </div>

                            @if (filled($report->more_info))
                                <div class="mt-3 rounded-2xl border border-sky-400/10 bg-sky-500/[0.06] px-4 py-3">
                                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-sky-200/80">More Info</p>
                                    <p class="mt-2 text-sm leading-7 text-slate-100">{{ $report->more_info }}</p>
                                </div>
                            @else
                                <p class="mt-3 text-sm text-slate-400">No optional comment provided.</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @empty
            <section class="admin-card">
                <p class="text-lg font-semibold text-white">No reported questions matched the current filters.</p>
                <p class="mt-2 text-sm text-slate-300">Student reports from submitted solution screens will appear here once they start reporting questions.</p>
            </section>
        @endforelse

        <section class="admin-card">
            {{ $groupedReports->links() }}
        </section>
    </div>
</x-layouts.admin>
