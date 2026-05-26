<x-layouts.admin title="Student Profile" eyebrow="Student View" heading="{{ $student->name }}" subheading="Inspect identity, plan state, subscriptions, wallet ledger, mock performance, AI usage, referrals, security signals, and support actions without leaving the admin workspace.">
    @php
        $studentInitials = \Illuminate\Support\Str::of((string) $student->name)
            ->trim()
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))
            ->implode('');

        $studentInitials = $studentInitials !== '' ? $studentInitials : 'VE';

        $registrationSource = $student->paymentTransactions()->exists()
            ? 'Website'
            : ($student->purchaseTransactions()->where('source', 'google_play')->exists() ? 'Android' : 'Mixed / Unknown');

        $currentPlanCopy = match ($student->plan_type) {
            'premium' => 'Active till '.(optional($student->premium_ends_at)->toDateString() ?? 'manual grant'),
            'trial' => 'Trial till '.(optional($student->trial_ends_at)->toDateString() ?? 'active'),
            default => 'Free mode active',
        };

        $planBadgeClass = match ($student->plan_type) {
            'premium' => 'student-profile-badge student-profile-badge--success',
            'trial' => 'student-profile-badge student-profile-badge--violet',
            default => 'student-profile-badge student-profile-badge--neutral',
        };

        $statusBadgeClass = $student->status === 'blocked'
            ? 'student-profile-badge student-profile-badge--danger'
            : 'student-profile-badge student-profile-badge--success-soft';

        $summaryCards = [
            [
                'label' => 'Current Plan',
                'value' => strtoupper((string) $student->plan_type),
                'helper' => $currentPlanCopy,
            ],
            [
                'label' => 'AI Coins',
                'value' => number_format((int) $coinBalance),
                'helper' => 'Credited '.number_format((int) ($student->aiCoinBalance?->lifetime_credited ?? 0)).' | Used '.number_format((int) ($student->aiCoinBalance?->lifetime_debited ?? 0)),
            ],
            [
                'label' => 'Activity',
                'value' => (string) $mockStats['total_tests'],
                'helper' => ($mentorUsage->total_questions ?? 0).' AI asks | '.($securitySummary['device_count'] ?? 0).' active sessions',
            ],
            [
                'label' => 'Referral / Registration',
                'value' => $student->referral_code ?: 'NA',
                'helper' => 'Registered '.(optional($student->created_at)->toDateString() ?? 'Unknown').' | Last active '.(optional($student->last_seen_at)->diffForHumans() ?? 'Never'),
            ],
        ];

        $basicProfileFields = [
            ['label' => 'Name', 'value' => $student->name],
            ['label' => 'Mobile', 'value' => $student->phone ?: 'Not set'],
            ['label' => 'Email', 'value' => $student->email],
            ['label' => 'Target Exam', 'value' => $student->resolved_exam_name ?? 'Not set'],
            ['label' => 'State', 'value' => $student->state ?: 'Not set'],
            ['label' => 'Registration Source', 'value' => $registrationSource],
        ];

        $profileSummaryBadges = [
            ['label' => strtoupper((string) $student->plan_type), 'class' => $planBadgeClass],
            ['label' => ucfirst((string) $student->status), 'class' => $statusBadgeClass],
            ['label' => $student->resolved_exam_name ?? 'No exam', 'class' => 'student-profile-badge student-profile-badge--soft'],
        ];
    @endphp

    <div class="student-profile-page">
        @if ($errors->any())
            <div class="student-profile-alert student-profile-alert--danger">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <section id="overview" class="student-profile-summary-card">
            <article class="student-profile-summary-card__identity">
                <div class="student-profile-avatar">
                    @if ($student->avatar_url)
                        <img src="{{ $student->avatar_url }}" alt="{{ $student->name }}" class="student-profile-avatar__image">
                    @else
                        <span>{{ $studentInitials }}</span>
                    @endif
                </div>
                <div class="student-profile-identity-copy">
                    <p class="student-profile-identity-name">{{ $student->name }}</p>
                    <p class="student-profile-identity-email">{{ $student->email }}</p>
                    <div class="student-profile-badge-track">
                        @foreach ($profileSummaryBadges as $badge)
                            <span class="{{ $badge['class'] }}">{{ $badge['label'] }}</span>
                        @endforeach
                    </div>
                </div>
            </article>

            <div class="student-profile-summary-card__metrics">
                <div class="student-profile-summary-pill">
                    <span class="student-profile-summary-pill__label">Referral</span>
                    <strong class="student-profile-summary-pill__value">{{ $student->referral_code ?: 'NA' }}</strong>
                    <small class="student-profile-summary-pill__helper">Referred by {{ $referralSummary['referred_by_code'] ?: 'none' }}</small>
                </div>
                <div class="student-profile-summary-pill">
                    <span class="student-profile-summary-pill__label">Registered</span>
                    <strong class="student-profile-summary-pill__value">{{ optional($student->created_at)->toDayDateTimeString() ?? 'Unknown' }}</strong>
                    <small class="student-profile-summary-pill__helper">Last active {{ optional($student->last_seen_at)->diffForHumans() ?? 'Never' }}</small>
                </div>

                @foreach ($summaryCards as $card)
                    <div class="student-profile-summary-pill">
                        <span class="student-profile-summary-pill__label">{{ $card['label'] }}</span>
                        <strong class="student-profile-summary-pill__value">{{ $card['value'] }}</strong>
                        <small class="student-profile-summary-pill__helper">{{ $card['helper'] }}</small>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="student-profile-card student-profile-card--overflow-visible">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Account controls</h2>
                    <p class="student-profile-card__subtitle">Manage plan state, exam target, account block status, and manual premium duration in one structured control panel.</p>
                </div>
                <span class="{{ $statusBadgeClass }}">{{ ucfirst((string) $student->status) }}</span>
            </div>

            <form method="POST" action="{{ route('admin.students.update', $student) }}" class="student-profile-form-grid student-profile-form-grid--account">
                @csrf
                @method('PUT')
                <label class="student-profile-field-group">
                    <span>Plan</span>
                    <select class="admin-input" name="plan_type">
                        @foreach (['trial', 'free', 'premium'] as $type)
                            <option value="{{ $type }}" @selected(old('plan_type', $student->plan_type) === $type)>{{ ucfirst($type) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="student-profile-field-group">
                    <span>Status</span>
                    <select class="admin-input" name="status">
                        @foreach (['active', 'blocked'] as $status)
                            <option value="{{ $status }}" @selected(old('status', $student->status) === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="student-profile-field-group">
                    <span>Target Exam</span>
                    <select class="admin-input" name="selected_exam_id">
                        <option value="">No exam selected</option>
                        @foreach ($exams as $exam)
                            <option value="{{ $exam->id }}" @selected((string) old('selected_exam_id', $selectedTaxonomyExamId) === (string) $exam->id)>{{ $exam->name }}@if (! $exam->is_active) (Inactive) @endif</option>
                        @endforeach
                    </select>
                </label>
                <label class="student-profile-field-group">
                    <span>Premium Duration (days)</span>
                    <input class="admin-input" type="number" min="1" max="3650" name="premium_duration_days" value="{{ old('premium_duration_days') }}" placeholder="30">
                </label>
                <div class="student-profile-field-group student-profile-field-group--action">
                    <span>Update</span>
                    <button class="primary-cta w-full justify-center">Update Student</button>
                </div>
            </form>
        </section>

        <section class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Basic profile</h2>
                    <p class="student-profile-card__subtitle">Read identity, exam targeting, state, and registration source without compressed cards or split columns.</p>
                </div>
            </div>

            <div class="student-profile-field-grid">
                @foreach ($basicProfileFields as $field)
                    <div class="student-profile-field-tile">
                        <p class="student-profile-field-tile__label">{{ $field['label'] }}</p>
                        <p class="student-profile-field-tile__value">{{ $field['value'] }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Support access</h2>
                    <p class="student-profile-card__subtitle">Open safe debugging access, trigger operational student notices, and keep support operations readable on one full-width card.</p>
                </div>
            </div>

            <div class="student-profile-support-grid">
                <div class="student-profile-surface">
                    <div class="student-profile-surface__head">
                        <div>
                            <p class="student-profile-surface__title">Impersonation session</p>
                            <p class="student-profile-surface__subtitle">Start a support-safe login as student flow for UI verification and issue reproduction.</p>
                        </div>
                        <span class="student-profile-badge student-profile-badge--soft">30 min limit</span>
                    </div>

                    <form method="POST" action="{{ route('admin.students.impersonate', $student) }}" class="student-profile-form-grid student-profile-form-grid--support">
                        @csrf
                        <label class="student-profile-field-group">
                            <span>Impersonation Reason</span>
                            <input class="admin-input" type="text" name="reason" value="{{ old('reason') }}" placeholder="Debug profile sync issue on website">
                        </label>
                        <div class="student-profile-field-group student-profile-field-group--action">
                            <span>Access</span>
                            <button class="secondary-cta w-full justify-center">Login As Student</button>
                        </div>
                    </form>
                </div>

                <div class="student-profile-surface">
                    <div class="student-profile-surface__head">
                        <div>
                            <p class="student-profile-surface__title">WhatsApp notice</p>
                            <p class="student-profile-surface__subtitle">Use the locked <code>vertex_admin_notice</code> utility template for one-off operational updates.</p>
                        </div>
                        <span class="student-profile-badge student-profile-badge--violet">Operations</span>
                    </div>

                    <form method="POST" action="{{ route('admin.students.whatsapp-notice', $student) }}" class="student-profile-form-grid student-profile-form-grid--support">
                        @csrf
                        <label class="student-profile-field-group">
                            <span>Notice Title</span>
                            <input class="admin-input" type="text" name="notice_title" value="{{ old('notice_title') }}" placeholder="Mock center maintenance tonight" required>
                        </label>
                        <div class="student-profile-field-group student-profile-field-group--action">
                            <span>Notify</span>
                            <button class="secondary-cta w-full justify-center">Send WhatsApp Notice</button>
                        </div>
                    </form>
                </div>
            </div>
        </section>

        <section id="subscription" class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Subscription section</h2>
                    <p class="student-profile-card__subtitle">Review active entitlement, renewal lifecycle, and platform-linked plan history with more breathing room.</p>
                </div>
            </div>

            <div class="student-profile-split-grid">
                <div class="student-profile-surface">
                    <div class="student-profile-surface__head">
                        <div>
                            <p class="student-profile-surface__title">Current subscription</p>
                            <p class="student-profile-surface__subtitle">Latest plan state and origin.</p>
                        </div>
                    </div>

                    @if ($currentSubscription)
                        <div class="student-profile-field-grid student-profile-field-grid--compact">
                            <div class="student-profile-field-tile">
                                <p class="student-profile-field-tile__label">Plan</p>
                                <p class="student-profile-field-tile__value">{{ $currentSubscription->pricingPlan?->name ?? strtoupper($currentSubscription->plan_type) }}</p>
                            </div>
                            <div class="student-profile-field-tile">
                                <p class="student-profile-field-tile__label">Plan Source</p>
                                <p class="student-profile-field-tile__value">{{ data_get($currentSubscription->meta, 'source', 'manual') }}</p>
                            </div>
                            <div class="student-profile-field-tile">
                                <p class="student-profile-field-tile__label">Auto Renew</p>
                                <p class="student-profile-field-tile__value">{{ data_get($currentSubscription->meta, 'google_play_subscription_status') ?: 'Not tracked' }}</p>
                            </div>
                            <div class="student-profile-field-tile">
                                <p class="student-profile-field-tile__label">Start Date</p>
                                <p class="student-profile-field-tile__value">{{ optional($currentSubscription->starts_at)->toDayDateTimeString() ?? 'NA' }}</p>
                            </div>
                            <div class="student-profile-field-tile">
                                <p class="student-profile-field-tile__label">Expiry Date</p>
                                <p class="student-profile-field-tile__value">{{ optional($currentSubscription->ends_at)->toDayDateTimeString() ?? 'Open ended' }}</p>
                            </div>
                        </div>
                    @else
                        <div class="student-profile-empty-state">No subscription record found yet.</div>
                    @endif
                </div>

                <div class="student-profile-surface">
                    <div class="student-profile-surface__head">
                        <div>
                            <p class="student-profile-surface__title">Renewal history</p>
                            <p class="student-profile-surface__subtitle">Track every plan transition without cramped side cards.</p>
                        </div>
                    </div>

                    <div class="student-profile-list">
                        @forelse ($subscriptionHistory as $subscription)
                            <div class="student-profile-list-card">
                                <div class="student-profile-list-card__top">
                                    <p class="student-profile-list-card__title">{{ $subscription->pricingPlan?->name ?? strtoupper($subscription->plan_type) }}</p>
                                    <span class="student-profile-badge student-profile-badge--soft">{{ $subscription->status }}</span>
                                </div>
                                <p class="student-profile-list-card__copy">{{ optional($subscription->starts_at)->toDateString() }} to {{ optional($subscription->ends_at)->toDateString() }}</p>
                                <p class="student-profile-list-card__meta">Amount paid: Rs {{ $subscription->amount_paid }} | Source: {{ data_get($subscription->meta, 'source', 'manual') }}</p>
                            </div>
                        @empty
                            <div class="student-profile-empty-state">No renewal history recorded yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </section>

        <section class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Payment and purchase IDs</h2>
                    <p class="student-profile-card__subtitle">Separate website and Google Play commerce records without narrow dual-column cards.</p>
                </div>
            </div>

            <div class="student-profile-split-grid">
                <div class="student-profile-surface">
                    <div class="student-profile-surface__head">
                        <div>
                            <p class="student-profile-surface__title">Website payments</p>
                            <p class="student-profile-surface__subtitle">Gateway transactions and payment IDs.</p>
                        </div>
                    </div>
                    <div class="student-profile-list">
                        @forelse ($paymentHistory as $payment)
                            <div class="student-profile-list-card">
                                <p class="student-profile-list-card__title">{{ $payment->pricing_plan_name ?: $payment->coin_pack_name ?: ucfirst($payment->type) }}</p>
                                <p class="student-profile-list-card__copy">{{ strtoupper($payment->gateway) }} | {{ strtoupper($payment->status) }} | Rs {{ $payment->amount }}</p>
                                <p class="student-profile-list-card__meta">Transaction ID: {{ $payment->payment_id ?: 'Pending' }}</p>
                            </div>
                        @empty
                            <div class="student-profile-empty-state">No website payment rows found.</div>
                        @endforelse
                    </div>
                </div>

                <div class="student-profile-surface">
                    <div class="student-profile-surface__head">
                        <div>
                            <p class="student-profile-surface__title">Google Play purchases</p>
                            <p class="student-profile-surface__subtitle">Android purchase IDs and auto-renew status.</p>
                        </div>
                    </div>
                    <div class="student-profile-list">
                        @forelse ($purchaseHistory as $purchase)
                            <div class="student-profile-list-card">
                                <p class="student-profile-list-card__title">{{ $purchase->pricingPlan?->name ?? $purchase->product_id }}</p>
                                <p class="student-profile-list-card__copy">{{ strtoupper($purchase->source) }} | {{ strtoupper($purchase->status) }} | Auto renew: {{ $purchase->auto_renewing ? 'Yes' : 'No' }}</p>
                                <p class="student-profile-list-card__meta">Order ID: {{ $purchase->order_id ?: 'Pending' }}</p>
                            </div>
                        @empty
                            <div class="student-profile-empty-state">No Google Play purchase rows found.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </section>

        <section id="coins" class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">AI coins section</h2>
                    <p class="student-profile-card__subtitle">Review balance, lifetime movement, manual adjustments, and immutable ledger history in a readable full-width ledger.</p>
                </div>
            </div>

            <div class="student-profile-metric-grid">
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Current Balance</p>
                    <p class="student-profile-metric-tile__value">{{ number_format((int) $coinBalance) }}</p>
                    <p class="student-profile-metric-tile__helper">Live wallet balance</p>
                </div>
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Lifetime Credited</p>
                    <p class="student-profile-metric-tile__value">{{ number_format((int) ($student->aiCoinBalance?->lifetime_credited ?? 0)) }}</p>
                    <p class="student-profile-metric-tile__helper">Purchased and manual credits</p>
                </div>
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Lifetime Debited</p>
                    <p class="student-profile-metric-tile__value">{{ number_format((int) ($student->aiCoinBalance?->lifetime_debited ?? 0)) }}</p>
                    <p class="student-profile-metric-tile__helper">Coins consumed and manual deductions</p>
                </div>
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Ledger State</p>
                    <p class="student-profile-metric-tile__value">{{ $coinLedger->count() }}</p>
                    <p class="student-profile-metric-tile__helper">Immutable rows recorded</p>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.students.coins.adjust', $student) }}" class="student-profile-form-grid student-profile-form-grid--ledger">
                @csrf
                <label class="student-profile-field-group">
                    <span>Type</span>
                    <select class="admin-input" name="adjustment_type">
                        <option value="credit">Add coins</option>
                        <option value="debit">Remove coins</option>
                    </select>
                </label>
                <label class="student-profile-field-group">
                    <span>Coins</span>
                    <input class="admin-input" type="number" name="coins" min="1" value="{{ old('coins') }}" placeholder="50">
                </label>
                <label class="student-profile-field-group">
                    <span>Reason</span>
                    <input class="admin-input" type="text" name="reason" value="{{ old('reason') }}" placeholder="Manual adjustment after support review">
                </label>
                <div class="student-profile-field-group student-profile-field-group--action">
                    <span>Ledger</span>
                    <button class="primary-cta w-full justify-center">Update Ledger</button>
                </div>
            </form>

            <div class="student-profile-ledger-wrap">
                <table class="student-profile-ledger-table">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Reason</th>
                            <th>Source</th>
                            <th>Reference</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($coinLedger as $ledger)
                            <tr>
                                <td>
                                    <span class="student-profile-table-badge {{ $ledger->direction === 'credit' ? 'student-profile-table-badge--credit' : 'student-profile-table-badge--debit' }}">
                                        {{ ucfirst($ledger->direction) }}
                                    </span>
                                </td>
                                <td>{{ $ledger->coins }}</td>
                                <td>{{ $ledger->description ?: ucfirst(str_replace('_', ' ', $ledger->type)) }}</td>
                                <td>{{ class_basename((string) $ledger->reference_type) ?: 'System' }}</td>
                                <td>{{ $ledger->reference_id ?: 'NA' }}</td>
                                <td>{{ optional($ledger->created_at)->toDayDateTimeString() }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="student-profile-table-empty">No coin ledger entries recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">AI mentor usage</h2>
                    <p class="student-profile-card__subtitle">Keep mentor usage, consumption, and risk monitoring visible without burying operational signals inside narrow side cards.</p>
                </div>
            </div>

            <div class="student-profile-metric-grid">
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Questions Asked</p>
                    <p class="student-profile-metric-tile__value">{{ (int) ($mentorUsage->total_questions ?? 0) }}</p>
                    <p class="student-profile-metric-tile__helper">All mentor interactions</p>
                </div>
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Coins Consumed</p>
                    <p class="student-profile-metric-tile__value">{{ (int) ($mentorUsage->coins_consumed ?? 0) }}</p>
                    <p class="student-profile-metric-tile__helper">Wallet spend from AI</p>
                </div>
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Daily Usage</p>
                    <p class="student-profile-metric-tile__value">{{ (int) ($mentorUsage->daily_usage ?? 0) }}</p>
                    <p class="student-profile-metric-tile__helper">Current daily volume</p>
                </div>
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Abuse / Spam Flags</p>
                    <p class="student-profile-metric-tile__value">{{ (int) ($mentorUsage->abuse_flags ?? 0) }}</p>
                    <p class="student-profile-metric-tile__helper">Escalation watchlist count</p>
                </div>
            </div>
        </section>

        <section class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Mock test analytics</h2>
                    <p class="student-profile-card__subtitle">Present test volume, accuracy, recent score, and confidence signals with cleaner metric tiles and weekly trend rows.</p>
                </div>
            </div>

            <div class="student-profile-metric-grid">
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Total Tests Attempted</p>
                    <p class="student-profile-metric-tile__value">{{ $mockStats['total_tests'] }}</p>
                    <p class="student-profile-metric-tile__helper">Submitted tests tracked</p>
                </div>
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Average Accuracy</p>
                    <p class="student-profile-metric-tile__value">{{ number_format((float) $mockStats['avg_accuracy'], 1) }}%</p>
                    <p class="student-profile-metric-tile__helper">Overall submitted accuracy</p>
                </div>
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Last Mock Score</p>
                    <p class="student-profile-metric-tile__value">{{ $mockStats['last_mock_score'] ?? 'NA' }}</p>
                    <p class="student-profile-metric-tile__helper">Latest recorded score</p>
                </div>
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Readiness / Confidence</p>
                    <p class="student-profile-metric-tile__value">{{ $mockStats['readiness_score'] ?? 'NA' }}</p>
                    <p class="student-profile-metric-tile__helper">AI confidence {{ $mockStats['ai_confidence_score'] ?? 'NA' }}</p>
                </div>
            </div>

            <div class="student-profile-list">
                @forelse ($weeklyAccuracy as $item)
                    <div class="student-profile-progress-card">
                        <div class="student-profile-progress-card__head">
                            <p>{{ $item['week'] }}</p>
                            <span>{{ $item['accuracy'] }}% across {{ $item['attempts'] }} attempts</span>
                        </div>
                        <div class="student-profile-progress-card__track">
                            <div class="student-profile-progress-card__fill" style="width: {{ max(4, min(100, (float) $item['accuracy'])) }}%"></div>
                        </div>
                    </div>
                @empty
                    <div class="student-profile-empty-state">No submitted mock data available yet.</div>
                @endforelse
            </div>
        </section>

        <section class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Practice consistency and subjects</h2>
                    <p class="student-profile-card__subtitle">Give practice trends and subject strengths enough width so text, percentages, and meta stay readable.</p>
                </div>
            </div>

            <div class="student-profile-list">
                @forelse ($practiceConsistency as $item)
                    <div class="student-profile-list-card">
                        <div class="student-profile-list-card__top">
                            <p class="student-profile-list-card__title">{{ $item['week'] }}</p>
                            <span class="student-profile-badge student-profile-badge--soft">{{ $item['sessions'] }} sessions</span>
                        </div>
                        <p class="student-profile-list-card__copy">{{ $item['questions'] }} questions completed</p>
                    </div>
                @empty
                    <div class="student-profile-empty-state">No completed taxonomy practice sessions found yet.</div>
                @endforelse
            </div>

            <div class="student-profile-split-grid">
                <div class="student-profile-surface">
                    <div class="student-profile-surface__head">
                        <div>
                            <p class="student-profile-surface__title">Weakest subjects</p>
                            <p class="student-profile-surface__subtitle">Needs recovery and lower consistency areas.</p>
                        </div>
                    </div>
                    <div class="student-profile-list">
                        @forelse ($subjectPerformance['weakest'] as $subject)
                            <div class="student-profile-progress-card">
                                <div class="student-profile-progress-card__head">
                                    <p>{{ $subject['label'] }}</p>
                                    <span>{{ $subject['meta'] }}</span>
                                </div>
                                <div class="student-profile-progress-card__track student-profile-progress-card__track--danger">
                                    <div class="student-profile-progress-card__fill student-profile-progress-card__fill--danger" style="width: {{ max(6, min(100, $subject['value'] * 100)) }}%"></div>
                                </div>
                            </div>
                        @empty
                            <div class="student-profile-empty-state">No weakness map generated yet.</div>
                        @endforelse
                    </div>
                </div>

                <div class="student-profile-surface">
                    <div class="student-profile-surface__head">
                        <div>
                            <p class="student-profile-surface__title">Strongest subjects</p>
                            <p class="student-profile-surface__subtitle">High-confidence and high-volume subject coverage.</p>
                        </div>
                    </div>
                    <div class="student-profile-list">
                        @forelse ($subjectPerformance['strongest'] as $subject)
                            <div class="student-profile-progress-card">
                                <div class="student-profile-progress-card__head">
                                    <p>{{ $subject['label'] }}</p>
                                    <span>{{ $subject['value'] }} {{ $subject['meta'] }}</span>
                                </div>
                                <div class="student-profile-progress-card__track student-profile-progress-card__track--success">
                                    <div class="student-profile-progress-card__fill student-profile-progress-card__fill--success" style="width: {{ max(6, min(100, $subject['value'])) }}%"></div>
                                </div>
                            </div>
                        @empty
                            <div class="student-profile-empty-state">No subject practice dominance found yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </section>

        <section class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Activity timeline</h2>
                    <p class="student-profile-card__subtitle">Use full-width vertical rows so recent student activity stays readable without compressed columns.</p>
                </div>
            </div>

            <div class="student-profile-timeline">
                @forelse ($activityTimeline as $item)
                    <div class="student-profile-timeline__item">
                        <div>
                            <p class="student-profile-timeline__title">{{ $item['title'] }}</p>
                            @if ($item['copy'])
                                <p class="student-profile-timeline__copy">{{ $item['copy'] }}</p>
                            @endif
                        </div>
                        <p class="student-profile-timeline__time">{{ optional($item['timestamp'])->diffForHumans() }}</p>
                    </div>
                @empty
                    <div class="student-profile-empty-state">No activity rows recorded yet.</div>
                @endforelse
            </div>
        </section>

        <section id="security" class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Device and security</h2>
                    <p class="student-profile-card__subtitle">Security signals, active website sessions, and upgrade handoffs now get enough width for user agents and IPs.</p>
                </div>
            </div>

            <div class="student-profile-field-grid student-profile-field-grid--compact">
                <div class="student-profile-field-tile">
                    <p class="student-profile-field-tile__label">Last IP</p>
                    <p class="student-profile-field-tile__value">{{ $securitySummary['last_ip'] ?: 'Unknown' }}</p>
                </div>
                <div class="student-profile-field-tile">
                    <p class="student-profile-field-tile__label">Suspicious Activity Flag</p>
                    <p class="student-profile-field-tile__value">{{ $securitySummary['suspicious'] ? 'Needs review' : 'Clear' }}</p>
                </div>
                <div class="student-profile-field-tile">
                    <p class="student-profile-field-tile__label">Active Website Sessions</p>
                    <p class="student-profile-field-tile__value">{{ $activeSessions->count() }}</p>
                </div>
                <div class="student-profile-field-tile">
                    <p class="student-profile-field-tile__label">Upgrade Login Handoffs</p>
                    <p class="student-profile-field-tile__value">{{ $deviceLinks->count() }}</p>
                </div>
            </div>

            <div class="student-profile-split-grid">
                <div class="student-profile-surface">
                    <div class="student-profile-surface__head">
                        <div>
                            <p class="student-profile-surface__title">Active website sessions</p>
                            <p class="student-profile-surface__subtitle">Readable IP and browser session tracking.</p>
                        </div>
                    </div>
                    <div class="student-profile-list">
                        @forelse ($activeSessions as $session)
                            <div class="student-profile-list-card">
                                <p class="student-profile-list-card__title">{{ $session->ip_address ?: 'Unknown IP' }}</p>
                                <p class="student-profile-list-card__copy">{{ \Illuminate\Support\Str::limit((string) $session->user_agent, 180) }}</p>
                                <p class="student-profile-list-card__meta">Last activity: {{ \Illuminate\Support\Carbon::createFromTimestamp((int) $session->last_activity)->diffForHumans() }}</p>
                            </div>
                        @empty
                            <div class="student-profile-empty-state">No database session records found.</div>
                        @endforelse
                    </div>
                </div>

                <div class="student-profile-surface">
                    <div class="student-profile-surface__head">
                        <div>
                            <p class="student-profile-surface__title">Upgrade login handoffs</p>
                            <p class="student-profile-surface__subtitle">Device links and access handoff history.</p>
                        </div>
                    </div>
                    <div class="student-profile-list">
                        @forelse ($deviceLinks as $link)
                            <div class="student-profile-list-card">
                                <p class="student-profile-list-card__title">{{ strtoupper($link->source) }}</p>
                                <p class="student-profile-list-card__copy">{{ $link->last_ip ?: 'Unknown IP' }}</p>
                                <p class="student-profile-list-card__meta">{{ \Illuminate\Support\Str::limit((string) $link->last_user_agent, 180) }}</p>
                            </div>
                        @empty
                            <div class="student-profile-empty-state">No upgrade-login device rows found.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </section>

        <section class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Referral section</h2>
                    <p class="student-profile-card__subtitle">Keep reward and referral performance on one full-width panel with clear metric hierarchy.</p>
                </div>
            </div>

            <div class="student-profile-metric-grid">
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Referral Code</p>
                    <p class="student-profile-metric-tile__value student-profile-metric-tile__value--mono">{{ $referralSummary['referral_code'] ?: 'NA' }}</p>
                    <p class="student-profile-metric-tile__helper">Unique code assigned to learner</p>
                </div>
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Total Referred Users</p>
                    <p class="student-profile-metric-tile__value">{{ $referralSummary['total_referred_users'] }}</p>
                    <p class="student-profile-metric-tile__helper">Successful user referrals</p>
                </div>
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Coins Earned</p>
                    <p class="student-profile-metric-tile__value">{{ $referralSummary['coins_earned'] }}</p>
                    <p class="student-profile-metric-tile__helper">Rewarded coin balance from referrals</p>
                </div>
                <div class="student-profile-metric-tile">
                    <p class="student-profile-metric-tile__label">Premium Rewards Earned</p>
                    <p class="student-profile-metric-tile__value">{{ $referralSummary['premium_rewards_earned'] }}</p>
                    <p class="student-profile-metric-tile__helper">Premium reward unlocks completed</p>
                </div>
            </div>
        </section>

        <section class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Support and admin notes</h2>
                    <p class="student-profile-card__subtitle">Save operational notes with more readable spacing and preserve every internal history row.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.students.notes.store', $student) }}" class="student-profile-form-grid student-profile-form-grid--notes">
                @csrf
                <label class="student-profile-field-group">
                    <span>Category</span>
                    <select class="admin-input" name="category">
                        @foreach (['support', 'billing', 'abuse', 'refund', 'fraud', 'manual_extension', 'dispute'] as $category)
                            <option value="{{ $category }}" @selected(old('category') === $category)>{{ ucwords(str_replace('_', ' ', $category)) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="student-profile-field-group student-profile-field-group--notes-text">
                    <span>Internal Note</span>
                    <textarea class="admin-input" name="note" placeholder="Refund discussed with learner, waiting on payment confirmation">{{ old('note') }}</textarea>
                </label>
                <div class="student-profile-field-group student-profile-field-group--action">
                    <span>Save</span>
                    <button class="primary-cta w-full justify-center">Save Note</button>
                </div>
            </form>

            <div class="student-profile-list">
                @forelse ($adminNotes as $note)
                    <div class="student-profile-list-card">
                        <div class="student-profile-list-card__top">
                            <p class="student-profile-list-card__title">{{ ucwords(str_replace('_', ' ', $note->category)) }}</p>
                            <span class="student-profile-badge student-profile-badge--soft">{{ optional($note->created_at)->diffForHumans() }}</span>
                        </div>
                        <p class="student-profile-list-card__copy">{{ $note->note }}</p>
                        <p class="student-profile-list-card__meta">By {{ $note->admin?->name ?? 'Admin' }}</p>
                    </div>
                @empty
                    <div class="student-profile-empty-state">No internal admin notes yet.</div>
                @endforelse
            </div>
        </section>

        <section class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Admin action logs</h2>
                    <p class="student-profile-card__subtitle">Full-width log rows prevent vertical text splitting and keep admin accountability readable.</p>
                </div>
            </div>

            <div class="student-profile-list">
                @forelse ($adminActionLogs as $log)
                    <div class="student-profile-list-card">
                        <div class="student-profile-list-card__top">
                            <p class="student-profile-list-card__title">{{ ucwords(str_replace('_', ' ', $log->action)) }}</p>
                            <span class="student-profile-badge student-profile-badge--soft">{{ optional($log->created_at)->diffForHumans() }}</span>
                        </div>
                        <p class="student-profile-list-card__meta">By {{ $log->admin?->name ?? 'Admin' }}</p>
                    </div>
                @empty
                    <div class="student-profile-empty-state">No admin actions logged yet.</div>
                @endforelse
            </div>
        </section>

        <section class="student-profile-card">
            <div class="student-profile-card__header">
                <div>
                    <h2 class="student-profile-card__title">Impersonation audit</h2>
                    <p class="student-profile-card__subtitle">Retain every impersonation record with enough width for reasons, IPs, and open-session status.</p>
                </div>
            </div>

            <div class="student-profile-list">
                @forelse ($impersonationLogs as $log)
                    <div class="student-profile-list-card">
                        <div class="student-profile-list-card__top">
                            <p class="student-profile-list-card__title">{{ $log->reason }}</p>
                            <span class="student-profile-badge student-profile-badge--soft">{{ optional($log->started_at)->diffForHumans() }}</span>
                        </div>
                        <p class="student-profile-list-card__copy">By {{ $log->admin?->name ?? 'Admin' }} | {{ $log->ip_address ?: 'Unknown IP' }}</p>
                        <p class="student-profile-list-card__meta">Started {{ optional($log->started_at)->toDayDateTimeString() }} | Ended {{ optional($log->ended_at)->toDayDateTimeString() ?? 'Still open' }}</p>
                    </div>
                @empty
                    <div class="student-profile-empty-state">No impersonation audits recorded yet.</div>
                @endforelse
            </div>
        </section>
    </div>
</x-layouts.admin>
