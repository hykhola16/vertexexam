<x-layouts.jobs-admin title="Device Health" :sidebar-items="$sidebarItems">
    @include('jobs.admin.notifications.analytics._styles')

    <div class="jobs-analytics-page">
        <section class="jobs-analytics-card jobs-analytics-header">
            <div>
                <p class="jobs-analytics-eyebrow">Jobs Notifications</p>
                <h1 class="jobs-analytics-title">Device Health</h1>
                <p class="jobs-analytics-sub">Audit anonymous notification devices, last success/failure, permission state, and subscription health using masked identifiers only.</p>
            </div>
        </section>

        @include('jobs.admin.notifications.analytics._toolbar')

        <section class="jobs-analytics-grid">
            @foreach ([
                'Stale 90+ Days' => [$staleSummary['stale'] ?? 0, 'Devices not seen inside the stale window.'],
                'Inactive 30+ Days' => [$staleSummary['inactive_30_plus'] ?? 0, 'Recently quiet devices worth reviewing.'],
                'Old Disabled' => [$staleSummary['disabled_old'] ?? 0, 'Disabled devices eligible for retention cleanup review.'],
                'Visible Rows' => [$devices->total(), 'Devices returned by current filters.'],
            ] as $label => [$value, $meta])
                <article class="jobs-analytics-card jobs-analytics-stat">
                    <p class="jobs-analytics-stat__label">{{ $label }}</p>
                    <p class="jobs-analytics-stat__value">{{ number_format((int) $value) }}</p>
                    <p class="jobs-analytics-stat__meta">{{ $meta }}</p>
                </article>
            @endforeach
        </section>

        <section class="jobs-analytics-card jobs-analytics-panel">
            <h2 class="jobs-analytics-panel__title">Devices</h2>
            <div class="jobs-analytics-tablewrap">
                <table class="jobs-analytics-table">
                    <thead>
                        <tr>
                            <th>Device</th>
                            <th>Channel</th>
                            <th>Permission</th>
                            <th>Health</th>
                            <th>Last Seen</th>
                            <th>Failure Count</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($devices as $device)
                            <tr>
                                <td>
                                    <p class="jobs-analytics-table__title">{{ $device->public_id }}</p>
                                    <p class="jobs-analytics-table__meta">{{ $device->masked_push_token ?? $device->masked_endpoint ?? 'No credential stored' }}</p>
                                </td>
                                <td>{{ strtoupper($device->channel) }} · {{ strtoupper($device->provider ?: 'web_push') }}</td>
                                <td>{{ ucfirst($device->permission_status) }}</td>
                                <td>
                                    <span class="jobs-analytics-chip jobs-analytics-tone--{{ $device->health_summary['health'] === 'healthy' ? 'green' : ($device->health_summary['health'] === 'warning' ? 'orange' : ($device->health_summary['health'] === 'disabled' ? 'slate' : 'red')) }}">
                                        {{ ucfirst($device->health_summary['health']) }}
                                    </span>
                                    <p class="jobs-analytics-table__meta">{{ $device->health_summary['reason'] }}</p>
                                </td>
                                <td>{{ optional($device->last_seen_at)->format('d M Y h:i A') ?? '—' }}</td>
                                <td>{{ number_format((int) $device->failure_count) }}</td>
                                <td>
                                    <div class="jobs-analytics-table-actions">
                                        <form method="POST" action="{{ route('jobs.admin.notifications.devices.disable', $device) }}">
                                            @csrf
                                            <button type="submit" class="jobs-analytics-btn--danger">Disable</button>
                                        </form>
                                        <form method="POST" action="{{ route('jobs.admin.notifications.devices.reactivate', $device) }}">
                                            @csrf
                                            <button type="submit" class="jobs-analytics-btn">Reactivate</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="jobs-analytics-empty">No devices found for the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="jobs-analytics-pagination">{{ $devices->links() }}</div>
        </section>
    </div>
</x-layouts.jobs-admin>
