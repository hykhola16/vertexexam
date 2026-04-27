<x-dynamic-component :component="'layouts.payment'" title="Manage Plan" heading="Upgrade & AI Coins">
    <section class="grid gap-6 xl:grid-cols-[0.82fr,1.18fr]">
        <div class="space-y-6">
            <div class="payment-shell-panel payment-shell-panel--accent rounded-[32px] p-6">
                <p class="payment-shell-kicker text-xs">Account Status</p>
                <h2 class="mt-3 text-2xl font-semibold text-white">{{ ucfirst($currentUser->plan_type) }} access</h2>
                <p class="payment-shell-copy mt-3 text-sm leading-7">
                    @if ($currentUser->premium_ends_at && $currentUser->premium_ends_at->isFuture())
                        Premium active till {{ $currentUser->premium_ends_at->toDateString() }}. Naya subscription current expiry ke baad extend ho jayega.
                    @else
                        Abhi aap free ya trial access par ho. Monthly, yearly, ya AI coin packs niche se manage kar sakte ho.
                    @endif
                </p>

                <div class="mt-6 grid gap-4 sm:grid-cols-2">
                    <div class="payment-shell-card rounded-[26px] p-4">
                        <p class="payment-shell-meta text-xs uppercase tracking-[0.2em]">Current Plan</p>
                        <p class="mt-2 text-lg font-semibold text-white">{{ ucfirst($currentUser->plan_type) }}</p>
                    </div>
                    <div class="payment-shell-card rounded-[26px] p-4">
                        <p class="payment-shell-meta text-xs uppercase tracking-[0.2em]">AI Coins</p>
                        <p class="mt-2 text-lg font-semibold text-white">{{ number_format($coinBalance) }}</p>
                    </div>
                </div>

                <div class="payment-shell-card mt-6 rounded-[28px] p-5 text-sm">
                    <p class="font-semibold text-white">Website checkout notes</p>
                    <p class="payment-shell-copy mt-3 leading-7">App se website par aane ke baad account automatically secure sign-in ke through open hota hai. Payment verification webhook aur direct order refresh dono se hoti hai.</p>
                    <p class="payment-shell-copy mt-3 leading-7">Agar payment ke baad browser close ho jaye, transaction history se status refresh ya retry kiya ja sakta hai.</p>
                </div>

                @unless ($cashfreeEnabled)
                    <div class="mt-6 rounded-[28px] border border-rose-400/25 bg-rose-500/10 p-5 text-sm text-rose-100">
                        Cashfree abhi fully configured nahi hai. Admin ko payment settings complete karni hongi.
                    </div>
                @endunless
            </div>

            <div class="payment-shell-panel rounded-[32px] p-6">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="payment-shell-kicker text-xs">Recent Transactions</p>
                        <h3 class="mt-2 text-xl font-semibold text-white">Latest activity</h3>
                    </div>
                    <a href="{{ route('billing.history') }}" class="secondary-cta">View History</a>
                </div>

                <div class="mt-5 space-y-3">
                    @forelse ($history as $item)
                        <div class="payment-shell-card rounded-[22px] px-4 py-3 text-sm text-slate-200">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <p class="font-medium text-white">{{ $item->pricingPlan?->name ?? $item->aiCoinPack?->name ?? 'Upgrade Purchase' }}</p>
                                    <p class="payment-shell-meta mt-1 text-xs uppercase tracking-[0.18em]">{{ ucfirst($item->type) }} | {{ strtoupper($item->status) }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="font-semibold text-white">Rs {{ number_format($item->amount, 2) }}</p>
                                    <p class="payment-shell-meta mt-1 text-xs">{{ optional($item->created_at)->format('d M Y, h:i A') }}</p>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="payment-shell-card rounded-[22px] border-dashed px-4 py-6 text-sm text-slate-300">
                            Abhi tak koi transaction nahi hai.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="grid gap-4 md:grid-cols-2">
                @foreach (['monthly' => $monthlyPlan, 'yearly' => $yearlyPlan] as $cycle => $plan)
                    @php
                        $isSelected = $selectedPlanId === (int) optional($plan)->id;
                        $isBest = $cycle === 'yearly';
                    @endphp
                    <article class="payment-shell-panel rounded-[32px] p-5 {{ $isSelected ? 'payment-shell-panel--accent' : '' }}">
                        @if ($plan)
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <p class="payment-shell-kicker text-xs">{{ ucfirst($cycle) }} Plan</p>
                                    <h3 class="mt-2 text-xl font-semibold text-white">{{ $plan->name }}</h3>
                                </div>
                                @if ($isBest)
                                    <span class="payment-shell-badge payment-shell-badge--success rounded-full px-3 py-1 text-[11px] uppercase tracking-[0.2em]">Best Value</span>
                                @endif
                            </div>

                            <div class="mt-5">
                                @if ($plan->discount_price)
                                    <p class="payment-shell-meta text-sm line-through">Rs {{ $plan->price }}</p>
                                @endif
                                <p class="text-3xl font-semibold text-white">Rs {{ $plan->discount_price ?? $plan->price }}</p>
                                <p class="payment-shell-meta mt-2 text-xs uppercase tracking-[0.2em]">{{ $plan->durationLabel() }}</p>
                            </div>

                            <div class="mt-5 flex flex-wrap gap-2">
                                @foreach (($plan->features ?? []) as $feature)
                                    <span class="payment-shell-card rounded-full px-3 py-1 text-xs text-slate-200">{{ $feature }}</span>
                                @endforeach
                            </div>

                            <form method="POST" action="{{ route('billing.cashfree.create') }}" class="mt-6">
                                @csrf
                                <input type="hidden" name="pricing_plan_id" value="{{ $plan->id }}">
                                <button class="primary-cta w-full justify-center" @disabled(! $cashfreeEnabled)>Continue With {{ ucfirst($cycle) }} Plan</button>
                            </form>
                        @else
                            <div class="payment-shell-card h-full rounded-[28px] border-dashed p-5">
                                <p class="payment-shell-kicker text-xs">{{ ucfirst($cycle) }} Plan</p>
                                <h3 class="mt-2 text-xl font-semibold text-white">Not configured</h3>
                                <p class="payment-shell-copy mt-3 text-sm leading-7">Admin ko is billing cycle ka premium plan create karna hoga.</p>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>

            <div class="payment-shell-panel payment-shell-panel--soft rounded-[32px] p-6">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <p class="payment-shell-kicker text-xs">AI Coins</p>
                        <h3 class="mt-2 text-2xl font-semibold text-white">Purchase coin packs</h3>
                    </div>
                    <span class="payment-shell-badge payment-shell-badge--info rounded-full px-3 py-1 text-[11px] uppercase tracking-[0.2em]">Instant Wallet Credit</span>
                </div>

                <div class="mt-5 grid gap-4 lg:grid-cols-3">
                    @forelse ($coinPacks as $pack)
                        @php
                            $isSelected = $selectedCoinPackId === $pack->id;
                        @endphp
                        <article class="payment-shell-panel rounded-[28px] p-5 {{ $isSelected ? 'payment-shell-panel--accent' : '' }}">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <p class="payment-shell-kicker text-xs">Coin Pack</p>
                                    <h4 class="mt-2 text-lg font-semibold text-white">{{ $pack->name }}</h4>
                                </div>
                                @if ($pack->is_featured)
                                    <span class="payment-shell-badge payment-shell-badge--accent rounded-full px-3 py-1 text-[11px] uppercase tracking-[0.2em]">Popular</span>
                                @endif
                            </div>

                            <p class="mt-4 text-3xl font-semibold text-white">{{ number_format($pack->totalCoins()) }}</p>
                            <p class="payment-shell-copy mt-1 text-sm">coins @if($pack->bonus_coins > 0)<span class="text-emerald-200">({{ $pack->coins }} + {{ $pack->bonus_coins }} bonus)</span>@endif</p>
                            <p class="mt-4 text-xl font-semibold text-white">Rs {{ number_format($pack->price) }}</p>
                            <p class="payment-shell-copy mt-3 text-sm leading-6">{{ $pack->description }}</p>

                            <div class="mt-4 flex flex-wrap gap-2">
                                @foreach (($pack->features ?? []) as $feature)
                                    <span class="payment-shell-card rounded-full px-3 py-1 text-xs text-slate-200">{{ $feature }}</span>
                                @endforeach
                            </div>

                            <form method="POST" action="{{ route('billing.cashfree.create') }}" class="mt-6">
                                @csrf
                                <input type="hidden" name="ai_coin_pack_id" value="{{ $pack->id }}">
                                <button class="primary-cta w-full justify-center" @disabled(! $cashfreeEnabled)>Continue With Coin Pack</button>
                            </form>
                        </article>
                    @empty
                        <div class="payment-shell-card rounded-[28px] border-dashed px-4 py-8 text-sm text-slate-300 lg:col-span-3">
                            Coin packs abhi configure nahi hue hain.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </section>
</x-dynamic-component>
