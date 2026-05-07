<x-guest-layout>
    @php
        $selectedExamId = old('selected_exam_id', $verification?->selected_exam_id);
        $countryCode = old('country_code', $verification?->phone_country_code ?? '+91');
    @endphp

    <div class="mb-6">
        <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">Start trial</p>
        <h2 class="mt-3 text-3xl font-semibold text-white">Create your Vertex Exam account</h2>
        <p class="mt-2 text-sm leading-6 text-slate-300">Submit your details, verify the OTP sent on WhatsApp or email fallback, and enter the 2-day trial automatically.</p>
    </div>

    <form method="POST" action="{{ route('register') }}" class="space-y-4">
        @csrf
        @if ($verification)
            <input type="hidden" name="verification_token" value="{{ $verification->public_token }}">
        @endif

        <div>
            <label for="name" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Full Name</label>
            <input id="name" type="text" name="name" value="{{ old('name', $verification?->name) }}" required autofocus autocomplete="name" class="field-control">
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div>
            <label for="selected_exam_id" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Choose Exam</label>
            <select id="selected_exam_id" name="selected_exam_id" required class="field-control">
                <option value="">Select your target exam</option>
                @foreach ($exams as $exam)
                    <option value="{{ $exam->id }}" @selected((string) $selectedExamId === (string) $exam->id)>{{ $exam->name }}</option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('selected_exam_id')" class="mt-2" />
        </div>

        <div>
            <label for="phone" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">WhatsApp Number</label>
            <input type="hidden" name="country_code" value="{{ $countryCode }}">
            <div class="flex items-stretch gap-3">
                <div class="flex min-w-[120px] items-center justify-between rounded-2xl border border-white/10 bg-white/5 px-4 text-sm font-semibold text-slate-200">
                    <span>India</span>
                    <span class="text-orange-200">{{ $countryCode }}</span>
                </div>
                <input id="phone" type="text" name="phone" value="{{ old('phone', $verification?->phone) }}" required autocomplete="tel" class="field-control flex-1" placeholder="9876543210">
            </div>
            <x-input-error :messages="$errors->get('phone')" class="mt-2" />
            <x-input-error :messages="$errors->get('country_code')" class="mt-2" />
        </div>

        <div>
            <label for="email" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Email ID</label>
            <input id="email" type="email" name="email" value="{{ old('email', $verification?->email) }}" required autocomplete="username" class="field-control">
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <label for="referral_code" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Referral Code</label>
            <input id="referral_code" type="text" name="referral_code" value="{{ old('referral_code', $verification?->referral_code ?: ($prefillReferralCode ?? '')) }}" class="field-control" placeholder="Optional">
            <x-input-error :messages="$errors->get('referral_code')" class="mt-2" />
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label for="password" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Password</label>
                <div class="relative">
                    <input id="password" type="password" name="password" required autocomplete="new-password" class="field-control pr-28">
                    <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-semibold uppercase tracking-[0.18em] text-orange-200" data-password-toggle="password">Show</button>
                </div>
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>

            <div>
                <label for="password_confirmation" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Re-enter Password</label>
                <div class="relative">
                    <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" class="field-control pr-28">
                    <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-semibold uppercase tracking-[0.18em] text-orange-200" data-password-toggle="password_confirmation">Show</button>
                </div>
                <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
            </div>
        </div>

        <label class="flex items-start gap-3 rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-200">
            <input type="checkbox" name="accepted_legal" value="1" required class="mt-1 h-4 w-4 rounded border-white/20 bg-slate-950 text-orange-500" @checked(old('accepted_legal'))>
            <span>
                I agree to the
                <a href="{{ route('legal.terms') }}" target="_blank" class="text-orange-200 hover:text-orange-100">Terms &amp; Conditions</a>
                and
                <a href="{{ route('legal.privacy') }}" target="_blank" class="text-orange-200 hover:text-orange-100">Privacy Policy</a>.
            </span>
        </label>
        <x-input-error :messages="$errors->get('accepted_legal')" class="mt-2" />

        <button class="primary-cta w-full justify-center" style="background: var(--accent); box-shadow: 0 16px 32px color-mix(in srgb, var(--accent) 24%, transparent);">Send OTP</button>
    </form>

    <div class="mt-6 text-sm text-slate-300">
        Already registered?
        <a class="ml-2 text-orange-200 hover:text-orange-100" href="{{ route('login') }}">Sign in</a>
    </div>

    <script>
        document.querySelectorAll('[data-password-toggle]').forEach((button) => {
            button.addEventListener('click', () => {
                const input = document.getElementById(button.getAttribute('data-password-toggle'));
                if (!input) return;

                const nextType = input.type === 'password' ? 'text' : 'password';
                input.type = nextType;
                button.textContent = nextType === 'password' ? 'Show' : 'Hide';
            });
        });
    </script>
</x-guest-layout>
