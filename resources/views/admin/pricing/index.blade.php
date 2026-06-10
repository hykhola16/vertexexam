<x-layouts.admin title="Pricing" eyebrow="Monetization" heading="Pricing and plan packs" subheading="Public billing now reads only the final Half Yearly and Yearly premium plans. Legacy monthly, 3-month, and AI coin purchases stay in history but are no longer part of the active checkout flow.">
    @php
        $isEditing = $editingPlan !== null;
        $formAction = $isEditing ? route('admin.pricing.update', $editingPlan) : route('admin.pricing.store');
        $featureText = old('features', $isEditing ? implode("\n", $editingPlan->features ?? []) : '');
    @endphp

    <div class="space-y-6">
        <section class="admin-card">
            <div class="grid gap-4 md:grid-cols-2">
                @foreach ($featuredPlans as $plan)
                    <article class="rounded-[28px] border border-white/8 bg-white/5 p-5">
                        <p class="text-xs uppercase tracking-[0.24em] text-violet-300">Active Public Plan</p>
                        <h2 class="mt-3 text-2xl font-semibold text-white">{{ $plan->name }}</h2>
                        <div class="mt-4 flex items-end gap-3">
                            <p class="text-3xl font-semibold text-white">Rs {{ number_format((int) ($plan->discount_price ?? $plan->price)) }}</p>
                            <p class="pb-1 text-sm text-slate-400 line-through">Rs {{ number_format((int) $plan->price) }}</p>
                        </div>
                        <p class="mt-2 text-sm text-slate-300">{{ $plan->durationLabel() }} - {{ $plan->billingCycleLabel() }}</p>
                        <div class="mt-4 flex flex-wrap gap-2">
                            @foreach ($plan->features ?? [] as $feature)
                                <span class="rounded-full bg-slate-900 px-3 py-1 text-xs text-slate-200">{{ $feature }}</span>
                            @endforeach
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="mt-5 rounded-[24px] border border-amber-400/20 bg-amber-500/10 px-5 py-4 text-sm text-amber-100">
                Referral pricing is applied by billing logic on top of these two plans only. Admin can keep legacy plans for history, but public checkout and student payload no longer read monthly or 3-month packs.
            </div>
        </section>

        @if ($legacyPlans->isNotEmpty())
            <section class="admin-card">
                <div class="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                    <div>
                        <p class="text-xs uppercase tracking-[0.24em] text-slate-400">Legacy Catalog</p>
                        <h2 class="mt-2 text-2xl font-semibold text-white">Deprecated website plans</h2>
                        <p class="mt-2 text-sm text-slate-300">These plans are preserved for historical orders and reports, but should stay inactive for public purchase.</p>
                    </div>
                </div>

                <div class="mt-5 grid gap-4 md:grid-cols-2">
                    @foreach ($legacyPlans as $plan)
                        <article class="rounded-[24px] border border-white/8 bg-slate-950/40 p-4">
                            <p class="text-lg font-semibold text-white">{{ $plan->name }}</p>
                            <p class="mt-1 text-sm text-slate-400">{{ $plan->slug }}</p>
                            <p class="mt-3 text-sm text-slate-300">
                                Status:
                                <span class="font-semibold {{ $plan->is_active ? 'text-emerald-300' : 'text-amber-200' }}">
                                    {{ $plan->is_active ? 'Active' : 'Inactive / Deprecated' }}
                                </span>
                            </p>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="grid gap-6 xl:grid-cols-[0.85fr,1.15fr]">
            <section class="admin-card">
                <div class="mb-5 flex items-start justify-between gap-4">
                    <div>
                        <p class="text-xs uppercase tracking-[0.24em] text-slate-400">{{ $isEditing ? 'Edit Plan' : 'Create Plan' }}</p>
                        <h2 class="mt-2 text-2xl font-semibold text-white">{{ $isEditing ? 'Update pricing plan' : 'Add new pricing plan' }}</h2>
                        <p class="mt-2 text-sm text-slate-300">
                            {{ $isEditing ? 'Slug, duration, pricing, status, aur features ko yahin se update karo.' : 'Website/app catalog me koi bhi plan add karne ke liye ye form use karo.' }}
                        </p>
                    </div>
                    @if ($isEditing)
                        <a href="{{ route('admin.pricing.index') }}" class="secondary-cta">Cancel Edit</a>
                    @endif
                </div>

                <form method="POST" action="{{ $formAction }}" class="space-y-4">
                    @csrf
                    @if ($isEditing)
                        @method('PUT')
                    @endif

                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-white">Exam Selection</label>
                        <p class="text-xs text-slate-300">Agar combo/global premium plan banana hai to exam blank chhodo. Public checkout sirf locked featured slugs ko read karega.</p>
                        <select class="admin-input" name="exam_id">
                            <option value="">Combo or Global</option>
                            @foreach ($exams as $exam)
                                <option value="{{ $exam->id }}" @selected((string) old('exam_id', $editingPlan?->exam_id) === (string) $exam->id)>{{ $exam->name }}@if (! $exam->is_active) (Inactive) @endif</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-white">Plan Name</label>
                        <p class="text-xs text-slate-300">Example: `Half Yearly Plan` ya `Yearly Plan`.</p>
                        <input class="admin-input" name="name" placeholder="Half Yearly Plan" value="{{ old('name', $editingPlan?->name) }}" required>
                    </div>

                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-white">Plan Slug</label>
                        <p class="text-xs text-slate-300">Final public slugs: `premium-half-yearly-pack` and `premium-1-year-pack`.</p>
                        <input class="admin-input" name="slug" placeholder="premium-half-yearly-pack" value="{{ old('slug', $editingPlan?->slug) }}" required>
                    </div>

                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-white">Plan Type</label>
                        <select class="admin-input" name="plan_type">
                            @foreach (['premium' => 'Premium', 'trial' => 'Trial', 'free' => 'Free'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('plan_type', $editingPlan?->plan_type ?? 'premium') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-white">Billing Cycle</label>
                        <p class="text-xs text-slate-300">Half yearly plan ko `Custom` + 180 days ke saath save karo. Yearly plan ke liye `Yearly` use karo.</p>
                        <select class="admin-input" name="billing_cycle">
                            @foreach (['custom' => 'Custom', 'yearly' => 'Yearly', 'monthly' => 'Monthly'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('billing_cycle', $editingPlan?->billing_cycle ?? 'custom') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-2">
                            <label class="block text-sm font-semibold text-white">Original Price</label>
                            <input class="admin-input" name="price" placeholder="899" value="{{ old('price', $editingPlan?->price) }}" required>
                        </div>

                        <div class="space-y-2">
                            <label class="block text-sm font-semibold text-white">Discount Price</label>
                            <input class="admin-input" name="discount_price" placeholder="699" value="{{ old('discount_price', $editingPlan?->discount_price) }}">
                        </div>
                    </div>

                    <div class="grid gap-3 md:grid-cols-[1fr_auto] md:items-end">
                        <div class="space-y-2">
                            <label class="block text-sm font-semibold text-white">Duration In Days</label>
                            <p class="text-xs text-slate-300">Half yearly ke liye `180`, yearly ke liye blank chhod sakte ho.</p>
                            <input class="admin-input" name="duration_days" placeholder="180" value="{{ old('duration_days', $editingPlan?->duration_days) }}">
                        </div>

                        <label class="inline-flex min-h-[46px] items-center gap-3 rounded-[18px] border border-white/10 bg-white/5 px-4 py-3 text-sm font-semibold text-white">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editingPlan?->is_active ?? true))>
                            <span>Active in catalog</span>
                        </label>
                    </div>

                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-white">Feature List</label>
                        <textarea class="admin-input min-h-28" name="features" placeholder="One feature per line">{{ $featureText }}</textarea>
                    </div>

                    <button class="primary-cta w-full justify-center">{{ $isEditing ? 'Update Plan' : 'Save Plan' }}</button>
                </form>
            </section>

            <section class="admin-card">
                <div class="mb-5">
                    <p class="text-xs uppercase tracking-[0.24em] text-slate-400">Manage Plans</p>
                    <h2 class="mt-2 text-2xl font-semibold text-white">Add, edit, or delete plans</h2>
                    <p class="mt-2 text-sm text-slate-300">Delete sirf un plans par allowed hoga jinke saath payment/subscription history attached nahi hai.</p>
                </div>

                @if ($plans->isEmpty())
                    <div class="rounded-[24px] border border-dashed border-white/10 bg-white/5 px-6 py-10 text-center">
                        <p class="text-sm font-semibold text-white">No pricing packs created yet</p>
                        <p class="mt-2 text-sm text-slate-300">Create your first premium plan here. Public billing will still stay locked to the final featured slugs.</p>
                    </div>
                @else
                    <div class="grid gap-4 md:grid-cols-2">
                        @foreach ($plans as $plan)
                            <div class="rounded-[28px] border border-white/8 bg-white/5 p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="text-sm font-semibold text-white">{{ $plan->name }}</p>
                                        <p class="mt-1 text-xs text-slate-400">{{ $plan->resolved_exam_name ?? 'Combo / Global' }}</p>
                                    </div>
                                    <span class="rounded-full px-3 py-1 text-[11px] font-semibold {{ $plan->is_active ? 'bg-emerald-500/15 text-emerald-200' : 'bg-amber-500/15 text-amber-200' }}">
                                        {{ $plan->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </div>

                                <p class="mt-4 text-3xl font-semibold text-white">Rs {{ $plan->discount_price ?? $plan->price }}</p>
                                <p class="mt-1 text-sm text-slate-300">{{ $plan->durationLabel() }}</p>
                                <p class="mt-1 text-xs uppercase tracking-[0.2em] text-slate-400">{{ $plan->billingCycleLabel() }}</p>
                                <p class="mt-2 break-all text-xs text-slate-400">{{ $plan->slug }}</p>

                                <div class="mt-4 flex flex-wrap gap-2">
                                    @foreach ($plan->features ?? [] as $feature)
                                        <span class="rounded-full bg-slate-900 px-3 py-1 text-xs text-slate-200">{{ $feature }}</span>
                                    @endforeach
                                </div>

                                <div class="mt-5 flex flex-wrap gap-3">
                                    <a href="{{ route('admin.pricing.index', ['edit' => $plan->id]) }}" class="secondary-cta">Edit</a>
                                    <form method="POST" action="{{ route('admin.pricing.destroy', $plan) }}" onsubmit="return confirm('Delete this pricing plan?');">
                                        @csrf
                                        @method('DELETE')
                                        <button class="secondary-cta" type="submit" @disabled($plan->has_history)>Delete</button>
                                    </form>
                                </div>

                                @if ($plan->has_history)
                                    <p class="mt-3 text-xs text-amber-200">Delete disabled: linked order/subscription history exists.</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-layouts.admin>
