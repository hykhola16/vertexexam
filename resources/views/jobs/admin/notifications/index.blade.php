@php
    $statusTone = [
        'draft' => ['bg' => '#F1F5F9', 'text' => '#475569'],
        'scheduled' => ['bg' => '#DBEAFE', 'text' => '#1D4ED8'],
        'queued' => ['bg' => '#E0E7FF', 'text' => '#4338CA'],
        'processing' => ['bg' => '#FEF3C7', 'text' => '#B45309'],
        'completed' => ['bg' => '#DCFCE7', 'text' => '#15803D'],
        'partially_failed' => ['bg' => '#FFEDD5', 'text' => '#C2410C'],
        'failed' => ['bg' => '#FEE2E2', 'text' => '#B91C1C'],
        'cancelled' => ['bg' => '#F1F5F9', 'text' => '#64748B'],
    ];
@endphp

<x-layouts.jobs-admin title="Jobs Notifications" :sidebar-items="$sidebarItems">
    <style>
        .jobs-notify-page { display: grid; gap: 16px; }
        .jobs-notify-card { background: #fff; border: 1px solid #ECEFFA; border-radius: 22px; box-shadow: 0 10px 30px rgba(31,41,55,.04); }
        .jobs-notify-header { padding: 22px 24px; display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; align-items: flex-start; }
        .jobs-notify-eyebrow { margin: 0 0 6px; font-size: 11px; letter-spacing: 1.7px; text-transform: uppercase; font-weight: 800; color: #7C3AED; }
        .jobs-notify-title { margin: 0 0 8px; font-size: 30px; line-height: 1.12; font-weight: 800; color: #0F172A; }
        .jobs-notify-sub { margin: 0; font-size: 13px; line-height: 1.7; color: #64748B; max-width: 780px; }
        .jobs-notify-header__actions { display: flex; gap: 12px; flex-wrap: wrap; }
        .jobs-notify-btn,
        .jobs-notify-btn--primary { min-height: 44px; padding: 0 18px; border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700; }
        .jobs-notify-btn { border: 1px solid #E6EBF5; background: #fff; color: #0F172A; }
        .jobs-notify-btn--primary { border: 0; color: #fff; background: linear-gradient(135deg, #F97316 0%, #FB923C 100%); box-shadow: 0 14px 28px rgba(249,115,22,.22); }
        .jobs-notify-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
        .jobs-notify-stat { padding: 18px; }
        .jobs-notify-stat__label { margin: 0 0 8px; font-size: 11px; font-weight: 800; letter-spacing: 1.5px; text-transform: uppercase; color: #7C8DB5; }
        .jobs-notify-stat__value { margin: 0 0 4px; font-size: 28px; font-weight: 900; color: #0F172A; }
        .jobs-notify-stat__meta { margin: 0; font-size: 12px; color: #64748B; }
        .jobs-notify-grid { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 16px; }
        .jobs-notify-tablewrap { overflow-x: auto; }
        .jobs-notify-table { width: 100%; border-collapse: collapse; min-width: 960px; }
        .jobs-notify-table th, .jobs-notify-table td { padding: 14px 16px; border-bottom: 1px solid #EEF2F7; text-align: left; vertical-align: top; font-size: 12.5px; }
        .jobs-notify-table th { font-size: 11px; letter-spacing: 1.4px; text-transform: uppercase; color: #7C8DB5; font-weight: 800; white-space: nowrap; }
        .jobs-notify-table__title { margin: 0 0 5px; font-size: 14px; font-weight: 800; color: #0F172A; }
        .jobs-notify-table__meta { margin: 0; font-size: 12px; color: #64748B; line-height: 1.6; }
        .jobs-notify-badge { display: inline-flex; align-items: center; justify-content: center; padding: 6px 10px; border-radius: 999px; font-size: 10.5px; font-weight: 800; white-space: nowrap; }
        .jobs-notify-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .jobs-notify-link { color: #5B21B6; font-weight: 700; }
        .jobs-notify-side { padding: 18px; display: grid; gap: 14px; align-self: start; }
        .jobs-notify-side__title { margin: 0; font-size: 18px; font-weight: 800; color: #0F172A; }
        .jobs-notify-side__sub { margin: 4px 0 0; font-size: 12px; color: #64748B; line-height: 1.6; }
        .jobs-notify-event { border: 1px solid #EEF2F7; border-radius: 18px; padding: 15px; background: #FBFCFF; }
        .jobs-notify-event__title { margin: 0 0 6px; font-size: 14px; font-weight: 800; color: #0F172A; }
        .jobs-notify-event__meta { margin: 0; font-size: 12px; color: #64748B; line-height: 1.6; }
        .jobs-notify-alert { padding: 14px 16px; border-radius: 16px; background: #F8FAFC; border: 1px solid #E5EAF5; color: #475569; font-size: 12px; line-height: 1.65; }
        @media (max-width: 1080px) { .jobs-notify-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } .jobs-notify-grid { grid-template-columns: 1fr; } }
        @media (max-width: 640px) { .jobs-notify-header, .jobs-notify-stat, .jobs-notify-side { padding: 16px; } .jobs-notify-title { font-size: 24px; } .jobs-notify-stats { grid-template-columns: 1fr; } .jobs-notify-header__actions { width: 100%; } .jobs-notify-btn, .jobs-notify-btn--primary { width: 100%; } }
    </style>

    @php
        $totalCampaigns = $campaigns->total();
        $drafts = $campaigns->where('status', 'draft')->count();
        $scheduled = $campaigns->where('status', 'scheduled')->count();
        $processing = $campaigns->where('status', 'processing')->count();
    @endphp

    <div class="jobs-notify-page">
        <section class="jobs-notify-card jobs-notify-header">
            <div>
                <p class="jobs-notify-eyebrow">Jobs Alerts Console</p>
                <h1 class="jobs-notify-title">Anonymous Device Notification Campaigns</h1>
                <p class="jobs-notify-sub">Review lifecycle-triggered events, draft targeted campaigns, preview matched anonymous devices, and queue delivery without coupling jobs alerts to any user login flow.</p>
            </div>
            <div class="jobs-notify-header__actions">
                <a href="{{ route('jobs.admin.dashboard') }}" class="jobs-notify-btn">Back to Dashboard</a>
                <a href="{{ route('jobs.admin.notifications.create') }}" class="jobs-notify-btn--primary">Create Campaign</a>
            </div>
        </section>

        @if (session('status'))
            <div class="jobs-notify-alert">{{ session('status') }}</div>
        @endif

        <section class="jobs-notify-stats">
            <article class="jobs-notify-card jobs-notify-stat">
                <p class="jobs-notify-stat__label">Campaigns</p>
                <p class="jobs-notify-stat__value">{{ $totalCampaigns }}</p>
                <p class="jobs-notify-stat__meta">Paginated campaigns in this console.</p>
            </article>
            <article class="jobs-notify-card jobs-notify-stat">
                <p class="jobs-notify-stat__label">Drafts</p>
                <p class="jobs-notify-stat__value">{{ $drafts }}</p>
                <p class="jobs-notify-stat__meta">Ready for review, preview, or manual send.</p>
            </article>
            <article class="jobs-notify-card jobs-notify-stat">
                <p class="jobs-notify-stat__label">Scheduled</p>
                <p class="jobs-notify-stat__value">{{ $scheduled }}</p>
                <p class="jobs-notify-stat__meta">Pending scheduler dispatch only after admin confirmation.</p>
            </article>
            <article class="jobs-notify-card jobs-notify-stat">
                <p class="jobs-notify-stat__label">Processing</p>
                <p class="jobs-notify-stat__value">{{ $processing }}</p>
                <p class="jobs-notify-stat__meta">Campaigns currently building delivery rows or sending chunks.</p>
            </article>
        </section>

        <section class="jobs-notify-grid">
            <article class="jobs-notify-card">
                <div class="jobs-notify-tablewrap">
                    <table class="jobs-notify-table">
                        <thead>
                            <tr>
                                <th>Campaign</th>
                                <th>Audience</th>
                                <th>Channel</th>
                                <th>Status</th>
                                <th>Matched</th>
                                <th>Sent</th>
                                <th>Failed</th>
                                <th>Schedule</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($campaigns as $campaign)
                                @php($tone = $statusTone[$campaign->status] ?? $statusTone['draft'])
                                <tr>
                                    <td>
                                        <p class="jobs-notify-table__title">{{ $campaign->title }}</p>
                                        <p class="jobs-notify-table__meta">{{ $campaign->public_id }} · {{ $campaign->recruitment?->title ?: $campaign->event?->recruitment?->title ?: 'No linked recruitment' }}</p>
                                    </td>
                                    <td>
                                        <p class="jobs-notify-table__meta">{{ str_replace('_', ' ', $campaign->audience_type) }}</p>
                                    </td>
                                    <td><p class="jobs-notify-table__meta">{{ str_replace('_', ' + ', $campaign->channel) }}</p></td>
                                    <td><span class="jobs-notify-badge" style="background: {{ $tone['bg'] }}; color: {{ $tone['text'] }};">{{ str_replace('_', ' ', $campaign->status) }}</span></td>
                                    <td>{{ number_format((int) $campaign->total_matched) }}</td>
                                    <td>{{ number_format((int) $campaign->total_sent) }}</td>
                                    <td>{{ number_format((int) $campaign->total_failed) }}</td>
                                    <td>
                                        <p class="jobs-notify-table__meta">{{ optional($campaign->scheduled_at)->format('d M Y h:i A') ?: 'Send now' }}</p>
                                    </td>
                                    <td>
                                        <div class="jobs-notify-actions">
                                            <a href="{{ route('jobs.admin.notifications.show', $campaign) }}" class="jobs-notify-link">View</a>
                                            <a href="{{ route('jobs.admin.notifications.create', ['event' => $campaign->notification_event_id]) }}" class="jobs-notify-link">New from event</a>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9">
                                        <div class="jobs-notify-alert">No jobs alert campaigns exist yet. Publish lifecycle updates first or start a manual draft campaign.</div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div style="padding: 16px 18px;">
                    {{ $campaigns->links() }}
                </div>
            </article>

            <aside class="jobs-notify-card jobs-notify-side">
                <div>
                    <h2 class="jobs-notify-side__title">Recent Lifecycle Events</h2>
                    <p class="jobs-notify-side__sub">These events are created from recruitment lifecycle changes, but they still require admin confirmation before sending notifications.</p>
                </div>

                @forelse ($recentEvents as $event)
                    <article class="jobs-notify-event">
                        <p class="jobs-notify-event__title">{{ $event->title }}</p>
                        <p class="jobs-notify-event__meta">{{ $event->recruitment?->title ?: 'No linked recruitment' }}</p>
                        <p class="jobs-notify-event__meta">{{ str_replace('_', ' ', $event->event_type) }} · {{ optional($event->occurred_at)->format('d M Y h:i A') }}</p>
                        <div style="margin-top:12px;">
                            <a href="{{ route('jobs.admin.notifications.create', ['event' => $event->id]) }}" class="jobs-notify-link">Create campaign from this event</a>
                        </div>
                    </article>
                @empty
                    <div class="jobs-notify-alert">No lifecycle-driven notification events exist yet. Once public updates are published, this feed will populate automatically.</div>
                @endforelse

                <div class="jobs-notify-alert">Delivery is safe by default: public recruitment publishing creates event records, not automatic browser pushes.</div>
            </aside>
        </section>
    </div>
</x-layouts.jobs-admin>
