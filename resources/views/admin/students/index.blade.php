<x-layouts.admin title="Students" eyebrow="Users" heading="Student management" subheading="Review learner identity, plan state, wallet balance, AI usage, activity, and support actions from one structured admin workspace.">
    <div class="space-y-6">
        <section class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.24em] text-slate-400">Total Students</p>
                <p class="mt-3 text-3xl font-semibold text-white">{{ number_format($students->total()) }}</p>
                <p class="mt-2 text-sm text-slate-300">Search, filter, and open a full support profile for any learner.</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.24em] text-slate-400">Current Segment</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ $segments[$filters['segment']] ?? 'All students' }}</p>
                <p class="mt-2 text-sm text-slate-300">Preset segments help isolate premium, expiring, inactive, and high-usage cohorts.</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.24em] text-slate-400">Platform Filter</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ $filters['platform'] !== '' ? ucfirst($filters['platform']) : 'All platforms' }}</p>
                <p class="mt-2 text-sm text-slate-300">Android and website footprints are derived from actual purchase and session signals.</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.24em] text-slate-400">Plan Filter</p>
                <p class="mt-3 text-2xl font-semibold text-white">{{ $filters['plan_type'] !== '' ? ucfirst($filters['plan_type']) : 'All plans' }}</p>
                <p class="mt-2 text-sm text-slate-300">Open a learner to grant premium, change exam target, add coins, or leave support notes.</p>
            </div>
        </section>

        <section class="admin-card">
            <form method="GET" action="{{ route('admin.students.index') }}" class="grid gap-4 lg:grid-cols-6">
                <label class="admin-filter-field lg:col-span-2">
                    <span>Search</span>
                    <input class="admin-input" type="text" name="q" value="{{ $filters['q'] }}" placeholder="Name, mobile, email, referral, transaction ID">
                </label>
                <label class="admin-filter-field">
                    <span>Plan</span>
                    <select class="admin-input" name="plan_type">
                        <option value="">All plans</option>
                        @foreach (['trial', 'free', 'premium'] as $planType)
                            <option value="{{ $planType }}" @selected($filters['plan_type'] === $planType)>{{ ucfirst($planType) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Status</span>
                    <select class="admin-input" name="status">
                        <option value="">All statuses</option>
                        @foreach (['active', 'blocked'] as $status)
                            <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Platform</span>
                    <select class="admin-input" name="platform">
                        <option value="">All platforms</option>
                        <option value="android" @selected($filters['platform'] === 'android')>Android</option>
                        <option value="website" @selected($filters['platform'] === 'website')>Website</option>
                    </select>
                </label>
                <label class="admin-filter-field">
                    <span>Segment</span>
                    <select class="admin-input" name="segment">
                        <option value="">All segments</option>
                        @foreach ($segments as $value => $label)
                            <option value="{{ $value }}" @selected($filters['segment'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="flex items-end gap-3 lg:col-span-6">
                    <button type="submit" class="primary-cta">Apply Filters</button>
                    <a href="{{ route('admin.students.index') }}" class="secondary-cta">Reset</a>
                </div>
            </form>
        </section>

        <section class="admin-card overflow-hidden">
            @if ($students->isEmpty())
                <div class="rounded-[24px] border border-dashed border-white/10 bg-white/5 px-6 py-10 text-center">
                    <p class="text-sm font-semibold text-white">No students matched this filter</p>
                    <p class="mt-2 text-sm text-slate-300">Try clearing one or more filters to restore the full learner list.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-[1600px] admin-table w-full">
                        <thead>
                            <tr>
                                <th>Student ID</th>
                                <th>Full Name</th>
                                <th>Mobile</th>
                                <th>Email</th>
                                <th>Exam Target</th>
                                <th>Current Plan</th>
                                <th>Plan Expiry</th>
                                <th>AI Coins</th>
                                <th>Plan Status</th>
                                <th>Last Active</th>
                                <th>Registered</th>
                                <th>Devices</th>
                                <th>Platform</th>
                                <th>Account</th>
                                <th>Referral Code</th>
                                <th>Mocks</th>
                                <th>AI Usage</th>
                                <th>Streak</th>
                                <th>Login</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($students as $student)
                                <tr class="border-t border-white/6 align-top">
                                    <td class="font-mono text-xs text-slate-300">#{{ $student->id }}</td>
                                    <td>
                                        <p class="font-medium text-white">{{ $student->name }}</p>
                                        <p class="mt-1 text-xs text-slate-400">{{ ucfirst($student->preferred_language ?? 'english') }}</p>
                                    </td>
                                    <td>{{ $student->phone ?: 'Not set' }}</td>
                                    <td>{{ $student->email }}</td>
                                    <td>{{ $student->resolved_exam_name ?? 'Not set' }}</td>
                                    <td><span class="rounded-full bg-white/6 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-100">{{ $student->plan_type }}</span></td>
                                    <td>{{ $student->plan_expiry_label }}</td>
                                    <td>{{ number_format((int) ($student->ai_coin_balance ?? 0)) }}</td>
                                    <td>{{ strtoupper($student->plan_type) }}</td>
                                    <td>{{ optional($student->last_seen_at)->diffForHumans() ?? 'Never seen' }}</td>
                                    <td>{{ optional($student->created_at)->toDateString() }}</td>
                                    <td>{{ (int) ($student->device_count ?? 0) }}</td>
                                    <td>{{ $student->platforms_label }}</td>
                                    <td>{{ ucfirst($student->status) }}</td>
                                    <td class="font-mono text-xs text-slate-300">{{ $student->referral_code ?: 'NA' }}</td>
                                    <td>{{ (int) ($student->submitted_mock_count ?? 0) }}</td>
                                    <td>
                                        <p>{{ (int) ($student->ai_usage_count ?? 0) }} asks</p>
                                        <p class="mt-1 text-xs text-slate-400">{{ (int) ($student->ai_usage_credits ?? 0) }} coins</p>
                                    </td>
                                    <td>{{ (int) $student->daily_active_streak }} days</td>
                                    <td>{{ $student->login_method_label }}</td>
                                    <td>
                                        <div class="flex flex-wrap gap-2">
                                            <a class="secondary-cta" href="{{ route('admin.students.show', $student) }}">Open</a>
                                            <a class="secondary-cta" href="{{ route('admin.students.show', $student) }}#subscription">Payments</a>
                                            <a class="secondary-cta" href="{{ route('admin.students.show', $student) }}#coins">AI Usage</a>
                                            <a class="secondary-cta" href="{{ route('admin.students.show', $student) }}#security">Devices</a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">{{ $students->links() }}</div>
            @endif
        </section>
    </div>
</x-layouts.admin>
