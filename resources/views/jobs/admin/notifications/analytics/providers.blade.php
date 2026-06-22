<x-layouts.jobs-admin title="Provider Health" :sidebar-items="$sidebarItems">
    @include('jobs.admin.notifications.analytics._styles')

    <div class="jobs-analytics-page">
        <section class="jobs-analytics-card jobs-analytics-header">
            <div>
                <p class="jobs-analytics-eyebrow">Jobs Notifications</p>
                <h1 class="jobs-analytics-title">Provider Health</h1>
                <p class="jobs-analytics-sub">Track web push and OneSignal request volume, failures, rate limits, timeout pressure, and recent operational status.</p>
            </div>
        </section>

        <section class="jobs-analytics-two-up">
            <article class="jobs-analytics-card jobs-analytics-panel">
                <h2 class="jobs-analytics-panel__title">Current Summary</h2>
                <div class="jobs-analytics-list">
                    @forelse ($summaries as $provider)
                        <div class="jobs-analytics-list__item">
                            <div>
                                <p class="jobs-analytics-list__label">{{ strtoupper($provider['provider']) }}</p>
                                <p class="jobs-analytics-list__meta">Accepted {{ number_format($provider['requests_accepted']) }} / {{ number_format($provider['requests_total']) }} · Timeouts {{ number_format($provider['timeout_count']) }} · Invalid subscriptions {{ number_format($provider['invalid_subscription_count']) }}</p>
                            </div>
                            <span class="jobs-analytics-chip {{ $provider['status'] === 'operational' ? 'jobs-analytics-tone--green' : ($provider['status'] === 'degraded' ? 'jobs-analytics-tone--orange' : 'jobs-analytics-tone--red') }}">{{ ucfirst($provider['status']) }}</span>
                        </div>
                    @empty
                        <div class="jobs-analytics-empty">Provider health metrics will appear after aggregated attempt history exists.</div>
                    @endforelse
                </div>
            </article>

            <article class="jobs-analytics-card jobs-analytics-panel">
                <h2 class="jobs-analytics-panel__title">Recent Provider Metric Rows</h2>
                <div class="jobs-analytics-tablewrap">
                    <table class="jobs-analytics-table">
                        <thead>
                            <tr>
                                <th>Hour</th>
                                <th>Provider</th>
                                <th>Channel</th>
                                <th>Total</th>
                                <th>Accepted</th>
                                <th>Failed</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recentMetrics as $metric)
                                <tr>
                                    <td>{{ optional($metric->metric_hour)->format('d M Y h:00 A') }}</td>
                                    <td>{{ strtoupper($metric->provider) }}</td>
                                    <td>{{ strtoupper($metric->channel) }}</td>
                                    <td>{{ number_format((int) $metric->requests_total) }}</td>
                                    <td>{{ number_format((int) $metric->requests_accepted) }}</td>
                                    <td>{{ number_format((int) $metric->requests_failed) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="jobs-analytics-empty">No provider metric rows found yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="jobs-analytics-pagination">{{ $recentMetrics->links() }}</div>
            </article>
        </section>
    </div>
</x-layouts.jobs-admin>
