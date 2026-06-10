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
                <span>Half Yearly Referral</span>
                <strong>&#8377;{{ number_format((int) ($partnerSettings['half_yearly_referral_price'] ?? 599)) }}</strong>
            </div>
            <div class="partner-hero__metric">
                <span>Yearly Referral</span>
                <strong>&#8377;{{ number_format((int) ($partnerSettings['yearly_referral_price'] ?? 999)) }}</strong>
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
                <li>Half Yearly MRP: &#8377;{{ number_format((int) ($partnerSettings['half_yearly_mrp'] ?? 899)) }}</li>
                <li>Half Yearly no referral: &#8377;{{ number_format((int) ($partnerSettings['half_yearly_standard_price'] ?? 699)) }}</li>
                <li>Half Yearly any referral: &#8377;{{ number_format((int) ($partnerSettings['half_yearly_referral_price'] ?? 599)) }}</li>
                <li>Yearly MRP: &#8377;{{ number_format((int) ($partnerSettings['yearly_mrp'] ?? 1499)) }}</li>
                <li>Yearly no referral: &#8377;{{ number_format((int) ($partnerSettings['yearly_standard_price'] ?? 1249)) }}</li>
                <li>Yearly any referral: &#8377;{{ number_format((int) ($partnerSettings['yearly_referral_price'] ?? 999)) }}</li>
            </ul>
        </article>
    </section>
</x-layouts.partner>
