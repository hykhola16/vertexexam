<x-dynamic-component :component="'layouts.payment'" title="Payment Status" heading="Cashfree Payment Status">
    @php
        $status = $paymentOrder->status;
        $isPaid = $status === 'paid';
        $isPending = $status === 'pending' || $status === 'checkout_ready' || $status === 'created';
        $headline = $isPaid ? 'Payment successful' : ($isPending ? 'Payment verification pending' : 'Payment not completed');
        $copy = $isPaid
            ? 'Premium access activate ho gaya hai.'
            : ($isPending
                ? 'Cashfree order abhi final paid state me nahi mila. Agar aapne abhi payment ki hai to kuch seconds baad refresh karke check karein.'
                : 'Order final paid state me confirm nahi hua.');
    @endphp

    <section class="grid gap-6 lg:grid-cols-[0.95fr,1.05fr]">
        <div class="rounded-[32px] border border-white/8 bg-slate-950/60 p-6">
            <p class="text-xs uppercase tracking-[0.28em] text-orange-300/70">Verification Result</p>
            <h2 class="mt-3 text-3xl font-semibold text-white">{{ $headline }}</h2>
            <p class="mt-3 text-sm leading-7 text-slate-300">{{ $copy }}</p>

            @if ($error)
                <div class="mt-6 rounded-[28px] border border-rose-400/25 bg-rose-500/10 p-5 text-sm text-rose-100">
                    {{ $error }}
                </div>
            @endif

            <div class="mt-6 flex flex-wrap gap-3">
                @if ($isPending)
                    <a href="{{ route('billing.cashfree.return', $paymentOrder) }}" class="primary-cta">Refresh Status</a>
                @endif
                <a href="{{ route('billing.plans') }}" class="secondary-cta">{{ $isPaid ? 'Buy Another Plan' : 'Back To Plans' }}</a>
                <a href="{{ route('student.app') }}" class="secondary-cta">Open Student App</a>
            </div>
        </div>

        <div class="space-y-4">
            <div class="rounded-[32px] border border-white/8 bg-slate-950/60 p-6 text-sm text-slate-200">
                <p class="text-xs uppercase tracking-[0.28em] text-orange-300/70">Order Details</p>
                <div class="mt-4 space-y-3">
                    <div><span class="text-slate-400">Plan:</span> {{ $paymentOrder->pricingPlan?->name ?? 'Premium Plan' }}</div>
                    <div><span class="text-slate-400">Local Order:</span> {{ $paymentOrder->order_id }}</div>
                    <div><span class="text-slate-400">Cashfree Order:</span> {{ $paymentOrder->cf_order_id ?: 'Pending' }}</div>
                    <div><span class="text-slate-400">Payment Ref:</span> {{ $paymentOrder->payment_reference ?: 'Pending' }}</div>
                    <div><span class="text-slate-400">Status:</span> {{ $paymentOrder->status }}</div>
                    <div><span class="text-slate-400">Amount:</span> Rs {{ number_format($paymentOrder->paid_amount ?: $paymentOrder->amount, 2) }}</div>
                </div>
            </div>

            <div class="rounded-[32px] border border-white/8 bg-slate-950/60 p-6 text-sm text-slate-200">
                <p class="text-xs uppercase tracking-[0.28em] text-orange-300/70">Account State</p>
                <div class="mt-4 space-y-3">
                    <div><span class="text-slate-400">Current Plan:</span> {{ ucfirst($paymentOrder->user->plan_type) }}</div>
                    <div><span class="text-slate-400">Premium Active Till:</span> {{ optional($paymentOrder->user->premium_ends_at)->toDateString() ?: 'Not active yet' }}</div>
                    <div><span class="text-slate-400">Paid At:</span> {{ optional($paymentOrder->paid_at)->toDateTimeString() ?: 'Pending' }}</div>
                </div>
            </div>
        </div>
    </section>
</x-dynamic-component>
