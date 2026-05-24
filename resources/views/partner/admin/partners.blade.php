<x-layouts.partner-admin title="Partners" eyebrow="Partners" heading="Partner records" subheading="Search approved and archived partner records by name, email, partner UID, or referral code without mixing into the main admin area.">
    <section class="partner-card">
        <form method="GET" class="partner-admin-filter">
            <input type="text" name="search" value="{{ request('search') }}" class="admin-input" placeholder="Search partner, email, code, UID">
            <select name="status" class="admin-input">
                <option value="">All statuses</option>
                @foreach (['agreement_pending', 'pending_admin_review', 'approved', 'hold', 'rejected', 'suspended'] as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucwords(str_replace('_', ' ', $status)) }}</option>
                @endforeach
            </select>
            <button class="primary-cta">Apply</button>
        </form>

        <div class="partner-table-wrap">
            <table class="partner-table">
                <thead>
                    <tr>
                        <th>UID</th>
                        <th>Partner</th>
                        <th>Referral Code</th>
                        <th>Status</th>
                        <th>Available</th>
                        <th>Open</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($partners as $partner)
                        <tr>
                            <td>{{ $partner->partner_uid }}</td>
                            <td><strong>{{ $partner->name }}</strong><br><small>{{ $partner->email }}</small></td>
                            <td>{{ $partner->referral_code }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $partner->status)) }}</td>
                            <td>&#8377;{{ number_format((float) $partner->available_balance, 2) }}</td>
                            <td><a href="{{ route('partner.admin.partners.show', $partner) }}" class="secondary-cta">View</a></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">No partners found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="partner-pagination">{{ $partners->links() }}</div>
    </section>
</x-layouts.partner-admin>
