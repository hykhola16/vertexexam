<x-layouts.admin :title="$restore->public_id" eyebrow="System Recovery" heading="Restore Detail" subheading="Track approval, queued execution, step-by-step progress, smoke checks, and cutover readiness for a single restore operation.">
    @php
        $tone = static function (?string $status): string {
            return match (strtolower((string) $status)) {
                'completed', 'ready', 'pass' => 'border-emerald-400/25 bg-emerald-500/15 text-emerald-100',
                'completed_with_warnings', 'queued', 'restoring', 'importing', 'running_smoke_checks', 'warning', 'warn', 'pending', 'validating' => 'border-amber-400/25 bg-amber-500/15 text-amber-100',
                'failed', 'rollback_required', 'cancelled', 'blocked', 'fail' => 'border-rose-400/25 bg-rose-500/15 text-rose-100',
                default => 'border-white/10 bg-white/5 text-slate-200',
            };
        };
    @endphp

    <div class="space-y-6">
        <section class="admin-card space-y-5">
            <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Restore Audit Record</p>
                    <h2 class="mt-2 text-2xl font-semibold text-white">{{ $restore->public_id }}</h2>
                    <p class="mt-2 text-sm text-slate-300">Backup {{ $restore->backup?->public_id ?? 'n/a' }} · {{ str($restore->restore_mode)->replace('_', ' ')->headline() }} · {{ $restore->target_connection_name ?: 'current default database' }}</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('admin.backups.restores.index', ['restore' => $restore->public_id]) }}" class="secondary-cta">Back to Restore History</a>
                    <a href="{{ route('admin.backups.restores.report', $restore) }}" class="primary-cta">Download Report</a>
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-4">
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Status</p>
                    <p class="mt-2"><span class="rounded-full border px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em] {{ $tone($restore->status) }}">{{ str($restore->status)->replace('_', ' ')->headline() }}</span></p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Target</p>
                    <p class="mt-2 text-sm font-semibold text-white">{{ $restore->target_host_masked ?: 'hidden' }}</p>
                    <p class="text-xs text-slate-500">{{ $restore->target_database_name_masked ?: 'hidden' }}</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Requested By</p>
                    <p class="mt-2 text-sm font-semibold text-white">{{ $restore->requestedBy?->name ?? 'Unknown' }}</p>
                    <p class="text-xs text-slate-500">{{ optional($restore->created_at)->format('d M Y, h:i A') }}</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Approved By</p>
                    <p class="mt-2 text-sm font-semibold text-white">{{ $restore->approvedBy?->name ?? 'Pending approval' }}</p>
                    <p class="text-xs text-slate-500">{{ optional($restore->approved_at)->format('d M Y, h:i A') ?: 'Not approved yet' }}</p>
                </div>
            </div>

            <div class="flex flex-wrap gap-3">
                @if (in_array($restore->status, [\App\Models\AdminBackupRestore::STATUS_PENDING, \App\Models\AdminBackupRestore::STATUS_VALIDATING], true))
                    <form method="POST" action="{{ route('admin.backups.restores.approve', $restore) }}">
                        @csrf
                        <button type="submit" class="secondary-cta">Approve Restore</button>
                    </form>
                @endif

                @if (in_array($restore->status, [\App\Models\AdminBackupRestore::STATUS_PENDING, \App\Models\AdminBackupRestore::STATUS_VALIDATING, \App\Models\AdminBackupRestore::STATUS_READY, \App\Models\AdminBackupRestore::STATUS_FAILED], true))
                    <form method="POST" action="{{ route('admin.backups.restores.execute', $restore) }}">
                        @csrf
                        <button type="submit" class="primary-cta">Queue Restore on Backups Worker</button>
                    </form>
                @endif

                @if (in_array($restore->status, [\App\Models\AdminBackupRestore::STATUS_PENDING, \App\Models\AdminBackupRestore::STATUS_VALIDATING, \App\Models\AdminBackupRestore::STATUS_WAITING_FOR_PRE_BACKUP, \App\Models\AdminBackupRestore::STATUS_READY, \App\Models\AdminBackupRestore::STATUS_QUEUED], true))
                    <form method="POST" action="{{ route('admin.backups.restores.cancel', $restore) }}">
                        @csrf
                        <button type="submit" class="rounded-full border border-rose-400/25 bg-rose-500/15 px-5 py-3 text-sm font-semibold text-rose-100 transition hover:bg-rose-500/25">Cancel Restore</button>
                    </form>
                @endif
            </div>

            @if ($restore->failure_message)
                <div class="rounded-2xl border border-rose-400/25 bg-rose-500/10 px-4 py-3 text-sm leading-6 text-rose-100">
                    <span class="font-semibold text-white">{{ $restore->failure_stage ? str($restore->failure_stage)->headline() : 'Failure' }}:</span>
                    {{ $restore->failure_message }}
                </div>
            @endif
        </section>

        <section class="grid gap-6 xl:grid-cols-[1.15fr_0.85fr]">
            <article class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Restore Steps</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Progress timeline</h2>
                </div>

                <div class="space-y-3">
                    @foreach ($restore->steps as $step)
                        <div class="rounded-2xl border px-4 py-3 {{ $tone($step->status) }}">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <p class="text-sm font-semibold text-white">{{ $step->step_label }}</p>
                                <span class="text-[11px] font-semibold uppercase tracking-[0.16em]">{{ str($step->status)->headline() }}</span>
                            </div>
                            @if ($step->message)
                                <p class="mt-2 text-sm leading-6">{{ $step->message }}</p>
                            @endif
                            <p class="mt-2 text-xs text-slate-300">
                                Started {{ optional($step->started_at)->format('d M Y, h:i:s A') ?: 'n/a' }}
                                · Completed {{ optional($step->completed_at)->format('d M Y, h:i:s A') ?: 'n/a' }}
                                @if ($step->duration_ms)
                                    · {{ number_format($step->duration_ms) }} ms
                                @endif
                            </p>
                        </div>
                    @endforeach
                </div>
            </article>

            <div class="space-y-6">
                <article class="admin-card space-y-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Readiness Snapshot</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">Checks captured with the request</h2>
                    </div>
                    <div class="space-y-3">
                        @forelse ($readinessChecks as $check)
                            <div class="rounded-2xl border px-4 py-3 {{ $tone($check['status'] ?? null) }}">
                                <p class="text-sm font-semibold text-white">{{ $check['label'] ?? 'Check' }}</p>
                                <p class="mt-2 text-sm leading-6">{{ $check['message'] ?? '' }}</p>
                            </div>
                        @empty
                            <p class="rounded-2xl border border-dashed border-white/10 bg-white/5 px-4 py-5 text-sm text-slate-300">No readiness snapshot stored.</p>
                        @endforelse
                    </div>
                </article>

                <article class="admin-card space-y-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Smoke Checks & Cutover</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">Post-restore validation</h2>
                    </div>
                    <div class="space-y-3">
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-300">
                            <span class="font-semibold text-white">Smoke status:</span>
                            {{ data_get($restore->smoke_test_report, 'status', 'Not run yet') }}
                        </div>
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-300">
                            <span class="font-semibold text-white">Rollback status:</span>
                            {{ $restore->rollback_status ?: 'Not required / not set' }}
                        </div>
                        @if ($restore->preRestoreBackup?->public_id)
                            <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-300">
                                <span class="font-semibold text-white">Pre-restore backup:</span>
                                {{ $restore->preRestoreBackup->public_id }}
                            </div>
                        @endif
                    </div>
                </article>
            </div>
        </section>
    </div>

    @if ($canPoll)
        <script>
            setTimeout(function () {
                window.location.reload();
            }, 15000);
        </script>
    @endif
</x-layouts.admin>
