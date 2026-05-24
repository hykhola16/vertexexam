<x-layouts.partner-admin title="Partner Payouts" eyebrow="Payouts" heading="Partner payouts" subheading="Review withdrawal requests, TDS-ready payout rows, and processing references inside the partner-admin module.">
    <section class="partner-card">
        <div class="partner-table-wrap">
            <table class="partner-table">
                <thead>
                    <tr>
                        <th>Partner</th>
                        <th>Status</th>
                        <th>Gross</th>
                        <th>TDS</th>
                        <th>Net</th>
                        <th>Reference</th>
                        <th>Process</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($payouts as $payout)
                        <tr>
                            <td>{{ $payout->partner?->name ?? 'Partner' }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $payout->status)) }}</td>
                            <td>&#8377;{{ number_format((float) $payout->gross_amount, 2) }}</td>
                            <td>{{ number_format((float) $payout->tds_percentage, 2) }}% / &#8377;{{ number_format((float) $payout->tds_amount, 2) }}</td>
                            <td>&#8377;{{ number_format((float) $payout->net_amount, 2) }}</td>
                            <td>{{ $payout->transaction_reference ?: 'Pending' }}</td>
                            <td>
                                @if (in_array($payout->status, ['requested', 'processing'], true))
                                    <form method="POST" action="{{ route('partner.admin.payouts.process', $payout) }}" class="partner-admin-inline-form">
                                        @csrf
                                        <select name="status" class="admin-input" required>
                                            <option value="paid">Mark Paid</option>
                                            <option value="rejected">Reject</option>
                                        </select>
                                        <input type="number" name="tds_percentage" class="admin-input" min="0" max="100" step="0.01" value="{{ old('tds_percentage', number_format((float) $payout->tds_percentage, 2, '.', '')) }}" required>
                                        <input type="text" name="transaction_reference" class="admin-input" maxlength="255" placeholder="UTR / Reference">
                                        <input type="text" name="admin_note" class="admin-input" maxlength="2000" placeholder="Optional admin note">
                                        <button type="submit" class="secondary-cta">Process</button>
                                    </form>
                                @else
                                    <span>{{ ucfirst(str_replace('_', ' ', $payout->status)) }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No payout rows found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="partner-pagination">{{ $payouts->links() }}</div>
    </section>
</x-layouts.partner-admin>
