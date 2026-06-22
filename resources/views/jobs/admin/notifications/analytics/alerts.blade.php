<x-layouts.jobs-admin title="Operational Alerts" :sidebar-items="$sidebarItems">
    @include('jobs.admin.notifications.analytics._styles')

    <div class="jobs-analytics-page">
        <section class="jobs-analytics-card jobs-analytics-header">
            <div>
                <p class="jobs-analytics-eyebrow">Jobs Notifications</p>
                <h1 class="jobs-analytics-title">Operational Alerts</h1>
                <p class="jobs-analytics-sub">Review deduplicated health alerts for provider degradation, retry backlog, stuck campaigns, and other notification operations concerns.</p>
            </div>
        </section>

        <section class="jobs-analytics-card jobs-analytics-panel">
            <h2 class="jobs-analytics-panel__title">Alert Feed</h2>
            <div class="jobs-analytics-tablewrap">
                <table class="jobs-analytics-table">
                    <thead>
                        <tr>
                            <th>Alert</th>
                            <th>Severity</th>
                            <th>Status</th>
                            <th>Provider</th>
                            <th>Triggered</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($alerts as $alert)
                            <tr>
                                <td>
                                    <p class="jobs-analytics-table__title">{{ $alert->title }}</p>
                                    <p class="jobs-analytics-table__meta">{{ $alert->message }}</p>
                                </td>
                                <td><span class="jobs-analytics-chip {{ $alert->severity === 'critical' ? 'jobs-analytics-tone--red' : ($alert->severity === 'warning' ? 'jobs-analytics-tone--orange' : 'jobs-analytics-tone--blue') }}">{{ ucfirst($alert->severity) }}</span></td>
                                <td>{{ ucfirst($alert->status) }}</td>
                                <td>{{ $alert->provider ? strtoupper($alert->provider) : '—' }}</td>
                                <td>{{ optional($alert->triggered_at)->format('d M Y h:i A') ?? '—' }}</td>
                                <td>
                                    <div class="jobs-analytics-table-actions">
                                        <form method="POST" action="{{ route('jobs.admin.notifications.alerts.acknowledge', $alert) }}">
                                            @csrf
                                            <button type="submit" class="jobs-analytics-btn">Acknowledge</button>
                                        </form>
                                        <form method="POST" action="{{ route('jobs.admin.notifications.alerts.resolve', $alert) }}">
                                            @csrf
                                            <button type="submit" class="jobs-analytics-btn--danger">Resolve</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="jobs-analytics-empty">No operational alerts found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="jobs-analytics-pagination">{{ $alerts->links() }}</div>
        </section>
    </div>
</x-layouts.jobs-admin>
