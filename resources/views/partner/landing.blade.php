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
            <div class="partner-hero__metric">
                <span>Website Partner Price</span>
                <strong>&#8377;{{ number_format((int) ($partnerSettings['website_partner_price'] ?? 99)) }}</strong>
            </div>
            <div class="partner-hero__metric">
                <span>Android Partner Price</span>
                <strong>&#8377;{{ number_format((int) ($partnerSettings['android_partner_price'] ?? 119)) }}</strong>
            </div>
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
                <li>Website normal: &#8377;{{ number_format((int) ($partnerSettings['website_normal_price'] ?? 129)) }}</li>
                <li>Android normal: &#8377;{{ number_format((int) ($partnerSettings['android_normal_price'] ?? 149)) }}</li>
                <li>Partner website: &#8377;{{ number_format((int) ($partnerSettings['website_partner_price'] ?? 99)) }}</li>
                <li>Partner Android: &#8377;{{ number_format((int) ($partnerSettings['android_partner_price'] ?? 119)) }}</li>
            </ul>
        </article>
    </section>
</x-layouts.partner>
