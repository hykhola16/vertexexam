<x-dynamic-component :component="'layouts.payment'" title="Premium Plans" heading="Premium Plans">
    @php
        $isPremium = $currentUser->plan_type === 'premium' && optional($currentUser->premium_ends_at)->isFuture();
        $planDisplay = $isPremium ? 'Premium access' : 'Free access';
        $planMeta = $isPremium
            ? 'Valid till '.optional($currentUser->premium_ends_at)->format('d M Y')
            : 'Upgrade anytime';
    @endphp

    <section class="billing-upgrade-shell">
        <div class="billing-upgrade-header">
            <div class="billing-upgrade-header__inner">
                <div class="billing-upgrade-header__group">
                    @if (data_get($platformBranding ?? [], 'website_logo_url'))
                        <span class="billing-upgrade-header__logo">
                            <img src="{{ data_get($platformBranding, 'website_logo_url') }}" alt="{{ data_get($platformBranding, 'website_name', 'Vertex Exam') }} logo" class="billing-upgrade-header__logo-image">
                        </span>
                    @else
                        <span class="billing-upgrade-header__logo billing-upgrade-header__logo--fallback">
                            {{ data_get($platformBranding ?? [], 'brand_initial', 'V') }}
                        </span>
                    @endif
                    <div class="billing-upgrade-header__copy">
                        <h1 class="billing-upgrade-header__title">Premium Plans</h1>
                        <p class="billing-upgrade-header__subtitle">Choose a longer premium plan. Premium users receive {{ $monthlyAiCredits }} AI coins every month.</p>
                    </div>
                </div>
                <a href="{{ route('billing.history') }}" class="billing-history-button">
                    <svg viewBox="0 0 20 20" aria-hidden="true" class="billing-history-button__icon">
                        <path d="M10 3.25a6.75 6.75 0 1 1-6.286 4.289" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"/>
                        <path d="M3.25 4v4h4" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"/>
                        <path d="M10 6.5v3.75l2.5 1.5" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"/>
                    </svg>
                    <span>History</span>
                </a>
            </div>
        </div>

        <div class="billing-status-card">
            <div class="billing-status-card__ornament" aria-hidden="true">
                <svg viewBox="0 0 80 80" class="billing-status-card__ornament-svg">
                    <path d="M40 12l19 7v15c0 13-8.9 24.8-19 29-10.1-4.2-19-16-19-29V19l19-7Z" fill="none" stroke="currentColor" stroke-width="4" stroke-linejoin="round"/>
                    <path d="M40 27l4.4 8.8 9.6 1.4-7 6.8 1.7 9.5L40 49l-8.7 4.5 1.7-9.5-7-6.8 9.6-1.4L40 27Z" fill="currentColor"/>
                </svg>
            </div>
            <div class="billing-status-card__content">
                <div>
                    <p class="billing-status-card__eyebrow">Current Access</p>
                    <h2 class="billing-status-card__title">{{ $planDisplay }}</h2>
                    <p class="billing-status-card__subtitle">{{ $planMeta }}</p>
                </div>
                <div class="billing-status-grid">
                    <div class="billing-status-mini">
                        <p class="billing-status-mini__label">Plan</p>
                        <p class="billing-status-mini__value">{{ $planDisplay }}</p>
                    </div>
                    <div class="billing-status-mini">
                        <p class="billing-status-mini__label">AI Coins</p>
                        <p class="billing-status-mini__value">{{ number_format($coinBalance) }}</p>
                    </div>
                    <div class="billing-status-mini">
                        <p class="billing-status-mini__label">Monthly AI Refill</p>
                        <p class="billing-status-mini__value">{{ $monthlyAiCredits }} coins</p>
                    </div>
                </div>
            </div>
        </div>

        @if (!empty($partnerPricingState['active']))
            <div class="billing-status-card">
                <div class="billing-status-card__content">
                    <div>
                        <p class="billing-status-card__eyebrow">{{ ($partnerPricingState['source'] ?? '') === 'partner_referral' ? 'Partner Attribution Active' : 'Referral Pricing Active' }}</p>
                        <h3 class="billing-status-card__title">
                            @if (($partnerPricingState['source'] ?? '') === 'partner_referral')
                                Referral code {{ $partnerPricingState['referral_code'] }}
                            @else
                                Student referral pricing applied
                            @endif
                        </h3>
                        <p class="billing-status-card__subtitle billing-status-card__subtitle--wide">
                            @if (($partnerPricingState['source'] ?? '') === 'partner_referral')
                                @if (!empty($partnerPricingState['expires_at']) && ($partnerPricingState['state'] ?? '') === 'trial_window')
                                    Eligibility window valid till {{ $partnerPricingState['expires_at'] }}.
                                @endif
                            @endif
                        </p>
                    </div>
                </div>
            </div>
        @endif

        @unless ($cashfreeEnabled)
            <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-[12px] font-semibold text-rose-700">
                Cashfree abhi fully configured nahi hai. Admin ko payment settings complete karni hongi.
            </div>
        @endunless

        @if (!empty($androidSafeMode))
            <div class="billing-status-card">
                <div class="billing-status-card__content">
                    <p class="billing-status-card__eyebrow">Android Notice</p>
                    <h3 class="billing-status-card__title">Website billing is view-only from Android</h3>
                    <p class="billing-status-card__subtitle billing-status-card__subtitle--wide">
                        Android app purchases use Google Play Billing. This page still shows your current access, monthly AI refill, and billing history.
                    </p>
                </div>
            </div>
        @else
            <div>
                <div class="billing-section-heading">
                    <h2 class="billing-section-heading__title">Premium Plans</h2>
                    <p class="billing-section-heading__subtitle">Unlock AI Mentor, mock analysis, smart practice, and {{ $monthlyAiCredits }} monthly AI coins.</p>
                </div>

                <div class="billing-plan-grid">
                    @foreach ($premiumPlanCards as $card)
                        @php
                            $isSelected = $selectedPlanId === (int) $card['id'];
                            $isRecommended = !empty($card['is_featured']);
                            $pricing = (array) ($card['pricing'] ?? []);
                            $displayAmount = number_format((float) ($pricing['display_amount'] ?? 0), 0);
                            $baseAmount = (float) ($pricing['base_amount'] ?? 0);
                            $featureLines = collect($card['feature_lines'] ?? [])
                                ->filter(fn ($feature) => filled($feature))
                                ->take(3)
                                ->values();
                        @endphp
                        <article class="billing-plan-card {{ $isRecommended || $isSelected ? 'is-featured' : '' }}">
                            <div class="billing-plan-card__top">
                                <div>
                                    <h3 class="billing-plan-card__title">{{ $card['title'] }}</h3>
                                    <div class="billing-plan-card__price-row">
                                        <span class="billing-plan-card__price"><span class="billing-plan-card__currency">&#8377;</span>{{ $displayAmount }}</span>
                                        <span class="billing-plan-card__period">{{ $card['period_label'] }}</span>
                                    </div>
                                    <p class="billing-plan-features__line" style="margin-top:8px;">{{ $card['duration_label'] }} • MRP &#8377;{{ number_format($baseAmount, 0) }}</p>
                                </div>
                                @if (!empty($card['badge']))
                                    <span class="billing-card-badge {{ $card['badge'] === 'Best Value' ? 'is-violet' : 'is-mint' }}">
                                        {{ $card['badge'] }}
                                    </span>
                                @endif
                            </div>

                            <div class="billing-plan-features">
                                @forelse ($featureLines as $featureLine)
                                    <p class="billing-plan-features__line">{{ $featureLine }}</p>
                                @empty
                                    <p class="billing-plan-features__line">Premium access included</p>
                                    <p class="billing-plan-features__line">{{ $card['monthly_ai_credits'] ?? $monthlyAiCredits }} AI coins every month</p>
                                @endforelse
                            </div>

                            <form method="POST" action="{{ route('billing.cashfree.create') }}" class="js-checkout-form billing-plan-card__form" data-loading-text="Opening checkout...">
                                @csrf
                                <input type="hidden" name="pricing_plan_id" value="{{ $card['id'] }}">
                                <button
                                    class="billing-gradient-button billing-gradient-button--{{ $card['theme'] }}"
                                    style="{{ $card['theme'] === 'orange' ? 'background-image:linear-gradient(135deg,#F97316 0%,#7C3AED 100%);box-shadow:0 14px 28px rgba(249,115,22,.26);' : 'background-image:linear-gradient(135deg,#7C3AED 0%,#2563EB 100%);box-shadow:0 14px 28px rgba(99,102,241,.24);' }}"
                                    @disabled(! $cashfreeEnabled)
                                >
                                    <span class="js-button-text">{{ $card['cta'] }}</span>
                                </button>
                            </form>
                        </article>
                    @endforeach
                </div>
            </div>
        @endif

    </section>

    @once
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                document.querySelectorAll('.js-checkout-form').forEach((form) => {
                    form.addEventListener('submit', () => {
                        const button = form.querySelector('button');
                        const text = form.querySelector('.js-button-text');
                        const loadingText = form.dataset.loadingText || 'Opening checkout...';

                        if (!button || button.disabled) {
                            return;
                        }

                        button.disabled = true;
                        if (text) {
                            text.textContent = loadingText;
                        } else {
                            button.textContent = loadingText;
                        }
                    }, { once: true });
                });
            });
        </script>
    @endonce
</x-dynamic-component>
