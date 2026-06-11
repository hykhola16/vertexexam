<x-layouts.partner-admin title="Partner Settings" eyebrow="Settings" heading="Partner settings" subheading="Control partner pricing, discounts, agreement version, TDS defaults, and withdrawal threshold separately from the old admin pricing screen.">
    <section class="partner-card">
        <form method="POST" action="{{ route('partner.admin.settings.update') }}" class="partner-form-grid">
            @csrf
            @foreach ([
                'half_yearly_mrp' => 'Half Yearly MRP',
                'yearly_mrp' => 'Yearly MRP',
                'half_yearly_standard_price' => 'Half Yearly Standard Price',
                'yearly_standard_price' => 'Yearly Standard Price',
                'half_yearly_referral_price' => 'Half Yearly Referral Price',
                'yearly_referral_price' => 'Yearly Referral Price',
                'half_yearly_commission_amount' => 'Half Yearly Commission',
                'yearly_commission_amount' => 'Yearly Commission',
                'default_commission_percentage' => 'Default Commission %',
                'default_tds_percentage' => 'Default TDS %',
                'minimum_withdrawal' => 'Minimum Withdrawal',
                'current_agreement_version' => 'Agreement Version',
            ] as $field => $label)
                <label class="partner-form-field">
                    <span>{{ $label }}</span>
                    <input type="number" step="{{ str_contains($field, 'percentage') ? '0.01' : '1' }}" name="{{ $field }}" value="{{ old($field, $settings[$field] ?? '') }}" class="admin-input" required>
                </label>
            @endforeach
            <div class="partner-form-actions partner-form-field--full">
                <button type="submit" class="primary-cta">Save Partner Settings</button>
            </div>
        </form>
    </section>
</x-layouts.partner-admin>
