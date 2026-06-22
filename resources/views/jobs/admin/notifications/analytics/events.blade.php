<x-layouts.jobs-admin title="Event Performance" :sidebar-items="$sidebarItems">
    @include('jobs.admin.notifications.analytics._styles')

    <div class="jobs-analytics-page">
        <section class="jobs-analytics-card jobs-analytics-header">
            <div>
                <p class="jobs-analytics-eyebrow">Jobs Notifications</p>
                <h1 class="jobs-analytics-title">Event Performance</h1>
                <p class="jobs-analytics-sub">Compare how different lifecycle event types perform in audience size, sends, failures, and click activity.</p>
            </div>
        </section>

        @include('jobs.admin.notifications.analytics._toolbar')

        <section class="jobs-analytics-card jobs-analytics-panel">
            <h2 class="jobs-analytics-panel__title">Lifecycle Event Metrics</h2>
            <div class="jobs-analytics-tablewrap">
                <table class="jobs-analytics-table">
                    <thead>
                        <tr>
                            <th>Event Type</th>
                            <th>Campaigns</th>
                            <th>Avg Audience</th>
                            <th>Sent</th>
                            <th>Failure Rate</th>
                            <th>Clicks</th>
                            <th>Click Rate</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td><p class="jobs-analytics-table__title">{{ \App\Support\Jobs\JobAlertOptions::eventTypeLabels()[$row['event_type']] ?? ucfirst(str_replace('_', ' ', $row['event_type'])) }}</p></td>
                                <td>{{ number_format((int) $row['campaign_count']) }}</td>
                                <td>{{ number_format((float) $row['average_audience'], 2) }}</td>
                                <td>{{ number_format((int) $row['sent_count']) }}</td>
                                <td>{{ number_format((float) $row['failure_rate'] * 100, 1) }}%</td>
                                <td>{{ number_format((int) $row['click_count']) }}</td>
                                <td>{{ number_format((float) $row['click_rate'] * 100, 1) }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="jobs-analytics-empty">No event analytics available yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.jobs-admin>
