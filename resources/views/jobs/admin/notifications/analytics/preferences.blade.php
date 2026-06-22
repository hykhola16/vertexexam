<x-layouts.jobs-admin title="Preference Insights" :sidebar-items="$sidebarItems">
    @include('jobs.admin.notifications.analytics._styles')

    <div class="jobs-analytics-page">
        <section class="jobs-analytics-card jobs-analytics-header">
            <div>
                <p class="jobs-analytics-eyebrow">Jobs Notifications</p>
                <h1 class="jobs-analytics-title">Preference Insights</h1>
                <p class="jobs-analytics-sub">Count device preferences, not people. These rankings stay anonymous and only show what topics or job streams devices opted into.</p>
            </div>
        </section>

        <section class="jobs-analytics-grid">
            <article class="jobs-analytics-card jobs-analytics-stat">
                <p class="jobs-analytics-stat__label">Total Preferences</p>
                <p class="jobs-analytics-stat__value">{{ number_format((int) ($insights['total_preferences'] ?? 0)) }}</p>
                <p class="jobs-analytics-stat__meta">All active and historic preference rows.</p>
            </article>
            <article class="jobs-analytics-card jobs-analytics-stat">
                <p class="jobs-analytics-stat__label">Avg / Device</p>
                <p class="jobs-analytics-stat__value">{{ number_format((float) ($insights['average_preferences_per_device'] ?? 0), 2) }}</p>
                <p class="jobs-analytics-stat__meta">Average number of preferences saved per anonymous device.</p>
            </article>
        </section>

        <section class="jobs-analytics-two-up">
            @foreach ([
                'Most Followed Organizations' => $insights['most_followed_organizations'] ?? collect(),
                'Most Followed States' => $insights['most_followed_states'] ?? collect(),
                'Most Followed Categories' => $insights['most_followed_categories'] ?? collect(),
                'Event Type Preferences' => $insights['event_type_preferences'] ?? collect(),
            ] as $title => $rows)
                <article class="jobs-analytics-card jobs-analytics-panel">
                    <h2 class="jobs-analytics-panel__title">{{ $title }}</h2>
                    <div class="jobs-analytics-list">
                        @forelse ($rows as $row)
                            <div class="jobs-analytics-list__item">
                                <div>
                                    <p class="jobs-analytics-list__label">{{ $row->organization_name ?? $row->state_name ?? $row->category_name ?? $row->event_type ?? 'Unknown' }}</p>
                                    <p class="jobs-analytics-list__meta">
                                        @if (isset($row->total))
                                            {{ number_format((int) $row->total) }} device preferences
                                        @else
                                            Enabled {{ number_format((int) $row->enabled_total) }} · Disabled {{ number_format((int) $row->disabled_total) }}
                                        @endif
                                    </p>
                                </div>
                            </div>
                        @empty
                            <div class="jobs-analytics-empty">No ranking data available yet.</div>
                        @endforelse
                    </div>
                </article>
            @endforeach
        </section>
    </div>
</x-layouts.jobs-admin>
