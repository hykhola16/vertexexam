<x-dynamic-component :component="'layouts.payment'" title="Payment Status" heading="Website Payment Status">
    @php
        $status = $paymentOrder->status;
        $isPaid = $status === 'paid';
        $isPending = in_array($status, ['pending', 'checkout_ready', 'created'], true);
        $isFailed = ! $isPaid && ! $isPending;
        $purchaseTitle = $paymentOrder->pricingPlan?->name ?? $paymentOrder->aiCoinPack?->name ?? 'Upgrade Purchase';
        $retryKey = $paymentOrder->purchase_type === 'coins' ? 'ai_coin_pack_id' : 'pricing_plan_id';
        $retryValue = $paymentOrder->purchase_type === 'coins' ? $paymentOrder->ai_coin_pack_id : $paymentOrder->pricing_plan_id;
        $headline = $isPaid ? 'Payment successful' : ($isPending ? 'Payment verification pending' : 'Payment not completed');
        $copy = $isPaid
            ? ($paymentOrder->purchase_type === 'coins'
                ? 'AI coins wallet me credit ho chuke hain.'
                : 'Subscription account par activate ho chuki hai.')
            : ($isPending
                ? 'Gateway order abhi final paid state me confirm nahi mila. Agar aapne abhi payment ki hai to refresh status karein.'
                : 'Order paid state me verify nahi hua. Aap dobara retry kar sakte ho.');
    @endphp

    <section class="grid gap-6 lg:grid-cols-[0.95fr,1.05fr]">
        <div class="payment-shell-panel payment-shell-panel--accent rounded-[32px] p-6">
            <p class="payment-shell-kicker text-xs">Verification Result</p>
            <h2 class="mt-3 text-3xl font-semibold text-white">{{ $headline }}</h2>
            <p class="payment-shell-copy mt-3 text-sm leading-7">{{ $copy }}</p>

            @if ($error)
                <div class="mt-6 rounded-[28px] border border-rose-400/25 bg-rose-500/10 p-5 text-sm text-rose-100">
                    {{ $error }}
                </div>
            @endif

            <div class="mt-6 flex flex-wrap gap-3">
                @if ($isPending)
                    <a href="{{ route('billing.cashfree.return', $paymentOrder) }}" class="primary-cta">Refresh Status</a>
                @endif

                @if ($isFailed && $retryValue)
                    <form method="POST" action="{{ route('billing.cashfree.create') }}">
                        @csrf
                        <input type="hidden" name="{{ $retryKey }}" value="{{ $retryValue }}">
                        <button class="primary-cta">Retry Payment</button>
                    </form>
                @endif

                <a href="{{ route('billing.plans') }}" class="secondary-cta">Back To Plans</a>
                <a href="{{ route('billing.history') }}" class="secondary-cta">Transaction History</a>

                @if ($appReturnUrl)
                    <button type="button" id="return-to-app" data-return-url="{{ $appReturnUrl }}" class="secondary-cta">Back To Android App</button>
                @endif
            </div>
        </div>

        <div class="space-y-4">
            <div class="payment-shell-panel rounded-[32px] p-6 text-sm text-slate-200">
                <p class="payment-shell-kicker text-xs">Order Details</p>
                <div class="mt-4 space-y-3">
                    <div><span class="payment-shell-meta">Item:</span> {{ $purchaseTitle }}</div>
                    <div><span class="payment-shell-meta">Type:</span> {{ ucfirst($paymentOrder->purchase_type) }}</div>
                    <div><span class="payment-shell-meta">Local Order:</span> {{ $paymentOrder->order_id }}</div>
                    <div><span class="payment-shell-meta">Cashfree Order:</span> {{ $paymentOrder->cf_order_id ?: 'Pending' }}</div>
                    <div><span class="payment-shell-meta">Payment Ref:</span> {{ $paymentOrder->payment_reference ?: 'Pending' }}</div>
                    <div><span class="payment-shell-meta">Status:</span> {{ strtoupper($paymentOrder->status) }}</div>
                    <div><span class="payment-shell-meta">Amount:</span> Rs {{ number_format($paymentOrder->paid_amount ?: $paymentOrder->amount, 2) }}</div>
                </div>
            </div>

            <div class="payment-shell-panel payment-shell-panel--soft rounded-[32px] p-6 text-sm text-slate-200">
                <p class="payment-shell-kicker text-xs">Account State</p>
                <div class="mt-4 space-y-3">
                    <div><span class="payment-shell-meta">Current Plan:</span> {{ ucfirst($paymentOrder->user->plan_type) }}</div>
                    <div><span class="payment-shell-meta">Premium Active Till:</span> {{ optional($paymentOrder->user->premium_ends_at)->toDateString() ?: 'Not active yet' }}</div>
                    <div><span class="payment-shell-meta">Paid At:</span> {{ optional($paymentOrder->paid_at)->toDateTimeString() ?: 'Pending' }}</div>
                </div>
            </div>
        </div>
    </section>

    @if ($appReturnUrl)
        <script>
            (() => {
                const button = document.getElementById('return-to-app');
                if (!button) {
                    return;
                }

                const baseUrl = button.dataset.returnUrl;
                const url = new URL(baseUrl.replace(/^([a-z][a-z0-9+.\-]*):\/\//i, 'https://app-return.local/'));
                url.searchParams.set('status', @json($isPaid ? 'success' : ($isPending ? 'pending' : 'failed')));
                url.searchParams.set('order_id', @json($paymentOrder->order_id));
                url.searchParams.set('purchase_type', @json($paymentOrder->purchase_type));

                const finalUrl = baseUrl.includes('://')
                    ? baseUrl.split('?')[0] + '?' + url.searchParams.toString()
                    : baseUrl;

                button.addEventListener('click', () => {
                    window.location.href = finalUrl;
                });

                if (@json($isPaid)) {
                    setTimeout(() => {
                        window.location.href = finalUrl;
                    }, 1400);
                }
            })();
        </script>
    @endif
</x-dynamic-component>
