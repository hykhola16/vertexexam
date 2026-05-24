<x-layouts.partner-admin title="Partner Commissions" eyebrow="Commissions" heading="Partner commissions" subheading="Monitor real commission rows, their review state, and payout linkage under the isolated partner-admin workspace.">
    <section class="partner-card">
        <div class="partner-table-wrap">
            <table class="partner-table">
                <thead>
                    <tr>
                        <th>Partner</th>
                        <th>Status</th>
                        <th>Reference</th>
                        <th>Gross</th>
                        <th>Commission</th>
                        <th>Period</th>
                        <th>Review</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($commissions as $commission)
                        <tr>
                            <td>{{ $commission->partner?->name ?? 'Partner' }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $commission->status)) }}</td>
                            <td>{{ $commission->payment_reference ?: 'NA' }}</td>
                            <td>&#8377;{{ number_format((float) $commission->gross_amount, 2) }}</td>
                            <td>&#8377;{{ number_format((float) $commission->commission_amount, 2) }}</td>
                            <td>{{ optional($commission->plan_period_start)->toDateString() ?: 'NA' }}</td>
                            <td>
                                @if (in_array($commission->status, ['pending', 'suspicious_hold'], true))
                                    <form method="POST" action="{{ route('partner.admin.commissions.status', $commission) }}" class="partner-admin-inline-form">
                                        @csrf
                                        <select name="status" class="admin-input" required>
                                            <option value="approved">Approve</option>
                                            <option value="suspicious_hold" @selected($commission->status === 'suspicious_hold')>Hold</option>
                                            <option value="rejected">Reject</option>
                                        </select>
                                        <input type="text" name="admin_note" class="admin-input" maxlength="2000" placeholder="Optional note">
                                        <button type="submit" class="secondary-cta">Save</button>
                                    </form>
                                @elseif (in_array($commission->status, ['approved', 'paid'], true))
                                    <form method="POST" action="{{ route('partner.admin.commissions.reverse', $commission) }}" class="partner-admin-inline-form">
                                        @csrf
                                        <input type="text" name="reason" class="admin-input" maxlength="255" placeholder="Refund / chargeback reason" required>
                                        <button type="submit" class="secondary-cta">Reverse</button>
                                    </form>
                                @else
                                    <span>{{ ucfirst(str_replace('_', ' ', $commission->status)) }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No commission rows found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="partner-pagination">{{ $commissions->links() }}</div>
    </section>
</x-layouts.partner-admin>
