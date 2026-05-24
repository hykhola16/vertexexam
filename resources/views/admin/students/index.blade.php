<x-layouts.admin title="Students" eyebrow="Users" heading="Student management" subheading="Review learner identity, plan status, exam target, retention, usage, activity, and support actions from one structured admin workspace.">
    @php
        $studentUiIcon = static function (string $icon): string {
            return match ($icon) {
                'users' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 11a4 4 0 1 0-4-4 4 4 0 0 0 4 4Zm-8 1a4 4 0 1 0-4-4 4 4 0 0 0 4 4Zm8 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4ZM8 14c-.29 0-.62.02-.97.05C4.67 14.26 0 15.44 0 18v2h6v-2c0-1.2.62-2.26 1.71-3.06A8.43 8.43 0 0 1 8 14Z" fill="currentColor"/></svg>',
                'segment' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v4H4Zm0 6h10v4H4Zm12 0h4v8h-4ZM4 17h10v2H4Z" fill="currentColor"/></svg>',
                'platform' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2Zm6.92 9h-3.05a15.8 15.8 0 0 0-1.31-5A8.04 8.04 0 0 1 18.92 11ZM12 4.04c1.18 1.44 2.06 3.78 2.36 6.96H9.64C9.94 7.82 10.82 5.48 12 4.04ZM4.08 13h3.05a15.8 15.8 0 0 0 1.31 5A8.04 8.04 0 0 1 4.08 13Zm3.05-2H4.08a8.04 8.04 0 0 1 4.36-5 15.8 15.8 0 0 0-1.31 5Zm1.5 2h5.74c-.3 3.18-1.18 5.52-2.36 6.96-1.18-1.44-2.06-3.78-2.36-6.96Zm0-2c.3-3.18 1.18-5.52 2.36-6.96 1.18 1.44 2.06 3.78 2.36 6.96Zm5.93 7a15.8 15.8 0 0 0 1.31-5h3.05a8.04 8.04 0 0 1-4.36 5Z" fill="currentColor"/></svg>',
                'plan' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 18 1.5-10 4.5 4 3-5 3 5 4.5-4L21 18Zm2.3-2h13.4l-.52-3.48-2.63 2.33-3.55-5.91-3.55 5.91-2.63-2.33ZM4 20h16v2H4Z" fill="currentColor"/></svg>',
                'phone' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1-.24 11.38 11.38 0 0 0 3.57.57 1 1 0 0 1 1 1V21a1 1 0 0 1-1 1A17 17 0 0 1 2 5a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1 11.38 11.38 0 0 0 .57 3.57 1 1 0 0 1-.24 1Z" fill="currentColor"/></svg>',
                'mail' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h18a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm0 2v.51l9 5.62 9-5.62V7l-9 5.63L3 7Z" fill="currentColor"/></svg>',
                'exam' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 2h10v3h3v17H4V5h3Zm8 2H9v2h6Zm-7 6h8v2H8Zm0 4h8v2H8Zm0 4h5v2H8Z" fill="currentColor"/></svg>',
                'coins' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2c5.52 0 10 1.79 10 4s-4.48 4-10 4S2 8.21 2 6s4.48-4 10-4Zm10 8v4c0 2.21-4.48 4-10 4S2 16.21 2 14v-4c2.09 1.57 6.07 2.5 10 2.5S19.91 11.57 22 10Zm0 8v0c0 2.21-4.48 4-10 4S2 20.21 2 18v0c2.09 1.57 6.07 2.5 10 2.5S19.91 19.57 22 18Z" fill="currentColor"/></svg>',
                'mocks' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 2h10v3h3v17H4V5h3Zm8 2H9v2h6Zm-7 6h8v2H8Zm0 4h8v2H8Zm0 4h5v2H8Z" fill="currentColor"/></svg>',
                'ai' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3a3 3 0 0 0-3 3v1.26A4.99 4.99 0 0 0 3 12v1a5 5 0 0 0 5 5h1v3h2v-3h2v3h2v-3h1a5 5 0 0 0 5-5v-1a4.99 4.99 0 0 0-3-4.74V6a3 3 0 0 0-3-3Zm0 2h6a1 1 0 0 1 1 1v1H8V6a1 1 0 0 1 1-1Zm-1 6h1v2H8Zm7 0h1v2h-1Z" fill="currentColor"/></svg>',
                'streak' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13.5 2S7 8 7 12.5A5.5 5.5 0 0 0 18 13c0-3.5-4.5-7-4.5-11ZM12 22a5 5 0 0 1-5-5c0-1.86 1.28-3.69 2.75-5.13A4.68 4.68 0 0 0 9 14.5a3 3 0 0 0 6 0c0-.63-.17-1.23-.47-1.75C16.05 14.08 17 15.95 17 17a5 5 0 0 1-5 5Z" fill="currentColor"/></svg>',
                'activity' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 13h4l2-5 4 10 2-5h6v-2h-4l-2 5-4-10-2 5H3Z" fill="currentColor"/></svg>',
                'device' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Zm1 3v12h8V5Zm3 14h2v1h-2Z" fill="currentColor"/></svg>',
                'referral' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 16a3 3 0 0 0-2.39 1.2L8.91 13.7a3.07 3.07 0 0 0 0-3.4l6.7-3.5A3 3 0 1 0 15 5a2.7 2.7 0 0 0 .05.51l-6.7 3.5a3 3 0 1 0 0 5.98l6.7 3.5A2.7 2.7 0 0 0 15 19a3 3 0 1 0 3-3Z" fill="currentColor"/></svg>',
                'view' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5c5.5 0 9.5 5.5 9.5 7s-4 7-9.5 7S2.5 13.5 2.5 12 6.5 5 12 5Zm0 2C8.66 7 5.9 9.92 4.74 12 5.9 14.08 8.66 17 12 17s6.1-2.92 7.26-5C18.1 9.92 15.34 7 12 7Zm0 2.5A2.5 2.5 0 1 1 9.5 12 2.5 2.5 0 0 1 12 9.5Z" fill="currentColor"/></svg>',
                'payment' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2Zm0 3v1h16V9Zm3 5h5v2H7Z" fill="currentColor"/></svg>',
                'more' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12a2 2 0 1 0 0-.001ZM12 12a2 2 0 1 0 0-.001ZM18 12a2 2 0 1 0 0-.001Z" fill="currentColor"/></svg>',
                'chevron' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m8 10 4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
                default => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="currentColor"/></svg>',
            };
        };

        $studentInitials = static function ($name): string {
            $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
            $letters = collect($parts)
                ->filter()
                ->take(2)
                ->map(fn ($part) => strtoupper(mb_substr($part, 0, 1)))
                ->implode('');

            return $letters !== '' ? $letters : 'VE';
        };

        $planBadgeClass = static function (?string $planType): string {
            return match (strtolower((string) $planType)) {
                'premium' => 'admin-students__badge admin-students__badge--premium',
                'trial' => 'admin-students__badge admin-students__badge--trial',
                default => 'admin-students__badge admin-students__badge--free',
            };
        };

        $planStatusMeta = static function ($student): array {
            $planType = strtolower((string) $student->plan_type);
            $isExpired = $planType !== 'free'
                && filled($student->premium_ends_at)
                && optional($student->premium_ends_at)->isPast();

            if ($student->status === 'blocked') {
                return ['label' => 'Blocked', 'class' => 'admin-students__badge admin-students__badge--expired'];
            }

            if ($planType === 'free') {
                return ['label' => 'Free', 'class' => 'admin-students__badge admin-students__badge--free'];
            }

            if ($isExpired) {
                return ['label' => 'Expired', 'class' => 'admin-students__badge admin-students__badge--expired'];
            }

            return ['label' => 'Active', 'class' => 'admin-students__badge admin-students__badge--active'];
        };

        $summaryCards = [
            [
                'label' => 'Total Students',
                'value' => number_format($students->total()),
                'copy' => 'Search, filter, and open a full support profile for any learner.',
                'icon' => 'users',
                'tone' => 'violet',
            ],
            [
                'label' => 'Current Segment',
                'value' => $segments[$filters['segment']] ?? 'All students',
                'copy' => 'Preset segments isolate premium, expiring, inactive, and high-usage cohorts.',
                'icon' => 'segment',
                'tone' => 'blue',
            ],
            [
                'label' => 'Platform Filter',
                'value' => $filters['platform'] !== '' ? ucfirst($filters['platform']) : 'All platforms',
                'copy' => 'Android and website footprints come from purchase and session signals.',
                'icon' => 'platform',
                'tone' => 'green',
            ],
            [
                'label' => 'Plan Filter',
                'value' => $filters['plan_type'] !== '' ? ucfirst($filters['plan_type']) : 'All plans',
                'copy' => 'Jump into premium, trial, or free cohorts without losing support context.',
                'icon' => 'plan',
                'tone' => 'orange',
            ],
        ];
    @endphp

    <div class="admin-students">
        <section class="admin-students__summary-grid">
            @foreach ($summaryCards as $card)
                <div class="admin-card admin-students__summary-card">
                    <div class="admin-students__summary-top">
                        <p class="admin-students__summary-label">{{ $card['label'] }}</p>
                        <span class="admin-students__summary-icon admin-students__summary-icon--{{ $card['tone'] }}">{!! $studentUiIcon($card['icon']) !!}</span>
                    </div>
                    <p class="admin-students__summary-value">{{ $card['value'] }}</p>
                    <p class="admin-students__summary-copy">{{ $card['copy'] }}</p>
                </div>
            @endforeach
        </section>

        <section class="admin-card admin-students__filter-card">
            <form method="GET" action="{{ route('admin.students.index') }}" class="admin-students__filter-grid">
                <label class="admin-filter-field admin-students__filter-field admin-students__filter-field--search">
                    <span>Search</span>
                    <input class="admin-input" type="text" name="q" value="{{ $filters['q'] }}" placeholder="name, mobile, email, referral, transcript">
                </label>
                <label class="admin-filter-field admin-students__filter-field">
                    <span>Plan</span>
                    <select class="admin-input" name="plan_type">
                        <option value="">All plans</option>
                        @foreach (['trial', 'free', 'premium'] as $planType)
                            <option value="{{ $planType }}" @selected($filters['plan_type'] === $planType)>{{ ucfirst($planType) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field admin-students__filter-field">
                    <span>Status</span>
                    <select class="admin-input" name="status">
                        <option value="">All statuses</option>
                        @foreach (['active', 'blocked'] as $status)
                            <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field admin-students__filter-field">
                    <span>Platform</span>
                    <select class="admin-input" name="platform">
                        <option value="">All platforms</option>
                        <option value="android" @selected($filters['platform'] === 'android')>Android</option>
                        <option value="website" @selected($filters['platform'] === 'website')>Website</option>
                    </select>
                </label>
                <label class="admin-filter-field admin-students__filter-field">
                    <span>Segment</span>
                    <select class="admin-input" name="segment">
                        <option value="">All segments</option>
                        @foreach ($segments as $value => $label)
                            <option value="{{ $value }}" @selected($filters['segment'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="admin-students__filter-actions">
                    <button type="submit" class="primary-cta admin-students__apply-btn">Apply Filters</button>
                    <a href="{{ route('admin.students.index') }}" class="secondary-cta admin-students__reset-btn">Reset</a>
                </div>
            </form>
        </section>

        <section class="admin-card admin-students__records-card">
            @if ($students->isEmpty())
                <div class="admin-students__empty-state">
                    <p class="admin-students__empty-title">No students matched this filter</p>
                    <p class="admin-students__empty-copy">Try clearing one or more filters to restore the full learner list.</p>
                </div>
            @else
                <div class="admin-students__list-card">
                    <div class="admin-students__list-head">
                        <div class="admin-students__list-head-cell">Student</div>
                        <div class="admin-students__list-head-cell">Contact</div>
                        <div class="admin-students__list-head-cell">Plan &amp; Usage</div>
                        <div class="admin-students__list-head-cell">Activity</div>
                        <div class="admin-students__list-head-cell admin-students__list-head-cell--actions">Actions</div>
                    </div>

                    <div class="admin-students__list-body">
                        @foreach ($students as $student)
                            @php
                                $statusMeta = $planStatusMeta($student);
                                $registeredOn = optional($student->created_at)->toDateString() ?? 'Unknown';
                                $lastActive = optional($student->last_seen_at)->diffForHumans() ?? 'Never';
                                $mobileLabel = $student->phone ?: 'Not set';
                                $referralLabel = $student->referral_code ?: 'NA';
                                $examTarget = $student->resolved_exam_name ?? 'Not set';
                            @endphp
                            <details class="admin-students__record">
                                <summary class="admin-students__record-row">
                                    <div class="admin-students__zone admin-students__zone--identity" data-label="Student">
                                        <div class="admin-students__identity-grid">
                                            <span class="admin-students__avatar">{{ $studentInitials($student->name) }}</span>
                                            <div class="admin-students__identity-copy">
                                                <span class="admin-students__id-badge">#{{ $student->id }}</span>
                                                <p class="admin-students__name">{{ $student->name }}</p>
                                                <p class="admin-students__muted">Registered: {{ $registeredOn }}</p>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="admin-students__zone admin-students__zone--contact" data-label="Contact">
                                        <div class="admin-students__contact-line">
                                            <span class="admin-students__inline-icon">{!! $studentUiIcon('phone') !!}</span>
                                            @if ($student->phone)
                                                <span class="admin-students__value">{{ $student->phone }}</span>
                                            @else
                                                <span class="admin-students__badge admin-students__badge--free">Not set</span>
                                            @endif
                                        </div>
                                        <div class="admin-students__contact-line" title="{{ $student->email }}">
                                            <span class="admin-students__inline-icon">{!! $studentUiIcon('mail') !!}</span>
                                            <span class="admin-students__value admin-students__truncate">{{ $student->email }}</span>
                                        </div>
                                        <div class="admin-students__contact-line">
                                            <span class="admin-students__inline-icon">{!! $studentUiIcon('exam') !!}</span>
                                            <span class="admin-students__target-badge">{{ $examTarget }}</span>
                                        </div>
                                    </div>

                                    <div class="admin-students__zone admin-students__zone--plan" data-label="Plan & Usage">
                                        <div class="admin-students__plan-row">
                                            <span class="{{ $planBadgeClass($student->plan_type) }}">{{ $student->plan_type }}</span>
                                            <span class="{{ $statusMeta['class'] }}">{{ $statusMeta['label'] }}</span>
                                        </div>
                                        <p class="admin-students__muted">Expires: {{ $student->plan_expiry_label }}</p>
                                        <div class="admin-students__chips">
                                            <span class="admin-students__chip"><span class="admin-students__chip-icon">{!! $studentUiIcon('coins') !!}</span>Coins {{ number_format((int) ($student->ai_coin_balance ?? 0)) }}</span>
                                            <span class="admin-students__chip"><span class="admin-students__chip-icon">{!! $studentUiIcon('mocks') !!}</span>Mocks {{ (int) ($student->submitted_mock_count ?? 0) }}</span>
                                            <span class="admin-students__chip"><span class="admin-students__chip-icon">{!! $studentUiIcon('ai') !!}</span>AI {{ (int) ($student->ai_usage_count ?? 0) }}</span>
                                            <span class="admin-students__chip"><span class="admin-students__chip-icon">{!! $studentUiIcon('streak') !!}</span>Streak {{ (int) $student->daily_active_streak }}</span>
                                        </div>
                                    </div>

                                    <div class="admin-students__zone admin-students__zone--activity" data-label="Activity">
                                        <p class="admin-students__value">Last active: {{ $lastActive }}</p>
                                        <p class="admin-students__muted">Login: {{ $student->login_method_label }}</p>
                                        <p class="admin-students__muted">Devices: {{ (int) ($student->device_count ?? 0) }}</p>
                                        <p class="admin-students__muted">Platform: {{ $student->platforms_label }}</p>
                                        <p class="admin-students__muted">Account: {{ ucfirst($student->status) }}</p>
                                    </div>

                                    <div class="admin-students__zone admin-students__zone--actions" data-label="Actions">
                                        <div class="admin-students__actions-cell">
                                            <a class="admin-students__action-btn" href="{{ route('admin.students.show', $student) }}" title="Open student">
                                                {!! $studentUiIcon('view') !!}
                                            </a>
                                            <a class="admin-students__action-btn" href="{{ route('admin.students.show', $student) }}#subscription" title="Payments">
                                                {!! $studentUiIcon('payment') !!}
                                            </a>
                                            <span class="admin-students__action-btn admin-students__action-btn--details" aria-hidden="true">
                                                {!! $studentUiIcon('more') !!}
                                            </span>
                                        </div>
                                        <span class="admin-students__details-trigger">
                                            <span>Details</span>
                                            <span class="admin-students__details-trigger-icon">{!! $studentUiIcon('chevron') !!}</span>
                                        </span>
                                    </div>
                                </summary>

                                <div class="admin-students__details-wrap">
                                    <div class="admin-students__details-grid">
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Student ID</span>
                                            <span class="admin-students__detail-value">#{{ $student->id }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Full Name</span>
                                            <span class="admin-students__detail-value">{{ $student->name }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Mobile</span>
                                            <span class="admin-students__detail-value">{{ $mobileLabel }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Email</span>
                                            <span class="admin-students__detail-value">{{ $student->email }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Exam Target</span>
                                            <span class="admin-students__detail-value">{{ $examTarget }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Current Plan</span>
                                            <span class="admin-students__detail-value">{{ ucfirst((string) $student->plan_type) }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Plan Expiry</span>
                                            <span class="admin-students__detail-value">{{ $student->plan_expiry_label }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">AI Coins</span>
                                            <span class="admin-students__detail-value">{{ number_format((int) ($student->ai_coin_balance ?? 0)) }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Plan Status</span>
                                            <span class="admin-students__detail-value">{{ $statusMeta['label'] }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Last Active</span>
                                            <span class="admin-students__detail-value">{{ $lastActive }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Registered</span>
                                            <span class="admin-students__detail-value">{{ $registeredOn }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Devices</span>
                                            <span class="admin-students__detail-value">{{ (int) ($student->device_count ?? 0) }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Platform</span>
                                            <span class="admin-students__detail-value">{{ $student->platforms_label }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Account</span>
                                            <span class="admin-students__detail-value">{{ ucfirst($student->status) }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Referral Code</span>
                                            <span class="admin-students__detail-value">{{ $referralLabel }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Mocks</span>
                                            <span class="admin-students__detail-value">{{ (int) ($student->submitted_mock_count ?? 0) }}</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">AI Usage</span>
                                            <span class="admin-students__detail-value">{{ (int) ($student->ai_usage_count ?? 0) }} asks / {{ (int) ($student->ai_usage_credits ?? 0) }} coins</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Streak</span>
                                            <span class="admin-students__detail-value">{{ (int) $student->daily_active_streak }} days</span>
                                        </div>
                                        <div class="admin-students__detail-card">
                                            <span class="admin-students__detail-label">Login</span>
                                            <span class="admin-students__detail-value">{{ $student->login_method_label }}</span>
                                        </div>
                                    </div>
                                    <div class="admin-students__detail-actions">
                                        <a class="secondary-cta" href="{{ route('admin.students.show', $student) }}">Open</a>
                                        <a class="secondary-cta" href="{{ route('admin.students.show', $student) }}#subscription">Payments</a>
                                        <a class="secondary-cta" href="{{ route('admin.students.show', $student) }}#coins">AI Usage</a>
                                        <a class="secondary-cta" href="{{ route('admin.students.show', $student) }}#security">Devices</a>
                                    </div>
                                </div>
                            </details>
                        @endforeach
                    </div>
                </div>

                <div class="admin-students__footer">
                    <p class="admin-students__results">Showing {{ $students->firstItem() }} to {{ $students->lastItem() }} of {{ $students->total() }} results</p>
                    <div class="admin-students__pagination">{{ $students->links() }}</div>
                </div>
            @endif
        </section>
    </div>
</x-layouts.admin>
