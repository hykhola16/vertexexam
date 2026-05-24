<x-layouts.partner-admin title="Partner Admin Dashboard" eyebrow="Overview" heading="Partner program command center" subheading="Review incoming applications, monitor payouts and commissions, and keep the partner module isolated from the main admin workspace.">
    <section class="partner-admin-stats">
        <div class="partner-admin-stat"><span>Pending Applications</span><strong>{{ number_format((int) $stats['pending_applications']) }}</strong></div>
        <div class="partner-admin-stat"><span>Approved Partners</span><strong>{{ number_format((int) $stats['approved_partners']) }}</strong></div>
        <div class="partner-admin-stat"><span>Held Partners</span><strong>{{ number_format((int) $stats['held_partners']) }}</strong></div>
        <div class="partner-admin-stat"><span>Suspicious Partners</span><strong>{{ number_format((int) $stats['suspicious_partners']) }}</strong></div>
        <div class="partner-admin-stat"><span>Pending Commissions</span><strong>&#8377;{{ number_format((float) $stats['pending_commissions'], 2) }}</strong></div>
        <div class="partner-admin-stat"><span>Requested Payouts</span><strong>&#8377;{{ number_format((float) $stats['requested_payouts'], 2) }}</strong></div>
    </section>

    <section class="partner-admin-two-col">
        <article class="partner-card">
            <div class="partner-card__header">
                <div>
                    <h2>Recent applications</h2>
                    <p>Latest signed partner applications awaiting admin review.</p>
                </div>
                <a href="{{ route('partner.admin.applications') }}" class="secondary-cta">Open Applications</a>
            </div>
            <div class="partner-list">
                @forelse ($recentApplications as $partner)
                    <div class="partner-list-item">
                        <div>
                            <strong>{{ $partner->name }}</strong>
                            <small>{{ $partner->email }}</small>
                        </div>
                        <span>{{ ucfirst(str_replace('_', ' ', $partner->status)) }}</span>
                    </div>
                @empty
                    <p>No partner applications yet.</p>
                @endforelse
            </div>
        </article>

        <article class="partner-card">
            <div class="partner-card__header">
                <div>
                    <h2>Recent audit activity</h2>
                    <p>Sensitive module actions are logged separately here.</p>
                </div>
            </div>
            <div class="partner-list">
                @forelse ($recentAuditLogs as $log)
                    <div class="partner-list-item">
                        <div>
                            <strong>{{ ucwords(str_replace('_', ' ', $log->action)) }}</strong>
                            <small>{{ $log->partner?->name ?? 'System' }}@if($log->admin) | {{ $log->admin->name }} @endif</small>
                        </div>
                        <span>{{ optional($log->created_at)->diffForHumans() }}</span>
                    </div>
                @empty
                    <p>No partner audit logs yet.</p>
                @endforelse
            </div>
        </article>
    </section>
</x-layouts.partner-admin>
