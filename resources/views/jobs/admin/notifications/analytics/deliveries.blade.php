<x-layouts.jobs-admin title="Delivery Health" :sidebar-items="$sidebarItems">
    @include('jobs.admin.notifications.analytics._styles')

    <div class="jobs-analytics-page">
        <section class="jobs-analytics-card jobs-analytics-header">
            <div>
                <p class="jobs-analytics-eyebrow">Jobs Notifications</p>
                <h1 class="jobs-analytics-title">Delivery Health</h1>
                <p class="jobs-analytics-sub">Inspect delivery status, provider, attempt history, retry state, and failure categories without exposing raw web endpoints or OneSignal subscription IDs.</p>
            </div>
        </section>

        @include('jobs.admin.notifications.analytics._toolbar')

        <section class="jobs-analytics-card jobs-analytics-panel">
            <h2 class="jobs-analytics-panel__title">Deliveries</h2>
            <div class="jobs-analytics-tablewrap">
                <table class="jobs-analytics-table">
                    <thead>
                        <tr>
                            <th>Delivery</th>
                            <th>Status</th>
                            <th>Provider</th>
                            <th>Attempts</th>
                            <th>Failure</th>
                            <th>Next Retry</th>
                            <th>Device</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($deliveries as $delivery)
                            <tr>
                                <td>
                                    <p class="jobs-analytics-table__title">{{ $delivery->public_id }}</p>
                                    <p class="jobs-analytics-table__meta">{{ $delivery->campaign?->title ?? 'Campaign removed' }}</p>
                                </td>
                                <td><span class="jobs-analytics-chip jobs-analytics-tone--{{ in_array($delivery->status, ['sent', 'delivered'], true) ? 'green' : ($delivery->status === 'failed' ? 'red' : 'slate') }}">{{ str_replace('_', ' ', ucfirst($delivery->status)) }}</span></td>
                                <td>{{ strtoupper($delivery->provider ?: 'web_push') }}</td>
                                <td>{{ number_format((int) $delivery->attempt_count) }}</td>
                                <td>{{ $delivery->failure_category ? \App\Support\Jobs\JobNotificationFailureCategory::label($delivery->failure_category) : '—' }}</td>
                                <td>{{ optional($delivery->next_retry_at)->format('d M Y h:i A') ?? '—' }}</td>
                                <td>{{ $delivery->device?->masked_push_token ?? $delivery->device?->masked_endpoint ?? 'Removed' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="jobs-analytics-empty">No deliveries found for the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="jobs-analytics-pagination">{{ $deliveries->links() }}</div>
        </section>
    </div>
</x-layouts.jobs-admin>
