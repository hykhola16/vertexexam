<x-layouts.partner title="Partner Program">
    <section class="partner-hero">
        <div class="partner-hero__copy">
            <p class="partner-hero__eyebrow">Vertex Partner Program</p>
            <h1 class="partner-hero__title">Build lifetime exam revenue with a separate partner workspace.</h1>
            <p class="partner-hero__subtitle">Apply as a VertexExam partner, complete OTP + KYC verification, get your own referral code, and manage commissions through a dedicated partner dashboard and separate partner-admin review system.</p>
            <div class="partner-hero__actions">
                <a href="{{ route('partner.register') }}" class="primary-cta">Apply as Partner</a>
                <a href="{{ route('partner.login') }}" class="secondary-cta">Partner Login</a>
            </div>
        </div>
        <div class="partner-hero__panel">
            <div class="partner-hero__metric">
                <span>Approved Partners</span>
                <strong>{{ number_format($approvedPartnersCount) }}</strong>
            </div>
            @foreach ($partnerPricingSummaries->take(2) as $pricingSummary)
                <div class="partner-hero__metric">
                    <span>{{ $pricingSummary['billing_cycle_label'] }} Referral</span>
                    <strong>&#8377;{{ number_format((int) $pricingSummary['referral_amount']) }}</strong>
                </div>
            @endforeach
            <div class="partner-hero__metric">
                <span>Minimum Withdrawal</span>
                <strong>&#8377;{{ number_format((int) ($partnerSettings['minimum_withdrawal'] ?? 500)) }}</strong>
            </div>
        </div>
    </section>

    <section class="partner-grid">
        <article class="partner-card">
            <h2>Launch-safe flow</h2>
            <ul class="partner-list">
                <li>Partner registration with OTP verification</li>
                <li>Referral code reservation and conflict-safe checks</li>
                <li>KYC document compression for PAN and address proof in readable WEBP</li>
                <li>Separate partner dashboard login</li>
                <li>Separate partner-admin review area under <code>/partner/admin</code></li>
            </ul>
        </article>

        <article class="partner-card">
            <h2>Pricing rules locked</h2>
            <ul class="partner-list">
                @foreach ($partnerPricingSummaries as $pricingSummary)
                    <li>{{ $pricingSummary['billing_cycle_label'] }} MRP: &#8377;{{ number_format((int) $pricingSummary['mrp_amount']) }}</li>
                    <li>{{ $pricingSummary['billing_cycle_label'] }} no referral: &#8377;{{ number_format((int) $pricingSummary['standard_amount']) }}</li>
                    <li>{{ $pricingSummary['billing_cycle_label'] }} any referral: &#8377;{{ number_format((int) $pricingSummary['referral_amount']) }}</li>
                @endforeach
            </ul>
        </article>
    </section>
</x-layouts.partner>
