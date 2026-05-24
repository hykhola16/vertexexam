<x-layouts.partner title="Partner Admin Login">
    <section class="partner-auth-card partner-auth-card--narrow">
        <div class="partner-auth-card__head">
            <p class="partner-hero__eyebrow">Partner Admin</p>
            <h1 class="partner-auth-card__title">Login with existing admin credentials.</h1>
            <p class="partner-auth-card__subtitle">This area is separate from the main admin dashboard UI, but authentication still uses the current VertexExam admin account system.</p>
        </div>

        <form method="POST" action="{{ route('partner.admin.login.store') }}" class="partner-verify-form">
            @csrf
            <label class="partner-form-field">
                <span>Email or Phone</span>
                <input type="text" name="email" value="{{ old('email') }}" class="admin-input" required>
            </label>
            <label class="partner-form-field">
                <span>Password</span>
                <input type="password" name="password" class="admin-input" required>
            </label>
            <button type="submit" class="primary-cta">Open Partner Admin</button>
        </form>
    </section>
</x-layouts.partner>
