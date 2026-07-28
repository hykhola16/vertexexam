<x-layouts.admin
    title="Orders"
    eyebrow="Revenue Desk"
    heading="Orders"
    subheading="Track website Cashfree orders and Android Google Play purchases in one admin workspace, with live status, student identity, IDs, and payment timing."
>
    <div class="space-y-6">
        @if (session('status'))
            @php
                $statusType = session('status_type', 'success');
                $statusClasses = match ($statusType) {
                    'warning' => 'border-amber-400/25 bg-amber-500/10 text-amber-100',
                    'error' => 'border-rose-400/25 bg-rose-500/10 text-rose-100',
                    default => 'border-emerald-400/25 bg-emerald-500/10 text-emerald-100',
                };
            @endphp

            <section class="admin-card border {{ $statusClasses }}">
                <p class="text-sm font-medium">{{ session('status') }}</p>
            </section>
        @endif

        <section class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Total Orders</p>
                <p class="mt-3 text-3xl font-semibold text-white">{{ number_format($summary['total_orders']) }}</p>
                <p class="mt-2 text-sm text-slate-300">Android + website combined</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Completed</p>
                <p class="mt-3 text-3xl font-semibold text-emerald-300">{{ number_format($summary['completed_orders']) }}</p>
                <p class="mt-2 text-sm text-slate-300">Successful plan or coin delivery</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Pending</p>
                <p class="mt-3 text-3xl font-semibold text-amber-300">{{ number_format($summary['pending_orders']) }}</p>
                <p class="mt-2 text-sm text-slate-300">Awaiting gateway or Play confirmation</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Failed</p>
                <p class="mt-3 text-3xl font-semibold text-rose-300">{{ number_format($summary['failed_orders']) }}</p>
                <p class="mt-2 text-sm text-slate-300">Expired, failed, cancelled, or invalid</p>
            </div>
            <div class="admin-card">
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">Gross Amount</p>
                <p class="mt-3 text-3xl font-semibold text-white">Rs {{ number_format($summary['gross_amount'], 2) }}</p>
                <p class="mt-2 text-sm text-slate-300">Filtered result set total</p>
            </div>
        </section>

        <section class="admin-card">
            <form method="GET" action="{{ route('admin.orders.index') }}" class="grid gap-4 xl:grid-cols-[2fr,1fr,1fr,1fr,1fr,1fr,auto]">
                <label class="admin-filter-field">
                    <span>Search</span>
                    <input
                        class="admin-input"
                        type="text"
                        name="q"
                        value="{{ $filters['q'] }}"
                        placeholder="User email, order ID, token, product"
                    >
                </label>

                <label class="admin-filter-field">
                    <span>Source</span>
                    <select class="admin-input" name="source">
                        <option value="">All sources</option>
                        <option value="website" @selected($filters['source'] === 'website')>Website</option>
                        <option value="android" @selected($filters['source'] === 'android')>Android</option>
                    </select>
                </label>

                <label class="admin-filter-field">
                    <span>Status</span>
                    <select class="admin-input" name="status">
                        <option value="">All statuses</option>
                        <option value="completed" @selected($filters['status'] === 'completed')>Completed</option>
                        <option value="pending" @selected($filters['status'] === 'pending')>Pending</option>
                        <option value="refunded" @selected($filters['status'] === 'refunded')>Refunded</option>
                        <option value="failed" @selected($filters['status'] === 'failed')>Failed</option>
                    </select>
                </label>

                <label class="admin-filter-field">
                    <span>Type</span>
                    <select class="admin-input" name="order_type">
                        <option value="">All types</option>
                        <option value="subscription" @selected($filters['order_type'] === 'subscription')>Subscription</option>
                        <option value="coins" @selected($filters['order_type'] === 'coins')>Coins</option>
                    </select>
                </label>

                <label class="admin-filter-field">
                    <span>From</span>
                    <input class="admin-input" type="date" name="date_from" value="{{ $filters['date_from'] }}">
                </label>

                <label class="admin-filter-field">
                    <span>To</span>
                    <input class="admin-input" type="date" name="date_to" value="{{ $filters['date_to'] }}">
                </label>

                <div class="flex items-end gap-3">
                    <button class="primary-cta">Apply</button>
                    <a href="{{ route('admin.orders.index') }}" class="secondary-cta">Reset</a>
                </div>
            </form>
        </section>

        <section class="admin-card overflow-hidden">
            <div class="flex flex-col gap-2 border-b border-white/8 pb-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <p class="text-lg font-semibold text-white">Order ledger</p>
                    <p class="mt-1 text-sm text-slate-300">Every row shows source, student, product, amount, raw IDs, and delivery state.</p>
                </div>
                <p class="text-sm text-slate-400">{{ $orders->total() }} records</p>
            </div>

            @php
                $badgeClasses = [
                    'completed' => 'border-emerald-400/25 bg-emerald-500/10 text-emerald-100',
                    'pending' => 'border-amber-400/25 bg-amber-500/10 text-amber-100',
                    'refunded' => 'border-cyan-400/25 bg-cyan-500/10 text-cyan-100',
                    'failed' => 'border-rose-400/25 bg-rose-500/10 text-rose-100',
                ];
            @endphp

            <div class="mt-5 overflow-x-auto">
                <table class="min-w-full text-left text-sm text-slate-200">
                    <thead class="text-xs uppercase tracking-[0.18em] text-slate-400">
                        <tr>
                            <th class="px-4 py-3">Student</th>
                            <th class="px-4 py-3">Source</th>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Amount</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">References</th>
                            <th class="px-4 py-3">Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($orders as $order)
                            @php
                                $canRetryAlternativeBilling = (int) ($order->payment_order_id ?? 0) > 0
                                    && filled($order->external_transaction_id)
                                    && (
                                        ($order->google_report_status && $order->google_report_status !== 'reported')
                                        || ($order->refund_report_status && $order->refund_report_status !== 'reported')
                                        || (! $order->google_report_status && in_array($order->raw_status, ['paid', 'refunded', 'partially_refunded'], true))
                                    );
                                $authorizedAt = $order->google_report_authorized_at ? \Illuminate\Support\Carbon::parse($order->google_report_authorized_at) : null;
                                $googleDeadlineAt = $authorizedAt?->copy()->addDay();
                            @endphp
                            <tr class="border-t border-white/8 align-top">
                                <td class="px-4 py-4">
                                    <div class="space-y-1">
                                        <a href="{{ route('admin.students.show', $order->user_id) }}" class="font-semibold text-white hover:text-orange-200">
                                            {{ $order->user_name ?: 'Unknown student' }}
                                        </a>
                                        <p class="text-slate-300">{{ $order->user_email ?: 'Email missing' }}</p>
                                        <p class="font-mono text-xs text-slate-400">User ID: {{ $order->user_id }}</p>
                                    </div>
                                </td>
                                <td class="px-4 py-4">
                                    <div class="space-y-2">
                                        <span class="inline-flex rounded-full border border-white/10 bg-white/5 px-3 py-1 text-[10px] font-semibold uppercase tracking-[0.2em] text-slate-100">
                                            {{ $order->source === 'android' ? 'Android' : 'Website' }}
                                        </span>
                                        <p class="text-sm text-slate-300">{{ $order->source_label }}</p>
                                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">{{ $order->gateway }}</p>
                                    </div>
                                </td>
                                <td class="px-4 py-4">
                                    <div class="space-y-1">
                                        <p class="font-medium text-white">{{ $order->product_title }}</p>
                                        <p class="text-sm capitalize text-slate-300">{{ $order->order_type }}</p>
                                        <p class="font-mono text-xs text-slate-400">{{ $order->product_id }}</p>
                                        @if ($order->coins_added)
                                            <p class="text-xs text-violet-200">Coins credited: {{ $order->coins_added }}</p>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-4">
                                    <div class="space-y-1">
                                        <p class="font-semibold text-white">Rs {{ number_format((float) $order->amount, 2) }}</p>
                                        <p class="text-xs uppercase tracking-[0.18em] text-slate-400">{{ $order->currency }}</p>
                                    </div>
                                </td>
                                <td class="px-4 py-4">
                                    <div class="space-y-2">
                                        <span class="inline-flex rounded-full border px-3 py-1 text-[10px] font-semibold uppercase tracking-[0.2em] {{ $badgeClasses[$order->normalized_status] ?? 'border-white/10 bg-white/5 text-slate-100' }}">
                                            {{ $order->normalized_status }}
                                        </span>
                                        <p class="text-sm text-slate-300">Raw: {{ $order->raw_status }}</p>
                                        @if ($order->status_note)
                                            <p class="text-xs text-slate-400">{{ $order->status_note }}</p>
                                        @endif
                                        @if ($order->external_transaction_id)
                                            <p class="font-mono text-[11px] text-slate-400">Ext Tx: {{ $order->external_transaction_id }}</p>
                                        @endif
                                        @if ($order->google_report_status)
                                            <div class="space-y-1 text-xs text-slate-400">
                                                <p>Google report: {{ $order->google_report_status }}</p>
                                                @if ($order->google_reported_at)
                                                    <p>Reported: {{ \Illuminate\Support\Carbon::parse($order->google_reported_at)->format('d M Y h:i A') }}</p>
                                                @endif
                                                @if ($order->google_report_last_attempt_at)
                                                    <p>Last try: {{ \Illuminate\Support\Carbon::parse($order->google_report_last_attempt_at)->format('d M Y h:i A') }}</p>
                                                @endif
                                                @if ($order->google_report_next_retry_at)
                                                    <p>Retry at: {{ \Illuminate\Support\Carbon::parse($order->google_report_next_retry_at)->format('d M Y h:i A') }}</p>
                                                @endif
                                            </div>
                                        @endif
                                        @if ($order->refund_report_status)
                                            <div class="space-y-1 text-xs text-slate-400">
                                                <p>Refund report: {{ $order->refund_report_status }}</p>
                                                @if ($order->refund_reported_at)
                                                    <p>Refund reported: {{ \Illuminate\Support\Carbon::parse($order->refund_reported_at)->format('d M Y h:i A') }}</p>
                                                @endif
                                                @if ($order->refund_report_last_attempt_at)
                                                    <p>Refund try: {{ \Illuminate\Support\Carbon::parse($order->refund_report_last_attempt_at)->format('d M Y h:i A') }}</p>
                                                @endif
                                                @if ($order->refund_report_next_retry_at)
                                                    <p>Refund retry: {{ \Illuminate\Support\Carbon::parse($order->refund_report_next_retry_at)->format('d M Y h:i A') }}</p>
                                                @endif
                                            </div>
                                        @endif
                                        @if ($authorizedAt)
                                            <div class="space-y-1 text-xs text-slate-400">
                                                <p>Authorized: {{ $authorizedAt->format('d M Y h:i A') }}</p>
                                                @if ($googleDeadlineAt)
                                                    <p>24h deadline: {{ $googleDeadlineAt->format('d M Y h:i A') }}</p>
                                                @endif
                                            </div>
                                        @endif
                                        @if ($order->acknowledged_at || $order->consumed_at)
                                            <div class="space-y-1 text-xs text-slate-400">
                                                @if ($order->acknowledged_at)
                                                    <p>Ack: {{ \Illuminate\Support\Carbon::parse($order->acknowledged_at)->format('d M Y h:i A') }}</p>
                                                @endif
                                                @if ($order->consumed_at)
                                                    <p>Consumed: {{ \Illuminate\Support\Carbon::parse($order->consumed_at)->format('d M Y h:i A') }}</p>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-4">
                                    <div class="space-y-2 font-mono text-xs text-slate-300">
                                        <p>Order: {{ $order->order_reference ?: 'Pending' }}</p>
                                        <p>{{ $order->source === 'android' ? 'Token' : 'Txn' }}: {{ \Illuminate\Support\Str::limit((string) ($order->gateway_reference ?: 'Pending'), 34) }}</p>
                                        @if ($order->alternative_billing_public_id)
                                            <p>ABI: {{ $order->alternative_billing_public_id }}</p>
                                        @endif
                                        @if ($order->expires_at)
                                            <p>Expires: {{ \Illuminate\Support\Carbon::parse($order->expires_at)->format('d M Y h:i A') }}</p>
                                        @endif
                                        @if ($canRetryAlternativeBilling)
                                            <form method="POST" action="{{ route('admin.orders.alternative-billing.retry', $order->payment_order_id) }}" class="pt-1">
                                                @csrf
                                                <button type="submit" class="secondary-cta">Retry Google Report</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-4">
                                    <div class="space-y-1 text-sm text-slate-300">
                                        <p>{{ $order->event_at ? \Illuminate\Support\Carbon::parse($order->event_at)->format('d M Y') : 'NA' }}</p>
                                        <p>{{ $order->event_at ? \Illuminate\Support\Carbon::parse($order->event_at)->format('h:i A') : 'NA' }}</p>
                                        <p class="text-xs text-slate-400">Created {{ $order->created_at ? \Illuminate\Support\Carbon::parse($order->created_at)->diffForHumans() : 'NA' }}</p>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-10 text-center text-sm text-slate-300">
                                    No matching orders found for the current filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($orders->hasPages())
                <div class="mt-5 border-t border-white/8 pt-4">
                    {{ $orders->links() }}
                </div>
            @endif
        </section>
    </div>
</x-layouts.admin>
