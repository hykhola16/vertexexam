<x-layouts.admin title="Engine Settings" eyebrow="Logic" heading="Plan and engine settings" subheading="Tune access caps, hard-only trial rules, AI visibility and exam-prep recommendation behavior.">
    <div class="grid gap-6 lg:grid-cols-2">
        @foreach ($planRules as $rule)
            <section class="admin-card">
                <div class="mb-4 flex items-center justify-between">
                    <p class="text-lg font-semibold text-white">{{ ucfirst($rule->plan_type) }} Rule</p>
                    <span class="rounded-full bg-white/6 px-3 py-1 text-[10px] uppercase tracking-[0.2em] text-slate-200">{{ $rule->plan_type }}</span>
                </div>
                <form method="POST" action="{{ route('admin.settings.rules.update', $rule) }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-cols-2 gap-3">
                        <input class="admin-input" type="number" name="daily_mock_limit" value="{{ $rule->daily_mock_limit }}">
                        <input class="admin-input" type="number" name="weekly_mock_limit" value="{{ $rule->weekly_mock_limit }}">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <input class="admin-input" type="number" name="daily_random_practice_limit" value="{{ $rule->daily_random_practice_limit }}">
                        <input class="admin-input" type="number" name="daily_subject_practice_limit" value="{{ $rule->daily_subject_practice_limit }}">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3 text-sm text-slate-200">
                            <input type="checkbox" name="hard_only" value="1" @checked($rule->hard_only)> Hard Only
                        </label>
                        <label class="rounded-2xl border border-white/8 bg-white/5 px-4 py-3 text-sm text-slate-200">
                            <input type="checkbox" name="ai_enabled" value="1" @checked($rule->ai_enabled)> AI Enabled
                        </label>
                    </div>
                    <button class="primary-cta w-full justify-center">Update Rule</button>
                </form>
            </section>
        @endforeach
    </div>
</x-layouts.admin>
