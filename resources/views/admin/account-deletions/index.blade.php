<x-layouts.admin title="Account Deletions" eyebrow="Retention" heading="Account deletion requests" subheading="Track pending 7-day deletion windows, withdrawn requests, and final account removals from one queue.">
    <section class="mb-6 grid gap-4 md:grid-cols-4">
        <div class="admin-card">
            <p class="text-xs uppercase tracking-[0.28em] text-orange-300/70">Pending</p>
            <p class="mt-3 text-3xl font-semibold text-white">{{ $summary->get('pending', 0) }}</p>
            <p class="mt-2 text-sm text-slate-300">Users who can still withdraw deletion.</p>
        </div>
        <div class="admin-card">
            <p class="text-xs uppercase tracking-[0.28em] text-orange-300/70">Due Today</p>
            <p class="mt-3 text-3xl font-semibold text-white">{{ $summary->get('due_today', 0) }}</p>
            <p class="mt-2 text-sm text-slate-300">Requests whose 7-day window has ended.</p>
        </div>
        <div class="admin-card">
            <p class="text-xs uppercase tracking-[0.28em] text-orange-300/70">Withdrawn</p>
            <p class="mt-3 text-3xl font-semibold text-white">{{ $summary->get('withdrawn', 0) }}</p>
            <p class="mt-2 text-sm text-slate-300">Users who changed their decision in time.</p>
        </div>
        <div class="admin-card">
            <p class="text-xs uppercase tracking-[0.28em] text-orange-300/70">Deleted</p>
            <p class="mt-3 text-3xl font-semibold text-white">{{ $summary->get('processed', 0) }}</p>
            <p class="mt-2 text-sm text-slate-300">Accounts already removed by the scheduler.</p>
        </div>
    </section>

    <section class="admin-card overflow-hidden">
        <div class="mb-4 flex flex-wrap gap-2">
            @foreach ($filters as $filter)
                <a
                    href="{{ route('admin.account-deletions.index', ['status' => $filter['key']]) }}"
                    class="rounded-full px-4 py-2 text-sm {{ $status === $filter['key'] ? 'bg-orange-500 text-white' : 'bg-white/5 text-slate-200 hover:bg-white/10' }}"
                >
                    {{ $filter['label'] }} ({{ $filter['count'] }})
                </a>
            @endforeach
        </div>

        @if ($requests->isEmpty())
            <div class="rounded-[24px] border border-dashed border-white/10 bg-white/5 px-6 py-10 text-center">
                <p class="text-sm font-semibold text-white">No account deletion requests found</p>
                <p class="mt-2 text-sm text-slate-300">When students schedule account deletion, the request queue will appear here for support visibility.</p>
            </div>
        @else
            <table class="admin-table w-full">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Source</th>
                        <th>Requested</th>
                        <th>Scheduled</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($requests as $item)
                        <tr class="border-t border-white/6">
                            <td>
                                <p class="font-medium text-white">{{ $item->user_name }}</p>
                                <p class="mt-1 text-xs text-slate-400">{{ $item->user_email }}</p>
                                @if ($item->user_phone)
                                    <p class="mt-1 text-xs text-slate-500">{{ $item->user_phone }}</p>
                                @endif
                            </td>
                            <td>
                                <span class="rounded-full bg-white/6 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-100">{{ str_replace('_', ' ', $item->source) }}</span>
                            </td>
                            <td>{{ optional($item->requested_at)->format('d M Y, h:i A') ?? '--' }}</td>
                            <td>{{ optional($item->scheduled_for)->format('d M Y, h:i A') ?? '--' }}</td>
                            <td>
                                <span class="rounded-full px-3 py-1 text-[10px] uppercase tracking-[0.2em]
                                    {{ $item->status === 'pending' ? 'bg-amber-500/15 text-amber-100' : ($item->status === 'withdrawn' ? 'bg-sky-500/15 text-sky-100' : 'bg-emerald-500/15 text-emerald-100') }}">
                                    {{ $item->status }}
                                </span>
                            </td>
                            <td>
                                @if ($item->user_id && $item->user)
                                    <a class="secondary-cta" href="{{ route('admin.students.show', $item->user) }}">Open Student</a>
                                @else
                                    <span class="text-xs text-slate-500">Student deleted</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="mt-4">{{ $requests->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
