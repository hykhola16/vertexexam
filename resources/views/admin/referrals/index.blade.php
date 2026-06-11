<x-layouts.admin title="Referrals" eyebrow="Growth" heading="Referral reward engine" subheading="Monitor invite progress, premium conversions, and rewards granted across the viral acquisition loop.">
    <section class="admin-card overflow-hidden">
        <div class="mb-4 rounded-2xl border border-violet-400/20 bg-violet-500/10 px-4 py-3 text-sm text-violet-100">
            Student referral rule: signup par 2 AI coins. Premium conversion par referrer ko half yearly plan ke liye 15 extra days aur yearly plan ke liye 30 extra days milte hain.
        </div>
        <table class="admin-table w-full">
            <thead>
                <tr>
                    <th>Referrer</th>
                    <th>Referred User</th>
                    <th>Status</th>
                    <th>Rewards</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($referrals as $referral)
                    <tr class="border-t border-white/6">
                        <td>
                            <p class="font-medium text-white">{{ $referral->referrer?->name }}</p>
                            <p class="mt-1 text-xs text-slate-400">{{ $referral->referral_code }}</p>
                        </td>
                        <td>{{ $referral->referredUser?->name ?? 'Invite pending' }}</td>
                        <td><span class="rounded-full bg-orange-500/15 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-orange-200">{{ $referral->status }}</span></td>
                        <td>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($referral->rewards as $reward)
                                    <span class="rounded-full bg-white/6 px-3 py-1 text-xs text-slate-200">{{ $reward->reward_type === 'premium_days' ? 'Premium days' : $reward->reward_type }} • {{ $reward->value }}</span>
                                @endforeach
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="mt-4">{{ $referrals->links() }}</div>
    </section>
</x-layouts.admin>
