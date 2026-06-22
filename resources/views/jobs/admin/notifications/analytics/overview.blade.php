<x-layouts.jobs-admin title="Notification Analytics" :sidebar-items="$sidebarItems">
    @include('jobs.admin.notifications.analytics._styles')

    <div class="jobs-analytics-page">
        <section class="jobs-analytics-card jobs-analytics-header">
            <div>
                <p class="jobs-analytics-eyebrow">Jobs Notifications</p>
                <h1 class="jobs-analytics-title">Analytics Overview</h1>
                <p class="jobs-analytics-sub">Track anonymous device growth, web versus mobile split, campaign performance, provider health, retry backlog, and privacy-safe click activity without exposing raw push credentials.</p>
            </div>
            <div class="jobs-analytics-actions">
                <form method="POST" action="{{ route('jobs.admin.notifications.analytics.rebuild') }}">
                    @csrf
                    <button type="submit" class="jobs-analytics-btn">Rebuild Metrics</button>
                </form>
                <a href="{{ route('jobs.admin.notifications.analytics.export', ['type' => 'delivery-failures']) }}" class="jobs-analytics-btn">Export Failures</a>
                <a href="{{ route('jobs.admin.notifications.create') }}" class="jobs-analytics-btn--primary">Create Campaign</a>
            </div>
        </section>

        @if (session('status'))
            <div class="jobs-analytics-alert">{{ session('status') }}</div>
        @endif

        @php($criticalAlert = collect($openAlerts)->firstWhere('severity', 'critical'))
        @if ($criticalAlert)
            <section class="jobs-analytics-banner">
                <div>
                    <p class="jobs-analytics-banner__title">{{ $criticalAlert->title }}</p>
                    <p class="jobs-analytics-banner__copy">{{ $criticalAlert->message }}</p>
                </div>
                <div class="jobs-analytics-actions">
                    <a href="{{ route('jobs.admin.notifications.analytics.alerts') }}" class="jobs-analytics-btn">View Alerts</a>
                </div>
            </section>
        @endif

        @include('jobs.admin.notifications.analytics._toolbar')

        <section class="jobs-analytics-grid">
            @foreach ([
                'Active Devices' => [$overview['cards']['active_devices'] ?? 0, 'Web + mobile devices still eligible for sends.'],
                'Web Devices' => [$overview['cards']['web_devices'] ?? 0, 'Browser subscriptions currently active.'],
                'Mobile Devices' => [$overview['cards']['mobile_devices'] ?? 0, 'OneSignal mobile subscriptions currently active.'],
                'New Devices' => [$overview['cards']['new_devices'] ?? 0, 'Fresh registrations in the selected window.'],
                'Campaigns Sent' => [$overview['cards']['campaigns_sent'] ?? 0, 'Campaigns that reached the sending stage.'],
                'Queued' => [$overview['cards']['queued'] ?? 0, 'Delivery rows created for targeting.'],
                'Provider Accepted' => [$overview['cards']['provider_accepted'] ?? 0, 'Accepted by Web Push / OneSignal.'],
                'Retry Pending' => [$overview['cards']['retry_pending'] ?? 0, 'Retryable failures still waiting to run.'],
            ] as $label => [$value, $meta])
                <article class="jobs-analytics-card jobs-analytics-stat">
                    <p class="jobs-analytics-stat__label">{{ $label }}</p>
                    <p class="jobs-analytics-stat__value">{{ number_format((int) $value) }}</p>
                    <p class="jobs-analytics-stat__meta">{{ $meta }}</p>
                </article>
            @endforeach
        </section>

        <section class="jobs-analytics-panels">
            <article class="jobs-analytics-card jobs-analytics-panel">
                <h2 class="jobs-analytics-panel__title">Recent Campaign Performance</h2>
                <p class="jobs-analytics-panel__sub">Click rate is calculated as unique clicked devices divided by provider-accepted deliveries.</p>
                <div class="jobs-analytics-tablewrap">
                    <table class="jobs-analytics-table">
                        <thead>
                            <tr>
                                <th>Campaign</th>
                                <th>Channel</th>
                                <th>Matched</th>
                                <th>Accepted</th>
                                <th>Failed</th>
                                <th>Clicked</th>
                                <th>Click Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recentCampaigns as $campaign)
                                <tr>
                                    <td>
                                        <p class="jobs-analytics-table__title">{{ $campaign->title }}</p>
                                        <p class="jobs-analytics-table__meta">{{ $campaign->public_id }} · {{ $campaign->recruitment?->title ?? 'No recruitment' }}</p>
                                    </td>
                                    <td>{{ strtoupper(str_replace('_', ' ', $campaign->channel)) }}</td>
                                    <td>{{ number_format((int) optional($campaign->metric)->matched_count) }}</td>
                                    <td>{{ number_format((int) optional($campaign->metric)->provider_accepted_count) }}</td>
                                    <td>{{ number_format((int) optional($campaign->metric)->failed_count) }}</td>
                                    <td>{{ number_format((int) optional($campaign->metric)->clicked_count) }}</td>
                                    <td>{{ optional($campaign->metric)->click_rate !== null ? number_format((float) $campaign->metric->click_rate * 100, 1).'%' : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="jobs-analytics-empty">No campaign analytics available yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>

            <div class="jobs-analytics-list">
                <article class="jobs-analytics-card jobs-analytics-panel">
                    <h2 class="jobs-analytics-panel__title">Provider Health</h2>
                    <p class="jobs-analytics-panel__sub">Honest terminology only: provider acceptance is not the same as final device delivery.</p>
                    <div class="jobs-analytics-list">
                        @forelse ($providerHealth as $provider)
                            <div class="jobs-analytics-list__item">
                                <div>
                                    <p class="jobs-analytics-list__label">{{ strtoupper($provider['provider']) }}</p>
                                    <p class="jobs-analytics-list__meta">Accepted {{ number_format($provider['requests_accepted']) }} of {{ number_format($provider['requests_total']) }} requests · Avg latency {{ number_format($provider['average_latency_ms']) }} ms</p>
                                </div>
                                <span class="jobs-analytics-chip {{ $provider['status'] === 'operational' ? 'jobs-analytics-tone--green' : ($provider['status'] === 'degraded' ? 'jobs-analytics-tone--orange' : 'jobs-analytics-tone--red') }}">
                                    {{ ucfirst($provider['status']) }}
                                </span>
                            </div>
                        @empty
                            <div class="jobs-analytics-empty">Provider health data will appear after the first aggregated delivery attempts.</div>
                        @endforelse
                    </div>
                </article>

                <article class="jobs-analytics-card jobs-analytics-panel">
                    <h2 class="jobs-analytics-panel__title">Open Operational Alerts</h2>
                    <p class="jobs-analytics-panel__sub">Critical and warning conditions are deduplicated so the team can focus on actionable issues.</p>
                    <div class="jobs-analytics-list">
                        @forelse ($openAlerts as $alert)
                            <div class="jobs-analytics-list__item">
                                <div>
                                    <p class="jobs-analytics-list__label">{{ $alert->title }}</p>
                                    <p class="jobs-analytics-list__meta">{{ $alert->message }}</p>
                                </div>
                                <span class="jobs-analytics-chip {{ $alert->severity === 'critical' ? 'jobs-analytics-tone--red' : ($alert->severity === 'warning' ? 'jobs-analytics-tone--orange' : 'jobs-analytics-tone--blue') }}">
                                    {{ ucfirst($alert->severity) }}
                                </span>
                            </div>
                        @empty
                            <div class="jobs-analytics-empty">No open operational alerts right now.</div>
                        @endforelse
                    </div>
                </article>

                <article class="jobs-analytics-card jobs-analytics-panel">
                    <h2 class="jobs-analytics-panel__title">Queue Health</h2>
                    <p class="jobs-analytics-panel__sub">Notification analytics do not create a second queue system. This summary reads the existing queue table for notification queues only.</p>
                    <div class="jobs-analytics-kv">
                        <div class="jobs-analytics-kv__row">
                            <span class="jobs-analytics-kv__key">Pending notification jobs</span>
                            <span class="jobs-analytics-kv__value">{{ number_format((int) ($overview['queue_health']['pending_jobs'] ?? 0)) }}</span>
                        </div>
                        <div class="jobs-analytics-kv__row">
                            <span class="jobs-analytics-kv__key">Oldest pending job age</span>
                            <span class="jobs-analytics-kv__value">
                                @if (($overview['queue_health']['oldest_job_age_minutes'] ?? null) !== null)
                                    {{ number_format((int) $overview['queue_health']['oldest_job_age_minutes']) }} min
                                @else
                                    —
                                @endif
                            </span>
                        </div>
                        @foreach (($overview['queue_health']['queues'] ?? []) as $queue)
                            <div class="jobs-analytics-kv__row">
                                <span class="jobs-analytics-kv__key">{{ $queue->queue }}</span>
                                <span class="jobs-analytics-kv__value">{{ number_format((int) $queue->total) }}</span>
                            </div>
                        @endforeach
                    </div>
                </article>
            </div>
        </section>
    </div>
</x-layouts.jobs-admin>
