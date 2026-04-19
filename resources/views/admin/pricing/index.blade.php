<x-layouts.admin title="Pricing" eyebrow="Monetization" heading="Pricing and plan packs" subheading="Configure exam-wise premium packs, combo plans, durations, and value communication from one place.">
    <div class="grid gap-6 xl:grid-cols-[0.85fr,1.15fr]">
        <section class="admin-card">
            <form method="POST" action="{{ route('admin.pricing.store') }}" class="space-y-4">
                @csrf
                <select class="admin-input" name="exam_id">
                    <option value="">Combo or Global</option>
                    @foreach ($exams as $exam)
                        <option value="{{ $exam->id }}">{{ $exam->name }}</option>
                    @endforeach
                </select>
                <input class="admin-input" name="name" placeholder="Premium 90 Day Pack" required>
                <input class="admin-input" name="slug" placeholder="premium-90-day-pack" required>
                <select class="admin-input" name="plan_type">
                    <option value="premium">Premium</option>
                    <option value="trial">Trial</option>
                    <option value="free">Free</option>
                </select>
                <div class="grid grid-cols-2 gap-3">
                    <input class="admin-input" name="price" placeholder="1999" required>
                    <input class="admin-input" name="discount_price" placeholder="1499">
                </div>
                <input class="admin-input" name="duration_days" placeholder="90" required>
                <textarea class="admin-input min-h-28" name="features" placeholder="One feature per line"></textarea>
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
                            <p class="mt-1 text-xs text-slate-400">{{ $plan->exam?->name ?? 'Combo / Global' }}</p>
                            <p class="mt-4 text-3xl font-semibold text-white">Rs {{ $plan->discount_price ?? $plan->price }}</p>
                            <p class="mt-1 text-sm text-slate-300">{{ $plan->duration_days }} days</p>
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
