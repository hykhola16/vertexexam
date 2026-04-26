<x-layouts.admin title="Student Profile" eyebrow="Student View" heading="{{ $student->name }}" subheading="Inspect account, plan state, subscription coverage and selected exam without leaving the admin workspace.">
    <div class="grid gap-6 xl:grid-cols-[0.8fr,1.2fr]">
        <section class="admin-card">
            @if ($errors->any())
                <div class="mb-4 rounded-2xl border border-rose-400/25 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('admin.students.update', $student) }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                    <p class="text-sm font-semibold text-white">{{ $student->email }}</p>
                    <p class="mt-1 text-xs text-slate-400">{{ $student->phone }}</p>
                    <p class="mt-3 text-xs text-slate-400">Current plan: {{ strtoupper($student->plan_type) }}</p>
                    <p class="mt-1 text-xs text-slate-400">Premium active till: {{ optional($student->premium_ends_at)->toDateString() ?? 'Not active' }}</p>
                </div>
                <label class="admin-filter-field">
                    <span>Plan</span>
                    <select class="admin-input" name="plan_type">
                        @foreach (['trial', 'free', 'premium'] as $type)
                            <option value="{{ $type }}" @selected(old('plan_type', $student->plan_type) === $type)>{{ ucfirst($type) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Status</span>
                    <select class="admin-input" name="status">
                        @foreach (['active', 'blocked'] as $status)
                            <option value="{{ $status }}" @selected(old('status', $student->status) === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Selected Exam</span>
                    <select class="admin-input" name="selected_exam_id">
                        <option value="">No exam selected</option>
                        @foreach ($exams as $exam)
                            <option value="{{ $exam->id }}" @selected((string) old('selected_exam_id', $student->selected_exam_id) === (string) $exam->id)>{{ $exam->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Premium Duration (days)</span>
                    <input class="admin-input" type="number" min="1" max="3650" name="premium_duration_days" value="{{ old('premium_duration_days') }}" placeholder="30">
                    <small class="mt-2 block text-xs text-slate-400">Sirf premium upgrade/extend karte waqt fill karo. Example: 30, 90, 180.</small>
                </label>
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

            <div class="mt-6 rounded-2xl border border-white/8 bg-white/5 p-5">
                <p class="text-base font-semibold text-white">Send WhatsApp Notice</p>
                <p class="mt-2 text-sm text-slate-300">Use the locked <code>vertex_admin_notice</code> utility template to send one operational update to this student.</p>

                <form method="POST" action="{{ route('admin.students.whatsapp-notice', $student) }}" class="mt-4 space-y-4">
                    @csrf
                    <label class="admin-filter-field">
                        <span>Notice Title</span>
                        <input class="admin-input" type="text" name="notice_title" value="{{ old('notice_title') }}" placeholder="Mock center maintenance tonight" required>
                    </label>
                    <button class="secondary-cta">Send WhatsApp Notice</button>
                </form>
            </div>
        </section>
    </div>
</x-layouts.admin>
