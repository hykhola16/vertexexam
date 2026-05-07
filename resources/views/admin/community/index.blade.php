<x-layouts.admin title="Community Desk" eyebrow="Moderation" heading="Community management" subheading="Publish premium announcements, feature one learner doubt, remove noise fast, and keep the community feed trustworthy.">
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($stats as $label => $value)
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.22em] text-slate-400">{{ str_replace('_', ' ', $label) }}</p>
                <p class="mt-3 text-3xl font-semibold text-white">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[0.95fr,1.05fr]">
        <section class="admin-card">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-lg font-semibold text-white">Publish Admin Card</p>
                    <p class="mt-1 text-sm text-slate-300">Create an admin-authored doubt or announcement. Only one admin card can stay pinned at the top.</p>
                </div>
                <span class="rounded-full bg-orange-500/15 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-orange-200">Premium</span>
            </div>

            <form method="POST" action="{{ route('admin.community.store') }}" enctype="multipart/form-data" class="mt-5 space-y-4">
                @csrf
                <input class="admin-input" name="title" placeholder="Enter title" required>
                <textarea class="admin-input min-h-32" name="description" placeholder="Write the admin update, announcement, or community prompt" required></textarea>
                <div class="grid gap-4 md:grid-cols-2">
                    <select class="admin-input" name="post_type">
                        <option value="announcement">Announcement</option>
                        <option value="doubt">Admin Doubt</option>
                    </select>
                    <select class="admin-input" name="pin_slot">
                        <option value="none">Do not pin</option>
                        <option value="admin">Pin as admin card</option>
                    </select>
                </div>
                <input class="admin-input" type="file" name="image" accept="image/*">

                <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                    <p class="text-sm font-semibold text-white">Tag mix</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($subjectTags as $tag)
                            <label class="inline-flex items-center gap-2 rounded-full border border-white/8 bg-slate-950/40 px-3 py-2 text-xs text-slate-200">
                                <input type="checkbox" name="tags[]" value="{{ $tag }}" class="accent-orange-500">
                                <span>{{ $tag }}</span>
                            </label>
                        @endforeach
                        @foreach ($typeTags as $tag)
                            <label class="inline-flex items-center gap-2 rounded-full border border-white/8 bg-slate-950/40 px-3 py-2 text-xs text-slate-200">
                                <input type="checkbox" name="tags[]" value="{{ $tag }}" class="accent-orange-500">
                                <span>{{ $tag }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <button class="primary-cta w-full justify-center">Publish Community Card</button>
            </form>
        </section>

        <section class="admin-card">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-lg font-semibold text-white">Live Feed Control</p>
                    <p class="mt-1 text-sm text-slate-300">Pin one admin update and one student doubt at the same time. Remove low-quality threads or block repeat offenders.</p>
                </div>
            </div>

            <div class="mt-5 space-y-4">
                @foreach ($posts as $post)
                    <div class="rounded-[24px] border border-white/8 bg-white/5 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-base font-semibold text-white">{{ $post->title }}</p>
                                    @if ($post->is_admin_post)
                                        <span class="rounded-full bg-indigo-500/15 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-indigo-100">Admin</span>
                                    @endif
                                    @if ($post->post_type === 'announcement')
                                        <span class="rounded-full bg-emerald-500/15 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-emerald-100">Announcement</span>
                                    @endif
                                    @if ($post->pin_slot)
                                        <span class="rounded-full bg-orange-500/15 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-orange-100">Pinned {{ $post->pin_slot }}</span>
                                    @endif
                                    <span class="rounded-full bg-white/10 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-200">{{ $post->moderation_status }}</span>
                                </div>
                                <p class="mt-1 text-xs text-slate-300">{{ $post->user?->name }} • {{ $post->created_at?->diffForHumans() }}</p>
                                <p class="mt-3 text-sm text-slate-200">{{ \Illuminate\Support\Str::limit($post->description, 180) }}</p>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    @foreach ($post->tags ?? [] as $tag)
                                        <span class="rounded-full border border-white/8 bg-slate-950/45 px-3 py-1 text-[11px] text-slate-200">{{ $tag }}</span>
                                    @endforeach
                                </div>
                            </div>
                            <div class="text-right text-xs text-slate-300">
                                <p>{{ $post->upvotes_count }} upvotes</p>
                                <p class="mt-1">{{ $post->replies_count }} comments</p>
                            </div>
                        </div>

                        <div class="mt-4 flex flex-wrap gap-2">
                            @if ($post->is_admin_post)
                                <form method="POST" action="{{ route('admin.community.pin', $post) }}">
                                    @csrf
                                    <input type="hidden" name="slot" value="{{ $post->pin_slot === 'admin' ? 'none' : 'admin' }}">
                                    <button class="secondary-cta">{{ $post->pin_slot === 'admin' ? 'Unpin Admin Card' : 'Pin Admin Card' }}</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.community.pin', $post) }}">
                                    @csrf
                                    <input type="hidden" name="slot" value="{{ $post->pin_slot === 'doubt' ? 'none' : 'doubt' }}">
                                    <button class="secondary-cta">{{ $post->pin_slot === 'doubt' ? 'Unpin Doubt' : 'Pin Student Doubt' }}</button>
                                </form>
                            @endif

                            @if ($post->user && ! $post->user->isAdmin())
                                <form method="POST" action="{{ route('admin.community.users.toggle', $post->user) }}">
                                    @csrf
                                    @method('PUT')
                                    <button class="secondary-cta">{{ $post->user->status === 'blocked' ? 'Unblock User' : 'Block User' }}</button>
                                </form>
                            @else
                                <span class="secondary-cta pointer-events-none opacity-60">{{ $post->user ? 'Admin User' : 'User Missing' }}</span>
                            @endif

                            <form method="POST" action="{{ route('admin.community.destroy', $post) }}">
                                @csrf
                                @method('DELETE')
                                <button class="primary-cta">Remove Post</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <section class="admin-card mt-6">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-lg font-semibold text-white">Moderation Review Queue</p>
                <p class="mt-1 text-sm text-slate-300">Doubt = hold means it never reaches the public feed until an admin approves it here.</p>
            </div>
        </div>

        <div class="mt-5 grid gap-6 xl:grid-cols-2">
            <div class="space-y-4">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-slate-300">Posts</p>
                @forelse ($reviewPosts as $post)
                    <div class="rounded-[24px] border border-amber-400/20 bg-white/5 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-base font-semibold text-white">{{ $post->title }}</p>
                                    <span class="rounded-full bg-amber-500/15 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-amber-100">{{ $post->moderation_status }}</span>
                                    <span class="rounded-full bg-slate-900/60 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-200">{{ $post->visibility_status }}</span>
                                </div>
                                <p class="mt-1 text-xs text-slate-300">{{ $post->user?->name }} • {{ $post->created_at?->diffForHumans() }}</p>
                                <p class="mt-3 text-sm text-slate-200">{{ \Illuminate\Support\Str::limit($post->description, 180) }}</p>
                                <p class="mt-2 text-xs text-amber-100/80">{{ $post->moderation_reason ?: 'Review required' }}</p>
                            </div>
                        </div>
                        <div class="mt-4 flex flex-wrap gap-2">
                            @foreach (['approve' => 'Approve', 'hold' => 'Hold', 'block' => 'Block', 'hide' => 'Hide'] as $value => $label)
                                <form method="POST" action="{{ route('admin.community.review', $post) }}">
                                    @csrf
                                    <input type="hidden" name="decision" value="{{ $value }}">
                                    <button class="{{ $value === 'approve' ? 'secondary-cta' : 'primary-cta' }}">{{ $label }}</button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <div class="rounded-[24px] border border-white/8 bg-white/5 p-4 text-sm text-slate-300">No posts are waiting for moderation.</div>
                @endforelse
            </div>

            <div class="space-y-4">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-slate-300">Replies</p>
                @forelse ($reviewReplies as $reply)
                    <div class="rounded-[24px] border border-amber-400/20 bg-white/5 p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-base font-semibold text-white">{{ \Illuminate\Support\Str::limit($reply->doubt?->title, 48) }}</p>
                                    <span class="rounded-full bg-amber-500/15 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-amber-100">{{ $reply->moderation_status }}</span>
                                </div>
                                <p class="mt-1 text-xs text-slate-300">{{ $reply->user?->name }} • {{ $reply->created_at?->diffForHumans() }}</p>
                                <p class="mt-3 text-sm text-slate-200">{{ \Illuminate\Support\Str::limit($reply->text, 180) }}</p>
                                <p class="mt-2 text-xs text-amber-100/80">{{ $reply->moderation_reason ?: 'Review required' }}</p>
                            </div>
                        </div>
                        <div class="mt-4 flex flex-wrap gap-2">
                            @foreach (['approve' => 'Approve', 'hold' => 'Hold', 'block' => 'Block', 'hide' => 'Hide'] as $value => $label)
                                <form method="POST" action="{{ route('admin.community.replies.review', $reply) }}">
                                    @csrf
                                    <input type="hidden" name="decision" value="{{ $value }}">
                                    <button class="{{ $value === 'approve' ? 'secondary-cta' : 'primary-cta' }}">{{ $label }}</button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <div class="rounded-[24px] border border-white/8 bg-white/5 p-4 text-sm text-slate-300">No replies are waiting for moderation.</div>
                @endforelse
            </div>
        </div>
    </section>

    <section class="admin-card mt-6">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-lg font-semibold text-white">Latest Comments</p>
                <p class="mt-1 text-sm text-slate-300">Quick cleanup for spam, low-value replies, or abusive activity without leaving the community desk.</p>
            </div>
        </div>

        <div class="mt-5 overflow-hidden rounded-[24px] border border-white/8 bg-white/5">
            <table class="admin-table w-full">
                <thead>
                    <tr>
                        <th>Reply</th>
                        <th>Post</th>
                        <th>User</th>
                        <th>Upvotes</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($replies as $reply)
                        <tr class="border-t border-white/8">
                            <td>
                                <p class="max-w-[360px] text-sm text-white">{{ \Illuminate\Support\Str::limit($reply->text, 90) }}</p>
                                <p class="mt-1 text-xs text-slate-400">{{ $reply->created_at?->diffForHumans() }}</p>
                            </td>
                            <td class="text-slate-200">{{ \Illuminate\Support\Str::limit($reply->doubt?->title, 40) }}</td>
                            <td>
                                <p class="text-sm text-white">{{ $reply->user?->name }}</p>
                                <p class="mt-1 text-xs text-slate-400">{{ $reply->user?->status }}</p>
                            </td>
                            <td>{{ $reply->upvotes_count }}</td>
                            <td>
                                <div class="flex justify-end gap-2">
                                    @if ($reply->user && ! $reply->user->isAdmin())
                                        <form method="POST" action="{{ route('admin.community.users.toggle', $reply->user) }}">
                                            @csrf
                                            @method('PUT')
                                            <button class="secondary-cta">{{ $reply->user->status === 'blocked' ? 'Unblock' : 'Block' }}</button>
                                        </form>
                                    @else
                                        <span class="secondary-cta pointer-events-none opacity-60">{{ $reply->user ? 'Admin User' : 'User Missing' }}</span>
                                    @endif
                                    <form method="POST" action="{{ route('admin.community.replies.destroy', $reply) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="primary-cta">Remove</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="admin-card mt-6">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-lg font-semibold text-white">Reports</p>
                <p class="mt-1 text-sm text-slate-300">Weighted user reports auto-hide risky content and leave an audit trail for admin review.</p>
            </div>
        </div>

        <div class="mt-5 overflow-hidden rounded-[24px] border border-white/8 bg-white/5">
            <table class="admin-table w-full">
                <thead>
                    <tr>
                        <th>Reason</th>
                        <th>Reporter</th>
                        <th>Target User</th>
                        <th>Weight</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($reports as $report)
                        <tr class="border-t border-white/8">
                            <td>
                                <p class="text-sm text-white">{{ $report->reason }}</p>
                                <p class="mt-1 text-xs text-slate-400">{{ \Illuminate\Support\Str::limit($report->details, 70) }}</p>
                            </td>
                            <td class="text-slate-200">{{ $report->reporter?->name }}</td>
                            <td class="text-slate-200">{{ $report->targetUser?->name ?: 'Unknown' }}</td>
                            <td>{{ $report->weight }}</td>
                            <td class="text-slate-200">{{ $report->status }}</td>
                        </tr>
                    @empty
                        <tr class="border-t border-white/8">
                            <td colspan="5" class="px-4 py-5 text-sm text-slate-300">No reports yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.admin>
