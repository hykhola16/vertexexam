<x-layouts.admin title="Vertex Exam Admin" eyebrow="Overview" heading="Premium exam-prep command center" subheading="Track plans, retention, mock activity, revenue and referral momentum from one SaaS-style dashboard.">
    @php
        $dashboardStatMeta = [
            'students' => ['label' => 'Students', 'tone' => 'violet', 'accent' => '#7C3AED', 'icon' => 'users'],
            'active_users' => ['label' => 'Active Users', 'tone' => 'green', 'accent' => '#10B981', 'icon' => 'user-check'],
            'trial_users' => ['label' => 'Trial Users', 'tone' => 'orange', 'accent' => '#F97316', 'icon' => 'user-clock'],
            'free_users' => ['label' => 'Free Users', 'tone' => 'blue', 'accent' => '#2563EB', 'icon' => 'gift'],
            'premium_users' => ['label' => 'Premium Users', 'tone' => 'violet', 'accent' => '#6D28D9', 'icon' => 'crown'],
            'practice_volume' => ['label' => 'Practice Volume', 'tone' => 'blue', 'accent' => '#2563EB', 'icon' => 'trend'],
            'mock_volume' => ['label' => 'Mock Volume', 'tone' => 'indigo', 'accent' => '#8B5CF6', 'icon' => 'clipboard'],
            'referrals' => ['label' => 'Referrals', 'tone' => 'green', 'accent' => '#10B981', 'icon' => 'share'],
            'revenue' => ['label' => 'Revenue', 'tone' => 'green', 'accent' => '#10B981', 'icon' => 'rupee'],
            'community_posts' => ['label' => 'Community Posts', 'tone' => 'orange', 'accent' => '#F97316', 'icon' => 'message'],
            'community_replies' => ['label' => 'Community Replies', 'tone' => 'blue', 'accent' => '#2563EB', 'icon' => 'reply'],
            'reported_questions' => ['label' => 'Reported Questions', 'tone' => 'orange', 'accent' => '#FB7185', 'icon' => 'question'],
        ];

        $dashboardIcon = static function (string $icon): string {
            return match ($icon) {
                'users' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 11a4 4 0 1 0-3.999-4A4 4 0 0 0 16 11Zm-8 1a4 4 0 1 0-4-4 4 4 0 0 0 4 4Zm8 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4ZM8 14c-.29 0-.62.02-.97.05C4.67 14.26 0 15.44 0 18v2h6v-2c0-1.2.62-2.26 1.71-3.06A8.43 8.43 0 0 1 8 14Z" fill="currentColor"/></svg>',
                'user-check' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 11a4 4 0 1 0-4-4 4 4 0 0 0 4 4Zm8 1a3 3 0 1 0-3-3 3 3 0 0 0 3 3Zm4.71.29-1.42-1.42L17 14.17l-1.29-1.29-1.42 1.42L17 17l4.71-4.71ZM9 13c-2.67 0-8 1.34-8 4v3h12v-3c0-2.66-5.33-4-8-4Zm8 1c-.34 0-.69.03-1.06.08A5.67 5.67 0 0 1 18 17v3h5v-2c0-1.84-2.5-3.36-6-3.9Z" fill="currentColor"/></svg>',
                'user-clock' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 11a4 4 0 1 0-4-4 4 4 0 0 0 4 4Zm0 2c-2.67 0-8 1.34-8 4v3h9.6A6.47 6.47 0 0 1 9 17a6.92 6.92 0 0 1 1.11-3.76A14.76 14.76 0 0 0 8 13Zm9 0a5 5 0 1 0 5 5 5 5 0 0 0-5-5Zm1 5.41V15h-2v4.24l3.29 3.29 1.42-1.42Z" fill="currentColor"/></svg>',
                'gift' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6h-2.18A3 3 0 0 0 12 3.18 3 3 0 0 0 6.18 6H4a2 2 0 0 0-2 2v3h9V8h2v3h9V8a2 2 0 0 0-2-2Zm-6-1a1 1 0 1 1 1 1h-3a1 1 0 0 1 2-1Zm-5 0a1 1 0 1 1 2 1H8a1 1 0 0 1 1-1Zm11 8H13v8h5a2 2 0 0 0 2-2Zm-18 6a2 2 0 0 0 2 2h5v-8H2Z" fill="currentColor"/></svg>',
                'crown' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 18 1.5-10 4.5 4 3-5 3 5 4.5-4L21 18Zm2.3-2h13.4l-.52-3.48-2.63 2.33-3.55-5.91-3.55 5.91-2.63-2.33ZM4 20h16v2H4Z" fill="currentColor"/></svg>',
                'trend' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 17h3v4H3Zm5-6h3v10H8Zm5 3h3v7h-3Zm5-8h3v15h-3ZM14 5l1.41 1.41L13 8.83l-3-3L4.41 11.4 3 10l7-7 3 3 1.59-1.59L16 6Z" fill="currentColor"/></svg>',
                'clipboard' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 2h6a2 2 0 0 1 2 2h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2a2 2 0 0 1 2-2Zm0 4H5v14h14V6h-4v1a1 1 0 0 1-1 1h-4a1 1 0 0 1-1-1Zm1-2v1h4V4Zm1 6h5v2h-5Zm0 4h5v2h-5Z" fill="currentColor"/></svg>',
                'share' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 16a3 3 0 0 0-2.39 1.2L8.91 13.7a3.07 3.07 0 0 0 0-3.4l6.7-3.5A3 3 0 1 0 15 5a2.7 2.7 0 0 0 .05.51l-6.7 3.5a3 3 0 1 0 0 5.98l6.7 3.5A2.7 2.7 0 0 0 15 19a3 3 0 1 0 3-3Z" fill="currentColor"/></svg>',
                'rupee' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h11v2H13.73A4 4 0 0 1 15 8h2v2h-2.27A4 4 0 0 1 11 12H9.9l6.1 7H13.5L7.5 12v-2H11a2 2 0 0 0 1.73-1H6V7h6.73A2 2 0 0 0 11 5H6Z" fill="currentColor"/></svg>',
                'message' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 2H4a2 2 0 0 0-2 2v14l4-4h14a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2Z" fill="currentColor"/></svg>',
                'reply' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m10 9-7 7 7 7v-4h4c4.42 0 8-3.58 8-8V9c-1.79 2.7-4.88 4-8 4h-4Z" fill="currentColor"/></svg>',
                'megaphone' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 10v4a1 1 0 0 0 1 1h2l3.29 4.94A1 1 0 0 0 9.12 20H11a1 1 0 0 0 .97-1.24L10.6 15H13l6 4V5l-6 4H3a1 1 0 0 0-1 1Z" fill="currentColor"/></svg>',
                'question' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2Zm0 17a1.25 1.25 0 1 1 1.25-1.25A1.25 1.25 0 0 1 12 19Zm1.68-7.75-.86.88A2.36 2.36 0 0 0 12 14h-2v-.5a3.68 3.68 0 0 1 1.09-2.59l1.19-1.22a1.5 1.5 0 1 0-2.56-1.06H7.72a3.5 3.5 0 1 1 5.96 2.47Z" fill="currentColor"/></svg>',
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
    @endphp

    <div class="admin-dashboard">
    <div class="admin-dashboard__stats stats-grid">
        @foreach ($stats as $label => $value)
            @php
                $meta = $dashboardStatMeta[$label] ?? [
                    'label' => str_replace('_', ' ', $label),
                    'tone' => 'violet',
                    'accent' => '#7C3AED',
                    'icon' => 'users',
                ];
            @endphp
            <div class="admin-card admin-dashboard__stat-card">
                <div class="admin-dashboard__stat-icon admin-dashboard__stat-icon--{{ $meta['tone'] }}">
                    {!! $dashboardIcon($meta['icon']) !!}
                </div>
                <div class="admin-dashboard__stat-copy">
                    <p class="admin-dashboard__stat-label">{{ $meta['label'] }}</p>
                    <p class="admin-dashboard__stat-value">{{ $value }}</p>
                    <span class="admin-dashboard__stat-accent" style="--stat-accent: {{ $meta['accent'] }};"></span>
                </div>
            </div>
        @endforeach
    </div>

    <div class="admin-dashboard__content-grid dashboard-grid">
        <div class="admin-dashboard__left-column">
        <section class="admin-card admin-dashboard__feature-card section-card">
            <div class="admin-dashboard__section-head">
                <div class="admin-dashboard__section-copy">
                    <p class="admin-dashboard__card-title">Delivery Focus</p>
                    <p class="admin-dashboard__card-copy">The platform is tuned for mobile-first student usage, premium upgrades, and intelligent revision loops.</p>
                </div>
                <span class="admin-live-pill">Live</span>
            </div>
            <div class="admin-dashboard__insight-grid delivery-focus-grid">
                <div class="admin-dashboard__inner-card">
                    <p class="admin-dashboard__inner-label">AI Control</p>
                    <p class="admin-dashboard__inner-title">Low-cost mentor strategy</p>
                    <p class="admin-dashboard__inner-copy">Rule-driven recommendation, readiness and revision logic keeps token spend focused on high-value explanations only.</p>
                    <span class="admin-dashboard__inner-icon">{!! $dashboardIcon('trend') !!}</span>
                </div>
                <div class="admin-dashboard__inner-card">
                    <p class="admin-dashboard__inner-label">Growth Engine</p>
                    <p class="admin-dashboard__inner-title">Referral + poster reward loop</p>
                    <p class="admin-dashboard__inner-copy">Signup rewards grant 2 AI coins, while premium conversion grants 15 extra days on half yearly plans and 30 extra days on yearly plans to the referrer.</p>
                    <span class="admin-dashboard__inner-icon">{!! $dashboardIcon('gift') !!}</span>
                </div>
            </div>
        </section>

        <section class="admin-card admin-dashboard__community-card section-card">
            <div class="admin-dashboard__section-head">
                <div class="admin-dashboard__section-copy">
                    <p class="admin-dashboard__card-title">Community Moderation</p>
                    <p class="admin-dashboard__card-copy">Manage pinned announcements, premium learner doubts, comment cleanup, and user blocking from one focused workspace.</p>
                </div>
                <a href="{{ route('admin.community.index') }}" class="admin-dashboard__community-cta">Open Community Desk</a>
            </div>
            <div class="admin-dashboard__insight-grid community-grid">
                <div class="admin-dashboard__inner-card admin-dashboard__community-inner">
                    <span class="admin-dashboard__community-icon">{!! $dashboardIcon('megaphone') !!}</span>
                    <p class="admin-dashboard__inner-label">Pinned Admin Card</p>
                    <p class="admin-dashboard__inner-title">{{ $community_snapshot['pinned_admin']?->title ?? 'No admin card pinned yet' }}</p>
                    <p class="admin-dashboard__inner-copy">{{ $community_snapshot['pinned_admin']?->user?->name ?? 'Use the community desk to feature an announcement.' }}</p>
                </div>
                <div class="admin-dashboard__inner-card admin-dashboard__community-inner">
                    <span class="admin-dashboard__community-icon">{!! $dashboardIcon('question') !!}</span>
                    <p class="admin-dashboard__inner-label">Pinned Student Doubt</p>
                    <p class="admin-dashboard__inner-title">{{ $community_snapshot['pinned_doubt']?->title ?? 'No learner doubt pinned yet' }}</p>
                    <p class="admin-dashboard__inner-copy">{{ $community_snapshot['pinned_doubt']?->user?->name ?? 'Highlight a community question once moderation starts.' }}</p>
                </div>
            </div>
        </section>

        <section class="admin-card admin-dashboard__community-card section-card">
            <div class="admin-dashboard__section-head">
                <div class="admin-dashboard__section-copy">
                    <p class="admin-dashboard__card-title">Full Backup & Restore</p>
                    <p class="admin-dashboard__card-copy">One centralized system snapshot for main admin, partner, jobs, students, payments, settings, alerts, and analytics.</p>
                </div>
                <a href="{{ $backup_snapshot['route'] }}" class="admin-dashboard__community-cta">Open Backup Center</a>
            </div>
            <div class="admin-dashboard__insight-grid community-grid">
                <div class="admin-dashboard__inner-card admin-dashboard__community-inner">
                    <span class="admin-dashboard__community-icon">{!! $dashboardIcon('clipboard') !!}</span>
                    <p class="admin-dashboard__inner-label">Latest Package</p>
                    <p class="admin-dashboard__inner-title">{{ $backup_snapshot['latest_package_label'] }}</p>
                    <p class="admin-dashboard__inner-copy">{{ $backup_snapshot['latest_package_at'] }} · {{ $backup_snapshot['package_count'] }} package(s) tracked locally.</p>
                </div>
                <div class="admin-dashboard__inner-card admin-dashboard__community-inner">
                    <span class="admin-dashboard__community-icon">{!! $dashboardIcon('share') !!}</span>
                    <p class="admin-dashboard__inner-label">System Readiness</p>
                    <p class="admin-dashboard__inner-title">{{ $backup_snapshot['database_backup_status'] }}</p>
                    <p class="admin-dashboard__inner-copy">Storage used {{ $backup_snapshot['storage_used_label'] }} · Next schedule {{ $backup_snapshot['next_scheduled_backup'] }} · {{ $backup_snapshot['restore_access'] }}</p>
                </div>
            </div>
        </section>
        </div>

        <div class="admin-dashboard__right-column">
        <section class="admin-card admin-dashboard__students-card section-card">
            <div class="admin-dashboard__section-head admin-dashboard__section-head--compact">
                <div class="admin-dashboard__section-copy">
                    <p class="admin-dashboard__card-title">Recent Students</p>
                    <p class="admin-dashboard__card-copy">Latest learner signups and current plan states.</p>
                </div>
            </div>
            @if ($recent_students->isEmpty())
                <div class="admin-dashboard__empty-state">
                    <p class="admin-dashboard__empty-title">No student accounts yet</p>
                    <p class="admin-dashboard__empty-copy">As soon as onboarding starts, this area will surface the latest learner signups and their plan state.</p>
                </div>
            @else
                <div class="admin-dashboard__student-list recent-list">
                    @foreach ($recent_students as $student)
                        @php
                            $plan = strtolower((string) $student->plan_type);
                            $badgeClass = $plan === 'premium'
                                ? 'admin-dashboard__student-badge--premium'
                                : ($plan === 'trial'
                                    ? 'admin-dashboard__student-badge--trial'
                                    : 'admin-dashboard__student-badge--default');
                        @endphp
                        <div class="admin-dashboard__student-item">
                            <div class="admin-dashboard__student-row">
                                <div class="admin-dashboard__student-avatar">{{ $studentInitials($student->name) }}</div>
                                <div class="admin-dashboard__student-copy">
                                    <p class="admin-dashboard__student-name">{{ $student->name }}</p>
                                    <p class="admin-dashboard__student-email">{{ $student->email }}</p>
                                </div>
                                <span class="admin-dashboard__student-badge {{ $badgeClass }}">{{ $student->plan_type }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="admin-dashboard__students-footer">
                    <a href="{{ route('admin.students.index') }}" class="admin-dashboard__students-link">View all students</a>
                </div>
            @endif
        </section>

        <section class="admin-card admin-dashboard__health-card section-card">
            <div class="admin-dashboard__section-head admin-dashboard__section-head--compact">
                <div class="admin-dashboard__section-copy">
                    <p class="admin-dashboard__card-title">Community Health Signals</p>
                    <p class="admin-dashboard__card-copy">Fast moderation snapshot across posts and replies.</p>
                </div>
            </div>
            <div class="admin-dashboard__mini-stat-grid">
                <div class="admin-dashboard__mini-stat-card">
                    <div>
                        <p class="admin-dashboard__mini-stat-label">Posts</p>
                        <p class="admin-dashboard__mini-stat-value">{{ $stats['community_posts'] }}</p>
                    </div>
                    <span class="admin-dashboard__mini-stat-icon">{!! $dashboardIcon('message') !!}</span>
                </div>
                <div class="admin-dashboard__mini-stat-card">
                    <div>
                        <p class="admin-dashboard__mini-stat-label">Replies</p>
                        <p class="admin-dashboard__mini-stat-value">{{ $stats['community_replies'] }}</p>
                    </div>
                    <span class="admin-dashboard__mini-stat-icon">{!! $dashboardIcon('reply') !!}</span>
                </div>
            </div>
        </section>

        <section class="admin-card admin-dashboard__health-card section-card">
            <div class="admin-dashboard__section-head admin-dashboard__section-head--compact">
                <div class="admin-dashboard__section-copy">
                    <p class="admin-dashboard__card-title">Reported Questions</p>
                    <p class="admin-dashboard__card-copy">Student-reported issues from submitted solution review screens.</p>
                </div>
                <a href="{{ $reported_question_snapshot['route'] }}" class="admin-dashboard__community-cta">Open Inbox</a>
            </div>
            <div class="admin-dashboard__mini-stat-grid">
                <div class="admin-dashboard__mini-stat-card">
                    <div>
                        <p class="admin-dashboard__mini-stat-label">Open Questions</p>
                        <p class="admin-dashboard__mini-stat-value">{{ $reported_question_snapshot['open_questions'] }}</p>
                    </div>
                    <span class="admin-dashboard__mini-stat-icon">{!! $dashboardIcon('question') !!}</span>
                </div>
                <div class="admin-dashboard__mini-stat-card">
                    <div>
                        <p class="admin-dashboard__mini-stat-label">Open Reports</p>
                        <p class="admin-dashboard__mini-stat-value">{{ $reported_question_snapshot['open_reports'] }}</p>
                        <p class="mt-1 text-xs text-slate-400">{{ $reported_question_snapshot['reported_students'] }} students</p>
                    </div>
                    <span class="admin-dashboard__mini-stat-icon">{!! $dashboardIcon('clipboard') !!}</span>
                </div>
            </div>
        </section>

        <section class="admin-card admin-dashboard__health-card section-card">
            <div class="admin-dashboard__section-head admin-dashboard__section-head--compact">
                <div class="admin-dashboard__section-copy">
                    <p class="admin-dashboard__card-title">Ask Vini UI</p>
                    <p class="admin-dashboard__card-copy">One-click control for the Ask Vini buttons and modal entry points across student web and app UI.</p>
                </div>
                <span class="admin-live-pill {{ $vini_snapshot['enabled'] ? '' : 'bg-slate-500/20 text-slate-200' }}">
                    {{ $vini_snapshot['enabled'] ? 'Enabled' : 'Disabled' }}
                </span>
            </div>
            <div class="space-y-4">
                <div class="admin-dashboard__mini-stat-card">
                    <div>
                        <p class="admin-dashboard__mini-stat-label">Current State</p>
                        <p class="admin-dashboard__mini-stat-value">{{ $vini_snapshot['enabled'] ? 'Visible' : 'Hidden' }}</p>
                        <p class="mt-1 text-xs text-slate-400">Applies to the Ask Vini floating button, mentor Vini card, and chat modal access in student UI.</p>
                    </div>
                    <span class="admin-dashboard__mini-stat-icon">{!! $dashboardIcon('question') !!}</span>
                </div>
                <form method="POST" action="{{ $vini_snapshot['toggle_route'] }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="enabled" value="{{ $vini_snapshot['enabled'] ? 0 : 1 }}">
                    <button type="submit" class="{{ $vini_snapshot['enabled'] ? 'secondary-cta' : 'primary-cta' }}">
                        {{ $vini_snapshot['enabled'] ? 'Disable Ask Vini UI' : 'Enable Ask Vini UI' }}
                    </button>
                </form>
            </div>
        </section>
        </div>
    </div>
    </div>
</x-layouts.admin>
