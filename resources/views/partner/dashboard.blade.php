<x-layouts.partner title="Partner Dashboard">
    <section class="partner-dashboard-hero">
        <div>
            <p class="partner-hero__eyebrow">Partner Dashboard</p>
            <h1 class="partner-auth-card__title">{{ $partner->name }}</h1>
            <p class="partner-auth-card__subtitle">
                @if ($needsAgreementSignature && $partner->status === 'agreement_pending')
                    Read the full partner agreement, verify OTP, and sign it to submit your application for admin review.
                @elseif ($partner->status === 'pending_admin_review')
                    Your agreement is signed. The application is now waiting for admin approval.
                @else
                    Welcome back. Track approval state, referral code, KYC progress, agreement status, balances, and masked referral activity from one workspace.
                @endif
            </p>
        </div>
        <form method="POST" action="{{ route('partner.logout') }}">
            @csrf
            <button type="submit" class="secondary-cta">Logout</button>
        </form>
    </section>

    <section class="partner-dashboard-strip">
        <div class="partner-dashboard-strip__card">
            <span>Partner UID</span>
            <strong>{{ $partner->partner_uid }}</strong>
        </div>
        <div class="partner-dashboard-strip__card">
            <span>Referral Code</span>
            <strong>{{ $partner->referral_code }}</strong>
        </div>
        <div class="partner-dashboard-strip__card">
            <span>Status</span>
            <strong>{{ ucfirst(str_replace('_', ' ', $partner->status)) }}</strong>
        </div>
        <div class="partner-dashboard-strip__card">
            <span>KYC</span>
            <strong>{{ ucfirst($partner->kyc_status) }}</strong>
        </div>
        <div class="partner-dashboard-strip__card">
                <span>Agreement</span>
                <strong>{{ ucfirst($partner->agreement_status) }}</strong>
            </div>
            <div class="partner-dashboard-strip__card">
                <span>Withdrawable</span>
                <strong>&#8377;{{ number_format((float) $partner->available_balance, 2) }}</strong>
            </div>
        </section>

    @if ($needsAgreementSignature && $partner->status === 'agreement_pending')
        <section class="partner-card partner-card--agreement-state">
            <div class="partner-card__header">
                <div>
                    <h2>Complete agreement signing</h2>
                    <p>Your partner profile is created, but the application will only move into admin review after you read and sign the agreement.</p>
                </div>
            </div>
            <div class="partner-list">
                <div class="partner-list-item">
                    <div>
                        <strong>Step 1: Read agreement</strong>
                        <small>Open the agreement popup and review all pages before continuing.</small>
                    </div>
                    <button type="button" class="secondary-cta" data-open-partner-agreement>Read Agreement</button>
                </div>
                <div class="partner-list-item">
                    <div>
                        <strong>Step 2: Request OTP</strong>
                        <small>OTP is sent to your verified WhatsApp or fallback email.</small>
                    </div>
                    <form method="POST" action="{{ route('partner.agreement.send-otp') }}">
                        @csrf
                        <button type="submit" class="primary-cta">Send Agreement OTP</button>
                    </form>
                </div>
            </div>
        </section>
    @endif

    @unless ($needsAgreementSignature && $partner->status === 'agreement_pending')
    <section class="partner-dashboard-grid">
        <article class="partner-card partner-card--wide">
            <h2>Referral overview</h2>
            <div class="partner-dashboard-metrics">
                <div><span>Total Referrals</span><strong>{{ number_format((int) $stats['total_referrals']) }}</strong></div>
                <div><span>Premium Users</span><strong>{{ number_format((int) $stats['premium_users']) }}</strong></div>
                <div><span>Trial Users</span><strong>{{ number_format((int) $stats['trial_users']) }}</strong></div>
                <div><span>Expired Referrals</span><strong>{{ number_format((int) $stats['expired_referrals']) }}</strong></div>
                <div><span>Total Earnings</span><strong>&#8377;{{ number_format((float) $stats['total_earnings'], 2) }}</strong></div>
                <div><span>Pending Commissions</span><strong>&#8377;{{ number_format((float) $stats['pending_commissions'], 2) }}</strong></div>
                <div><span>Paid Amount</span><strong>&#8377;{{ number_format((float) $stats['paid_amount'], 2) }}</strong></div>
                <div><span>Available Balance</span><strong>&#8377;{{ number_format((float) $partner->available_balance, 2) }}</strong></div>
            </div>
        </article>

        <article class="partner-card">
            <h2>KYC &amp; Bank Details</h2>
            <div class="partner-list">
                <div class="partner-list-item"><span>PAN</span><strong>{{ $partner->maskedPan() ?? 'Pending' }}</strong></div>
                <div class="partner-list-item"><span>UPI</span><strong>{{ $partner->maskedUpi() ?? 'Pending' }}</strong></div>
                <div class="partner-list-item"><span>Bank Account</span><strong>{{ $partner->maskedBankAccount() ?? 'Pending' }}</strong></div>
                <div class="partner-list-item"><span>Minimum Withdrawal</span><strong>&#8377;{{ number_format((int) ($partnerSettings['minimum_withdrawal'] ?? 500)) }}</strong></div>
                <div class="partner-list-item"><span>Agreement Version</span><strong>{{ $latestAgreement?->agreement_version ?? '-' }}</strong></div>
                @if ($agreementDownloadUrl)
                    <div class="partner-list-item">
                        <span>Agreement PDF</span>
                        <strong><a href="{{ $agreementDownloadUrl }}" class="secondary-cta secondary-cta--inline">Download Agreement</a></strong>
                    </div>
                @endif
            </div>
        </article>
    </section>
    @endunless

    <section class="partner-card">
        <div class="partner-card__header">
            <div>
                <h2>Agreement status</h2>
                <p>Current agreement version must be OTP-signed before the partner record is fully compliant.</p>
            </div>
        </div>

        @if ($needsAgreementSignature)
            <div class="partner-list">
                <div class="partner-list-item">
                    <div>
                        <strong>Version {{ $latestAgreement?->agreement_version ?? ($partnerSettings['current_agreement_version'] ?? 1) }}</strong>
                        <small>Status: {{ ucfirst($latestAgreement?->status ?? 'pending') }}</small>
                    </div>
                    <div class="partner-agreement-actions">
                        <button type="button" class="secondary-cta" data-open-partner-agreement>Read Agreement</button>
                        <form method="POST" action="{{ route('partner.agreement.send-otp') }}">
                            @csrf
                            <button type="submit" class="primary-cta">Send Agreement OTP</button>
                        </form>
                    </div>
                </div>
            </div>

            <form method="POST" action="{{ route('partner.agreement.verify') }}" class="partner-verify-form" style="margin-top:16px;">
                @csrf
                <label class="partner-form-field">
                    <span>Agreement OTP</span>
                    <input type="text" name="otp" class="admin-input partner-verify-input" inputmode="numeric" maxlength="6" required>
                </label>
                <div class="partner-form-actions">
                    <button type="submit" class="secondary-cta">Verify and Sign</button>
                </div>
            </form>
        @else
            <div class="partner-list">
                <div class="partner-list-item">
                    <div>
                        <strong>Agreement signed</strong>
                        <small>Version {{ $latestAgreement?->agreement_version ?? $partner->agreement_version_signed }} signed on {{ optional($partner->agreement_signed_at)->toDayDateTimeString() ?: 'NA' }}</small>
                    </div>
                    <div class="partner-agreement-actions">
                        <span>Compliant</span>
                        @if ($agreementDownloadUrl)
                            <a href="{{ $agreementDownloadUrl }}" class="secondary-cta">Download PDF</a>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </section>

    @unless ($needsAgreementSignature && $partner->status === 'agreement_pending')
    <section class="partner-card">
        <div class="partner-card__header">
            <div>
                <h2>Masked referred students</h2>
                <p>Full phone and email never leave the backend. Only masked values are shown here.</p>
            </div>
        </div>
        <div class="partner-table-wrap">
            <table class="partner-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Masked Mobile</th>
                        <th>Masked Email</th>
                        <th>Status</th>
                        <th>Plan</th>
                        <th>Registered</th>
                        <th>Last Active</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($maskedRows as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['masked_mobile'] }}</td>
                            <td>{{ $row['masked_email'] }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $row['status'])) }}</td>
                            <td>{{ $row['plan'] }}</td>
                            <td>{{ $row['registered_at'] ?: 'NA' }}</td>
                            <td>{{ $row['last_active'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">No referred students attributed yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="partner-pagination">
            {{ $referredUsers->links() }}
        </div>
    </section>

    <section class="partner-card">
        <div class="partner-card__header">
            <div>
                <h2>Recent commissions</h2>
                <p>Real commission rows generated in the module will appear here.</p>
            </div>
        </div>
        <div class="partner-table-wrap">
            <table class="partner-table">
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Reference</th>
                        <th>Gross</th>
                        <th>Commission</th>
                        <th>Period Start</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentCommissions as $commission)
                        <tr>
                            <td>{{ ucfirst(str_replace('_', ' ', $commission->status)) }}</td>
                            <td>{{ $commission->payment_reference ?: 'NA' }}</td>
                            <td>&#8377;{{ number_format((float) $commission->gross_amount, 2) }}</td>
                            <td>&#8377;{{ number_format((float) $commission->commission_amount, 2) }}</td>
                            <td>{{ optional($commission->plan_period_start)->toDateString() ?: 'NA' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">No commission rows generated yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="partner-card">
        <div class="partner-card__header">
            <div>
                <h2>Withdrawals</h2>
                <p>Request payout from approved commission balance. Funds are reserved once a request is submitted.</p>
            </div>
        </div>

        @if ($openPayout)
            <div class="partner-list" style="margin-bottom:16px;">
                <div class="partner-list-item">
                    <div>
                        <strong>Open payout request</strong>
                        <small>Status: {{ ucfirst(str_replace('_', ' ', $openPayout->status)) }} • Gross &#8377;{{ number_format((float) $openPayout->gross_amount, 2) }} • Net &#8377;{{ number_format((float) $openPayout->net_amount, 2) }}</small>
                    </div>
                    <span>{{ optional($openPayout->requested_at)->toDayDateTimeString() ?: 'Pending' }}</span>
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('partner.payouts.request') }}" class="partner-verify-form">
            @csrf
            <label class="partner-form-field">
                <span>Withdrawal Amount</span>
                <input type="number" name="amount" class="admin-input partner-verify-input" min="{{ (int) ($partnerSettings['minimum_withdrawal'] ?? 500) }}" step="0.01" value="{{ old('amount', number_format((float) $partner->available_balance, 2, '.', '')) }}" required>
            </label>
            <label class="partner-form-field">
                <span>Partner Note</span>
                <input type="text" name="note" class="admin-input" maxlength="1000" value="{{ old('note') }}" placeholder="Optional payout note for partner admin">
            </label>
            <div class="partner-form-actions">
                <button type="submit" class="primary-cta">Request Withdrawal</button>
            </div>
        </form>

        <div class="partner-table-wrap" style="margin-top:18px;">
            <table class="partner-table">
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Gross</th>
                        <th>TDS</th>
                        <th>Net</th>
                        <th>Reference</th>
                        <th>Requested</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentPayouts as $payout)
                        <tr>
                            <td>{{ ucfirst(str_replace('_', ' ', $payout->status)) }}</td>
                            <td>&#8377;{{ number_format((float) $payout->gross_amount, 2) }}</td>
                            <td>{{ number_format((float) $payout->tds_percentage, 2) }}% / &#8377;{{ number_format((float) $payout->tds_amount, 2) }}</td>
                            <td>&#8377;{{ number_format((float) $payout->net_amount, 2) }}</td>
                            <td>{{ $payout->transaction_reference ?: 'Pending' }}</td>
                            <td>{{ optional($payout->requested_at)->toDateString() ?: 'NA' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">No payout requests submitted yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endunless

    <dialog class="partner-agreement-modal" id="partnerAgreementModal">
        <div class="partner-agreement-modal__panel">
            <div class="partner-agreement-modal__header">
                <div>
                    <p class="partner-hero__eyebrow">Agreement Preview</p>
                    <h2>Read before signing</h2>
                </div>
                <button type="button" class="secondary-cta" data-close-partner-agreement>Close</button>
            </div>
            <div class="partner-agreement-modal__frame">
                <iframe src="{{ $agreementPreviewUrl }}" title="Partner agreement preview" loading="lazy"></iframe>
            </div>
        </div>
    </dialog>

    <script>
        (() => {
            const dialog = document.getElementById('partnerAgreementModal');
            if (!dialog || typeof dialog.showModal !== 'function') {
                return;
            }

            document.querySelectorAll('[data-open-partner-agreement]').forEach((button) => {
                button.addEventListener('click', () => dialog.showModal());
            });

            document.querySelectorAll('[data-close-partner-agreement]').forEach((button) => {
                button.addEventListener('click', () => dialog.close());
            });

            dialog.addEventListener('click', (event) => {
                if (event.target === dialog) {
                    dialog.close();
                }
            });

            @if ($needsAgreementSignature && $partner->status === 'agreement_pending' && !session('status'))
                requestAnimationFrame(() => dialog.showModal());
            @endif
        })();
    </script>
</x-layouts.partner>
