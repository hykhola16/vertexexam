<x-layouts.admin title="Notifications" eyebrow="Broadcast" heading="Notification center" subheading="Send admin notifications across OneSignal, WhatsApp, email, and in-app channels with audience filters and per-delivery logging.">
    <div class="grid gap-6 xl:grid-cols-[0.95fr,1.05fr]">
        <section class="admin-card">
            <div class="admin-section-head">
                <div class="admin-section-copy">
                    <h3>Create Notification</h3>
                    <p class="muted">Choose channels, select trial/free/premium and active/inactive audiences, or target specific students directly.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.notifications.store') }}" class="space-y-4" style="margin-top:18px;">
                @csrf
                <div class="grid gap-4 md:grid-cols-2">
                    <label class="admin-filter-field">
                        <span>Title</span>
                        <input class="admin-input" type="text" name="title" value="{{ old('title') }}" required>
                    </label>
                    <label class="admin-filter-field">
                        <span>Type</span>
                        <select class="admin-input" name="type">
                            @foreach (['info', 'success', 'warning', 'error'] as $type)
                                <option value="{{ $type }}" @selected(old('type', 'info') === $type)>{{ ucfirst($type) }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <label class="admin-filter-field">
                    <span>Message Body</span>
                    <textarea class="admin-input admin-textarea-xl" name="body" rows="9" required>{{ old('body') }}</textarea>
                </label>

                <label class="admin-filter-field">
                    <span>Action URL</span>
                    <input class="admin-input" type="text" name="action_url" value="{{ old('action_url') }}" placeholder="/app/mock or https://...">
                </label>

                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                    <p class="text-sm font-semibold text-white">Delivery Channels</p>
                    <div class="mt-3 grid gap-2 md:grid-cols-2">
                        @foreach (['onesignal' => 'OneSignal Push', 'whatsapp' => 'WhatsApp', 'mail' => 'Email', 'in_app' => 'In-App Notification'] as $value => $label)
                            <label class="rounded-2xl border border-white/8 bg-slate-950/25 px-4 py-3 text-sm text-slate-200">
                                <input type="checkbox" name="channels[]" value="{{ $value }}" @checked(collect(old('channels', ['in_app']))->contains($value))>
                                <span class="ml-2">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-3 text-xs text-slate-400">OneSignal push expects your app subscriptions to be linked with OneSignal `external_id = user id`.</p>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-sm font-semibold text-white">Audience by Plan</p>
                        <div class="mt-3 grid gap-2">
                            @foreach ($planTypes as $planType)
                                <label class="rounded-2xl border border-white/8 bg-slate-950/25 px-4 py-3 text-sm text-slate-200">
                                    <input type="checkbox" name="audience_plan_types[]" value="{{ $planType }}" @checked(collect(old('audience_plan_types', []))->contains($planType))>
                                    <span class="ml-2 uppercase">{{ $planType }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-sm font-semibold text-white">Audience by Status</p>
                        <div class="mt-3 grid gap-2">
                            @foreach (['active', 'inactive'] as $status)
                                <label class="rounded-2xl border border-white/8 bg-slate-950/25 px-4 py-3 text-sm text-slate-200">
                                    <input type="checkbox" name="audience_statuses[]" value="{{ $status }}" @checked(collect(old('audience_statuses', []))->contains($status))>
                                    <span class="ml-2 uppercase">{{ $status }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </div>

                <label class="admin-filter-field">
                    <span>Choose Specific Students</span>
                    <select class="admin-input" name="recipient_user_ids[]" multiple size="8">
                        @foreach ($students as $student)
                            <option value="{{ $student->id }}" @selected(collect(old('recipient_user_ids', []))->contains($student->id))>
                                {{ $student->name }} • {{ $student->email }} • {{ strtoupper($student->plan_type) }} • {{ strtoupper($student->status) }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <button class="primary-cta">Send Notification</button>
            </form>
        </section>

        <section class="admin-card">
            <div class="admin-section-head">
                <div class="admin-section-copy">
                    <h3>Recent Campaigns</h3>
                    <p class="muted">Review audience, channels, and what was delivered, failed, or skipped on each admin send.</p>
                </div>
            </div>

            <div class="mt-5 space-y-4">
                @forelse ($campaigns as $campaign)
                    <article class="rounded-[24px] border border-white/8 bg-white/5 p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="text-lg font-semibold text-white">{{ $campaign->title }}</p>
                                <p class="mt-1 text-sm text-slate-300">{{ $campaign->body }}</p>
                                <p class="mt-3 text-xs uppercase tracking-[0.18em] text-slate-400">
                                    {{ optional($campaign->admin)->name ?: 'Admin' }} • {{ optional($campaign->sent_at)->format('d M Y, h:i A') ?: $campaign->created_at->format('d M Y, h:i A') }}
                                </p>
                            </div>
                            <div class="text-right text-xs uppercase tracking-[0.18em] text-slate-400">
                                <div>{{ implode(', ', $campaign->channels ?? []) }}</div>
                                <div class="mt-1">{{ $campaign->recipient_count }} recipients</div>
                            </div>
                        </div>

                        <div class="mt-4 grid gap-3 md:grid-cols-3">
                            <div class="rounded-2xl border border-white/8 bg-slate-950/25 px-4 py-4">
                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Sent</p>
                                <p class="mt-2 text-2xl font-semibold text-white">{{ $campaign->deliveries->where('status', 'sent')->count() }}</p>
                            </div>
                            <div class="rounded-2xl border border-white/8 bg-slate-950/25 px-4 py-4">
                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Failed</p>
                                <p class="mt-2 text-2xl font-semibold text-white">{{ $campaign->deliveries->where('status', 'failed')->count() }}</p>
                            </div>
                            <div class="rounded-2xl border border-white/8 bg-slate-950/25 px-4 py-4">
                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Skipped</p>
                                <p class="mt-2 text-2xl font-semibold text-white">{{ $campaign->deliveries->where('status', 'skipped')->count() }}</p>
                            </div>
                        </div>

                        <div class="mt-4 space-y-2">
                            @foreach ($campaign->deliveries->take(12) as $delivery)
                                <div class="rounded-2xl border border-white/8 bg-slate-950/25 px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-semibold text-white">{{ optional($delivery->user)->name ?: 'Unknown user' }}</p>
                                            <p class="mt-1 truncate text-xs text-slate-400">{{ optional($delivery->user)->email ?: 'No email' }}</p>
                                        </div>
                                        <div class="text-right text-xs uppercase tracking-[0.18em] text-slate-400">
                                            <div>{{ $delivery->channel }} • {{ $delivery->status }}</div>
                                            @if ($delivery->error_message)
                                                <div class="mt-1 normal-case text-rose-300">{{ $delivery->error_message }}</div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </article>
                @empty
                    <div class="rounded-2xl border border-dashed border-white/10 bg-white/5 px-5 py-8 text-sm text-slate-300">
                        No notification campaigns yet. Send one from the left panel and delivery history will show here.
                    </div>
                @endforelse
            </div>
        </section>
    </div>
</x-layouts.admin>
