<x-layouts.admin title="Mail Desk" eyebrow="Communication" heading="Mail desk" subheading="Compose mail, reply to student threads, and keep a clean admin-side delivery trail from one workspace.">
    <div class="grid gap-6 xl:grid-cols-[0.95fr,1.05fr]">
        <section class="admin-card">
            <div class="admin-section-head">
                <div class="admin-section-copy">
                    <h3>Compose Mail</h3>
                    <p class="muted">Send email to selected students, filtered plan audiences, or direct external addresses. Every send is stored as a thread so reply flow remains simple.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.mail.store') }}" class="space-y-4" style="margin-top:18px;">
                @csrf
                <label class="admin-filter-field">
                    <span>Subject</span>
                    <input class="admin-input" type="text" name="subject" value="{{ old('subject') }}" required>
                </label>

                <label class="admin-filter-field">
                    <span>Message</span>
                    <textarea class="admin-input admin-textarea-xl" name="body" rows="10" required>{{ old('body') }}</textarea>
                </label>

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

                <label class="admin-filter-field">
                    <span>Manual Emails</span>
                    <textarea class="admin-input" name="manual_emails" rows="3" placeholder="student@example.com, parent@example.com">{{ old('manual_emails') }}</textarea>
                </label>

                <button class="primary-cta">Send Mail</button>
            </form>
        </section>

        <div class="space-y-6">
            <section class="admin-card">
                <div class="admin-section-head">
                    <div class="admin-section-copy">
                        <h3>Inbox & Reply</h3>
                        <p class="muted">Thread history stays here. External inbox sync can be enabled later when IMAP support is available on the server.</p>
                    </div>
                </div>

                <div class="mt-5 rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-300">
                    <div><span class="text-slate-400">IMAP loaded:</span> {{ $syncStatus['imap_extension_loaded'] ? 'Yes' : 'No' }}</div>
                    <div class="mt-2"><span class="text-slate-400">IMAP configured:</span> {{ ($syncStatus['imap_configured'] ?? false) ? 'Yes' : 'No' }}</div>
                    <p class="mt-2">{{ $syncStatus['message'] }}</p>
                </div>

                <div class="mt-5 grid gap-5 lg:grid-cols-[0.85fr,1.15fr]">
                    <div class="space-y-3">
                        @forelse ($threads as $thread)
                            <a href="{{ route('admin.mail.index', ['thread' => $thread->id]) }}" class="block rounded-2xl border border-white/8 bg-white/5 px-4 py-4 transition hover:bg-white/10 {{ request('thread') == $thread->id ? 'ring-1 ring-orange-400/40' : '' }}">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-white">{{ $thread->recipient_name ?: $thread->recipient_email }}</p>
                                        <p class="mt-1 truncate text-xs text-slate-400">{{ $thread->recipient_email }}</p>
                                        <p class="mt-3 truncate text-sm text-slate-300">{{ $thread->subject }}</p>
                                    </div>
                                    <span class="text-[11px] uppercase tracking-[0.18em] text-slate-400">{{ optional($thread->last_message_at)->diffForHumans() ?: 'new' }}</span>
                                </div>
                            </a>
                        @empty
                            <div class="rounded-2xl border border-dashed border-white/10 bg-white/5 px-5 py-8 text-sm text-slate-300">
                                No mail threads yet. Compose a message and the conversation list will build here.
                            </div>
                        @endforelse

                        @if ($threads->hasPages())
                            <div>{{ $threads->withQueryString()->links() }}</div>
                        @endif
                    </div>

                    <div class="rounded-2xl border border-white/8 bg-slate-950/25 px-4 py-4">
                        @if ($selectedThread)
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-lg font-semibold text-white">{{ $selectedThread->recipient_name ?: $selectedThread->recipient_email }}</p>
                                    <p class="mt-1 text-sm text-slate-400">{{ $selectedThread->recipient_email }}</p>
                                    <p class="mt-3 text-sm text-slate-300">{{ $selectedThread->subject }}</p>
                                </div>
                                <span class="rounded-full bg-white/6 px-3 py-1 text-[11px] uppercase tracking-[0.18em] text-slate-200">{{ $selectedThread->sync_status }}</span>
                            </div>

                            <div class="mt-5 space-y-3">
                                @foreach ($selectedThread->messages as $message)
                                    <article class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                                        <div class="flex items-center justify-between gap-3">
                                            <p class="text-sm font-semibold text-white">{{ strtoupper($message->direction) }} • {{ strtoupper($message->status) }}</p>
                                            <span class="text-xs text-slate-400">{{ optional($message->sent_at ?: $message->created_at)->format('d M Y, h:i A') }}</span>
                                        </div>
                                        <p class="mt-2 text-xs uppercase tracking-[0.18em] text-slate-400">{{ $message->subject }}</p>
                                        <div class="mt-3 whitespace-pre-line text-sm leading-7 text-slate-300">{{ $message->body }}</div>
                                        @if ($message->error_message)
                                            <p class="mt-3 text-xs text-rose-300">{{ $message->error_message }}</p>
                                        @endif
                                    </article>
                                @endforeach
                            </div>

                            <form method="POST" action="{{ route('admin.mail.reply', $selectedThread) }}" class="mt-5 space-y-4">
                                @csrf
                                <label class="admin-filter-field">
                                    <span>Reply Subject</span>
                                    <input class="admin-input" type="text" name="subject" value="{{ old('subject', $selectedThread->subject) }}">
                                </label>
                                <label class="admin-filter-field">
                                    <span>Reply Message</span>
                                    <textarea class="admin-input" name="body" rows="6" required>{{ old('body') }}</textarea>
                                </label>
                                <button class="secondary-cta">Send Reply</button>
                            </form>
                        @else
                            <div class="flex min-h-[360px] items-center justify-center rounded-2xl border border-dashed border-white/10 bg-white/5 px-5 py-10 text-center text-sm text-slate-300">
                                Choose a thread from the left to review message history and send a reply.
                            </div>
                        @endif
                    </div>
                </div>
            </section>
        </div>
    </div>
</x-layouts.admin>
