<x-layouts.partner-admin title="Partner Fraud Review" eyebrow="Fraud" heading="Fraud and holds" subheading="Review suspicious, held, blocked, and admin-review partner records separately from the main admin dashboard.">
    <section class="partner-card">
        <div class="partner-table-wrap">
            <table class="partner-table">
                <thead>
                    <tr>
                        <th>Partner</th>
                        <th>Status</th>
                        <th>Fraud Status</th>
                        <th>Referral Code</th>
                        <th>Latest Signal</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($partners as $partner)
                        <tr>
                            <td><strong>{{ $partner->name }}</strong><br><small>{{ $partner->email }}</small></td>
                            <td>{{ ucfirst(str_replace('_', ' ', $partner->status)) }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $partner->fraud_status)) }}</td>
                            <td>{{ $partner->referral_code }}</td>
                            <td>{{ data_get($partner->meta, 'fraud_summary.last_reason', 'No auto flag yet') }}</td>
                            <td><a href="{{ route('partner.admin.partners.show', $partner) }}" class="secondary-cta">Inspect</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No suspicious or held partners found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="partner-pagination">{{ $partners->links() }}</div>
    </section>
</x-layouts.partner-admin>
