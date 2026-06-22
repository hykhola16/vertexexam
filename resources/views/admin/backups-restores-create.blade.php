<x-layouts.admin title="Restore Backup" eyebrow="System Recovery" heading="Restore Backup" subheading="Run readiness checks, choose the guarded restore mode, and create an auditable restore request from a validated backup package.">
    @php
        $mode = old('restore_mode', $defaultMode);
        $selectedConnection = old('target_connection_name', $allowedConnections[0]['name'] ?? null);
        $tone = static function (?string $status): string {
            return match (strtolower((string) $status)) {
                'pass', 'ready', 'configured' => 'border-emerald-400/25 bg-emerald-500/15 text-emerald-100',
                'warn', 'ready_with_warnings', 'misconfigured' => 'border-amber-400/25 bg-amber-500/15 text-amber-100',
                'fail', 'blocked', 'disabled' => 'border-rose-400/25 bg-rose-500/15 text-rose-100',
                default => 'border-white/10 bg-white/5 text-slate-200',
            };
        };
    @endphp

    <div class="space-y-6">
        <section class="admin-card space-y-5">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Selected Backup</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">{{ $backup->public_id }}</h2>
                    <p class="mt-2 text-sm text-slate-300">{{ $backup->label ?: 'No custom label' }} · Status {{ str($backup->status)->headline() }}</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('admin.backups.index', ['section' => 'history']) }}" class="secondary-cta">Back to Backup Center</a>
                    <a href="{{ route('admin.backups.restores.index') }}" class="secondary-cta">Restore History</a>
                </div>
            </div>

            <div class="grid gap-4 lg:grid-cols-4">
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Backup Type</p>
                    <p class="mt-2 text-base font-semibold text-white">{{ str($backup->backup_type)->replace('_', ' ')->headline() }}</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Checksum</p>
                    <p class="mt-2 break-all text-sm text-slate-200">{{ $backup->checksum_sha256 ?: 'Pending' }}</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Dry Run</p>
                    <p class="mt-2 text-base font-semibold text-white">{{ data_get($backup->metadata, 'dry_run_report.status', 'Not recorded') }}</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Created</p>
                    <p class="mt-2 text-base font-semibold text-white">{{ optional($backup->created_at)->format('d M Y, h:i A') }}</p>
                </div>
            </div>
        </section>

        <section class="grid gap-6 xl:grid-cols-[1.15fr_0.85fr]">
            <article class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Restore Wizard</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">1. Choose mode and target</h2>
                </div>

                <form method="POST" action="{{ route('admin.backups.restores.readiness', $backup) }}" class="space-y-5">
                    @csrf
                    <div class="grid gap-4 lg:grid-cols-2">
                        <label class="rounded-[24px] border p-5 {{ $mode === \App\Models\AdminBackupRestore::MODE_NEW_DATABASE ? 'border-violet-400/40 bg-violet-500/10' : 'border-white/10 bg-white/5' }}">
                            <input type="radio" name="restore_mode" value="{{ \App\Models\AdminBackupRestore::MODE_NEW_DATABASE }}" class="sr-only" {{ $mode === \App\Models\AdminBackupRestore::MODE_NEW_DATABASE ? 'checked' : '' }}>
                            <p class="text-lg font-semibold text-white">Restore to New Database</p>
                            <p class="mt-2 text-sm leading-6 text-slate-300">Recommended for AWS migration, fresh RDS cutover, staging validation, and DR rehearsal.</p>
                        </label>
                        <label class="rounded-[24px] border p-5 {{ $mode === \App\Models\AdminBackupRestore::MODE_REPLACE_CURRENT ? 'border-rose-400/40 bg-rose-500/10' : 'border-white/10 bg-white/5' }}">
                            <input type="radio" name="restore_mode" value="{{ \App\Models\AdminBackupRestore::MODE_REPLACE_CURRENT }}" class="sr-only" {{ $mode === \App\Models\AdminBackupRestore::MODE_REPLACE_CURRENT ? 'checked' : '' }} {{ $restoreFeatures['current_database_enabled'] ? '' : 'disabled' }}>
                            <p class="text-lg font-semibold text-white">Replace Current Database</p>
                            <p class="mt-2 text-sm leading-6 text-slate-300">{{ $restoreFeatures['current_database_enabled'] ? 'Emergency-only destructive recovery mode with maintenance lock and pre-restore backup.' : $restoreFeatures['emergency_feature_message'] }}</p>
                        </label>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-2">
                        <label class="space-y-2">
                            <span class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Target Connection</span>
                            <select name="target_connection_name" class="w-full rounded-2xl border border-white/10 bg-slate-950/50 px-4 py-3 text-sm text-white focus:border-violet-400/40 focus:outline-none">
                                <option value="">Select configured restore connection</option>
                                @foreach ($allowedConnections as $connection)
                                    <option value="{{ $connection['name'] }}" @selected($selectedConnection === $connection['name'])>{{ $connection['name'] }} · {{ $connection['database_masked'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-300">
                            <p class="font-semibold text-white">Current production fingerprint</p>
                            <p class="mt-2">{{ $currentIdentity['connection_name'] }} · {{ $currentIdentity['host_masked'] }} · {{ $currentIdentity['database_masked'] }}</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <button type="submit" class="primary-cta">Run Restore Readiness</button>
                        <span class="rounded-full border border-white/10 bg-white/5 px-4 py-2 text-xs font-semibold uppercase tracking-[0.18em] text-slate-200">Dry run required: {{ $restoreFeatures['require_dry_run'] ? 'Yes' : 'No' }}</span>
                    </div>
                </form>
            </article>

            <article class="admin-card space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Configured Targets</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Masked connection identities only</h2>
                </div>
                <div class="space-y-3">
                    @foreach ($allowedConnections as $connection)
                        <div class="rounded-2xl border px-4 py-3 {{ $tone($connection['status']) }}">
                            <div class="flex items-center justify-between gap-3">
                                <p class="text-sm font-semibold text-white">{{ $connection['name'] }}</p>
                                <span class="text-[11px] font-semibold uppercase tracking-[0.16em]">{{ str($connection['status'])->headline() }}</span>
                            </div>
                            <p class="mt-2 text-sm">{{ $connection['host_masked'] }} · {{ $connection['database_masked'] }}</p>
                            @if (!empty($connection['error']))
                                <p class="mt-2 text-xs leading-5">{{ $connection['error'] }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </article>
        </section>

        @if ($readinessReport)
            <section class="admin-card space-y-5">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">2. Readiness Report</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">Status {{ str($readinessReport['status'])->replace('_', ' ')->headline() }}</h2>
                    </div>
                    <span class="rounded-full border px-4 py-2 text-xs font-semibold uppercase tracking-[0.18em] {{ $tone($readinessReport['status']) }}">{{ str($readinessReport['status'])->replace('_', ' ')->headline() }}</span>
                </div>

                <div class="grid gap-3">
                    @foreach (($readinessReport['checks'] ?? []) as $check)
                        <div class="rounded-2xl border px-4 py-3 {{ $tone($check['status'] ?? null) }}">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <p class="text-sm font-semibold text-white">{{ $check['label'] ?? 'Check' }}</p>
                                <span class="text-[11px] font-semibold uppercase tracking-[0.16em]">{{ $check['status'] ?? 'unknown' }}{{ !empty($check['blocking']) ? ' · blocking' : '' }}</span>
                            </div>
                            <p class="mt-2 text-sm leading-6">{{ $check['message'] ?? '' }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            <section class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">3. Confirmation</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Create an auditable restore request</h2>
                </div>

                <form method="POST" action="{{ route('admin.backups.restores.store', $backup) }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="restore_mode" value="{{ old('restore_mode', $mode) }}">
                    <input type="hidden" name="target_connection_name" value="{{ old('target_connection_name', $selectedConnection) }}">

                    <div class="grid gap-4 lg:grid-cols-2">
                        <label class="space-y-2">
                            <span class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Typed Confirmation</span>
                            <input type="text" name="typed_confirmation" value="{{ old('typed_confirmation') }}" placeholder="RESTORE FULL SYSTEM" class="w-full rounded-2xl border border-white/10 bg-slate-950/50 px-4 py-3 text-sm text-white placeholder:text-slate-500 focus:border-violet-400/40 focus:outline-none">
                        </label>
                        <label class="space-y-2">
                            <span class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Danger Confirmation</span>
                            <input type="text" name="danger_confirmation" value="{{ old('danger_confirmation') }}" placeholder="REPLACE CURRENT DATABASE" class="w-full rounded-2xl border border-white/10 bg-slate-950/50 px-4 py-3 text-sm text-white placeholder:text-slate-500 focus:border-violet-400/40 focus:outline-none">
                        </label>
                    </div>

                    <label class="flex items-start gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">
                        <input type="checkbox" name="understand_restore_scope" value="1" @checked(old('understand_restore_scope')) class="mt-1 h-4 w-4 rounded border-white/20 bg-slate-950/60 text-violet-500 focus:ring-violet-500/40">
                        <span>I understand this is a full system restore request and that the selected backup, target, and mode must be correct.</span>
                    </label>
                    <label class="flex items-start gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">
                        <input type="checkbox" name="understand_no_auto_env_switch" value="1" @checked(old('understand_no_auto_env_switch')) class="mt-1 h-4 w-4 rounded border-white/20 bg-slate-950/60 text-violet-500 focus:ring-violet-500/40">
                        <span>I understand the application will not auto-switch `.env` credentials after a new-database restore and that cutover remains a manual operator step.</span>
                    </label>

                    <div class="flex flex-wrap gap-3">
                        <button type="submit" class="primary-cta">Create Restore Request</button>
                        <a href="{{ route('admin.backups.restores.index') }}" class="secondary-cta">View Restore History</a>
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-layouts.admin>
