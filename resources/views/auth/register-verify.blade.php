<x-guest-layout>
    <div class="mb-6">
        <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">Verify OTP</p>
        <h2 class="mt-3 text-3xl font-semibold text-white">Complete your registration</h2>
        <p class="mt-2 text-sm leading-6 text-slate-300">
            OTP sent to your
            <span class="font-semibold text-white">{{ $verificationPayload['channel'] === 'whatsapp' ? 'WhatsApp number' : 'email address' }}</span>:
            <span class="font-semibold text-orange-200">{{ $verificationPayload['destination'] }}</span>
        </p>
    </div>

    <form method="POST" action="{{ route('register.verify', $verificationPayload['verification_token']) }}" class="space-y-4">
        @csrf

        <div>
            <label for="otp" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Enter OTP</label>
            <input id="otp" type="text" name="otp" value="{{ old('otp') }}" inputmode="numeric" maxlength="6" required autofocus class="field-control text-center text-2xl tracking-[0.45em]">
            <x-input-error :messages="$errors->get('otp')" class="mt-2" />
        </div>

        <button class="primary-cta w-full justify-center" style="background: var(--accent); box-shadow: 0 16px 32px color-mix(in srgb, var(--accent) 24%, transparent);">Verify &amp; Create Account</button>
    </form>

    <div class="mt-5 rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-300">
        <p>Did you enter the wrong WhatsApp number or email?</p>
        <a href="{{ route('register', ['verification' => $verificationPayload['verification_token']]) }}" class="mt-2 inline-flex text-orange-200 hover:text-orange-100">Edit details</a>
    </div>

    <form method="POST" action="{{ route('register.resend', $verificationPayload['verification_token']) }}" class="mt-5">
        @csrf
        <button id="resend-button" class="secondary-cta" type="submit">Resend OTP</button>
        <p class="mt-3 text-sm text-slate-400">
            Resend available in
            <span id="resend-seconds">{{ $verificationPayload['resend_available_in_seconds'] }}</span>
            seconds.
        </p>
    </form>

    <script>
        (() => {
            const resendButton = document.getElementById('resend-button');
            const resendSeconds = document.getElementById('resend-seconds');
            let remaining = Number(resendSeconds?.textContent || 0);

            const update = () => {
                if (!resendButton || !resendSeconds) return;

                resendButton.disabled = remaining > 0;
                resendButton.classList.toggle('opacity-50', remaining > 0);
                resendButton.classList.toggle('cursor-not-allowed', remaining > 0);
                resendSeconds.textContent = String(Math.max(0, remaining));
            };

            update();

            if (remaining <= 0) return;

            const interval = setInterval(() => {
                remaining -= 1;
                update();

                if (remaining <= 0) {
                    clearInterval(interval);
                }
            }, 1000);
        })();
    </script>
</x-guest-layout>
