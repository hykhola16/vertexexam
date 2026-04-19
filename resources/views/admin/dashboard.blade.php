<x-layouts.admin title="Vertex Exam Admin" eyebrow="Overview" heading="Premium exam-prep command center" subheading="Track plans, retention, mock activity, revenue and referral momentum from one SaaS-style dashboard.">
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        @foreach ($stats as $label => $value)
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.22em] text-slate-400">{{ str_replace('_', ' ', $label) }}</p>
                <p class="mt-3 text-3xl font-semibold text-white">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[1.2fr,0.8fr]">
        <section class="admin-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-semibold text-white">Delivery Focus</p>
                    <p class="mt-1 text-sm text-slate-300">The platform is tuned for mobile-first student usage, premium upgrades, and intelligent revision loops.</p>
                </div>
                <span class="rounded-full bg-orange-500/15 px-3 py-1 text-xs uppercase tracking-[0.2em] text-orange-200">Live</span>
            </div>
            <div class="mt-5 grid gap-3 md:grid-cols-2">
                <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.2em] text-slate-400">AI Control</p>
                    <p class="mt-2 text-lg font-semibold text-white">Low-cost mentor strategy</p>
                    <p class="mt-2 text-sm text-slate-300">Rule-driven recommendation, readiness and revision logic keeps token spend focused on high-value explanations only.</p>
                </div>
                <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Growth Engine</p>
                    <p class="mt-2 text-lg font-semibold text-white">Referral + poster reward loop</p>
                    <p class="mt-2 text-sm text-slate-300">Signup rewards grant AI coins, while premium conversion grants extra days to the referrer.</p>
                </div>
            </div>
        </section>

        <section class="admin-card">
            <p class="text-sm font-semibold text-white">Recent Students</p>
            @if ($recent_students->isEmpty())
                <div class="mt-4 rounded-2xl border border-dashed border-white/10 bg-white/5 px-4 py-8 text-center">
                    <p class="text-sm font-semibold text-white">No student accounts yet</p>
                    <p class="mt-2 text-sm text-slate-300">As soon as onboarding starts, this area will surface the latest learner signups and their plan state.</p>
                </div>
            @else
                <div class="mt-4 space-y-3">
                    @foreach ($recent_students as $student)
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <p class="font-medium text-white">{{ $student->name }}</p>
                                    <p class="mt-1 text-xs text-slate-300">{{ $student->email }}</p>
                                </div>
                                <span class="rounded-full bg-slate-800 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-100">{{ $student->plan_type }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[1fr,1fr]">
        <section class="admin-card">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-semibold text-white">Community Moderation</p>
                    <p class="mt-1 text-sm text-slate-300">Manage pinned announcements, premium learner doubts, comment cleanup, and user blocking from one focused workspace.</p>
                </div>
                <a href="{{ route('admin.community.index') }}" class="secondary-cta">Open Community Desk</a>
            </div>
            <div class="mt-5 grid gap-3 md:grid-cols-2">
                <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Pinned Admin Card</p>
                    <p class="mt-2 text-base font-semibold text-white">{{ $community_snapshot['pinned_admin']?->title ?? 'No admin card pinned yet' }}</p>
                    <p class="mt-1 text-xs text-slate-300">{{ $community_snapshot['pinned_admin']?->user?->name ?? 'Use the community desk to feature an announcement.' }}</p>
                </div>
                <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Pinned Student Doubt</p>
                    <p class="mt-2 text-base font-semibold text-white">{{ $community_snapshot['pinned_doubt']?->title ?? 'No learner doubt pinned yet' }}</p>
                    <p class="mt-1 text-xs text-slate-300">{{ $community_snapshot['pinned_doubt']?->user?->name ?? 'Highlight a community question once moderation starts.' }}</p>
                </div>
            </div>
        </section>

        <section class="admin-card">
            <p class="text-sm font-semibold text-white">Community Health Signals</p>
            <div class="mt-5 grid gap-3 md:grid-cols-2">
                <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Posts</p>
                    <p class="mt-2 text-2xl font-semibold text-white">{{ $stats['community_posts'] }}</p>
                </div>
                <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                    <p class="text-xs uppercase tracking-[0.2em] text-slate-400">Replies</p>
                    <p class="mt-2 text-2xl font-semibold text-white">{{ $stats['community_replies'] }}</p>
                </div>
            </div>
        </section>
    </div>
</x-layouts.admin>
