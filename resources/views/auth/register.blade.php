<x-guest-layout>
    @php
        $selectedExamId = old('selected_exam_id', $verificationSelectedExamId ?? $verification?->selected_exam_id);
        $countryCode = old('country_code', $verification?->phone_country_code ?? '+91');
    @endphp

    <p class="vertex-auth-kicker">Start Trial</p>
    <h2 class="vertex-auth-title">Create your Vertex Exam account</h2>
    <p class="vertex-auth-subtitle">Verify OTP and activate your AI-guided study trial instantly.</p>

    <x-auth-session-status class="vertex-auth-status" :status="session('status')" />

    @if ($errors->any())
        <div class="vertex-auth-status rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-600">
            Please review the highlighted fields before continuing.
        </div>
    @endif

    <form method="POST" action="{{ route('register') }}" class="vertex-auth-form" id="vertex-register-form">
        @csrf
        @if ($verification)
            <input type="hidden" name="verification_token" value="{{ $verification->public_token }}">
        @endif

        <div class="vertex-auth-field">
            <label for="name" class="vertex-auth-label">Full Name</label>
            <input id="name" type="text" name="name" value="{{ old('name', $verification?->name) }}" required autofocus autocomplete="name" class="field-control @error('name') border-red-500 is-invalid @enderror" placeholder="Enter your full name">
            <x-input-error :messages="$errors->get('name')" class="mt-1" />
        </div>

        <div class="vertex-auth-field">
            <label for="selected_exam_id" class="vertex-auth-label">Choose Exam</label>
            <select id="selected_exam_id" name="selected_exam_id" required class="field-control @error('selected_exam_id') border-red-500 is-invalid @enderror">
                <option value="" disabled hidden @selected(blank($selectedExamId))>Select your target exam</option>
                @foreach ($exams as $exam)
                    <option value="{{ $exam->id }}" @selected((string) $selectedExamId === (string) $exam->id)>{{ $exam->name }}</option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('selected_exam_id')" class="mt-1" />
        </div>

        <div class="vertex-auth-field">
            <label for="phone" class="vertex-auth-label">WhatsApp Number</label>
            <input type="hidden" name="country_code" value="{{ $countryCode }}">
            <div class="vertex-auth-phone-grid">
                <div class="vertex-auth-country-display @if($errors->has('country_code')) is-invalid @endif">
                    <span class="vertex-auth-country-flag">
                        <svg aria-hidden="true" viewBox="0 0 18 12" class="h-3.5 w-[18px] overflow-hidden rounded-sm shadow-sm">
                            <rect width="18" height="4" fill="#f97316"></rect>
                            <rect y="4" width="18" height="4" fill="#ffffff"></rect>
                            <rect y="8" width="18" height="4" fill="#16a34a"></rect>
                            <circle cx="9" cy="6" r="1.2" fill="#2563eb"></circle>
                        </svg>
                        <span>India</span>
                    </span>
                    <span class="vertex-auth-country-code">{{ $countryCode }}</span>
                </div>
                <input id="phone" type="text" name="phone" value="{{ old('phone', $verification?->phone) }}" required autocomplete="tel" class="field-control @error('phone') border-red-500 is-invalid @enderror" placeholder="9876543210">
            </div>
            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
            <x-input-error :messages="$errors->get('country_code')" class="mt-1" />
        </div>

        <div class="vertex-auth-field">
            <label for="email" class="vertex-auth-label">Email ID</label>
            <input id="email" type="email" name="email" value="{{ old('email', $verification?->email) }}" required autocomplete="username" class="field-control @error('email') border-red-500 is-invalid @enderror" placeholder="name@example.com">
            <x-input-error :messages="$errors->get('email')" class="mt-1" />
        </div>

        <div class="vertex-auth-field">
            <label for="referral_code" class="vertex-auth-label">Referral Code</label>
            <input id="referral_code" type="text" name="referral_code" value="{{ old('referral_code', $verification?->referral_code ?: ($prefillReferralCode ?? '')) }}" class="field-control @error('referral_code') border-red-500 is-invalid @enderror" placeholder="Optional">
            <x-input-error :messages="$errors->get('referral_code')" class="mt-1" />
        </div>

        <div class="vertex-auth-password-grid">
            <div class="vertex-auth-field">
                <label for="password" class="vertex-auth-label">Password</label>
                <div class="vertex-auth-input-wrap">
                    <input id="password" type="password" name="password" required autocomplete="new-password" class="field-control @error('password') border-red-500 is-invalid @enderror">
                    <button type="button" class="vertex-auth-toggle" data-password-toggle="password">Show</button>
                </div>
                <x-input-error :messages="$errors->get('password')" class="mt-1" />
            </div>

            <div class="vertex-auth-field">
                <label for="password_confirmation" class="vertex-auth-label">Confirm Password</label>
                <div class="vertex-auth-input-wrap">
                    <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" class="field-control @error('password_confirmation') border-red-500 is-invalid @enderror">
                    <button type="button" class="vertex-auth-toggle" data-password-toggle="password_confirmation">Show</button>
                </div>
                <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1" />
            </div>
        </div>

        <div>
            <label class="vertex-auth-legal @if($errors->has('accepted_legal')) is-invalid @endif">
                <input type="checkbox" name="accepted_legal" value="1" required @checked(old('accepted_legal'))>
                <span>
                    I agree to the
                    <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener">Terms &amp; Conditions</a>
                    and
                    <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">Privacy Policy</a>.
                </span>
            </label>
            <x-input-error :messages="$errors->get('accepted_legal')" class="mt-1" />
        </div>

        <button type="submit" class="vertex-auth-submit" id="vertex-register-submit">
            <span class="vertex-auth-spinner" aria-hidden="true"></span>
            <span>Send OTP</span>
        </button>
    </form>

    <div class="vertex-auth-links">
        <div class="vertex-auth-links-primary">
            Already registered?
            <a href="{{ route('login') }}" class="vertex-auth-link">Sign in</a>
        </div>
        <div class="vertex-auth-links-secondary">
            @if (Route::has('password.request'))
                <a href="{{ route('password.request') }}" class="vertex-auth-link-secondary">Forgot password</a>
            @endif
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

        const registerForm = document.getElementById('vertex-register-form');
        const registerButton = document.getElementById('vertex-register-submit');

        if (registerForm && registerButton) {
            registerForm.addEventListener('submit', () => {
                registerButton.disabled = true;
                registerButton.classList.add('is-loading');
                const label = registerButton.querySelector('span:last-child');
                if (label) {
                    label.textContent = 'Sending OTP...';
                }
            });
        }
    </script>
</x-guest-layout>
