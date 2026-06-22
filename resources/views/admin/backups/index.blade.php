<x-layouts.admin title="Full Backup & Restore" eyebrow="System" heading="Full Backup & Restore" subheading="Centralized backup control center for main admin, partner, jobs, notifications, billing, taxonomy, and shared platform data.">
    @php
        $overview = $backupCenter['overview'];
        $paths = $backupCenter['paths'];
        $requirements = $backupCenter['requirements'];
        $schedule = $backupCenter['schedule'];
        $migration = $backupCenter['migration'];
        $settings = $backupCenter['settings'];
        $records = $backupCenter['records'] ?? [];
        $sourceManifest = $backupCenter['source_manifest'];
        $focusSection = $focusSection ?? request('section');
        $sectionLinks = [
            'overview' => 'Overview',
            'create' => 'Create Backup',
            'history' => 'Backup History',
            'upload' => 'Upload / Import',
            'restore-center' => 'Restore Center',
            'restore' => 'Dry-Run Restore',
            'scheduled' => 'Scheduled',
            'migration-package' => 'Compatibility',
            'restore-logs' => 'Restore Logs',
            'settings' => 'Settings',
        ];
        $tone = static function (?string $status): string {
            return match (strtolower((string) $status)) {
                'covered', 'ready', 'connected via config', 'configured in scheduler', 'configured', 'validated', 'completed', 'uploaded', 'compatible', 'super admin enabled', 'ready' => 'border-emerald-400/25 bg-emerald-500/15 text-emerald-100',
                'processing', 'validating', 'needs review', 'compatible after migrations', 'needs_review' => 'border-amber-400/25 bg-amber-500/15 text-amber-100',
                'failed', 'invalid', 'corrupted', 'unsupported version', 'blocked' => 'border-rose-400/25 bg-rose-500/15 text-rose-100',
                default => 'border-white/10 bg-white/5 text-slate-200',
            };
        };
        $checkTone = static function (?string $status): string {
            return match ($status) {
                'pass' => 'text-emerald-200',
                'warn' => 'text-amber-100',
                'fail' => 'text-rose-100',
                default => 'text-slate-300',
            };
        };
    @endphp

    <div class="space-y-6">
        <section class="admin-card">
            <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                <div class="space-y-2">
                    <p class="text-xs font-semibold uppercase tracking-[0.28em] text-violet-300/75">Centralized Backup Architecture</p>
                    <h2 class="text-2xl font-semibold text-white">One backup engine for the full VertexExam project</h2>
                    <p class="max-w-4xl text-sm leading-7 text-slate-300">Main admin, partner module, jobs lifecycle, notifications, students, exams, questions, pricing, billing, and analytics share one Laravel application and one database. This control center owns the full backup package workflow, upload validation, and dry-run restore readiness.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="#create" class="primary-cta">Create Full System Backup</a>
                    <a href="#upload" class="secondary-cta">Upload / Import Backup</a>
                    <a href="#restore" class="secondary-cta">Open Dry-Run Restore</a>
                    @if (request()->user()?->isSuperAdmin())
                        <a href="{{ route('admin.backups.restores.index') }}" class="secondary-cta">Open Restore Center</a>
                    @endif
                    @if (request()->user()?->isSuperAdmin())
                        <a href="{{ route('admin.system-health.index') }}" class="secondary-cta">System Health</a>
                    @endif
                </div>
            </div>

            @if ($focusSection)
                <div class="mt-4 rounded-2xl border border-violet-400/25 bg-violet-500/10 px-4 py-3 text-sm text-violet-100">
                    Active section focus: <span class="font-semibold text-white">{{ $sectionLinks[$focusSection] ?? str($focusSection)->headline() }}</span>
                </div>
            @endif

            <div class="mt-5 flex flex-wrap gap-3">
                @foreach ($sectionLinks as $anchor => $label)
                    <a href="#{{ $anchor }}" class="rounded-full border border-white/10 bg-white/5 px-4 py-2 text-xs font-semibold uppercase tracking-[0.18em] text-slate-200 transition hover:border-violet-400/40 hover:bg-violet-500/10">{{ $label }}</a>
                @endforeach
            </div>
        </section>

        <section id="overview" class="grid gap-4 md:grid-cols-2 2xl:grid-cols-4">
            <article class="admin-card">
                <p class="text-xs font-semibold uppercase tracking-[0.24em] text-slate-400">Latest Backup</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ data_get($overview, 'latest_package.name', 'No backup recorded yet') }}</p>
                <p class="mt-2 text-sm text-slate-300">{{ data_get($overview, 'latest_package.created_at_label', 'No package timestamp available') }}</p>
            </article>
            <article class="admin-card">
                <p class="text-xs font-semibold uppercase tracking-[0.24em] text-slate-400">Tracked Packages</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ $overview['package_count'] }}</p>
                <p class="mt-2 text-sm text-slate-300">Failed backups: {{ $overview['failed_backups'] }} · Storage used {{ $overview['storage_used_label'] }}</p>
            </article>
            <article class="admin-card">
                <p class="text-xs font-semibold uppercase tracking-[0.24em] text-slate-400">Database Export</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ $overview['database_backup_status'] }}</p>
                <p class="mt-2 break-all text-sm text-slate-300">{{ $requirements['database_dump']['path'] ?? 'mysqldump path unavailable' }}</p>
            </article>
            <article class="admin-card">
                <p class="text-xs font-semibold uppercase tracking-[0.24em] text-slate-400">Last Dry Run</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ $overview['last_restore_test'] }}</p>
                <p class="mt-2 text-sm text-slate-300">{{ $overview['restore_access'] }} · Next schedule {{ $overview['next_scheduled_backup'] }}</p>
            </article>
        </section>

        <section class="grid gap-6 xl:grid-cols-[1.3fr_0.9fr]">
            <article class="admin-card space-y-5">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Module Coverage</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">What one full backup package is expected to protect</h2>
                    </div>
                    <span class="rounded-full border border-white/10 bg-white/5 px-4 py-2 text-xs font-semibold uppercase tracking-[0.18em] text-slate-200">Shared Database Scope</span>
                </div>
                <div class="grid gap-4 lg:grid-cols-2">
                    @foreach ($backupCenter['coverage'] as $row)
                        <div class="rounded-[24px] border border-white/10 bg-slate-950/35 p-5">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <p class="text-lg font-semibold text-white">{{ $row['label'] }}</p>
                                    <p class="mt-2 text-sm leading-6 text-slate-300">{{ $row['description'] }}</p>
                                </div>
                                <span class="rounded-full border px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em] {{ $tone($row['status']) }}">{{ $row['status'] }}</span>
                            </div>
                            <p class="mt-4 text-sm text-slate-300">Detected tables: <span class="font-semibold text-white">{{ $row['present'] }}/{{ $row['total'] }}</span></p>
                        </div>
                    @endforeach
                </div>
            </article>

            <article class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Engine Readiness</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Package, validation, and restore prerequisites</h2>
                </div>
                <div class="space-y-3">
                    @foreach ($requirements as $label => $requirement)
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                            <div class="flex items-center justify-between gap-3">
                                <p class="text-sm font-semibold text-white">{{ str($label)->replace('_', ' ')->title() }}</p>
                                <span class="rounded-full border px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.16em] {{ $tone($requirement['available'] ? 'ready' : 'invalid') }}">{{ $requirement['available'] ? 'Ready' : 'Missing' }}</span>
                            </div>
                            <p class="mt-2 text-sm text-slate-300">{{ $requirement['label'] }}</p>
                            @if (!empty($requirement['path']))
                                <p class="mt-2 break-all font-mono text-xs text-slate-400">{{ $requirement['path'] }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </article>
        </section>

        <section id="create" class="grid gap-6 xl:grid-cols-[1.2fr_0.8fr]">
            <article class="admin-card space-y-5">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Create Full Backup</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">Queue real full-system backup package creation</h2>
                        <p class="mt-2 text-sm leading-7 text-slate-300">The HTTP request only creates a backup record and dispatches queue work. Actual dump generation, checksum creation, ZIP packaging, and remote upload happen inside the queue job.</p>
                    </div>
                    <span class="rounded-full border px-4 py-2 text-xs font-semibold uppercase tracking-[0.18em] {{ $tone($overview['database_backup_status']) }}">{{ $overview['database_backup_status'] }}</span>
                </div>

                <form method="POST" action="{{ route('admin.backups.store') }}" class="grid gap-4 lg:grid-cols-2">
                    @csrf
                    <label class="space-y-2">
                        <span class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Backup Label</span>
                        <input type="text" name="label" value="{{ old('label') }}" placeholder="Production pre-AWS migration backup" class="w-full rounded-2xl border border-white/10 bg-slate-950/50 px-4 py-3 text-sm text-white placeholder:text-slate-500 focus:border-violet-400/40 focus:outline-none">
                    </label>
                    <label class="space-y-2">
                        <span class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Remote Upload Disk</span>
                        <select name="storage_disk" class="w-full rounded-2xl border border-white/10 bg-slate-950/50 px-4 py-3 text-sm text-white focus:border-violet-400/40 focus:outline-none">
                            <option value="">Use default remote disk ({{ config('backup.remote_disk') }})</option>
                            @foreach ($backupCenter['supported_remote_disks'] as $disk)
                                <option value="{{ $disk }}" @selected(old('storage_disk') === $disk)>{{ strtoupper($disk) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200 lg:col-span-2">
                        <input type="checkbox" name="include_media_copy" value="1" @checked(old('include_media_copy')) class="h-4 w-4 rounded border-white/20 bg-slate-950/60 text-violet-500 focus:ring-violet-500/40">
                        <span>Include media copy request flag
                            <span class="block text-xs text-slate-400">Default package still stores object manifest metadata only. Large media copy should stay an advanced separate workflow.</span>
                        </span>
                    </label>
                    <div class="lg:col-span-2 flex flex-wrap gap-3">
                        <button type="submit" class="primary-cta">Create Full System Backup</button>
                        <a href="#history" class="secondary-cta">Review Existing Packages</a>
                    </div>
                </form>
            </article>

            <article class="admin-card space-y-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Package Content</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Current package blueprint</h2>
                </div>
                <pre class="overflow-x-auto rounded-2xl bg-slate-950/60 p-4 text-xs leading-6 text-slate-300">vertexexam-backup/
database/database.sql.gz
manifests/backup-manifest.json
manifests/migrations.json
manifests/modules.json
manifests/environment-requirements.json
manifests/storage-manifest.json
manifests/application.json
checksums/sha256.json</pre>
                <div class="rounded-2xl border border-amber-400/25 bg-amber-500/10 px-4 py-3 text-sm leading-7 text-amber-100">
                    Never bundled: <span class="font-semibold text-white">.env, APP_KEY, DB password, AWS keys, OneSignal REST key, VAPID private key, logs, cache, sessions, node_modules, .git</span>
                </div>
            </article>
        </section>

        <section id="history" class="admin-card space-y-5">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Backup History Persistence</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Tracked backup records and workflow actions</h2>
                </div>
                <span class="rounded-full border border-white/10 bg-white/5 px-4 py-2 text-xs font-semibold uppercase tracking-[0.18em] text-slate-200">{{ count($records) }} record(s)</span>
            </div>

            @if (empty($records))
                <div class="rounded-[24px] border border-dashed border-white/10 bg-white/5 px-6 py-10 text-center">
                    <p class="text-lg font-semibold text-white">No backup records exist yet</p>
                    <p class="mt-2 text-sm text-slate-300">Use the create or upload/import actions to start persisting full backup history in the <code>admin_backups</code> table.</p>
                </div>
            @else
                <div class="overflow-hidden rounded-[24px] border border-white/10">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                            <thead class="bg-white/5 text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                                <tr>
                                    <th class="px-5 py-4">Backup</th>
                                    <th class="px-5 py-4">Type</th>
                                    <th class="px-5 py-4">Status</th>
                                    <th class="px-5 py-4">Stored At</th>
                                    <th class="px-5 py-4">Size</th>
                                    <th class="px-5 py-4">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10 bg-slate-950/30">
                                @foreach ($records as $record)
                                    <tr>
                                        <td class="px-5 py-4 align-top">
                                            <p class="font-semibold text-white">{{ $record['public_id'] }}</p>
                                            <p class="mt-1 text-sm text-slate-300">{{ $record['label'] ?: 'No custom label' }}</p>
                                            <p class="mt-1 break-all font-mono text-xs text-slate-500">{{ $record['storage_path'] ?: 'Path pending' }}</p>
                                        </td>
                                        <td class="px-5 py-4 align-top text-slate-300">{{ str($record['backup_type'])->replace('_', ' ')->title() }}</td>
                                        <td class="px-5 py-4 align-top">
                                            <span class="rounded-full border px-3 py-1 text-xs font-semibold uppercase tracking-[0.16em] {{ $tone($record['status']) }}">{{ $record['status'] }}</span>
                                            @if ($record['failure_message'])
                                                <p class="mt-2 max-w-xs text-xs leading-5 text-rose-100">{{ $record['failure_message'] }}</p>
                                            @endif
                                        </td>
                                        <td class="px-5 py-4 align-top text-slate-300">
                                            <p>{{ $record['completed_at_label'] }}</p>
                                            <p class="mt-1 text-xs text-slate-500">Created by {{ $record['creator_name'] }}</p>
                                        </td>
                                        <td class="px-5 py-4 align-top text-slate-300">
                                            <p>{{ $record['size_label'] }}</p>
                                            @if ($record['checksum_sha256'])
                                                <p class="mt-1 break-all font-mono text-xs text-slate-500">{{ $record['checksum_sha256'] }}</p>
                                            @endif
                                        </td>
                                        <td class="px-5 py-4 align-top">
                                            <div class="flex min-w-[210px] flex-col gap-2">
                                                <form method="POST" action="{{ route('admin.backups.validate', $record['public_id']) }}">
                                                    @csrf
                                                    <button type="submit" class="secondary-cta w-full justify-center">Validate Package</button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.backups.dry-run', $record['public_id']) }}">
                                                    @csrf
                                                    <button type="submit" class="primary-cta w-full justify-center">Run Dry-Run Restore</button>
                                                </form>
                                                @if (request()->user()?->isSuperAdmin())
                                                    <a href="{{ route('admin.backups.restores.create', $record['public_id']) }}" class="secondary-cta w-full justify-center">Open Restore Wizard</a>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                    @if ($record['validation_report'] || $record['dry_run_report'])
                                        <tr>
                                            <td colspan="6" class="px-5 py-5">
                                                <div class="grid gap-4 xl:grid-cols-2">
                                                    @if ($record['validation_report'])
                                                        <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                                                            <div class="flex items-center justify-between gap-3">
                                                                <p class="text-sm font-semibold text-white">Validation Report</p>
                                                                <span class="rounded-full border px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.16em] {{ $tone($record['validation_report']['status']) }}">{{ $record['validation_report']['status'] }}</span>
                                                            </div>
                                                            <div class="mt-3 space-y-2">
                                                                @foreach (collect($record['validation_report']['checks'] ?? [])->take(6) as $check)
                                                                    <p class="text-xs leading-5 {{ $checkTone($check['status'] ?? null) }}">{{ strtoupper($check['status'] ?? 'info') }} · {{ $check['label'] ?? 'Check' }} · {{ $check['message'] ?? '' }}</p>
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    @endif
                                                    @if ($record['dry_run_report'])
                                                        <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                                                            <div class="flex items-center justify-between gap-3">
                                                                <p class="text-sm font-semibold text-white">Dry-Run Restore</p>
                                                                <span class="rounded-full border px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.16em] {{ $tone($record['dry_run_report']['status']) }}">{{ $record['dry_run_report']['status'] }}</span>
                                                            </div>
                                                            <div class="mt-3 space-y-2">
                                                                @foreach (collect($record['dry_run_report']['checks'] ?? [])->take(6) as $check)
                                                                    <p class="text-xs leading-5 {{ $checkTone($check['status'] ?? null) }}">{{ strtoupper($check['status'] ?? 'info') }} · {{ $check['label'] ?? 'Check' }} · {{ $check['message'] ?? '' }}</p>
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if (!empty($backupCenter['history']))
                <div class="rounded-[24px] border border-white/10 bg-slate-950/25 p-5">
                    <p class="text-sm font-semibold text-white">Filesystem discovery fallback</p>
                    <p class="mt-2 text-sm leading-6 text-slate-300">These packages were discovered directly from local backup directories, even if they were created before <code>admin_backups</code> persistence existed.</p>
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                            <thead class="text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                                <tr>
                                    <th class="px-4 py-3">Package</th>
                                    <th class="px-4 py-3">Source</th>
                                    <th class="px-4 py-3">Stored At</th>
                                    <th class="px-4 py-3">Size</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10">
                                @foreach ($backupCenter['history'] as $row)
                                    <tr>
                                        <td class="px-4 py-3 font-semibold text-white">{{ $row['name'] }}</td>
                                        <td class="px-4 py-3">{{ $row['source'] }}</td>
                                        <td class="px-4 py-3">{{ $row['created_at_label'] }}</td>
                                        <td class="px-4 py-3">{{ $row['size_label'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </section>

        @if (request()->user()?->isSuperAdmin())
            <section id="restore-center" class="grid gap-6 xl:grid-cols-[1.05fr_0.95fr]">
                <article class="admin-card space-y-5">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Guarded Restore Center</p>
                            <h2 class="mt-2 text-xl font-semibold text-white">Request, approve, and audit restore operations</h2>
                            <p class="mt-2 text-sm leading-7 text-slate-300">Real restore execution stays super-admin only, re-validates the selected package, uses typed confirmations, and queues work onto the dedicated backups worker.</p>
                        </div>
                        <a href="{{ route('admin.backups.restores.index') }}" class="primary-cta">Open Restore History</a>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-2">
                        <div class="rounded-[24px] border border-white/10 bg-slate-950/35 p-5">
                            <p class="text-sm font-semibold text-white">Recommended flow</p>
                            <ol class="mt-3 space-y-2 text-sm leading-6 text-slate-300">
                                <li>1. Validate backup package</li>
                                <li>2. Run dry-run restore report</li>
                                <li>3. Open restore wizard</li>
                                <li>4. Select allowlisted restore target</li>
                                <li>5. Queue restore on backups worker</li>
                            </ol>
                        </div>
                        <div class="rounded-[24px] border border-white/10 bg-slate-950/35 p-5">
                            <p class="text-sm font-semibold text-white">Emergency protections</p>
                            <ul class="mt-3 space-y-2 text-sm leading-6 text-slate-300">
                                <li>Fresh pre-restore backup before destructive mode</li>
                                <li>Maintenance mode + application write pause</li>
                                <li>Distributed restore lock</li>
                                <li>Smoke checks before success</li>
                                <li>Rollback-required state if current DB smoke checks fail</li>
                            </ul>
                        </div>
                    </div>
                </article>

                <article class="admin-card space-y-5">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Recent Restore Requests</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">Latest audit trail</h2>
                    </div>
                    @if (empty($backupCenter['restore_history']))
                        <p class="rounded-2xl border border-dashed border-white/10 bg-white/5 px-4 py-5 text-sm leading-7 text-slate-300">No restore requests recorded yet. The first restore request will appear here after you complete readiness and confirmation steps.</p>
                    @else
                        <div class="space-y-3">
                            @foreach ($backupCenter['restore_history'] as $restoreRecord)
                                <a href="{{ route('admin.backups.restores.show', $restoreRecord['public_id']) }}" class="block rounded-2xl border border-white/10 bg-white/5 px-4 py-3 transition hover:border-violet-400/30 hover:bg-violet-500/10">
                                    <div class="flex items-center justify-between gap-3">
                                        <p class="text-sm font-semibold text-white">{{ $restoreRecord['public_id'] }}</p>
                                        <span class="rounded-full border px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.16em] {{ $tone($restoreRecord['status']) }}">{{ $restoreRecord['status'] }}</span>
                                    </div>
                                    <p class="mt-2 text-sm text-slate-300">{{ str($restoreRecord['restore_mode'])->replace('_', ' ')->headline() }} · {{ $restoreRecord['target_connection_name'] ?: 'current default connection' }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ $restoreRecord['created_at_label'] }} · Requested by {{ $restoreRecord['requested_by'] }}</p>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </article>
            </section>
        @endif

        <section id="upload" class="grid gap-6 xl:grid-cols-2">
            <article class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Upload Backup</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Browser upload into quarantine, validation, then promotion</h2>
                    <p class="mt-2 text-sm leading-7 text-slate-300">Uploaded backups are stored in a quarantine directory first. They are never extracted into public storage. Validation checks ZIP structure, path traversal, checksum manifest, package metadata, and compatibility before moving to validated storage.</p>
                </div>
                <form method="POST" action="{{ route('admin.backups.upload.store') }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <label class="space-y-2 block">
                        <span class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Optional Label</span>
                        <input type="text" name="label" value="{{ old('label') }}" class="w-full rounded-2xl border border-white/10 bg-slate-950/50 px-4 py-3 text-sm text-white placeholder:text-slate-500 focus:border-violet-400/40 focus:outline-none">
                    </label>
                    <label class="space-y-2 block">
                        <span class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Expected SHA-256 Checksum</span>
                        <input type="text" name="expected_checksum" value="{{ old('expected_checksum') }}" placeholder="Optional 64-character checksum" class="w-full rounded-2xl border border-white/10 bg-slate-950/50 px-4 py-3 text-sm text-white placeholder:text-slate-500 focus:border-violet-400/40 focus:outline-none">
                    </label>
                    <label class="space-y-2 block">
                        <span class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">ZIP Package</span>
                        <input type="file" name="package" accept=".zip" class="block w-full rounded-2xl border border-white/10 bg-slate-950/50 px-4 py-3 text-sm text-white file:mr-4 file:rounded-xl file:border-0 file:bg-violet-500/20 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-violet-100">
                    </label>
                    <button type="submit" class="primary-cta">Upload Backup Package</button>
                </form>
            </article>

            <article class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Import Existing S3 Backup</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Bring an existing object into quarantine using configured credentials</h2>
                    <p class="mt-2 text-sm leading-7 text-slate-300">The form uses existing disk configuration and never asks for AWS secret keys. Object import remains read-only until validation completes and the package is promoted into validated local backup storage.</p>
                </div>
                <form method="POST" action="{{ route('admin.backups.import') }}" class="space-y-4">
                    @csrf
                    <label class="space-y-2 block">
                        <span class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Disk</span>
                        <select name="disk" class="w-full rounded-2xl border border-white/10 bg-slate-950/50 px-4 py-3 text-sm text-white focus:border-violet-400/40 focus:outline-none">
                            @foreach ($backupCenter['supported_remote_disks'] as $disk)
                                <option value="{{ $disk }}" @selected(old('disk', config('backup.remote_disk')) === $disk)>{{ strtoupper($disk) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="space-y-2 block">
                        <span class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Object Key</span>
                        <input type="text" name="object_key" value="{{ old('object_key') }}" placeholder="backups/20260620-prod.zip" class="w-full rounded-2xl border border-white/10 bg-slate-950/50 px-4 py-3 text-sm text-white placeholder:text-slate-500 focus:border-violet-400/40 focus:outline-none">
                    </label>
                    <label class="space-y-2 block">
                        <span class="text-xs font-semibold uppercase tracking-[0.18em] text-slate-400">Expected SHA-256 Checksum</span>
                        <input type="text" name="expected_checksum" value="{{ old('expected_checksum') }}" placeholder="Optional 64-character checksum" class="w-full rounded-2xl border border-white/10 bg-slate-950/50 px-4 py-3 text-sm text-white placeholder:text-slate-500 focus:border-violet-400/40 focus:outline-none">
                    </label>
                    <button type="submit" class="secondary-cta">Import Existing Backup</button>
                </form>
            </article>
        </section>

        <section id="restore" class="grid gap-6 xl:grid-cols-[1.1fr_0.9fr]">
            <article class="admin-card space-y-5">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Dry-Run Restore</p>
                        <h2 class="mt-2 text-xl font-semibold text-white">Validate restore impact without touching production data</h2>
                        <p class="mt-2 text-sm leading-7 text-slate-300">Dry run checks SQL readability, required tables, disk space, database connection, migration compatibility, environment keys, and S3/media readiness. It does not write into production tables.</p>
                    </div>
                    <span class="rounded-full border px-4 py-2 text-xs font-semibold uppercase tracking-[0.18em] {{ $tone($overview['restore_access']) }}">{{ $overview['restore_access'] }}</span>
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="rounded-[24px] border border-white/10 bg-slate-950/35 p-5">
                        <p class="text-sm font-semibold text-white">Mandatory restore controls</p>
                        <ul class="mt-3 space-y-2 text-sm leading-6 text-slate-300">
                            <li>Super Admin only for real full restore</li>
                            <li>Fresh pre-restore backup</li>
                            <li>Typed confirmation: <span class="font-semibold text-white">RESTORE FULL SYSTEM</span></li>
                            <li>Maintenance mode</li>
                            <li>Queue pause + scheduler lock</li>
                            <li>Post-restore cache rebuild + smoke tests</li>
                        </ul>
                    </div>
                    <div class="rounded-[24px] border border-white/10 bg-slate-950/35 p-5">
                        <p class="text-sm font-semibold text-white">Safer AWS migration path</p>
                        <ol class="mt-3 space-y-2 text-sm leading-6 text-slate-300">
                            <li>1. Create fresh full system backup package</li>
                            <li>2. Validate package and run dry run</li>
                            <li>3. Restore into fresh RDS / staging database</li>
                            <li>4. Test app on new AWS environment</li>
                            <li>5. Switch production DB connection only after QA passes</li>
                        </ol>
                    </div>
                </div>
            </article>

            <article class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Validation Pipeline</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Checks before any restore is considered safe</h2>
                </div>
                <ol class="space-y-3 text-sm leading-7 text-slate-300">
                    <li>1. ZIP package structure and path traversal protection</li>
                    <li>2. Checksum manifest verification</li>
                    <li>3. Backup manifest, app version, and PHP/Laravel compatibility review</li>
                    <li>4. SQL readability and required table sample detection</li>
                    <li>5. Migration compatibility, environment keys, disk space, and S3 readiness</li>
                </ol>
            </article>
        </section>

        <section id="scheduled" class="grid gap-6 xl:grid-cols-2">
            <article class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Scheduled Backups</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Detected scheduler wiring</h2>
                </div>
                <div class="rounded-[24px] border border-white/10 bg-white/5 p-5">
                    <p class="text-sm text-slate-300">
                        @if ($schedule['configured'])
                            {{ $schedule['count'] }} backup/restore scheduler event(s) detected.
                        @else
                            No dedicated backup or restore scheduler event detected yet.
                        @endif
                    </p>
                    <div class="mt-4 space-y-3">
                        @forelse ($schedule['events'] as $event)
                            <div class="rounded-2xl border border-white/10 bg-slate-950/40 px-4 py-3">
                                <p class="text-sm font-semibold text-white">{{ $event['description'] ?: 'Backup command' }}</p>
                                <p class="mt-1 break-all font-mono text-xs text-slate-400">{{ $event['command'] }}</p>
                                <p class="mt-1 text-xs text-slate-500">Cron: {{ $event['expression'] }}</p>
                            </div>
                        @empty
                            <div class="rounded-2xl border border-dashed border-white/10 bg-slate-950/20 px-4 py-4 text-sm text-slate-300">Recommended cadence: daily DB backup, weekly full package, monthly long-term retention.</div>
                        @endforelse
                    </div>
                </div>
            </article>

            <article class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">AWS Launch Readiness</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Environment assumptions that matter before autoscaling</h2>
                </div>
                <div class="grid gap-3">
                    @foreach ([
                        'Database should be on RDS',
                        'Uploads/media should be on S3',
                        'Sessions should use database or Redis',
                        'Cache should use Redis',
                        'Queues should use Redis or SQS',
                        'APP_KEY must stay identical on all EC2 instances',
                        'Scheduler must run from one controlled executor',
                        'No permanent business data should remain only on EC2 local disk',
                    ] as $line)
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">{{ $line }}</div>
                    @endforeach
                </div>
            </article>
        </section>

        <section id="migration-package" class="grid gap-6 xl:grid-cols-[0.9fr_1.1fr]">
            <article class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Compatibility Facts</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Current runtime summary</h2>
                </div>
                <div class="grid gap-3">
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">Environment: <span class="font-semibold text-white">{{ $sourceManifest['environment'] }}</span></div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">Laravel version: <span class="font-semibold text-white">{{ $sourceManifest['application_version'] }}</span></div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">PHP version: <span class="font-semibold text-white">{{ $sourceManifest['php_version'] }}</span></div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">Migration count: <span class="font-semibold text-white">{{ $migration['count'] }}</span></div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-slate-200">Latest migration batch: <span class="font-semibold text-white">{{ $migration['latest_batch'] ?? 'n/a' }}</span></div>
                </div>
            </article>

            <article class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Required Environment Keys</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Only key names are tracked, never secret values</h2>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($backupCenter['required_env_keys'] as $key)
                        <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm font-semibold text-white">{{ $key }}</div>
                    @endforeach
                </div>
            </article>
        </section>

        <section id="restore-logs" class="grid gap-6 xl:grid-cols-2">
            <article class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Restore Reports</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Detected restore and dry-run artifacts</h2>
                </div>
                @if (empty($backupCenter['restore_logs']))
                    <p class="rounded-2xl border border-dashed border-white/10 bg-white/5 px-4 py-5 text-sm leading-7 text-slate-300">No restore log or dry-run artifact files were detected yet.</p>
                @else
                    <div class="space-y-3">
                        @foreach ($backupCenter['restore_logs'] as $log)
                            <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3">
                                <p class="font-semibold text-white">{{ $log['name'] }}</p>
                                <p class="mt-1 text-sm text-slate-300">{{ $log['size_label'] }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $log['created_at_label'] }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </article>

            <article id="settings" class="admin-card space-y-5">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.24em] text-violet-300/75">Operational Settings</p>
                    <h2 class="mt-2 text-xl font-semibold text-white">Storage, queue, and runtime controls</h2>
                </div>
                <div class="space-y-3 text-sm text-slate-300">
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3"><span class="font-semibold text-white">Backup root:</span> <span class="break-all">{{ $paths['backup_root'] }}</span></div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3"><span class="font-semibold text-white">Validated root:</span> <span class="break-all">{{ $paths['validated_root'] }}</span></div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3"><span class="font-semibold text-white">Quarantine root:</span> <span class="break-all">{{ $paths['quarantine_root'] }}</span></div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3"><span class="font-semibold text-white">Restore root:</span> <span class="break-all">{{ $paths['restore_root'] }}</span></div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3"><span class="font-semibold text-white">Default storage provider:</span> {{ $settings['storage_provider'] }}</div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3"><span class="font-semibold text-white">Queue driver:</span> {{ $settings['queue_driver'] }}</div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3"><span class="font-semibold text-white">Session driver:</span> {{ $settings['session_driver'] }}</div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3"><span class="font-semibold text-white">Cache driver:</span> {{ $settings['cache_driver'] }}</div>
                    <div class="rounded-2xl border border-white/10 bg-white/5 px-4 py-3"><span class="font-semibold text-white">S3:</span> {{ $settings['s3']['status'] }} · Bucket {{ $settings['s3']['bucket'] }} · Region {{ $settings['s3']['region'] }}</div>
                </div>
            </article>
        </section>
    </div>
</x-layouts.admin>
