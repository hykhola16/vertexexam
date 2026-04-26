<x-dynamic-component :component="'layouts.payment'" title="Upgrade Plans" heading="Premium Website Checkout">
    <section class="grid gap-6 xl:grid-cols-[0.75fr,1.25fr]">
        <div class="rounded-[32px] border border-white/8 bg-slate-950/60 p-6">
            <p class="text-xs uppercase tracking-[0.28em] text-orange-300/70">Your Access</p>
            <h2 class="mt-3 text-2xl font-semibold text-white">{{ ucfirst($currentUser->plan_type) }} plan</h2>
            <p class="mt-3 text-sm leading-7 text-slate-300">
                @if ($currentUser->premium_ends_at && $currentUser->premium_ends_at->isFuture())
                    Premium active till {{ $currentUser->premium_ends_at->toDateString() }}. Naya pack buy karoge to duration current expiry ke baad extend ho jayegi.
                @else
                    Trial ya free mode se premium unlock karne ke liye niche se plan choose karo.
                @endif
            </p>

            <div class="mt-6 rounded-[28px] border border-white/8 bg-white/5 p-5 text-sm text-slate-300">
                <p class="font-semibold text-white">Checkout notes</p>
                <p class="mt-3 leading-7">Payment Cashfree hosted page par complete hogi. Final activation return check aur webhook dono se verify hogi, isliye sirf browser redirect par trust nahi kiya ja raha.</p>
                <p class="mt-3 leading-7">Profile me valid phone number saved hona chahiye, warna order create nahi hoga.</p>
            </div>

            @unless ($cashfreeEnabled)
                <div class="mt-6 rounded-[28px] border border-rose-400/25 bg-rose-500/10 p-5 text-sm text-rose-100">
                    Cashfree abhi fully configured nahi hai. Admin ko `Cashfree App ID`, `Secret Key`, aur payment settings save karni hongi.
                </div>
            @endunless
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            @forelse ($plans as $plan)
                @php
                    $price = $plan->discount_price ?? $plan->price;
                    $isSelected = $selectedPlanId === $plan->id;
                @endphp
                <article class="rounded-[32px] border p-5 {{ $isSelected ? 'border-orange-400/50 bg-orange-500/10' : 'border-white/8 bg-slate-950/60' }}">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-xs uppercase tracking-[0.26em] text-orange-300/70">{{ $plan->exam?->name ?? 'Combo / Global' }}</p>
                            <h3 class="mt-2 text-xl font-semibold text-white">{{ $plan->name }}</h3>
                        </div>
                        <span class="rounded-full border border-white/10 bg-white/5 px-3 py-1 text-[11px] uppercase tracking-[0.2em] text-slate-200">{{ $plan->duration_days }} days</span>
                    </div>

                    <div class="mt-5">
                        @if ($plan->discount_price)
                            <p class="text-sm text-slate-400 line-through">Rs {{ $plan->price }}</p>
                        @endif
                        <p class="text-3xl font-semibold text-white">Rs {{ $price }}</p>
                    </div>

                    <div class="mt-5 flex flex-wrap gap-2">
                        @foreach (($plan->features ?? []) as $feature)
                            <span class="rounded-full border border-white/8 bg-white/5 px-3 py-1 text-xs text-slate-200">{{ $feature }}</span>
                        @endforeach
                    </div>

                    <form method="POST" action="{{ route('billing.cashfree.create') }}" class="mt-6">
                        @csrf
                        <input type="hidden" name="pricing_plan_id" value="{{ $plan->id }}">
                        <button class="primary-cta w-full justify-center" @disabled(! $cashfreeEnabled)>Buy With Cashfree</button>
                    </form>
                </article>
            @empty
                <div class="rounded-[32px] border border-dashed border-white/10 bg-slate-950/60 px-6 py-10 text-center text-slate-300 md:col-span-2">
                    Premium pricing plans abhi create nahi hue hain.
                </div>
            @endforelse
        </div>
    </section>
</x-dynamic-component>
