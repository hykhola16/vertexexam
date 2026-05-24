<x-layouts.partner title="Partner Login">
    <section class="partner-auth-card partner-auth-card--narrow">
        <div class="partner-auth-card__head">
            <p class="partner-hero__eyebrow">Partner Login</p>
            <h1 class="partner-auth-card__title">Open your partner workspace.</h1>
            <p class="partner-auth-card__subtitle">Login with your partner email or mobile and continue managing referrals, KYC, and commissions.</p>
        </div>

        <form method="POST" action="{{ route('partner.login.store') }}" class="partner-verify-form">
            @csrf
            <label class="partner-form-field">
                <span>Email or Phone</span>
                <input type="text" name="email" value="{{ old('email') }}" class="admin-input" required>
            </label>
            <label class="partner-form-field">
                <span>Password</span>
                <input type="password" name="password" class="admin-input" required>
            </label>
            <button type="submit" class="primary-cta">Login</button>
        </form>
    </section>
</x-layouts.partner>
