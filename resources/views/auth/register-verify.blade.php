<x-guest-layout>
    @php
        $deliveryStatus = $verificationPayload['delivery_status'] ?? 'queued';
        $isSent = in_array($deliveryStatus, ['sent_whatsapp', 'sent_email'], true);
        $isPending = in_array($deliveryStatus, ['queued', 'sending_whatsapp', 'sending_email'], true);
    @endphp

    <div class="mb-6">
        <p class="text-xs uppercase tracking-[0.3em] text-orange-300/70">Verify OTP</p>
        <h2 class="mt-3 text-3xl font-semibold text-white">Complete your registration</h2>
        <p id="delivery-copy" class="mt-2 text-sm leading-6 text-slate-300">
            OTP delivery status is being checked. WhatsApp is tried first, then email fallback is used if needed.
        </p>
    </div>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <div class="rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-300">
        <p id="delivery-status-message" class="font-semibold text-white">
            @if ($deliveryStatus === 'sent_whatsapp')
                OTP WhatsApp number par bhej diya gaya.
            @elseif ($deliveryStatus === 'sent_email')
                WhatsApp par OTP nahi ja saka, isliye OTP email par bheja gaya.
            @elseif ($deliveryStatus === 'sending_email')
                WhatsApp par OTP nahi ja saka. Email par bhej rahe hain...
            @elseif ($deliveryStatus === 'failed')
                OTP deliver nahi ho saka. Resend karein.
            @elseif ($deliveryStatus === 'sending_whatsapp')
                WhatsApp delivery check ho rahi hai...
            @else
                WhatsApp par OTP bhej rahe hain...
            @endif
        </p>
        <p id="delivery-destination-wrap" class="mt-2 @if (! $verificationPayload['destination']) hidden @endif">
            <span id="delivery-destination-label" class="text-slate-400">
                {{ $verificationPayload['channel'] === 'email' ? 'Email address' : 'WhatsApp number' }}
            </span>
            <span id="delivery-destination-value" class="ml-1 font-semibold text-orange-200">{{ $verificationPayload['destination'] }}</span>
        </p>
        <button
            id="manual-status-check"
            type="button"
            class="secondary-cta mt-4 hidden"
        >
            Check Status
        </button>
    </div>

    <form method="POST" action="{{ route('register.verify', $verificationPayload['verification_token']) }}" class="mt-5 space-y-4">
        @csrf

        <div>
            <label for="otp" class="mb-2 block text-xs uppercase tracking-[0.2em] text-slate-400">Enter OTP</label>
            <input id="otp" type="text" name="otp" value="{{ old('otp') }}" inputmode="numeric" maxlength="6" required autofocus class="field-control text-center text-2xl tracking-[0.45em]" @disabled(! $isSent)>
            <x-input-error :messages="$errors->get('otp')" class="mt-2" />
        </div>

        <button id="verify-button" class="primary-cta w-full justify-center disabled:cursor-not-allowed disabled:opacity-50" style="background: var(--accent); box-shadow: 0 16px 32px color-mix(in srgb, var(--accent) 24%, transparent);" @disabled(! $isSent)>
            Verify &amp; Create Account
        </button>
    </form>

    <div class="mt-5 rounded-2xl border border-white/8 bg-white/5 px-4 py-4 text-sm text-slate-300">
        <p>Did you enter the wrong WhatsApp number or email?</p>
        <a href="{{ route('register', ['verification' => $verificationPayload['verification_token']]) }}" class="mt-2 inline-flex text-orange-200 hover:text-orange-100">Edit details</a>
    </div>

    <form method="POST" action="{{ route('register.resend', $verificationPayload['verification_token']) }}" class="mt-5">
        @csrf
        <button id="resend-button" class="secondary-cta" type="submit" @disabled($isPending || ($verificationPayload['resend_available_in_seconds'] ?? 0) > 0)>Resend OTP</button>
        <p class="mt-3 text-sm text-slate-400">
            Resend available in
            <span id="resend-seconds">{{ $verificationPayload['resend_available_in_seconds'] }}</span>
            seconds.
        </p>
    </form>

    <script>
        (() => {
            const verificationToken = @json($verificationPayload['verification_token']);
            const statusEndpoint = @json($statusEndpoint);
            const pendingStatuses = new Set(['queued', 'sending_whatsapp', 'sending_email']);
            const sentStatuses = new Set(['sent_whatsapp', 'sent_email']);
            const messages = {
                queued: 'WhatsApp par OTP bhej rahe hain...',
                sending_whatsapp: 'WhatsApp delivery check ho rahi hai...',
                sending_email: 'WhatsApp par OTP nahi ja saka. Email par bhej rahe hain...',
                sent_whatsapp: 'OTP WhatsApp number par bhej diya gaya.',
                sent_email: 'WhatsApp par OTP nahi ja saka, isliye OTP email par bheja gaya.',
                failed: 'OTP deliver nahi ho saka. Resend karein.',
            };

            const verifyButton = document.getElementById('verify-button');
            const otpInput = document.getElementById('otp');
            const resendButton = document.getElementById('resend-button');
            const resendSeconds = document.getElementById('resend-seconds');
            const statusMessage = document.getElementById('delivery-status-message');
            const destinationWrap = document.getElementById('delivery-destination-wrap');
            const destinationLabel = document.getElementById('delivery-destination-label');
            const destinationValue = document.getElementById('delivery-destination-value');
            const deliveryCopy = document.getElementById('delivery-copy');
            const manualStatusCheck = document.getElementById('manual-status-check');

            let verification = @json($verificationPayload);
            let pollStartedAt = Date.now();
            let pollTimeoutReached = false;

            const render = () => {
                const deliveryStatus = verification?.delivery_status || 'queued';
                const resendIn = Number(verification?.resend_available_in_seconds || 0);
                const sent = sentStatuses.has(deliveryStatus);
                const pending = pendingStatuses.has(deliveryStatus);
                const destination = `${verification?.destination || ''}`.trim();

                statusMessage.textContent = messages[deliveryStatus] || messages.queued;
                verifyButton.disabled = !sent;
                otpInput.disabled = !sent;
                resendButton.disabled = pending || resendIn > 0;
                resendButton.classList.toggle('opacity-50', resendButton.disabled);
                resendButton.classList.toggle('cursor-not-allowed', resendButton.disabled);
                resendSeconds.textContent = String(Math.max(0, resendIn));

                if (destination) {
                    destinationWrap.classList.remove('hidden');
                    destinationLabel.textContent = verification?.channel === 'email' ? 'Email address' : 'WhatsApp number';
                    destinationValue.textContent = destination;
                } else {
                    destinationWrap.classList.add('hidden');
                    destinationValue.textContent = '';
                }

                deliveryCopy.textContent = sent
                    ? 'Aap OTP enter karke account create kar sakte hain.'
                    : 'WhatsApp is tried first. If it cannot receive the OTP, email fallback will be used automatically.';

                manualStatusCheck.classList.toggle('hidden', !pollTimeoutReached || !pending);
            };

            const tickResend = () => {
                verification = {
                    ...verification,
                    resend_available_in_seconds: Math.max(0, Number(verification?.resend_available_in_seconds || 0) - 1),
                };
                render();
            };

            const fetchStatus = async () => {
                if (!verificationToken) {
                    return;
                }

                try {
                    const response = await fetch(statusEndpoint, {
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-Request-ID': `register-status-${verificationToken}-${Date.now()}`,
                        },
                        credentials: 'same-origin',
                    });

                    if (!response.ok) {
                        return;
                    }

                    const data = await response.json();
                    if (data?.verification) {
                        verification = data.verification;
                        render();
                    }
                } catch {
                    // Keep the current pending state visible if a poll request fails.
                }
            };

            render();

            const resendInterval = setInterval(tickResend, 1000);

            const pollInterval = setInterval(async () => {
                const deliveryStatus = verification?.delivery_status || 'queued';

                if (!pendingStatuses.has(deliveryStatus)) {
                    clearInterval(pollInterval);
                    return;
                }

                if (Date.now() - pollStartedAt >= 30000) {
                    pollTimeoutReached = true;
                    render();
                    clearInterval(pollInterval);
                    return;
                }

                await fetchStatus();
            }, 1800);

            manualStatusCheck?.addEventListener('click', async () => {
                await fetchStatus();
            });

            window.addEventListener('beforeunload', () => {
                clearInterval(resendInterval);
                clearInterval(pollInterval);
            });
        })();
    </script>
</x-guest-layout>
