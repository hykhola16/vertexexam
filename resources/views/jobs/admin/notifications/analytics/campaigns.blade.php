<x-layouts.jobs-admin title="Campaign Analytics" :sidebar-items="$sidebarItems">
    @include('jobs.admin.notifications.analytics._styles')

    <div class="jobs-analytics-page">
        <section class="jobs-analytics-card jobs-analytics-header">
            <div>
                <p class="jobs-analytics-eyebrow">Jobs Notifications</p>
                <h1 class="jobs-analytics-title">Campaign Analytics</h1>
                <p class="jobs-analytics-sub">Review matched audience, provider-accepted deliveries, failures, clicks, and retry load for each jobs alert campaign.</p>
            </div>
            <div class="jobs-analytics-actions">
                <a href="{{ route('jobs.admin.notifications.analytics') }}" class="jobs-analytics-btn">Back to Overview</a>
            </div>
        </section>

        @include('jobs.admin.notifications.analytics._toolbar')

        <section class="jobs-analytics-card jobs-analytics-panel">
            <h2 class="jobs-analytics-panel__title">Campaigns</h2>
            <div class="jobs-analytics-tablewrap">
                <table class="jobs-analytics-table">
                    <thead>
                        <tr>
                            <th>Campaign</th>
                            <th>Status</th>
                            <th>Channel</th>
                            <th>Matched</th>
                            <th>Accepted</th>
                            <th>Failed</th>
                            <th>Clicked</th>
                            <th>Retries</th>
                            <th>Started</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($campaigns as $campaign)
                            <tr>
                                <td>
                                    <p class="jobs-analytics-table__title">{{ $campaign->title }}</p>
                                    <p class="jobs-analytics-table__meta">{{ $campaign->public_id }} · {{ $campaign->recruitment?->title ?? 'No recruitment linked' }}</p>
                                </td>
                                <td><span class="jobs-analytics-chip jobs-analytics-tone--purple">{{ str_replace('_', ' ', ucfirst($campaign->status)) }}</span></td>
                                <td>{{ strtoupper(str_replace('_', ' ', $campaign->channel)) }}</td>
                                <td>{{ number_format((int) optional($campaign->metric)->matched_count) }}</td>
                                <td>{{ number_format((int) optional($campaign->metric)->provider_accepted_count) }}</td>
                                <td>{{ number_format((int) optional($campaign->metric)->failed_count) }}</td>
                                <td>{{ number_format((int) optional($campaign->metric)->clicked_count) }}</td>
                                <td>{{ number_format((int) optional($campaign->metric)->retry_count) }}</td>
                                <td>{{ optional($campaign->started_at)->format('d M Y h:i A') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="jobs-analytics-empty">No campaigns found for the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="jobs-analytics-pagination">{{ $campaigns->links() }}</div>
        </section>
    </div>
</x-layouts.jobs-admin>
