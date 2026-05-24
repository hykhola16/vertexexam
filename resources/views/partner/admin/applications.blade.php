<x-layouts.partner-admin title="Partner Applications" eyebrow="Applications" heading="Partner applications" subheading="Review signed partner applications awaiting admin approval. Approved partners move out of this queue automatically.">
    <section class="partner-card">
        <div class="partner-table-wrap">
            <table class="partner-table">
                <thead>
                    <tr>
                        <th>Partner</th>
                        <th>Referral Code</th>
                        <th>Status</th>
                        <th>KYC</th>
                        <th>Fraud</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($applications as $partner)
                        <tr>
                            <td>
                                <strong>{{ $partner->name }}</strong><br>
                                <small>{{ $partner->email }}</small>
                            </td>
                            <td>{{ $partner->referral_code }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $partner->status)) }}</td>
                            <td>{{ ucfirst($partner->kyc_status) }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $partner->fraud_status)) }}</td>
                            <td>
                                <div class="partner-application-actions">
                                    <a href="{{ route('partner.admin.partners.show', $partner) }}" class="secondary-cta">View</a>
                                    <form method="POST" action="{{ route('partner.admin.applications.status', $partner) }}" class="partner-inline-form">
                                        @csrf
                                        <select name="status" class="admin-input">
                                            @php
                                                $statusLabels = [
                                                    'pending_admin_review' => 'Pending Review',
                                                    'approved' => 'Approved',
                                                    'hold' => 'Hold',
                                                    'rejected' => 'Rejected',
                                                    'suspended' => 'Blocked',
                                                ];
                                            @endphp
                                            @foreach ($statusLabels as $status => $label)
                                                <option value="{{ $status }}" @selected($partner->status === $status)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <select name="fraud_status" class="admin-input">
                                            @foreach (['clean', 'suspicious_hold', 'blocked', 'admin_review'] as $fraudStatus)
                                                <option value="{{ $fraudStatus }}" @selected($partner->fraud_status === $fraudStatus)>{{ ucwords(str_replace('_', ' ', $fraudStatus)) }}</option>
                                            @endforeach
                                        </select>
                                        <button class="primary-cta">Save</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">No partner applications found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="partner-pagination">{{ $applications->links() }}</div>
    </section>
</x-layouts.partner-admin>
