<x-layouts.admin
    title="System Health"
    eyebrow="Monitoring"
    heading="System Health"
    subheading="Track server health, application failures, and alert status without leaving the admin console."
>
    @php
        $snapshot = $latestSnapshot;
        $healthCards = [
            ['label' => 'Current CPU', 'value' => $snapshot?->current_cpu !== null ? number_format($snapshot->current_cpu, 2).'%' : 'n/a'],
            ['label' => 'CPU 1 Min Avg', 'value' => $snapshot?->cpu_1min_avg !== null ? number_format($snapshot->cpu_1min_avg, 2).'%' : 'n/a'],
            ['label' => 'Load Average (1m)', 'value' => $snapshot?->load_average_1min !== null ? number_format($snapshot->load_average_1min, 2) : 'n/a'],
            ['label' => 'RAM Usage', 'value' => $snapshot?->ram_usage !== null ? number_format($snapshot->ram_usage, 2).'%' : 'n/a'],
            ['label' => 'Disk Usage', 'value' => $snapshot?->disk_usage !== null ? number_format($snapshot->disk_usage, 2).'%' : 'n/a'],
            ['label' => 'DB Status', 'value' => strtoupper($snapshot?->db_status ?? 'unknown')],
            ['label' => 'Queue Status', 'value' => strtoupper($snapshot?->queue_status ?? 'unknown')],
            ['label' => 'Recent 500 Errors', 'value' => (string) ($snapshot?->recent_500_errors ?? 0)],
            ['label' => 'Payment Failures', 'value' => (string) ($snapshot?->payment_failures ?? 0)],
            ['label' => 'AI API Failures', 'value' => (string) ($snapshot?->ai_api_failures ?? 0)],
        ];
        $filters = ['all' => 'All', 'open' => 'Open', 'resolved' => 'Resolved', 'info' => 'Info', 'warning' => 'Warning', 'critical' => 'Critical'];
    @endphp

    <section class="admin-card">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Live Controls</h3>
                <p class="muted">Run an immediate health check, send a test alert email, or tune monitoring thresholds for production.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <form method="POST" action="{{ route('admin.system-health.refresh') }}">
                    @csrf
                    <button class="secondary-cta">Refresh Health Check</button>
                </form>
                <form method="POST" action="{{ route('admin.system-health.test-email') }}">
                    @csrf
                    <button class="secondary-cta">Send Test Email Alert</button>
                </form>
                <a href="{{ route('admin.system-health.settings.edit') }}" class="primary-cta">Open Monitoring Settings</a>
            </div>
        </div>
    </section>

    <section class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Current Health Snapshot</h3>
                <p class="muted">
                    @if ($snapshot?->checked_at)
                        Last checked at {{ $snapshot->checked_at->format('d M Y, h:i:s A') }}.
                    @else
                        No snapshot collected yet. Run the manual health check to initialize monitoring.
                    @endif
                </p>
            </div>
        </div>

        <div class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            @foreach ($healthCards as $card)
                <div class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                    <p class="text-xs uppercase tracking-[0.22em] text-slate-400">{{ $card['label'] }}</p>
                    <p class="mt-3 text-3xl font-semibold text-white">{{ $card['value'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <section class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Alert Settings Summary</h3>
                <p class="muted">Current thresholds and delivery settings used by the monitoring scheduler.</p>
            </div>
        </div>

        <div class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-5">
            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-200">
                <div class="text-slate-400">Admin Email</div>
                <div class="mt-2 break-all">{{ $settings->admin_email }}</div>
            </div>
            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-200">
                <div class="text-slate-400">CPU / RAM / Disk</div>
                <div class="mt-2">{{ $settings->cpu_threshold }}% / {{ $settings->ram_threshold }}% / {{ $settings->disk_threshold }}%</div>
            </div>
            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-200">
                <div class="text-slate-400">Cooldown</div>
                <div class="mt-2">{{ $settings->alert_cooldown_minutes }} minutes</div>
            </div>
            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-200">
                <div class="text-slate-400">Failure Thresholds</div>
                <div class="mt-2">Errors {{ $settings->error_threshold }}, Payments {{ $settings->payment_failure_threshold }}, AI {{ $settings->ai_failure_threshold }}</div>
            </div>
            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-200">
                <div class="text-slate-400">Email Alerts</div>
                <div class="mt-2">{{ $settings->enable_email_alerts ? 'Enabled' : 'Disabled' }}</div>
            </div>
        </div>
    </section>

    <section class="admin-card" style="margin-top:18px;">
        <div class="admin-section-head">
            <div class="admin-section-copy">
                <h3>Recent Alerts</h3>
                <p class="muted">Review active and resolved alerts, then resolve incidents once the underlying issue is fixed.</p>
            </div>
        </div>

        <div class="mt-5 flex flex-wrap gap-3 text-sm">
            @foreach ($filters as $filterKey => $filterLabel)
                <a href="{{ route('admin.system-health.index', ['filter' => $filterKey]) }}" class="btn ghost small {{ $filter === $filterKey ? '!bg-orange-500 !text-white' : '' }}">
                    {{ $filterLabel }}
                </a>
            @endforeach
        </div>

        <div class="mt-5 overflow-x-auto">
            <table class="min-w-full text-sm text-slate-200">
                <thead>
                    <tr class="border-b border-white/8 text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                        <th class="px-4 py-3">Alert</th>
                        <th class="px-4 py-3">Severity</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Source</th>
                        <th class="px-4 py-3">Metric</th>
                        <th class="px-4 py-3">Last Update</th>
                        <th class="px-4 py-3">Email</th>
                        <th class="px-4 py-3">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentAlerts as $alert)
                        <tr class="border-b border-white/6 align-top">
                            <td class="px-4 py-4">
                                <p class="font-semibold text-white">{{ $alert->title }}</p>
                                <p class="mt-1 max-w-xl text-slate-300">{{ $alert->message }}</p>
                            </td>
                            <td class="px-4 py-4">
                                <span class="rounded-full px-3 py-1 text-[11px] uppercase tracking-[0.18em] {{ $alert->severity === 'critical' ? 'bg-rose-500/15 text-rose-200' : ($alert->severity === 'warning' ? 'bg-amber-500/15 text-amber-200' : 'bg-sky-500/15 text-sky-200') }}">
                                    {{ $alert->severity }}
                                </span>
                            </td>
                            <td class="px-4 py-4">
                                <span class="rounded-full px-3 py-1 text-[11px] uppercase tracking-[0.18em] {{ $alert->status === 'resolved' ? 'bg-emerald-500/15 text-emerald-200' : 'bg-orange-500/15 text-orange-200' }}">
                                    {{ $alert->status }}
                                </span>
                            </td>
                            <td class="px-4 py-4">{{ $alert->source ?: 'n/a' }}</td>
                            <td class="px-4 py-4">{{ $alert->metric_value ?: 'n/a' }}</td>
                            <td class="px-4 py-4">
                                <div>{{ $alert->updated_at?->format('d M Y') }}</div>
                                <div class="mt-1 text-xs text-slate-400">{{ $alert->updated_at?->format('h:i:s A') }}</div>
                            </td>
                            <td class="px-4 py-4">
                                @if ($alert->email_sent_at)
                                    <div>{{ $alert->email_sent_at->format('d M Y') }}</div>
                                    <div class="mt-1 text-xs text-slate-400">{{ $alert->email_sent_at->format('h:i:s A') }}</div>
                                @else
                                    <span class="text-slate-400">Not sent</span>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                @if ($alert->status === 'open')
                                    <form method="POST" action="{{ route('admin.system-health.alerts.resolve', $alert) }}">
                                        @csrf
                                        @method('PUT')
                                        <button class="secondary-cta">Mark Resolved</button>
                                    </form>
                                @else
                                    <span class="text-slate-400">Closed</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-slate-400">No alerts found for this filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.admin>
