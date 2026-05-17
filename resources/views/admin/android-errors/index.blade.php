<x-layouts.admin
    title="Android Errors"
    eyebrow="Production App"
    heading="Android Error Inbox"
    subheading="Review grouped Android app runtime, API, and Vini issues reported by the production mobile app."
>
    <section class="admin-card">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Release Visibility</h3>
                <p class="muted">This inbox shows app-side reports the Android bundle was able to submit to the backend. Native crashes that kill the process before JavaScript runs still need Play Console plus the release mapping file.</p>
            </div>
        </div>

        <div class="mt-5 grid gap-4 md:grid-cols-3">
            <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                <p class="text-xs uppercase tracking-[0.22em] text-slate-400">Open Reports</p>
                <p class="mt-3 text-3xl font-semibold text-white">{{ $openCount }}</p>
            </div>
            <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                <p class="text-xs uppercase tracking-[0.22em] text-slate-400">Open Fatal Reports</p>
                <p class="mt-3 text-3xl font-semibold text-white">{{ $fatalCount }}</p>
            </div>
            <div class="rounded-[24px] border border-white/8 bg-white/5 p-5 text-sm text-slate-200">
                <p class="text-xs uppercase tracking-[0.22em] text-slate-400">R8 Mapping</p>
                <p class="mt-3 font-mono text-xs text-slate-200">android/app/build/outputs/mapping/release/mapping.txt</p>
                <p class="mt-2 font-mono text-xs text-slate-400">Backup export: mobile-app/build-artifacts/android/release/mapping.txt</p>
            </div>
        </div>
    </section>

    <section class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Filters</h3>
                <p class="muted">Grouped reports collapse repeats into one line item with an occurrence counter.</p>
            </div>
        </div>

        <div class="mt-5 flex flex-wrap gap-3 text-sm">
            @foreach ($filters as $filterKey => $filterLabel)
                <a href="{{ route('admin.android-errors.index', ['filter' => $filterKey]) }}" class="btn ghost small {{ $filter === $filterKey ? '!bg-orange-500 !text-white' : '' }}">
                    {{ $filterLabel }}
                </a>
            @endforeach
        </div>
    </section>

    <section class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Recent Reports</h3>
                <p class="muted">Each report includes screen, action, stack trace, and app/device context whenever the Android app could send it.</p>
            </div>
        </div>

        <div class="mt-5 space-y-4">
            @forelse ($reports as $report)
                <article class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2 text-xs uppercase tracking-[0.18em] text-slate-400">
                                <span class="rounded-full px-3 py-1 {{ $report->severity === 'fatal' ? 'bg-rose-500/15 text-rose-200' : ($report->severity === 'warning' ? 'bg-amber-500/15 text-amber-200' : 'bg-sky-500/15 text-sky-200') }}">{{ $report->severity }}</span>
                                <span class="rounded-full bg-white/8 px-3 py-1 text-slate-300">{{ $report->platform }}</span>
                                <span>{{ $report->category }}</span>
                                @if ($report->screen)
                                    <span>Screen: {{ $report->screen }}</span>
                                @endif
                                @if ($report->action)
                                    <span>Action: {{ $report->action }}</span>
                                @endif
                            </div>
                            <p class="mt-4 text-lg font-semibold text-white">{{ $report->message }}</p>
                            @if ($report->error_class)
                                <p class="mt-2 text-sm text-slate-300">Class: {{ $report->error_class }}</p>
                            @endif
                            <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-4 text-sm text-slate-300">
                                <div class="rounded-2xl border border-white/8 bg-slate-950/35 px-4 py-3">
                                    <div class="text-slate-400">Occurrences</div>
                                    <div class="mt-1 text-white">{{ $report->occurrence_count }}</div>
                                </div>
                                <div class="rounded-2xl border border-white/8 bg-slate-950/35 px-4 py-3">
                                    <div class="text-slate-400">App Version</div>
                                    <div class="mt-1 text-white">{{ $report->app_version ?: 'n/a' }}@if($report->app_build) ({{ $report->app_build }}) @endif</div>
                                </div>
                                <div class="rounded-2xl border border-white/8 bg-slate-950/35 px-4 py-3">
                                    <div class="text-slate-400">Last Seen</div>
                                    <div class="mt-1 text-white">{{ $report->last_seen_at?->format('d M Y, h:i:s A') ?: 'n/a' }}</div>
                                </div>
                                <div class="rounded-2xl border border-white/8 bg-slate-950/35 px-4 py-3">
                                    <div class="text-slate-400">User</div>
                                    <div class="mt-1 text-white">{{ $report->user?->email ?: 'Anonymous / unavailable' }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="flex shrink-0 flex-col items-start gap-3">
                            <div class="text-xs uppercase tracking-[0.18em] {{ $report->reviewed_at ? 'text-emerald-300' : 'text-orange-300' }}">
                                {{ $report->reviewed_at ? 'Reviewed' : 'Open' }}
                            </div>
                            @if (! $report->reviewed_at)
                                <form method="POST" action="{{ route('admin.android-errors.review', $report) }}">
                                    @csrf
                                    <button class="secondary-cta">Mark Reviewed</button>
                                </form>
                            @endif
                        </div>
                    </div>

                    @if ($report->stack_trace || !empty($report->context) || !empty($report->device))
                        <details class="mt-4 rounded-2xl border border-white/8 bg-slate-950/35 px-4 py-4 text-sm text-slate-200">
                            <summary class="cursor-pointer font-semibold text-white">Diagnostic payload</summary>
                            @if ($report->stack_trace)
                                <div class="mt-4">
                                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Stack Trace</p>
                                    <pre class="mt-2 overflow-x-auto whitespace-pre-wrap break-words rounded-2xl bg-slate-950/60 p-3 text-xs text-slate-200">{{ $report->stack_trace }}</pre>
                                </div>
                            @endif
                            @if (!empty($report->context))
                                <div class="mt-4">
                                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Context</p>
                                    <pre class="mt-2 overflow-x-auto whitespace-pre-wrap break-words rounded-2xl bg-slate-950/60 p-3 text-xs text-slate-200">{{ json_encode($report->context, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                </div>
                            @endif
                            @if (!empty($report->device))
                                <div class="mt-4">
                                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Device</p>
                                    <pre class="mt-2 overflow-x-auto whitespace-pre-wrap break-words rounded-2xl bg-slate-950/60 p-3 text-xs text-slate-200">{{ json_encode($report->device, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                </div>
                            @endif
                        </details>
                    @endif
                </article>
            @empty
                <div class="rounded-[24px] border border-white/8 bg-white/5 px-5 py-8 text-center text-sm text-slate-400">
                    No Android app reports found for this filter yet.
                </div>
            @endforelse
        </div>
    </section>
</x-layouts.admin>
