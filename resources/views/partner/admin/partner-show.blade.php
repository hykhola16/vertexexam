<x-layouts.partner-admin title="Partner Detail" eyebrow="Partner Detail" heading="{{ $partner->name }}" subheading="Inspect KYC, balances, agreements, commissions, and referred-user linkage for this partner record.">
    @php
        $documentUrl = static function (?string $path): ?string {
            $value = trim((string) $path);

            if ($value === '') {
                return null;
            }

            if (\Illuminate\Support\Str::startsWith($value, ['/storage/', 'http://', 'https://'])) {
                return $value;
            }

            return \Illuminate\Support\Facades\Storage::disk('public')->url($value);
        };
    @endphp

    <section class="partner-admin-stats">
        <div class="partner-admin-stat"><span>Partner UID</span><strong>{{ $partner->partner_uid }}</strong></div>
        <div class="partner-admin-stat"><span>Referral Code</span><strong>{{ $partner->referral_code }}</strong></div>
        <div class="partner-admin-stat"><span>Status</span><strong>{{ ucfirst(str_replace('_', ' ', $partner->status)) }}</strong></div>
        <div class="partner-admin-stat"><span>Fraud</span><strong>{{ ucfirst(str_replace('_', ' ', $partner->fraud_status)) }}</strong></div>
    </section>

    <section class="partner-admin-two-col">
        <article class="partner-card">
            <h2>KYC and payout identity</h2>
            <div class="partner-list">
                <div class="partner-list-item"><span>Email</span><strong>{{ $partner->email }}</strong></div>
                <div class="partner-list-item"><span>Phone</span><strong>{{ $partner->phone_country_code }} {{ $partner->phone }}</strong></div>
                <div class="partner-list-item"><span>KYC Status</span><strong>{{ ucfirst($partner->kyc_status) }}</strong></div>
                <div class="partner-list-item"><span>Payout Method</span><strong>{{ $partner->payoutMethodLabel() }}</strong></div>
                <div class="partner-list-item"><span>PAN Number</span><strong>{{ $partner->pan_number ?: 'Pending' }}</strong></div>
                <div class="partner-list-item"><span>UPI ID</span><strong>{{ $partner->upi_id ?: 'Not provided' }}</strong></div>
                <div class="partner-list-item"><span>Bank Name</span><strong>{{ $partner->bank_name ?: 'Not provided' }}</strong></div>
                <div class="partner-list-item"><span>Account Holder</span><strong>{{ $partner->bank_account_name ?: 'Not provided' }}</strong></div>
                <div class="partner-list-item"><span>Account Number</span><strong>{{ $partner->bank_account_number ?: 'Not provided' }}</strong></div>
                <div class="partner-list-item"><span>IFSC Code</span><strong>{{ $partner->bank_ifsc ?: 'Not provided' }}</strong></div>
                <div class="partner-list-item"><span>Address Proof Type</span><strong>{{ $partner->kyc_address_proof_type ? ucfirst($partner->kyc_address_proof_type) : 'Pending' }}</strong></div>
                <div class="partner-list-item">
                    <span>PAN Document</span>
                    <strong>
                        @if ($documentUrl($partner->kyc_pan_path))
                            <a href="{{ $documentUrl($partner->kyc_pan_path) }}" target="_blank" rel="noopener noreferrer">Open PAN file</a>
                        @else
                            Pending
                        @endif
                    </strong>
                </div>
                <div class="partner-list-item">
                    <span>Address Proof Front</span>
                    <strong>
                        @if ($documentUrl($partner->kyc_address_front_path))
                            <a href="{{ $documentUrl($partner->kyc_address_front_path) }}" target="_blank" rel="noopener noreferrer">Open front file</a>
                        @else
                            Pending
                        @endif
                    </strong>
                </div>
                <div class="partner-list-item">
                    <span>Address Proof Back</span>
                    <strong>
                        @if ($documentUrl($partner->kyc_address_back_path))
                            <a href="{{ $documentUrl($partner->kyc_address_back_path) }}" target="_blank" rel="noopener noreferrer">Open back file</a>
                        @else
                            Pending
                        @endif
                    </strong>
                </div>
                @if ($documentUrl($partner->kyc_bank_proof_path))
                    <div class="partner-list-item">
                        <span>Legacy Bank Proof</span>
                        <strong><a href="{{ $documentUrl($partner->kyc_bank_proof_path) }}" target="_blank" rel="noopener noreferrer">Open legacy file</a></strong>
                    </div>
                @endif
            </div>
            <form method="POST" action="{{ route('partner.admin.partners.kyc', $partner) }}" class="partner-verify-form" style="margin-top:18px;">
                @csrf
                <label class="partner-form-field">
                    <span>KYC Review</span>
                    <select name="kyc_status" class="admin-input">
                        @foreach (['pending', 'verified', 'hold', 'rejected'] as $status)
                            <option value="{{ $status }}" @selected($partner->kyc_status === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="partner-form-field">
                    <span>Admin Note</span>
                    <input type="text" name="admin_note" class="admin-input" maxlength="2000" placeholder="Optional KYC note">
                </label>
                <div class="partner-form-actions">
                    <button type="submit" class="secondary-cta">Update KYC</button>
                </div>
            </form>
        </article>

        <article class="partner-card">
            <h2>Partner access control</h2>
            <div class="partner-list" style="margin-bottom:18px;">
                <div class="partner-list-item"><span>Current Status</span><strong>{{ ucfirst(str_replace('_', ' ', $partner->status === 'suspended' ? 'blocked' : $partner->status)) }}</strong></div>
                <div class="partner-list-item"><span>Agreement State</span><strong>{{ ucfirst($partner->agreement_status) }}</strong></div>
                <div class="partner-list-item"><span>Fraud Review</span><strong>{{ ucfirst(str_replace('_', ' ', $partner->fraud_status)) }}</strong></div>
            </div>
            <form method="POST" action="{{ route('partner.admin.applications.status', $partner) }}" class="partner-verify-form" style="margin-bottom:22px;">
                @csrf
                <label class="partner-form-field">
                    <span>Partner Status</span>
                    <select name="status" class="admin-input">
                        <option value="pending_admin_review" @selected($partner->status === 'pending_admin_review')>Pending Review</option>
                        <option value="approved" @selected($partner->status === 'approved')>Approved</option>
                        <option value="hold" @selected($partner->status === 'hold')>Hold</option>
                        <option value="rejected" @selected($partner->status === 'rejected')>Rejected</option>
                        <option value="suspended" @selected($partner->status === 'suspended')>Blocked</option>
                    </select>
                </label>
                <label class="partner-form-field">
                    <span>Fraud Status</span>
                    <select name="fraud_status" class="admin-input">
                        @foreach (['clean', 'suspicious_hold', 'blocked', 'admin_review'] as $fraudStatus)
                            <option value="{{ $fraudStatus }}" @selected($partner->fraud_status === $fraudStatus)>{{ ucwords(str_replace('_', ' ', $fraudStatus)) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="partner-form-field">
                    <span>Admin Note</span>
                    <input type="text" name="admin_note" class="admin-input" maxlength="2000" placeholder="Reason for approval, hold, rejection, or block">
                </label>
                <div class="partner-form-actions">
                    <button type="submit" class="primary-cta">Update Partner Status</button>
                </div>
            </form>

            <h2>Balances</h2>
            <div class="partner-list">
                <div class="partner-list-item"><span>Available</span><strong>&#8377;{{ number_format((float) $partner->available_balance, 2) }}</strong></div>
                <div class="partner-list-item"><span>Pending</span><strong>&#8377;{{ number_format((float) $partner->pending_balance, 2) }}</strong></div>
                <div class="partner-list-item"><span>Paid</span><strong>&#8377;{{ number_format((float) $partner->paid_balance, 2) }}</strong></div>
                <div class="partner-list-item"><span>Negative</span><strong>&#8377;{{ number_format((float) $partner->negative_balance, 2) }}</strong></div>
                <div class="partner-list-item"><span>Fraud Signal</span><strong>{{ data_get($partner->meta, 'fraud_summary.last_reason', 'No automated signal yet') }}</strong></div>
                <div class="partner-list-item"><span>Fraud Score</span><strong>{{ (int) data_get($partner->meta, 'fraud_summary.score', 0) }}</strong></div>
            </div>
        </article>
    </section>

    <section class="partner-card">
        <h2>Agreement records</h2>
        <div class="partner-table-wrap">
            <table class="partner-table">
                <thead>
                    <tr>
                        <th>Version</th>
                        <th>Status</th>
                        <th>Signed At</th>
                        <th>PDF Path</th>
                        <th>PDF Hash</th>
                        <th>HTML Hash</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($partner->agreements->sortByDesc('agreement_version') as $agreement)
                        <tr>
                            <td>{{ $agreement->agreement_version }}</td>
                            <td>{{ ucfirst($agreement->status) }}</td>
                            <td>{{ optional($agreement->signed_at)->toDayDateTimeString() ?: 'Pending' }}</td>
                            <td>{{ $agreement->pdf_path ?: 'Not generated' }}</td>
                            <td>{{ $agreement->pdf_hash ?: 'NA' }}</td>
                            <td>{{ $agreement->canonical_html_hash ?: 'NA' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No agreement rows found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="partner-card">
        <h2>Recent referred users</h2>
        <div class="partner-table-wrap">
            <table class="partner-table">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Status</th>
                        <th>Fraud</th>
                        <th>Attributed</th>
                        <th>Premium Converted</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($partner->referredUsers->take(20) as $row)
                        <tr>
                            <td>{{ $row->user?->name ?? 'Pending attribution' }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $row->status)) }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', data_get($row->meta, 'fraud_status', 'clean'))) }}</td>
                            <td>{{ optional($row->attributed_at)->toDateString() ?: 'NA' }}</td>
                            <td>{{ optional($row->premium_converted_at)->toDateString() ?: 'NA' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No partner referred users yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.partner-admin>
