<x-layouts.admin title="Student Profile" eyebrow="Student View" heading="{{ $student->name }}" subheading="Inspect account, plan state, subscription coverage and selected exam without leaving the admin workspace.">
    <div class="grid gap-6 xl:grid-cols-[0.8fr,1.2fr]">
        <section class="admin-card">
            <form method="POST" action="{{ route('admin.students.update', $student) }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                    <p class="text-sm font-semibold text-white">{{ $student->email }}</p>
                    <p class="mt-1 text-xs text-slate-400">{{ $student->phone }}</p>
                </div>
                <select class="admin-input" name="plan_type">
                    @foreach (['trial', 'free', 'premium'] as $type)
                        <option value="{{ $type }}" @selected($student->plan_type === $type)>{{ ucfirst($type) }}</option>
                    @endforeach
                </select>
                <select class="admin-input" name="status">
                    @foreach (['active', 'blocked'] as $status)
                        <option value="{{ $status }}" @selected($student->status === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
                <input class="admin-input" name="selected_exam_id" value="{{ $student->selected_exam_id }}" placeholder="Selected exam ID">
                <button class="primary-cta w-full justify-center">Update Student</button>
            </form>
        </section>

        <section class="admin-card">
            <p class="text-lg font-semibold text-white">Subscriptions</p>
            <div class="mt-5 space-y-3">
                @forelse ($student->subscriptions as $subscription)
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="font-medium text-white">{{ $subscription->pricingPlan?->name ?? strtoupper($subscription->plan_type) }}</p>
                        <p class="mt-1 text-sm text-slate-300">{{ optional($subscription->starts_at)->toDateString() }} to {{ optional($subscription->ends_at)->toDateString() }}</p>
                        <p class="mt-1 text-xs text-slate-400">Amount paid: Rs {{ $subscription->amount_paid }}</p>
                    </div>
                @empty
                    <div class="rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No paid subscriptions recorded yet.</div>
                @endforelse
            </div>
        </section>
    </div>
</x-layouts.admin>
