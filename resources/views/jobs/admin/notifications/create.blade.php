<x-layouts.jobs-admin title="Create Jobs Alert Campaign" :sidebar-items="$sidebarItems">
    <style>
        .jobs-notify-create { display: grid; gap: 16px; }
        .jobs-notify-create__header,
        .jobs-notify-create__card { background: #fff; border: 1px solid #ECEFFA; border-radius: 22px; box-shadow: 0 10px 30px rgba(31,41,55,.04); }
        .jobs-notify-create__header { padding: 22px 24px; display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; align-items: flex-start; }
        .jobs-notify-create__eyebrow { margin: 0 0 6px; font-size: 11px; letter-spacing: 1.6px; text-transform: uppercase; font-weight: 800; color: #7C3AED; }
        .jobs-notify-create__title { margin: 0 0 8px; font-size: 30px; line-height: 1.12; font-weight: 800; color: #0F172A; }
        .jobs-notify-create__sub { margin: 0; font-size: 13px; line-height: 1.7; color: #64748B; max-width: 760px; }
        .jobs-notify-create__actions { display: flex; gap: 12px; flex-wrap: wrap; }
        .jobs-notify-create__btn,
        .jobs-notify-create__btn--primary { min-height: 44px; padding: 0 18px; border-radius: 14px; display: inline-flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700; }
        .jobs-notify-create__btn { border: 1px solid #E5EAF5; background: #fff; color: #334155; }
        .jobs-notify-create__btn--primary { border: 0; background: linear-gradient(135deg, #5B21B6 0%, #7C3AED 100%); color: #fff; box-shadow: 0 14px 28px rgba(91,33,182,.2); }
        .jobs-notify-create__layout { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 16px; }
        .jobs-notify-create__card { padding: 22px; }
        .jobs-notify-create__head { margin-bottom: 18px; }
        .jobs-notify-create__cardtitle { margin: 0 0 6px; font-size: 20px; font-weight: 800; color: #0F172A; }
        .jobs-notify-create__cardsub { margin: 0; font-size: 12.5px; line-height: 1.7; color: #64748B; }
        .jobs-notify-create__grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .jobs-notify-create__field { min-width: 0; }
        .jobs-notify-create__field--full { grid-column: 1 / -1; }
        .jobs-notify-create__label { display: block; margin-bottom: 7px; font-size: 11px; font-weight: 700; color: #475569; }
        .jobs-notify-create__input,
        .jobs-notify-create__select,
        .jobs-notify-create__textarea { width: 100%; border: 1px solid #DDE3EE; border-radius: 12px; background: #fff; color: #0F172A; font-size: 13px; }
        .jobs-notify-create__input,
        .jobs-notify-create__select { min-height: 46px; padding: 0 13px; }
        .jobs-notify-create__textarea { min-height: 130px; padding: 13px; resize: vertical; line-height: 1.65; }
        .jobs-notify-create__input:focus,
        .jobs-notify-create__select:focus,
        .jobs-notify-create__textarea:focus { outline: none; border-color: #7C3AED; box-shadow: 0 0 0 3px rgba(124,58,237,.1); }
        .jobs-notify-create__help { margin-top: 6px; font-size: 11px; color: #94A3B8; line-height: 1.6; }
        .jobs-notify-create__error { margin-top: 6px; font-size: 11px; color: #DC2626; }
        .jobs-notify-create__checkbox { display: flex; align-items: center; gap: 10px; min-height: 46px; padding: 0 14px; border: 1px solid #DDE3EE; border-radius: 12px; background: #fff; font-size: 13px; font-weight: 600; color: #334155; }
        .jobs-notify-create__sticky { position: sticky; top: 18px; display: grid; gap: 16px; align-self: start; }
        .jobs-notify-create__callout { padding: 16px; border-radius: 18px; border: 1px solid #EDE9FE; background: #FAF8FF; color: #4C1D95; font-size: 12px; line-height: 1.7; }
        .jobs-notify-create__summary { display: grid; gap: 12px; }
        .jobs-notify-create__summaryrow { border: 1px solid #EEF2F7; border-radius: 16px; background: #FBFCFF; padding: 14px; }
        .jobs-notify-create__summarylabel { margin: 0 0 6px; font-size: 11px; font-weight: 800; letter-spacing: 1.4px; text-transform: uppercase; color: #7C8DB5; }
        .jobs-notify-create__summaryvalue { margin: 0; font-size: 14px; font-weight: 800; color: #0F172A; line-height: 1.5; overflow-wrap: anywhere; }
        @media (max-width: 1040px) { .jobs-notify-create__layout { grid-template-columns: 1fr; } .jobs-notify-create__sticky { position: static; } }
        @media (max-width: 640px) { .jobs-notify-create__grid { grid-template-columns: 1fr; } .jobs-notify-create__header, .jobs-notify-create__card { padding: 16px; } .jobs-notify-create__title { font-size: 24px; } .jobs-notify-create__actions { width: 100%; } .jobs-notify-create__btn, .jobs-notify-create__btn--primary { width: 100%; } }
    </style>

    <div class="jobs-notify-create">
        <section class="jobs-notify-create__header">
            <div>
                <p class="jobs-notify-create__eyebrow">Jobs Alerts Composer</p>
                <h1 class="jobs-notify-create__title">Create Notification Campaign</h1>
                <p class="jobs-notify-create__sub">Draft a manual or lifecycle-linked browser/mobile campaign for anonymous job alert devices. Publishing recruitment updates still remains separate from sending alerts.</p>
            </div>
            <div class="jobs-notify-create__actions">
                <a href="{{ route('jobs.admin.notifications.index') }}" class="jobs-notify-create__btn">Back to Campaigns</a>
            </div>
        </section>

        @if ($errors->any())
            <div class="jobs-notify-create__callout" style="border-color:#FECACA;background:#FFF7F7;color:#991B1B;">
                Please fix the highlighted fields before saving this campaign.
            </div>
        @endif

        <div class="jobs-notify-create__layout">
            <form method="POST" action="{{ route('jobs.admin.notifications.store') }}" class="jobs-notify-create__card">
                @csrf
                <div class="jobs-notify-create__head">
                    <h2 class="jobs-notify-create__cardtitle">Campaign Payload</h2>
                    <p class="jobs-notify-create__cardsub">Use lifecycle events when possible so the notification remains traceable to the recruitment change that created it.</p>
                </div>

                <div class="jobs-notify-create__grid">
                    <div class="jobs-notify-create__field">
                        <label class="jobs-notify-create__label" for="notification_event_id">Notification Event</label>
                        <select id="notification_event_id" name="notification_event_id" class="jobs-notify-create__select">
                            <option value="">Manual campaign</option>
                            @foreach ($events as $item)
                                <option value="{{ $item->id }}" @selected(old('notification_event_id', $prefill['notification_event_id'] ?? null) == $item->id)>
                                    {{ $item->title }} - {{ $item->recruitment?->title ?: 'No recruitment' }}
                                </option>
                            @endforeach
                        </select>
                        @error('notification_event_id')<p class="jobs-notify-create__error">{{ $message }}</p>@enderror
                    </div>

                    <div class="jobs-notify-create__field">
                        <label class="jobs-notify-create__label" for="recruitment_id">Linked Recruitment</label>
                        <select id="recruitment_id" name="recruitment_id" class="jobs-notify-create__select">
                            <option value="">No direct recruitment link</option>
                            @foreach ($recruitments as $item)
                                <option value="{{ $item->id }}" @selected(old('recruitment_id', $prefill['recruitment_id'] ?? null) == $item->id)>
                                    {{ $item->title }} - {{ $item->organization_name ?: 'Unassigned' }}
                                </option>
                            @endforeach
                        </select>
                        @error('recruitment_id')<p class="jobs-notify-create__error">{{ $message }}</p>@enderror
                    </div>

                    <div class="jobs-notify-create__field jobs-notify-create__field--full">
                        <label class="jobs-notify-create__label" for="title">Title</label>
                        <input id="title" type="text" name="title" value="{{ old('title', $prefill['title'] ?? '') }}" class="jobs-notify-create__input" maxlength="160">
                        @error('title')<p class="jobs-notify-create__error">{{ $message }}</p>@enderror
                    </div>

                    <div class="jobs-notify-create__field jobs-notify-create__field--full">
                        <label class="jobs-notify-create__label" for="body">Body</label>
                        <textarea id="body" name="body" class="jobs-notify-create__textarea" maxlength="220">{{ old('body', $prefill['body'] ?? '') }}</textarea>
                        @error('body')<p class="jobs-notify-create__error">{{ $message }}</p>@enderror
                    </div>

                    <div class="jobs-notify-create__field jobs-notify-create__field--full">
                        <label class="jobs-notify-create__label" for="target_url">Target URL</label>
                        <input id="target_url" type="url" name="target_url" value="{{ old('target_url', $prefill['target_url'] ?? route('jobs.index')) }}" class="jobs-notify-create__input">
                        @error('target_url')<p class="jobs-notify-create__error">{{ $message }}</p>@enderror
                    </div>

                    <div class="jobs-notify-create__field jobs-notify-create__field--full">
                        <label class="jobs-notify-create__label" for="image_url">Image URL</label>
                        <input id="image_url" type="url" name="image_url" value="{{ old('image_url') }}" class="jobs-notify-create__input">
                        <p class="jobs-notify-create__help">Optional rich notification image. Keep it public and safe for browser/mobile clients.</p>
                        @error('image_url')<p class="jobs-notify-create__error">{{ $message }}</p>@enderror
                    </div>

                    <div class="jobs-notify-create__field">
                        <label class="jobs-notify-create__label" for="audience_type">Audience Type</label>
                        <select id="audience_type" name="audience_type" class="jobs-notify-create__select">
                            @foreach ($audienceTypes as $option)
                                <option value="{{ $option }}" @selected(old('audience_type', $prefill['audience_type'] ?? 'custom_combination') === $option)>{{ str_replace('_', ' ', $option) }}</option>
                            @endforeach
                        </select>
                        @error('audience_type')<p class="jobs-notify-create__error">{{ $message }}</p>@enderror
                    </div>

                    <div class="jobs-notify-create__field">
                        <label class="jobs-notify-create__label" for="channel">Channel</label>
                        <select id="channel" name="channel" class="jobs-notify-create__select">
                            @foreach ($channelOptions as $option)
                                <option value="{{ $option }}" @selected(old('channel', $prefill['channel'] ?? 'both') === $option)>{{ str_replace('_', ' + ', $option) }}</option>
                            @endforeach
                        </select>
                        @error('channel')<p class="jobs-notify-create__error">{{ $message }}</p>@enderror
                    </div>

                    <div class="jobs-notify-create__field jobs-notify-create__field--full">
                        <label class="jobs-notify-create__checkbox">
                            <input type="checkbox" name="is_test_devices_only" value="1" @checked(old('is_test_devices_only', $prefill['is_test_devices_only'] ?? false))>
                            <span>Restrict this campaign to test devices only</span>
                        </label>
                    </div>

                    <div class="jobs-notify-create__field jobs-notify-create__field--full">
                        <button type="submit" class="jobs-notify-create__btn--primary">Save Campaign Draft</button>
                    </div>
                </div>
            </form>

            <aside class="jobs-notify-create__sticky">
                <section class="jobs-notify-create__card">
                    <div class="jobs-notify-create__head">
                        <h2 class="jobs-notify-create__cardtitle">Campaign Safety</h2>
                        <p class="jobs-notify-create__cardsub">Drafts do not send anything until you explicitly queue or schedule them from the campaign detail page.</p>
                    </div>
                    <div class="jobs-notify-create__summary">
                        <div class="jobs-notify-create__summaryrow">
                            <p class="jobs-notify-create__summarylabel">Lifecycle separation</p>
                            <p class="jobs-notify-create__summaryvalue">Recruitment publish → event record → admin review → campaign send.</p>
                        </div>
                        <div class="jobs-notify-create__summaryrow">
                            <p class="jobs-notify-create__summarylabel">Channels</p>
                            <p class="jobs-notify-create__summaryvalue">Supports web push and mobile push without requiring any user login.</p>
                        </div>
                        <div class="jobs-notify-create__summaryrow">
                            <p class="jobs-notify-create__summarylabel">Deduping</p>
                            <p class="jobs-notify-create__summaryvalue">Existing draft/scheduled campaigns for the same lifecycle event are reused to avoid duplicate campaign creation.</p>
                        </div>
                    </div>
                </section>

                @if ($event)
                    <section class="jobs-notify-create__card">
                        <div class="jobs-notify-create__head">
                            <h2 class="jobs-notify-create__cardtitle">Prefilled Event</h2>
                            <p class="jobs-notify-create__cardsub">This campaign is currently seeded from a lifecycle notification event.</p>
                        </div>
                        <div class="jobs-notify-create__callout">
                            <strong>{{ $event->title }}</strong><br>
                            {{ $event->summary }}<br><br>
                            {{ $event->recruitment?->title ?: 'No linked recruitment' }} · {{ optional($event->occurred_at)->format('d M Y h:i A') }}
                        </div>
                    </section>
                @endif
            </aside>
        </div>
    </div>
</x-layouts.jobs-admin>
