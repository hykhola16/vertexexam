<x-layouts.jobs-admin title="Retry Dashboard" :sidebar-items="$sidebarItems">
    @include('jobs.admin.notifications.analytics._styles')

    <div class="jobs-analytics-page">
        <section class="jobs-analytics-card jobs-analytics-header">
            <div>
                <p class="jobs-analytics-eyebrow">Jobs Notifications</p>
                <h1 class="jobs-analytics-title">Retry Dashboard</h1>
                <p class="jobs-analytics-sub">Process only eligible transient failures. Permanent failures like invalid subscriptions or permission revocations stay out of the retry queue.</p>
            </div>
            <div class="jobs-analytics-actions">
                <form method="POST" action="{{ route('jobs.admin.notifications.retries.process') }}">
                    @csrf
                    <button type="submit" class="jobs-analytics-btn--primary">Retry All Due</button>
                </form>
            </div>
        </section>

        <section class="jobs-analytics-grid">
            @foreach ([
                'Due Now' => [$dueNowCount, 'Deliveries ready for immediate retry.'],
                'Scheduled Later' => [$scheduledLaterCount, 'Retryable deliveries waiting for backoff window.'],
                'Retry Exhausted' => [$retryExhaustedCount, 'Deliveries that hit the retry attempt limit.'],
                'Failed Rows' => [$deliveries->total(), 'Failed deliveries in the current filtered result.'],
            ] as $label => [$value, $meta])
                <article class="jobs-analytics-card jobs-analytics-stat">
                    <p class="jobs-analytics-stat__label">{{ $label }}</p>
                    <p class="jobs-analytics-stat__value">{{ number_format((int) $value) }}</p>
                    <p class="jobs-analytics-stat__meta">{{ $meta }}</p>
                </article>
            @endforeach
        </section>

        <section class="jobs-analytics-card jobs-analytics-panel">
            <h2 class="jobs-analytics-panel__title">Retryable Deliveries</h2>
            <div class="jobs-analytics-tablewrap">
                <table class="jobs-analytics-table">
                    <thead>
                        <tr>
                            <th>Delivery</th>
                            <th>Failure</th>
                            <th>Attempts</th>
                            <th>Next Retry</th>
                            <th>Retryable</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($deliveries as $delivery)
                            <tr>
                                <td>
                                    <p class="jobs-analytics-table__title">{{ $delivery->public_id }}</p>
                                    <p class="jobs-analytics-table__meta">{{ $delivery->campaign?->title ?? 'Campaign removed' }}</p>
                                </td>
                                <td>{{ $delivery->failure_category ? \App\Support\Jobs\JobNotificationFailureCategory::label($delivery->failure_category) : '—' }}</td>
                                <td>{{ number_format((int) $delivery->attempt_count) }}</td>
                                <td>{{ optional($delivery->next_retry_at)->format('d M Y h:i A') ?? '—' }}</td>
                                <td><span class="jobs-analytics-chip {{ $delivery->is_retryable ? 'jobs-analytics-tone--green' : 'jobs-analytics-tone--slate' }}">{{ $delivery->is_retryable ? 'Yes' : 'No' }}</span></td>
                                <td>
                                    <div class="jobs-analytics-table-actions">
                                        <form method="POST" action="{{ route('jobs.admin.notifications.retries.retry', $delivery) }}">
                                            @csrf
                                            <button type="submit" class="jobs-analytics-btn">Retry</button>
                                        </form>
                                        <form method="POST" action="{{ route('jobs.admin.notifications.retries.cancel', $delivery) }}">
                                            @csrf
                                            <button type="submit" class="jobs-analytics-btn--danger">Cancel</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="jobs-analytics-empty">No failed deliveries found for the selected range.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="jobs-analytics-pagination">{{ $deliveries->links() }}</div>
        </section>
    </div>
</x-layouts.jobs-admin>
