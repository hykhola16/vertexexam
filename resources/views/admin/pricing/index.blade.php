<x-layouts.admin title="Pricing" eyebrow="Monetization" heading="Pricing and plan packs" subheading="Configure exam-wise premium packs, combo plans, durations, and value communication from one place.">
    <div class="grid gap-6 xl:grid-cols-[0.85fr,1.15fr]">
        <section class="admin-card">
            <form method="POST" action="{{ route('admin.pricing.store') }}" class="space-y-4">
                @csrf
                <div class="space-y-2">
                    <label class="block text-sm font-semibold text-white">Exam Selection</label>
                    <p class="text-xs text-slate-300">Yeh plan kis exam ke liye hai select karo. Agar sab exams ya combo plan ke liye pack banana hai to `Combo or Global` chhodo.</p>
                    <select class="admin-input" name="exam_id">
                        <option value="">Combo or Global</option>
                        @foreach ($exams as $exam)
                            <option value="{{ $exam->id }}" @selected((string) old('exam_id') === (string) $exam->id)>{{ $exam->name }}@if (! $exam->is_active) (Inactive) @endif</option>
                        @endforeach
                    </select>
                </div>

                <div class="space-y-2">
                    <label class="block text-sm font-semibold text-white">Plan Name</label>
                    <p class="text-xs text-slate-300">Student ko jo visible title dikhana hai woh yahan likho. Example: `Premium 90 Day Pack`.</p>
                    <input class="admin-input" name="name" placeholder="Premium 90 Day Pack" required>
                </div>

                <div class="space-y-2">
                    <label class="block text-sm font-semibold text-white">Plan Slug</label>
                    <p class="text-xs text-slate-300">System-friendly unique ID. Sirf small letters, numbers aur hyphen use karo. Example: `premium-90-day-pack`.</p>
                    <input class="admin-input" name="slug" placeholder="premium-90-day-pack" required>
                </div>

                <div class="space-y-2">
                    <label class="block text-sm font-semibold text-white">Plan Type</label>
                    <p class="text-xs text-slate-300">`Premium` paid pack ke liye, `Trial` limited preview ke liye, aur `Free` zero-cost access ke liye use hota hai.</p>
                    <select class="admin-input" name="plan_type">
                        <option value="premium">Premium</option>
                        <option value="trial">Trial</option>
                        <option value="free">Free</option>
                    </select>
                </div>

                <div class="space-y-2">
                    <label class="block text-sm font-semibold text-white">Billing Cycle</label>
                    <p class="text-xs text-slate-300">`Monthly` 30-day plan ke liye, `Yearly` 365-day plan ke liye, aur `Custom` kisi bhi manual duration pack ke liye use karo.</p>
                    <select class="admin-input" name="billing_cycle">
                        <option value="monthly">Monthly</option>
                        <option value="yearly">Yearly</option>
                        <option value="custom">Custom</option>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-white">Original Price</label>
                        <p class="text-xs text-slate-300">Plan ka full MRP ya standard price. Example: `1999`.</p>
                        <input class="admin-input" name="price" placeholder="1999" required>
                    </div>

                    <div class="space-y-2">
                        <label class="block text-sm font-semibold text-white">Discount Price</label>
                        <p class="text-xs text-slate-300">Offer price ho to yahan likho. Blank chhoda to original price hi show/use hoga.</p>
                        <input class="admin-input" name="discount_price" placeholder="1499">
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="block text-sm font-semibold text-white">Duration In Days</label>
                    <p class="text-xs text-slate-300">`Monthly` select karoge to 30 days aur `Yearly` par 365 days auto-save honge. `Custom` ke liye yahan actual duration likho.</p>
                    <input class="admin-input" name="duration_days" placeholder="90">
                </div>

                <div class="space-y-2">
                    <label class="block text-sm font-semibold text-white">Feature List</label>
                    <p class="text-xs text-slate-300">Har line mein ek feature likho. Yeh plan card par bullet/chip format mein dikhaya ja sakta hai.</p>
                    <textarea class="admin-input min-h-28" name="features" placeholder="One feature per line"></textarea>
                </div>

                <button class="primary-cta w-full justify-center">Save Plan</button>
            </form>
        </section>

        <section class="admin-card">
            @if ($plans->isEmpty())
                <div class="rounded-[24px] border border-dashed border-white/10 bg-white/5 px-6 py-10 text-center">
                    <p class="text-sm font-semibold text-white">No pricing packs created yet</p>
                    <p class="mt-2 text-sm text-slate-300">Create your first exam-wise or combo plan here. This section will become the main monetization control center.</p>
                </div>
            @else
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($plans as $plan)
                        <div class="rounded-[28px] border border-white/8 bg-white/5 p-4">
                            <p class="text-sm font-semibold text-white">{{ $plan->name }}</p>
                            <p class="mt-1 text-xs text-slate-400">{{ $plan->resolved_exam_name ?? 'Combo / Global' }}</p>
                            <p class="mt-4 text-3xl font-semibold text-white">Rs {{ $plan->discount_price ?? $plan->price }}</p>
                            <p class="mt-1 text-sm text-slate-300">{{ $plan->durationLabel() }}</p>
                            <p class="mt-1 text-xs uppercase tracking-[0.2em] text-slate-400">{{ $plan->billingCycleLabel() }}</p>
                            <div class="mt-4 flex flex-wrap gap-2">
                                @foreach ($plan->features ?? [] as $feature)
                                    <span class="rounded-full bg-slate-900 px-3 py-1 text-xs text-slate-200">{{ $feature }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-layouts.admin>
