<x-layouts.admin title="Student Profile" eyebrow="Student View" heading="{{ $student->name }}" subheading="Inspect identity, plan state, subscriptions, wallet ledger, mock performance, AI usage, referrals, security signals, and support actions without leaving the admin workspace.">
    <div class="space-y-6">
        @if ($errors->any())
            <div class="rounded-2xl border border-rose-400/25 bg-rose-500/10 px-4 py-3 text-sm text-rose-100">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <section id="overview" class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
            <div class="admin-card xl:col-span-2">
                <div class="flex items-start gap-4">
                    @if ($student->avatar_url)
                        <img src="{{ $student->avatar_url }}" alt="{{ $student->name }}" class="h-16 w-16 rounded-2xl object-cover">
                    @else
                        <div class="flex h-16 w-16 items-center justify-center rounded-2xl bg-white/10 text-xl font-semibold text-white">
                            {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($student->name, 0, 2)) }}
                        </div>
                    @endif
                    <div>
                        <p class="text-xl font-semibold text-white">{{ $student->name }}</p>
                        <p class="mt-1 text-sm text-slate-300">{{ $student->email }}</p>
                        <p class="mt-1 text-sm text-slate-400">{{ $student->phone ?: 'Mobile not set' }}</p>
                        <div class="mt-3 flex flex-wrap gap-2 text-xs uppercase tracking-[0.2em]">
                            <span class="rounded-full bg-white/8 px-3 py-1 text-slate-100">{{ strtoupper($student->plan_type) }}</span>
                            <span class="rounded-full bg-white/8 px-3 py-1 text-slate-100">{{ ucfirst($student->status) }}</span>
                            <span class="rounded-full bg-white/8 px-3 py-1 text-slate-100">{{ $student->resolved_exam_name ?? 'No exam' }}</span>
                        </div>
                    </div>
                </div>
                <div class="mt-5 grid gap-3 md:grid-cols-2">
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Referral</p>
                        <p class="mt-2 font-mono text-sm text-white">{{ $student->referral_code ?: 'NA' }}</p>
                        <p class="mt-1 text-xs text-slate-400">Referred by: {{ $referralSummary['referred_by_code'] ?: 'None' }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Registration</p>
                        <p class="mt-2 text-sm font-medium text-white">{{ optional($student->created_at)->toDayDateTimeString() }}</p>
                        <p class="mt-1 text-xs text-slate-400">Last active: {{ optional($student->last_seen_at)->diffForHumans() ?? 'Never seen' }}</p>
                    </div>
                </div>
            </div>

            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Current Plan</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ strtoupper($student->plan_type) }}</p>
                <p class="mt-2 text-sm text-slate-300">
                    @if ($student->plan_type === 'premium')
                        Active till {{ optional($student->premium_ends_at)->toDateString() ?? 'manual grant' }}
                    @elseif ($student->plan_type === 'trial')
                        Trial till {{ optional($student->trial_ends_at)->toDateString() ?? 'active' }}
                    @else
                        Free mode active
                    @endif
                </p>
            </div>

            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">AI Coins</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ number_format((int) $coinBalance) }}</p>
                <p class="mt-2 text-sm text-slate-300">Lifetime credited {{ number_format((int) ($student->aiCoinBalance?->lifetime_credited ?? 0)) }} | used {{ number_format((int) ($student->aiCoinBalance?->lifetime_debited ?? 0)) }}</p>
            </div>

            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Activity</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ $mockStats['total_tests'] }}</p>
                <p class="mt-2 text-sm text-slate-300">Mocks attempted | {{ $mentorUsage->total_questions ?? 0 }} AI asks | {{ $securitySummary['device_count'] }} active sessions</p>
            </div>
        </section>

        <section class="grid gap-6 xl:grid-cols-[0.95fr,1.05fr]">
            <div class="admin-card">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-lg font-semibold text-white">Account controls</p>
                        <p class="mt-1 text-sm text-slate-300">Manage plan state, exam target, account block status, and manual premium duration.</p>
                    </div>
                    <span class="rounded-full bg-white/8 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-100">{{ $student->status }}</span>
                </div>

                <form method="POST" action="{{ route('admin.students.update', $student) }}" class="mt-5 space-y-4">
                    @csrf
                    @method('PUT')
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
                        <span>Target Exam</span>
                        <select class="admin-input" name="selected_exam_id">
                            <option value="">No exam selected</option>
                            @foreach ($exams as $exam)
                                <option value="{{ $exam->id }}" @selected((string) old('selected_exam_id', $selectedTaxonomyExamId) === (string) $exam->id)>{{ $exam->name }}@if (! $exam->is_active) (Inactive) @endif</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Premium Duration (days)</span>
                        <input class="admin-input" type="number" min="1" max="3650" name="premium_duration_days" value="{{ old('premium_duration_days') }}" placeholder="30">
                    </label>
                    <button class="primary-cta w-full justify-center">Update Student</button>
                </form>
            </div>

            <div class="grid gap-6">
                <div class="admin-card">
                    <p class="text-lg font-semibold text-white">Basic profile</p>
                    <div class="mt-5 grid gap-4 md:grid-cols-2">
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Name</p>
                            <p class="mt-2 text-base font-medium text-white">{{ $student->name }}</p>
                        </div>
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Mobile</p>
                            <p class="mt-2 text-base font-medium text-white">{{ $student->phone ?: 'Not set' }}</p>
                        </div>
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Email</p>
                            <p class="mt-2 text-base font-medium text-white">{{ $student->email }}</p>
                        </div>
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Target Exam</p>
                            <p class="mt-2 text-base font-medium text-white">{{ $student->resolved_exam_name ?? 'Not set' }}</p>
                        </div>
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">State</p>
                            <p class="mt-2 text-base font-medium text-white">{{ $student->state ?: 'Not set' }}</p>
                        </div>
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                            <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Registration Source</p>
                            <p class="mt-2 text-base font-medium text-white">{{ $student->paymentTransactions()->exists() ? 'Website' : ($student->purchaseTransactions()->where('source', 'google_play')->exists() ? 'Android' : 'Mixed / Unknown') }}</p>
                        </div>
                    </div>
                </div>

                <div class="admin-card">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                        <div>
                            <p class="text-lg font-semibold text-white">Support access</p>
                            <p class="mt-1 text-sm text-slate-300">Open a safe impersonation session for debugging and UI issue verification. Password and profile security flows remain blocked.</p>
                        </div>
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3 text-sm text-slate-200">
                            Session limit: 30 min
                        </div>
                    </div>

                    <form method="POST" action="{{ route('admin.students.impersonate', $student) }}" class="mt-4 grid gap-4 lg:grid-cols-[1fr,auto]">
                        @csrf
                        <label class="admin-filter-field">
                            <span>Impersonation Reason</span>
                            <input class="admin-input" type="text" name="reason" value="{{ old('reason') }}" placeholder="Debug profile sync issue on website">
                        </label>
                        <div class="flex items-end">
                            <button class="secondary-cta">Login As Student</button>
                        </div>
                    </form>
                </div>
            </div>
        </section>

        <section id="subscription" class="grid gap-6 xl:grid-cols-[0.95fr,1.05fr]">
            <div class="admin-card">
                <p class="text-lg font-semibold text-white">Subscription section</p>
                @if ($currentSubscription)
                    <div class="mt-5 rounded-2xl border border-white/8 bg-white/5 p-5">
                        <p class="text-sm font-semibold text-white">{{ $currentSubscription->pricingPlan?->name ?? strtoupper($currentSubscription->plan_type) }}</p>
                        <div class="mt-4 grid gap-3 md:grid-cols-2">
                            <div>
                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Plan Source</p>
                                <p class="mt-2 text-sm text-white">{{ data_get($currentSubscription->meta, 'source', 'manual') }}</p>
                            </div>
                            <div>
                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Auto Renew</p>
                                <p class="mt-2 text-sm text-white">{{ data_get($currentSubscription->meta, 'google_play_subscription_status') ?: 'Not tracked' }}</p>
                            </div>
                            <div>
                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Start Date</p>
                                <p class="mt-2 text-sm text-white">{{ optional($currentSubscription->starts_at)->toDayDateTimeString() ?? 'NA' }}</p>
                            </div>
                            <div>
                                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Expiry Date</p>
                                <p class="mt-2 text-sm text-white">{{ optional($currentSubscription->ends_at)->toDayDateTimeString() ?? 'Open ended' }}</p>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="mt-5 rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No subscription record found yet.</div>
                @endif

                <div class="mt-6">
                    <p class="text-sm font-semibold text-white">Renewal History</p>
                    <div class="mt-3 space-y-3">
                        @forelse ($subscriptionHistory as $subscription)
                            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <p class="font-medium text-white">{{ $subscription->pricingPlan?->name ?? strtoupper($subscription->plan_type) }}</p>
                                    <span class="rounded-full bg-white/8 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-100">{{ $subscription->status }}</span>
                                </div>
                                <p class="mt-2 text-sm text-slate-300">{{ optional($subscription->starts_at)->toDateString() }} to {{ optional($subscription->ends_at)->toDateString() }}</p>
                                <p class="mt-1 text-xs text-slate-400">Amount paid: Rs {{ $subscription->amount_paid }} | Source: {{ data_get($subscription->meta, 'source', 'manual') }}</p>
                            </div>
                        @empty
                            <div class="rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No renewal history recorded yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="admin-card">
                <p class="text-lg font-semibold text-white">Payment and purchase IDs</p>
                <div class="mt-5 space-y-4">
                    <div>
                        <p class="text-sm font-semibold text-white">Website payments</p>
                        <div class="mt-3 space-y-3">
                            @forelse ($paymentHistory as $payment)
                                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                                    <p class="font-medium text-white">{{ $payment->pricing_plan_name ?: $payment->coin_pack_name ?: ucfirst($payment->type) }}</p>
                                    <p class="mt-1 text-sm text-slate-300">{{ strtoupper($payment->gateway) }} | {{ strtoupper($payment->status) }} | Rs {{ $payment->amount }}</p>
                                    <p class="mt-1 font-mono text-xs text-slate-400">Transaction ID: {{ $payment->payment_id ?: 'Pending' }}</p>
                                </div>
                            @empty
                                <div class="rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No website payment rows found.</div>
                            @endforelse
                        </div>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-white">Google Play purchases</p>
                        <div class="mt-3 space-y-3">
                            @forelse ($purchaseHistory as $purchase)
                                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                                    <p class="font-medium text-white">{{ $purchase->pricingPlan?->name ?? $purchase->product_id }}</p>
                                    <p class="mt-1 text-sm text-slate-300">{{ strtoupper($purchase->source) }} | {{ strtoupper($purchase->status) }} | Auto renew: {{ $purchase->auto_renewing ? 'Yes' : 'No' }}</p>
                                    <p class="mt-1 font-mono text-xs text-slate-400">Order ID: {{ $purchase->order_id ?: 'Pending' }}</p>
                                </div>
                            @empty
                                <div class="rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No Google Play purchase rows found.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="coins" class="grid gap-6 xl:grid-cols-[1fr,1fr]">
            <div class="admin-card">
                <p class="text-lg font-semibold text-white">AI coins section</p>
                <div class="mt-5 grid gap-4 md:grid-cols-2">
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Current Balance</p>
                        <p class="mt-2 text-2xl font-semibold text-white">{{ number_format((int) $coinBalance) }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Lifetime Purchased / Used</p>
                        <p class="mt-2 text-sm text-white">{{ number_format((int) ($student->aiCoinBalance?->lifetime_credited ?? 0)) }} / {{ number_format((int) ($student->aiCoinBalance?->lifetime_debited ?? 0)) }}</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.students.coins.adjust', $student) }}" class="mt-6 grid gap-4 lg:grid-cols-[0.9fr,0.6fr,1.5fr,auto]">
                    @csrf
                    <label class="admin-filter-field">
                        <span>Type</span>
                        <select class="admin-input" name="adjustment_type">
                            <option value="credit">Add coins</option>
                            <option value="debit">Remove coins</option>
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Coins</span>
                        <input class="admin-input" type="number" name="coins" min="1" value="{{ old('coins') }}" placeholder="50">
                    </label>
                    <label class="admin-filter-field">
                        <span>Reason</span>
                        <input class="admin-input" type="text" name="reason" value="{{ old('reason') }}" placeholder="Manual adjustment after support review">
                    </label>
                    <div class="flex items-end">
                        <button class="primary-cta">Update Ledger</button>
                    </div>
                </form>

                <div class="mt-6">
                    <p class="text-sm font-semibold text-white">Immutable Ledger</p>
                    <div class="mt-3 overflow-x-auto">
                        <table class="min-w-full divide-y divide-white/10 text-sm text-slate-200">
                            <thead>
                                <tr class="text-left text-xs uppercase tracking-[0.18em] text-slate-400">
                                    <th class="px-4 py-3">Credit / Debit</th>
                                    <th class="px-4 py-3">Reason</th>
                                    <th class="px-4 py-3">Source</th>
                                    <th class="px-4 py-3">Reference</th>
                                    <th class="px-4 py-3">Date</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/5">
                                @forelse ($coinLedger as $ledger)
                                    <tr>
                                        <td class="px-4 py-3">{{ ucfirst($ledger->direction) }} {{ $ledger->coins }}</td>
                                        <td class="px-4 py-3">{{ $ledger->description ?: ucfirst(str_replace('_', ' ', $ledger->type)) }}</td>
                                        <td class="px-4 py-3">{{ class_basename((string) $ledger->reference_type) ?: 'System' }}</td>
                                        <td class="px-4 py-3 font-mono text-xs text-slate-300">{{ $ledger->reference_id ?: 'NA' }}</td>
                                        <td class="px-4 py-3">{{ optional($ledger->created_at)->toDayDateTimeString() }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-4 py-6 text-center text-slate-300">No coin ledger entries recorded yet.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="admin-card">
                <p class="text-lg font-semibold text-white">AI mentor usage</p>
                <div class="mt-5 grid gap-4 md:grid-cols-2">
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Questions Asked</p>
                        <p class="mt-2 text-2xl font-semibold text-white">{{ (int) ($mentorUsage->total_questions ?? 0) }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Coins Consumed</p>
                        <p class="mt-2 text-2xl font-semibold text-white">{{ (int) ($mentorUsage->coins_consumed ?? 0) }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Daily Usage</p>
                        <p class="mt-2 text-2xl font-semibold text-white">{{ (int) ($mentorUsage->daily_usage ?? 0) }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Abuse / Spam Flags</p>
                        <p class="mt-2 text-2xl font-semibold text-white">{{ (int) ($mentorUsage->abuse_flags ?? 0) }}</p>
                    </div>
                </div>

                <div class="mt-6 rounded-2xl border border-white/8 bg-white/5 p-5">
                    <p class="text-sm font-semibold text-white">Send WhatsApp Notice</p>
                    <p class="mt-1 text-sm text-slate-300">Use the locked <code>vertex_admin_notice</code> utility template for a one-off operational update.</p>
                    <form method="POST" action="{{ route('admin.students.whatsapp-notice', $student) }}" class="mt-4 grid gap-4 lg:grid-cols-[1fr,auto]">
                        @csrf
                        <label class="admin-filter-field">
                            <span>Notice Title</span>
                            <input class="admin-input" type="text" name="notice_title" value="{{ old('notice_title') }}" placeholder="Mock center maintenance tonight" required>
                        </label>
                        <div class="flex items-end">
                            <button class="secondary-cta">Send WhatsApp Notice</button>
                        </div>
                    </form>
                </div>
            </div>
        </section>

        <section class="grid gap-6 xl:grid-cols-[1fr,1fr]">
            <div class="admin-card">
                <p class="text-lg font-semibold text-white">Mock test analytics</p>
                <div class="mt-5 grid gap-4 md:grid-cols-2">
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Total Tests Attempted</p>
                        <p class="mt-2 text-2xl font-semibold text-white">{{ $mockStats['total_tests'] }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Average Accuracy</p>
                        <p class="mt-2 text-2xl font-semibold text-white">{{ number_format((float) $mockStats['avg_accuracy'], 1) }}%</p>
                    </div>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Last Mock Score</p>
                        <p class="mt-2 text-2xl font-semibold text-white">{{ $mockStats['last_mock_score'] ?? 'NA' }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Readiness / AI Confidence</p>
                        <p class="mt-2 text-base font-semibold text-white">{{ $mockStats['readiness_score'] ?? 'NA' }} / {{ $mockStats['ai_confidence_score'] ?? 'NA' }}</p>
                    </div>
                </div>

                <div class="mt-6">
                    <p class="text-sm font-semibold text-white">Weekly Accuracy</p>
                    <div class="mt-3 space-y-3">
                        @forelse ($weeklyAccuracy as $item)
                            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3">
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-sm text-white">{{ $item['week'] }}</p>
                                    <p class="text-sm text-slate-300">{{ $item['accuracy'] }}% across {{ $item['attempts'] }} attempts</p>
                                </div>
                                <div class="mt-3 h-2 rounded-full bg-white/10">
                                    <div class="h-2 rounded-full bg-gradient-to-r from-violet-500 to-blue-500" style="width: {{ max(4, min(100, (float) $item['accuracy'])) }}%"></div>
                                </div>
                            </div>
                        @empty
                            <div class="rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No submitted mock data available yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="admin-card">
                <p class="text-lg font-semibold text-white">Practice consistency and subjects</p>
                <div class="mt-5 space-y-4">
                    <div>
                        <p class="text-sm font-semibold text-white">Practice Consistency</p>
                        <div class="mt-3 space-y-3">
                            @forelse ($practiceConsistency as $item)
                                <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3">
                                    <div class="flex items-center justify-between gap-3">
                                        <p class="text-sm text-white">{{ $item['week'] }}</p>
                                        <p class="text-sm text-slate-300">{{ $item['sessions'] }} sessions | {{ $item['questions'] }} questions</p>
                                    </div>
                                </div>
                            @empty
                                <div class="rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No completed taxonomy practice sessions found yet.</div>
                            @endforelse
                        </div>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                            <p class="text-sm font-semibold text-white">Weakest Subjects</p>
                            <div class="mt-3 space-y-3">
                                @forelse ($subjectPerformance['weakest'] as $subject)
                                    <div>
                                        <p class="text-sm text-white">{{ $subject['label'] }}</p>
                                        <p class="mt-1 text-xs text-slate-400">{{ $subject['meta'] }}</p>
                                        <div class="mt-2 h-2 rounded-full bg-white/10">
                                            <div class="h-2 rounded-full bg-rose-500" style="width: {{ max(6, min(100, $subject['value'] * 100)) }}%"></div>
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-sm text-slate-300">No weakness map generated yet.</p>
                                @endforelse
                            </div>
                        </div>
                        <div class="rounded-2xl border border-white/8 bg-white/5 p-4">
                            <p class="text-sm font-semibold text-white">Strongest Subjects</p>
                            <div class="mt-3 space-y-3">
                                @forelse ($subjectPerformance['strongest'] as $subject)
                                    <div>
                                        <p class="text-sm text-white">{{ $subject['label'] }}</p>
                                        <p class="mt-1 text-xs text-slate-400">{{ $subject['value'] }} {{ $subject['meta'] }}</p>
                                        <div class="mt-2 h-2 rounded-full bg-white/10">
                                            <div class="h-2 rounded-full bg-emerald-500" style="width: {{ max(6, min(100, $subject['value'])) }}%"></div>
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-sm text-slate-300">No subject practice dominance found yet.</p>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="grid gap-6 xl:grid-cols-[1fr,1fr]">
            <div class="admin-card">
                <p class="text-lg font-semibold text-white">Activity timeline</p>
                <div class="mt-5 space-y-3">
                    @forelse ($activityTimeline as $item)
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-medium text-white">{{ $item['title'] }}</p>
                                    @if ($item['copy'])
                                        <p class="mt-1 text-sm text-slate-300">{{ $item['copy'] }}</p>
                                    @endif
                                </div>
                                <p class="text-xs text-slate-400">{{ optional($item['timestamp'])->diffForHumans() }}</p>
                            </div>
                        </div>
                    @empty
                        <div class="rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No activity rows recorded yet.</div>
                    @endforelse
                </div>
            </div>

            <div id="security" class="admin-card">
                <p class="text-lg font-semibold text-white">Device and security</p>
                <div class="mt-5 grid gap-4 md:grid-cols-2">
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Last IP</p>
                        <p class="mt-2 text-sm text-white">{{ $securitySummary['last_ip'] ?: 'Unknown' }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Suspicious Activity Flag</p>
                        <p class="mt-2 text-sm text-white">{{ $securitySummary['suspicious'] ? 'Needs review' : 'Clear' }}</p>
                    </div>
                </div>

                <div class="mt-6">
                    <p class="text-sm font-semibold text-white">Active website sessions</p>
                    <div class="mt-3 space-y-3">
                        @forelse ($activeSessions as $session)
                            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                                <p class="text-sm text-white">{{ $session->ip_address ?: 'Unknown IP' }}</p>
                                <p class="mt-1 text-xs text-slate-400">{{ \Illuminate\Support\Str::limit((string) $session->user_agent, 120) }}</p>
                                <p class="mt-1 text-xs text-slate-400">Last activity: {{ \Illuminate\Support\Carbon::createFromTimestamp((int) $session->last_activity)->diffForHumans() }}</p>
                            </div>
                        @empty
                            <div class="rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No database session records found.</div>
                        @endforelse
                    </div>
                </div>

                <div class="mt-6">
                    <p class="text-sm font-semibold text-white">Upgrade login handoffs</p>
                    <div class="mt-3 space-y-3">
                        @forelse ($deviceLinks as $link)
                            <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                                <p class="text-sm text-white">{{ strtoupper($link->source) }}</p>
                                <p class="mt-1 text-xs text-slate-400">{{ $link->last_ip ?: 'Unknown IP' }}</p>
                                <p class="mt-1 text-xs text-slate-400">{{ \Illuminate\Support\Str::limit((string) $link->last_user_agent, 120) }}</p>
                            </div>
                        @empty
                            <div class="rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No upgrade-login device rows found.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </section>

        <section class="grid gap-6 xl:grid-cols-[1fr,1fr]">
            <div class="admin-card">
                <p class="text-lg font-semibold text-white">Referral section</p>
                <div class="mt-5 grid gap-4 md:grid-cols-2">
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Referral Code</p>
                        <p class="mt-2 font-mono text-sm text-white">{{ $referralSummary['referral_code'] ?: 'NA' }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Total Referred Users</p>
                        <p class="mt-2 text-2xl font-semibold text-white">{{ $referralSummary['total_referred_users'] }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Coins Earned</p>
                        <p class="mt-2 text-2xl font-semibold text-white">{{ $referralSummary['coins_earned'] }}</p>
                    </div>
                    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Premium Rewards Earned</p>
                        <p class="mt-2 text-2xl font-semibold text-white">{{ $referralSummary['premium_rewards_earned'] }}</p>
                    </div>
                </div>
            </div>

            <div class="admin-card">
                <p class="text-lg font-semibold text-white">Support and admin notes</p>
                <form method="POST" action="{{ route('admin.students.notes.store', $student) }}" class="mt-5 grid gap-4 lg:grid-cols-[0.8fr,1.5fr,auto]">
                    @csrf
                    <label class="admin-filter-field">
                        <span>Category</span>
                        <select class="admin-input" name="category">
                            @foreach (['support', 'billing', 'abuse', 'refund', 'fraud', 'manual_extension', 'dispute'] as $category)
                                <option value="{{ $category }}">{{ ucwords(str_replace('_', ' ', $category)) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="admin-filter-field">
                        <span>Internal Note</span>
                        <input class="admin-input" type="text" name="note" value="{{ old('note') }}" placeholder="Refund discussed with learner, waiting on payment confirmation">
                    </label>
                    <div class="flex items-end">
                        <button class="primary-cta">Save Note</button>
                    </div>
                </form>

                <div class="mt-6 space-y-3">
                    @forelse ($adminNotes as $note)
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-medium text-white">{{ ucwords(str_replace('_', ' ', $note->category)) }}</p>
                                    <p class="mt-1 text-sm text-slate-300">{{ $note->note }}</p>
                                    <p class="mt-2 text-xs text-slate-400">By {{ $note->admin?->name ?? 'Admin' }}</p>
                                </div>
                                <p class="text-xs text-slate-400">{{ optional($note->created_at)->diffForHumans() }}</p>
                            </div>
                        </div>
                    @empty
                        <div class="rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No internal admin notes yet.</div>
                    @endforelse
                </div>
            </div>
        </section>

        <section class="grid gap-6 xl:grid-cols-[1fr,1fr]">
            <div class="admin-card">
                <p class="text-lg font-semibold text-white">Admin action logs</p>
                <div class="mt-5 space-y-3">
                    @forelse ($adminActionLogs as $log)
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-medium text-white">{{ ucwords(str_replace('_', ' ', $log->action)) }}</p>
                                    <p class="mt-1 text-xs text-slate-400">By {{ $log->admin?->name ?? 'Admin' }}</p>
                                </div>
                                <p class="text-xs text-slate-400">{{ optional($log->created_at)->diffForHumans() }}</p>
                            </div>
                        </div>
                    @empty
                        <div class="rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No admin actions logged yet.</div>
                    @endforelse
                </div>
            </div>

            <div class="admin-card">
                <p class="text-lg font-semibold text-white">Impersonation audit</p>
                <div class="mt-5 space-y-3">
                    @forelse ($impersonationLogs as $log)
                        <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-sm font-medium text-white">{{ $log->reason }}</p>
                                    <p class="mt-1 text-xs text-slate-400">By {{ $log->admin?->name ?? 'Admin' }} | {{ $log->ip_address ?: 'Unknown IP' }}</p>
                                    <p class="mt-1 text-xs text-slate-400">Started {{ optional($log->started_at)->toDayDateTimeString() }} | Ended {{ optional($log->ended_at)->toDayDateTimeString() ?? 'Still open' }}</p>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="rounded-2xl border border-dashed border-white/10 px-4 py-6 text-sm text-slate-300">No impersonation audits recorded yet.</div>
                    @endforelse
                </div>
            </div>
        </section>
    </div>
</x-layouts.admin>
