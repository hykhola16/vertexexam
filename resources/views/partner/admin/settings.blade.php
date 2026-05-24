<x-layouts.partner-admin title="Partner Settings" eyebrow="Settings" heading="Partner settings" subheading="Control partner pricing, discounts, agreement version, TDS defaults, and withdrawal threshold separately from the old admin pricing screen.">
    <section class="partner-card">
        <form method="POST" action="{{ route('partner.admin.settings.update') }}" class="partner-form-grid">
            @csrf
            @foreach ([
                'website_normal_price' => 'Website Normal Price',
                'android_normal_price' => 'Android Normal Price',
                'website_partner_price' => 'Website Partner Price',
                'android_partner_price' => 'Android Partner Price',
                'default_discount_percentage' => 'Default Discount %',
                'student_referral_discount_percentage' => 'Student Referral Discount %',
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
