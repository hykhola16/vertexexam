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
    $tone = $statusTone[$campaign->status] ?? $statusTone['draft'];
@endphp

<x-layouts.jobs-admin title="Jobs Alert Campaign" :sidebar-items="$sidebarItems">
    <style>
        .jobs-notify-show { display: grid; gap: 16px; }
        .jobs-notify-show__header,
        .jobs-notify-show__card { background: #fff; border: 1px solid #ECEFFA; border-radius: 22px; box-shadow: 0 10px 30px rgba(31,41,55,.04); }
        .jobs-notify-show__header { padding: 22px 24px; display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; align-items: flex-start; }
        .jobs-notify-show__eyebrow { margin: 0 0 6px; font-size: 11px; font-weight: 800; letter-spacing: 1.6px; text-transform: uppercase; color: #7C3AED; }
        .jobs-notify-show__title { margin: 0 0 8px; font-size: 30px; line-height: 1.12; font-weight: 800; color: #0F172A; }
        .jobs-notify-show__sub { margin: 0; font-size: 13px; line-height: 1.7; color: #64748B; max-width: 760px; }
        .jobs-notify-show__actions { display: flex; gap: 12px; flex-wrap: wrap; }
        .jobs-notify-show__btn,
        .jobs-notify-show__btn--primary,
        .jobs-notify-show__btn--danger { min-height: 44px; padding: 0 18px; border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700; }
        .jobs-notify-show__btn { border: 1px solid #E5EAF5; background: #fff; color: #334155; }
        .jobs-notify-show__btn--primary { border: 0; background: linear-gradient(135deg, #5B21B6 0%, #7C3AED 100%); color: #fff; box-shadow: 0 14px 28px rgba(91,33,182,.2); }
        .jobs-notify-show__btn--danger { border: 1px solid #FECACA; background: #FFF7F7; color: #B91C1C; }
        .jobs-notify-show__badge { display: inline-flex; align-items: center; justify-content: center; padding: 8px 12px; border-radius: 999px; font-size: 11px; font-weight: 800; white-space: nowrap; background: {{ $tone['bg'] }}; color: {{ $tone['text'] }}; }
        .jobs-notify-show__stats { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 16px; }
        .jobs-notify-show__stat { padding: 18px; }
        .jobs-notify-show__statlabel { margin: 0 0 8px; font-size: 11px; font-weight: 800; letter-spacing: 1.4px; text-transform: uppercase; color: #7C8DB5; }
        .jobs-notify-show__statvalue { margin: 0 0 5px; font-size: 26px; font-weight: 900; color: #0F172A; }
        .jobs-notify-show__statmeta { margin: 0; font-size: 12px; color: #64748B; }
        .jobs-notify-show__layout { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 16px; }
        .jobs-notify-show__card { padding: 22px; min-width: 0; }
        .jobs-notify-show__cardtitle { margin: 0 0 6px; font-size: 20px; font-weight: 800; color: #0F172A; }
        .jobs-notify-show__cardsub { margin: 0; font-size: 12.5px; line-height: 1.7; color: #64748B; }
        .jobs-notify-show__head { margin-bottom: 18px; }
        .jobs-notify-show__table { width: 100%; border-collapse: collapse; min-width: 860px; }
        .jobs-notify-show__tablewrap { overflow-x: auto; }
        .jobs-notify-show__table th, .jobs-notify-show__table td { padding: 13px 14px; border-bottom: 1px solid #EEF2F7; text-align: left; vertical-align: top; font-size: 12.5px; }
        .jobs-notify-show__table th { font-size: 11px; font-weight: 800; letter-spacing: 1.4px; text-transform: uppercase; color: #7C8DB5; white-space: nowrap; }
        .jobs-notify-show__meta { margin: 0; font-size: 12px; color: #64748B; line-height: 1.6; }
        .jobs-notify-show__value { margin: 0; font-size: 14px; font-weight: 800; color: #0F172A; line-height: 1.55; overflow-wrap: anywhere; }
        .jobs-notify-show__rows { display: grid; gap: 12px; }
        .jobs-notify-show__row { padding: 14px; border: 1px solid #EEF2F7; border-radius: 16px; background: #FBFCFF; }
        .jobs-notify-show__rowlabel { margin: 0 0 6px; font-size: 11px; font-weight: 800; letter-spacing: 1.4px; text-transform: uppercase; color: #7C8DB5; }
        .jobs-notify-show__actionsform { display: grid; gap: 12px; }
        .jobs-notify-show__input { width: 100%; min-height: 44px; padding: 0 13px; border: 1px solid #DDE3EE; border-radius: 12px; font-size: 13px; color: #0F172A; }
        .jobs-notify-show__inlineforms { display: grid; gap: 10px; }
        .jobs-notify-show__retrybtn { min-height: 36px; padding: 0 12px; border-radius: 10px; border: 1px solid #DCCFFF; background: #FBF8FF; color: #5B21B6; font-size: 12px; font-weight: 700; }
        .jobs-notify-show__alert { padding: 14px 16px; border-radius: 16px; background: #F8FAFC; border: 1px solid #E5EAF5; color: #475569; font-size: 12px; line-height: 1.65; }
        @media (max-width: 1080px) { .jobs-notify-show__stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } .jobs-notify-show__layout { grid-template-columns: 1fr; } }
        @media (max-width: 640px) { .jobs-notify-show__stats { grid-template-columns: 1fr; } .jobs-notify-show__header, .jobs-notify-show__card { padding: 16px; } .jobs-notify-show__title { font-size: 24px; } .jobs-notify-show__actions { width: 100%; } .jobs-notify-show__btn, .jobs-notify-show__btn--primary, .jobs-notify-show__btn--danger { width: 100%; } }
    </style>

    <div class="jobs-notify-show">
        <section class="jobs-notify-show__header">
            <div>
                <p class="jobs-notify-show__eyebrow">Campaign Detail</p>
                <h1 class="jobs-notify-show__title">{{ $campaign->title }}</h1>
                <p class="jobs-notify-show__sub">{{ $campaign->body }}</p>
            </div>
            <div class="jobs-notify-show__actions">
                <span class="jobs-notify-show__badge">{{ str_replace('_', ' ', $campaign->status) }}</span>
                <a href="{{ route('jobs.admin.notifications.index') }}" class="jobs-notify-show__btn">Back to Campaigns</a>
            </div>
        </section>

        @if (session('status'))
            <div class="jobs-notify-show__alert">{{ session('status') }}</div>
        @endif

        <section class="jobs-notify-show__stats">
            <article class="jobs-notify-show__card jobs-notify-show__stat">
                <p class="jobs-notify-show__statlabel">Matched</p>
                <p class="jobs-notify-show__statvalue">{{ number_format((int) data_get($preview, 'matched', 0)) }}</p>
                <p class="jobs-notify-show__statmeta">Anonymous devices matching this audience.</p>
            </article>
            <article class="jobs-notify-show__card jobs-notify-show__stat">
                <p class="jobs-notify-show__statlabel">Web Push</p>
                <p class="jobs-notify-show__statvalue">{{ number_format((int) data_get($preview, 'web', 0)) }}</p>
                <p class="jobs-notify-show__statmeta">Matched browser subscriptions.</p>
            </article>
            <article class="jobs-notify-show__card jobs-notify-show__stat">
                <p class="jobs-notify-show__statlabel">Mobile Push</p>
                <p class="jobs-notify-show__statvalue">{{ number_format((int) data_get($preview, 'mobile', 0)) }}</p>
                <p class="jobs-notify-show__statmeta">Matched mobile app device tokens.</p>
            </article>
            <article class="jobs-notify-show__card jobs-notify-show__stat">
                <p class="jobs-notify-show__statlabel">Sent</p>
                <p class="jobs-notify-show__statvalue">{{ number_format((int) $campaign->total_sent) }}</p>
                <p class="jobs-notify-show__statmeta">Deliveries marked sent or delivered.</p>
            </article>
            <article class="jobs-notify-show__card jobs-notify-show__stat">
                <p class="jobs-notify-show__statlabel">Failed / Skipped</p>
                <p class="jobs-notify-show__statvalue">{{ number_format((int) $campaign->total_failed + (int) $campaign->total_skipped) }}</p>
                <p class="jobs-notify-show__statmeta">Failures and safe no-send outcomes.</p>
            </article>
        </section>

        <section class="jobs-notify-show__layout">
            <article class="jobs-notify-show__card">
                <div class="jobs-notify-show__head">
                    <h2 class="jobs-notify-show__cardtitle">Delivery Log</h2>
                    <p class="jobs-notify-show__cardsub">Every queued device delivery is stored with channel, status, attempt count, and retry timing for post-send diagnosis.</p>
                </div>

                <div class="jobs-notify-show__tablewrap">
                    <table class="jobs-notify-show__table">
                        <thead>
                            <tr>
                                <th>Device</th>
                                <th>Channel</th>
                                <th>Status</th>
                                <th>Attempts</th>
                                <th>Queued / Sent</th>
                                <th>Retry</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($campaign->deliveries->sortByDesc('id') as $delivery)
                                @php($deliveryTone = $statusTone[$delivery->status] ?? $statusTone['draft'])
                                <tr>
                                    <td>
                                        <p class="jobs-notify-show__value">{{ $delivery->device?->public_id ?: 'Unknown device' }}</p>
                                        <p class="jobs-notify-show__meta">{{ $delivery->device?->platform ?: 'Unknown' }} · {{ $delivery->device?->masked_endpoint ?: $delivery->device?->masked_push_token ?: 'Masked target only' }}</p>
                                    </td>
                                    <td>{{ str_replace('_', ' ', $delivery->channel) }}</td>
                                    <td><span class="jobs-notify-show__badge" style="background: {{ $deliveryTone['bg'] }}; color: {{ $deliveryTone['text'] }};">{{ str_replace('_', ' ', $delivery->status) }}</span></td>
                                    <td>{{ (int) $delivery->attempt_count }}</td>
                                    <td>
                                        <p class="jobs-notify-show__meta">Queued: {{ optional($delivery->queued_at)->format('d M Y h:i A') ?: '—' }}</p>
                                        <p class="jobs-notify-show__meta">Sent: {{ optional($delivery->sent_at)->format('d M Y h:i A') ?: '—' }}</p>
                                    </td>
                                    <td>
                                        @if ($delivery->status === 'failed')
                                            <form method="POST" action="{{ route('jobs.admin.notifications.deliveries.retry', $delivery) }}">
                                                @csrf
                                                <button type="submit" class="jobs-notify-show__retrybtn">Retry Delivery</button>
                                            </form>
                                        @else
                                            <p class="jobs-notify-show__meta">{{ optional($delivery->next_retry_at)->format('d M Y h:i A') ?: '—' }}</p>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6">
                                        <div class="jobs-notify-show__alert">No deliveries have been created for this campaign yet. Queue or schedule the campaign first.</div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>

            <aside style="display:grid;gap:16px;align-self:start;">
                <section class="jobs-notify-show__card">
                    <div class="jobs-notify-show__head">
                        <h2 class="jobs-notify-show__cardtitle">Campaign Controls</h2>
                        <p class="jobs-notify-show__cardsub">Use manual confirmation controls for safe rollout. Publishing recruitment content never auto-sends this campaign.</p>
                    </div>
                    <div class="jobs-notify-show__actionsform">
                        <form method="POST" action="{{ route('jobs.admin.notifications.send', $campaign) }}">
                            @csrf
                            <button type="submit" class="jobs-notify-show__btn--primary" style="width:100%;">Queue Send Now</button>
                        </form>

                        <form method="POST" action="{{ route('jobs.admin.notifications.schedule', $campaign) }}">
                            @csrf
                            <input type="datetime-local" name="scheduled_at" class="jobs-notify-show__input" value="{{ old('scheduled_at') }}">
                            <button type="submit" class="jobs-notify-show__btn" style="width:100%;margin-top:10px;">Schedule Campaign</button>
                        </form>

                        <form method="POST" action="{{ route('jobs.admin.notifications.duplicate', $campaign) }}">
                            @csrf
                            <button type="submit" class="jobs-notify-show__btn" style="width:100%;">Duplicate Campaign</button>
                        </form>

                        @if ($campaign->status !== 'cancelled')
                            <form method="POST" action="{{ route('jobs.admin.notifications.cancel', $campaign) }}">
                                @csrf
                                <button type="submit" class="jobs-notify-show__btn--danger" style="width:100%;">Cancel Campaign</button>
                            </form>
                        @endif
                    </div>
                </section>

                <section class="jobs-notify-show__card">
                    <div class="jobs-notify-show__head">
                        <h2 class="jobs-notify-show__cardtitle">Campaign Metadata</h2>
                        <p class="jobs-notify-show__cardsub">Traceability for admin review and delivery diagnostics.</p>
                    </div>
                    <div class="jobs-notify-show__rows">
                        <div class="jobs-notify-show__row">
                            <p class="jobs-notify-show__rowlabel">Public ID</p>
                            <p class="jobs-notify-show__value">{{ $campaign->public_id }}</p>
                        </div>
                        <div class="jobs-notify-show__row">
                            <p class="jobs-notify-show__rowlabel">Target URL</p>
                            <p class="jobs-notify-show__value">{{ $campaign->target_url }}</p>
                        </div>
                        <div class="jobs-notify-show__row">
                            <p class="jobs-notify-show__rowlabel">Audience / Channel</p>
                            <p class="jobs-notify-show__value">{{ str_replace('_', ' ', $campaign->audience_type) }} · {{ str_replace('_', ' + ', $campaign->channel) }}</p>
                        </div>
                        <div class="jobs-notify-show__row">
                            <p class="jobs-notify-show__rowlabel">Recruitment Link</p>
                            <p class="jobs-notify-show__value">{{ $campaign->recruitment?->title ?: $campaign->event?->recruitment?->title ?: 'No recruitment linked' }}</p>
                        </div>
                        <div class="jobs-notify-show__row">
                            <p class="jobs-notify-show__rowlabel">Lifecycle Event</p>
                            <p class="jobs-notify-show__value">{{ $campaign->event?->title ?: 'Manual campaign' }}</p>
                        </div>
                        <div class="jobs-notify-show__row">
                            <p class="jobs-notify-show__rowlabel">Created / Approved</p>
                            <p class="jobs-notify-show__value">{{ $campaign->creator?->email ?: 'Unknown admin' }} · {{ $campaign->approver?->email ?: 'Not approved yet' }}</p>
                            <p class="jobs-notify-show__meta">Scheduled: {{ optional($campaign->scheduled_at)->format('d M Y h:i A') ?: 'Not scheduled' }}</p>
                        </div>
                    </div>
                </section>
            </aside>
        </section>
    </div>
</x-layouts.jobs-admin>
