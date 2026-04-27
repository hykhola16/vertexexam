<x-dynamic-component :component="'layouts.payment'" title="Transaction History" heading="Transaction History">
    <section class="space-y-5">
        @forelse ($transactions as $transaction)
            @php
                $purchaseTitle = $transaction->pricingPlan?->name ?? $transaction->aiCoinPack?->name ?? 'Upgrade Purchase';
                $statusTone = match ($transaction->status) {
                    'success' => 'border-emerald-400/20 bg-emerald-500/10 text-emerald-100',
                    'failed' => 'border-rose-400/20 bg-rose-500/10 text-rose-100',
                    default => 'border-white/10 bg-white/5 text-slate-200',
                };
            @endphp
            <article class="payment-shell-panel rounded-[32px] p-6">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p class="payment-shell-kicker text-xs">{{ ucfirst($transaction->type) }}</p>
                        <h2 class="mt-2 text-2xl font-semibold text-white">{{ $purchaseTitle }}</h2>
                        <p class="payment-shell-copy mt-3 text-sm leading-7">Gateway: {{ ucfirst($transaction->gateway) }} | Payment ID: {{ $transaction->payment_id ?: 'Pending' }}</p>
                    </div>
                    <div class="text-left lg:text-right">
                        <span class="inline-flex rounded-full border px-3 py-1 text-[11px] uppercase tracking-[0.2em] {{ $statusTone }}">{{ strtoupper($transaction->status) }}</span>
                        <p class="mt-3 text-2xl font-semibold text-white">Rs {{ number_format($transaction->amount, 2) }}</p>
                        <p class="payment-shell-meta mt-2 text-sm">{{ optional($transaction->created_at)->format('d M Y, h:i A') }}</p>
                    </div>
                </div>

                <div class="mt-5 flex flex-wrap gap-3">
                    @if ($transaction->paymentOrder)
                        <a href="{{ route('billing.cashfree.return', $transaction->paymentOrder) }}" class="secondary-cta">View Status</a>
                    @endif

                    @if ($transaction->paymentOrder && in_array($transaction->paymentOrder->status, ['payment_failed', 'cancelled', 'expired', 'user_dropped'], true))
                        <form method="POST" action="{{ route('billing.cashfree.create') }}">
                            @csrf
                            @if ($transaction->paymentOrder->purchase_type === 'coins')
                                <input type="hidden" name="ai_coin_pack_id" value="{{ $transaction->paymentOrder->ai_coin_pack_id }}">
                            @else
                                <input type="hidden" name="pricing_plan_id" value="{{ $transaction->paymentOrder->pricing_plan_id }}">
                            @endif
                            <button class="primary-cta">Retry Payment</button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <div class="payment-shell-card rounded-[32px] border-dashed px-6 py-12 text-center text-slate-300">
                Abhi tak koi payment transaction record nahi mila.
            </div>
        @endforelse

        <div>
            {{ $transactions->links() }}
        </div>
    </section>
</x-dynamic-component>
