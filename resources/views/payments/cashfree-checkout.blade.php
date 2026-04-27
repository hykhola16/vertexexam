<x-dynamic-component :component="'layouts.payment'" title="Cashfree Checkout" heading="Secure Website Checkout">
    <section class="grid gap-6 lg:grid-cols-[0.9fr,1.1fr]">
        <div class="payment-shell-panel payment-shell-panel--accent rounded-[32px] p-6">
            <p class="payment-shell-kicker text-xs">Order Ready</p>
            <h2 class="mt-3 text-2xl font-semibold text-white">{{ $paymentOrder->purchaseSubjectName() }}</h2>
            <p class="payment-shell-copy mt-3 text-sm leading-7">Hosted checkout same tab me open hoga. Agar automatic redirect na ho, niche button se manual start kar sakte ho.</p>

            <div class="payment-shell-card mt-6 space-y-3 rounded-[28px] p-5 text-sm text-slate-200">
                <div><span class="payment-shell-meta">Order ID:</span> {{ $paymentOrder->order_id }}</div>
                <div><span class="payment-shell-meta">Type:</span> {{ ucfirst($paymentOrder->purchase_type) }}</div>
                <div><span class="payment-shell-meta">Amount:</span> Rs {{ number_format($paymentOrder->amount, 2) }}</div>
                <div><span class="payment-shell-meta">Mode:</span> {{ $checkoutMode }}</div>
            </div>
        </div>

        <div class="payment-shell-panel rounded-[32px] p-6">
            <p class="payment-shell-kicker text-xs">Redirecting</p>
            <h2 class="mt-3 text-2xl font-semibold text-white">Cashfree page open ho rahi hai</h2>
            <p class="payment-shell-copy mt-3 text-sm leading-7">Order create ho chuka hai. Payment complete hone ke baad aap yahin verification screen par wapas aaoge.</p>

            <div id="cashfree-status" class="payment-shell-card mt-6 rounded-[28px] p-5 text-sm text-slate-200">
                Checkout initialise ki ja rahi hai...
            </div>

            <button id="cashfree-start" class="primary-cta mt-6 w-full justify-center">Start Secure Payment</button>
        </div>
    </section>

    <script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
    <script>
        (() => {
            const statusNode = document.getElementById('cashfree-status');
            const button = document.getElementById('cashfree-start');
            const paymentSessionId = @json($paymentOrder->payment_session_id);
            const checkoutMode = @json($checkoutMode);

            const launchCheckout = () => {
                try {
                    const cashfree = Cashfree({ mode: checkoutMode });
                    statusNode.textContent = 'Secure checkout open ki ja rahi hai...';
                    cashfree.checkout({
                        paymentSessionId,
                        redirectTarget: '_self',
                    }).then((result) => {
                        if (result?.error?.message) {
                            statusNode.textContent = result.error.message;
                        }
                    });
                } catch (error) {
                    statusNode.textContent = error?.message || 'Checkout load nahi ho payi.';
                }
            };

            button.addEventListener('click', launchCheckout);
            window.addEventListener('load', () => {
                setTimeout(launchCheckout, 200);
            });
        })();
    </script>
</x-dynamic-component>
