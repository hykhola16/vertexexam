<x-layouts.partner title="Verify Partner OTP">
    <section class="partner-auth-card partner-auth-card--narrow">
        <div class="partner-auth-card__head">
            <p class="partner-hero__eyebrow">OTP Verification</p>
            <h1 class="partner-auth-card__title">Verify your partner application.</h1>
            <p class="partner-auth-card__subtitle">OTP sent via {{ $verificationPayload['channel'] }} to {{ $verificationPayload['destination'] }}.</p>
        </div>

        <form method="POST" action="{{ route('partner.verify.store', $verificationPayload['verification_token']) }}" class="partner-verify-form">
            @csrf
            <label class="partner-form-field">
                <span>Enter OTP</span>
                <input type="text" name="otp" value="{{ old('otp') }}" class="admin-input partner-verify-input" inputmode="numeric" maxlength="6" required>
            </label>
            <button type="submit" class="primary-cta">Verify & Continue</button>
        </form>

        <form method="POST" action="{{ route('partner.resend', $verificationPayload['verification_token']) }}" class="partner-verify-resend">
            @csrf
            <button type="submit" class="secondary-cta">Resend OTP</button>
        </form>
    </section>
</x-layouts.partner>
