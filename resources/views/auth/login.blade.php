<x-guest-layout>
    <p class="vertex-auth-kicker">Sign In</p>
    <h2 class="vertex-auth-title">Resume your prep cockpit</h2>
    <p class="vertex-auth-subtitle">Continue your AI-guided preparation with your saved progress and premium features.</p>

    <x-auth-session-status class="vertex-auth-status" :status="session('status')" />

    @if ($errors->any())
        <div class="vertex-auth-status rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-600">
            {{ $errors->first('password') ?: $errors->first('email') }}
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}" class="vertex-auth-form" id="vertex-login-form">
        @csrf

        <div class="vertex-auth-field">
            <label for="email" class="vertex-auth-label">Email or Mobile</label>
            <input id="email" type="text" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="field-control @error('email') border-red-500 is-invalid @enderror" placeholder="name@example.com or 9876543210">
            <x-input-error :messages="$errors->get('email')" class="mt-1" />
        </div>

        <div class="vertex-auth-field">
            <label for="password" class="vertex-auth-label">Password</label>
            <div class="vertex-auth-input-wrap">
                <input id="password" type="password" name="password" required autocomplete="current-password" class="field-control @error('password') border-red-500 is-invalid @enderror" placeholder="Enter your password">
                <button type="button" class="vertex-auth-toggle" data-password-toggle="password">Show</button>
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-1" />
        </div>

        <div class="vertex-auth-remember-row">
            <label class="vertex-auth-remember" for="remember_me">
                <input id="remember_me" type="checkbox" name="remember" @checked(old('remember'))>
                <span>Remember me</span>
            </label>
            @if (Route::has('password.request'))
                <a class="vertex-auth-link-secondary" href="{{ route('password.request') }}">Forgot password?</a>
            @endif
        </div>

        <button type="submit" class="vertex-auth-submit" id="vertex-login-submit">
            <span class="vertex-auth-spinner" aria-hidden="true"></span>
            <span>Log In</span>
        </button>
    </form>

    <div class="vertex-auth-links">
        <div class="vertex-auth-links-primary">
            New here?
            <a href="{{ route('register') }}" class="vertex-auth-link">Create trial account</a>
        </div>
    </div>

    <script>
        document.querySelectorAll('[data-password-toggle]').forEach((button) => {
            button.addEventListener('click', () => {
                const input = document.getElementById(button.getAttribute('data-password-toggle'));
                if (!input) {
                    return;
                }

                const nextType = input.type === 'password' ? 'text' : 'password';
                input.type = nextType;
                button.textContent = nextType === 'password' ? 'Show' : 'Hide';
            });
        });

        const loginForm = document.getElementById('vertex-login-form');
        const loginButton = document.getElementById('vertex-login-submit');

        if (loginForm && loginButton) {
            loginForm.addEventListener('submit', () => {
                loginButton.disabled = true;
                loginButton.classList.add('is-loading');
                const label = loginButton.querySelector('span:last-child');
                if (label) {
                    label.textContent = 'Signing in...';
                }
            });
        }
    </script>
</x-guest-layout>
