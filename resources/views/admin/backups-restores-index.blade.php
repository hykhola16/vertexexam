<x-layouts.admin title="Restore Center" eyebrow="System Recovery" heading="Restore Center" subheading="Guarded restore history, lock readiness, and queued recovery operations for the centralized backup module.">
    @php
        $tone = static function (?string $status): string {
            return match (strtolower((string) $status)) {
                'completed', 'ready', 'configured', 'pass' => 'border-emerald-400/25 bg-emerald-500/15 text-emerald-100',
                'completed_with_warnings', 'queued', 'restoring', 'importing', 'running_smoke_checks', 'warning', 'warn' => 'border-amber-400/25 bg-amber-500/15 text-amber-100',
                'failed', 'rollback_required', 'cancelled', 'blocked', 'fail' => 'border-rose-400/25 bg-rose-500/15 text-rose-100',
                default => 'border-white/10 bg-white/5 text-slate-200',
            };
        };
    @endphp

    <div class="space-y-6">
        <section class="grid gap-4 lg:grid-cols-3">
            <article class="admin-card">
                <p class="text-xs font-semibold uppercase tracking-[0.24em] text-slate-400">Restore Lock</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ ($lockReadiness['shared_safe'] ?? false) ? 'Shared Lock Ready' : 'Needs Review' }}</p>
                <p class="mt-2 text-sm text-slate-300">{{ ($lockReadiness['supported'] ?? false) ? 'Lock driver configured for restore protection.' : 'Current cache store cannot safely guard restore concurrency.' }}</p>
            </article>
            <article class="admin-card">
                <p class="text-xs font-semibold uppercase tracking-[0.24em] text-slate-400">Write Pause</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ ! empty($writePause['active']) ? 'Active' : 'Inactive' }}</p>
                <p class="mt-2 text-sm text-slate-300">{{ ! empty($writePause['payload']['restore_public_id']) ? 'Bound to '.$writePause['payload']['restore_public_id'] : 'No destructive restore pause is active.' }}</p>
            </article>
            <article class="admin-card">
                <p class="text-xs font-semibold uppercase tracking-[0.24em] text-slate-400">Emergency Mode</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ $currentRestoreEnabled ? 'Enabled' : 'Disabled' }}</p>
                <p class="mt-2 text-sm text-slate-300">Current-database replacement stays hidden unless the explicit feature flag is enabled.</p>
            </article>
        </section>

        <section class="admin-card space-y-5">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Restore Audit</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Queued, completed, and failed restore operations</h2>
                </div>
                <a href="{{ route('admin.backups.index', ['section' => 'history']) }}" class="secondary-cta">Back to Backup Center</a>
            </div>

            @if ($restores->isEmpty())
                <div class="rounded-[24px] border border-dashed border-white/10 bg-white/5 px-6 py-10 text-center">
                    <p class="text-lg font-semibold text-white">No restore requests exist yet</p>
                    <p class="mt-2 text-sm text-slate-300">Validate a backup, run dry-run restore, then open the restore wizard from an eligible backup package.</p>
                </div>
            @else
                <div class="overflow-hidden rounded-[24px] border border-white/10">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                            <thead class="bg-white/5 text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                                <tr>
                                    <th class="px-5 py-4">Restore</th>
                                    <th class="px-5 py-4">Mode</th>
                                    <th class="px-5 py-4">Target</th>
                                    <th class="px-5 py-4">Status</th>
                                    <th class="px-5 py-4">Requested</th>
                                    <th class="px-5 py-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10 bg-slate-950/30">
                                @foreach ($restores as $restore)
                                    <tr id="{{ $focusRestoreId === $restore->public_id ? 'focus-restore' : null }}" class="{{ $focusRestoreId === $restore->public_id ? 'bg-violet-500/10' : '' }}">
                                        <td class="px-5 py-4 align-top">
                                            <p class="font-semibold text-white">{{ $restore->public_id }}</p>
                                            <p class="mt-1 text-sm text-slate-300">Backup {{ $restore->backup?->public_id ?? 'n/a' }}</p>
                                            @if ($restore->preRestoreBackup?->public_id)
                                                <p class="mt-1 text-xs text-slate-500">Pre-restore backup: {{ $restore->preRestoreBackup->public_id }}</p>
                                            @endif
                                        </td>
                                        <td class="px-5 py-4 align-top">
                                            <span class="rounded-full border px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em] {{ $tone($restore->restore_mode) }}">{{ str($restore->restore_mode)->replace('_', ' ')->headline() }}</span>
                                        </td>
                                        <td class="px-5 py-4 align-top text-slate-300">
                                            <p>{{ $restore->target_connection_name ?: 'current default connection' }}</p>
                                            <p class="mt-1 text-xs text-slate-500">{{ $restore->target_host_masked ?: 'hidden' }} · {{ $restore->target_database_name_masked ?: 'hidden' }}</p>
                                        </td>
                                        <td class="px-5 py-4 align-top">
                                            <span class="rounded-full border px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em] {{ $tone($restore->status) }}">{{ str($restore->status)->replace('_', ' ')->headline() }}</span>
                                            @if ($restore->failure_stage || $restore->failure_message)
                                                <p class="mt-2 max-w-sm text-xs leading-5 text-rose-100">{{ $restore->failure_stage ? str($restore->failure_stage)->headline().': ' : '' }}{{ $restore->failure_message }}</p>
                                            @endif
                                        </td>
                                        <td class="px-5 py-4 align-top text-slate-300">
                                            <p>{{ optional($restore->created_at)->format('d M Y, h:i A') }}</p>
                                            <p class="mt-1 text-xs text-slate-500">By {{ $restore->requestedBy?->name ?? 'Unknown' }}</p>
                                            @if ($restore->approvedBy)
                                                <p class="mt-1 text-xs text-slate-500">Approved by {{ $restore->approvedBy->name }}</p>
                                            @endif
                                        </td>
                                        <td class="px-5 py-4 align-top">
                                            <div class="flex min-w-[200px] flex-col gap-2">
                                                <a href="{{ route('admin.backups.restores.show', $restore) }}" class="secondary-cta w-full justify-center">Open Restore</a>
                                                <a href="{{ route('admin.backups.restores.report', $restore) }}" class="primary-cta w-full justify-center">Download Report</a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div>
                    {{ $restores->links() }}
                </div>
            @endif
        </section>
    </div>
</x-layouts.admin>
