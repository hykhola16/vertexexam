<x-layouts.partner title="Partner Registration">
    <section class="partner-auth-card">
        <div class="partner-auth-card__head">
            <p class="partner-hero__eyebrow">Partner Registration</p>
            <h1 class="partner-auth-card__title">Apply with OTP, KYC, and payout details.</h1>
            <p class="partner-auth-card__subtitle">Use a unique referral code, verify your identity, and submit readable PAN plus front/back address proof. Choose either UPI or full bank details for payout.</p>
        </div>

        <form method="POST" action="{{ route('partner.register.store') }}" enctype="multipart/form-data" class="partner-form-grid">
            @csrf
            <label class="partner-form-field">
                <span>Name</span>
                <input type="text" name="name" value="{{ old('name') }}" class="admin-input" required>
            </label>
            <label class="partner-form-field">
                <span>Email</span>
                <input type="email" name="email" value="{{ old('email') }}" class="admin-input" required>
            </label>
            <label class="partner-form-field">
                <span>Country Code</span>
                <input type="text" name="phone_country_code" value="{{ old('phone_country_code', '+91') }}" class="admin-input">
            </label>
            <label class="partner-form-field">
                <span>Phone</span>
                <input type="text" name="phone" value="{{ old('phone') }}" class="admin-input" required>
            </label>
            <label class="partner-form-field">
                <span>Referral Code</span>
                <input type="text" name="referral_code" value="{{ old('referral_code') }}" class="admin-input" required>
            </label>
            <label class="partner-form-field">
                <span>PAN Number</span>
                <input type="text" name="pan_number" value="{{ old('pan_number') }}" class="admin-input" required>
            </label>
            <label class="partner-form-field">
                <span>Password</span>
                <input type="password" name="password" class="admin-input" required>
            </label>
            <label class="partner-form-field">
                <span>Confirm Password</span>
                <input type="password" name="password_confirmation" class="admin-input" required>
            </label>

            <div class="partner-form-field partner-form-field--full">
                <span>Payout Method</span>
                <div class="partner-choice-grid">
                    <label class="partner-choice-card">
                        <input type="radio" name="payout_method" value="upi" @checked(old('payout_method', 'upi') === 'upi')>
                        <strong>UPI</strong>
                        <small>Use your UPI ID for payout settlement.</small>
                    </label>
                    <label class="partner-choice-card">
                        <input type="radio" name="payout_method" value="bank" @checked(old('payout_method') === 'bank')>
                        <strong>Bank Transfer</strong>
                        <small>Use full bank details for manual transfer by admin.</small>
                    </label>
                </div>
            </div>

            <label class="partner-form-field partner-form-field--full" data-payout-section="upi">
                <span>UPI ID</span>
                <input type="text" name="upi_id" value="{{ old('upi_id') }}" class="admin-input" placeholder="name@bank">
            </label>

            <div class="partner-bank-grid partner-form-field--full" data-payout-section="bank">
                <label class="partner-form-field">
                    <span>Bank Name</span>
                    <input type="text" name="bank_name" value="{{ old('bank_name') }}" class="admin-input" placeholder="HDFC Bank">
                </label>
                <label class="partner-form-field">
                    <span>Account Holder Name</span>
                    <input type="text" name="bank_account_name" value="{{ old('bank_account_name') }}" class="admin-input" placeholder="Full name as per bank">
                </label>
                <label class="partner-form-field">
                    <span>Account Number</span>
                    <input type="text" name="bank_account_number" value="{{ old('bank_account_number') }}" class="admin-input" placeholder="Bank account number">
                </label>
                <label class="partner-form-field">
                    <span>IFSC Code</span>
                    <input type="text" name="bank_ifsc" value="{{ old('bank_ifsc') }}" class="admin-input" placeholder="SBIN0001234">
                </label>
            </div>

            <label class="partner-form-field partner-form-field--full">
                <span>PAN Document</span>
                <input type="file" name="pan_document" class="admin-input" accept=".png,.jpg,.jpeg,.webp" required>
            </label>
            <label class="partner-form-field">
                <span>Address Proof Type</span>
                <select name="address_proof_type" class="admin-input" required>
                    <option value="aadhaar" @selected(old('address_proof_type', 'aadhaar') === 'aadhaar')>Aadhaar Card</option>
                    <option value="voter" @selected(old('address_proof_type') === 'voter')>Voter Card</option>
                </select>
            </label>
            <label class="partner-form-field partner-form-field--full">
                <span>Address Proof Front</span>
                <input type="file" name="address_proof_front_document" class="admin-input" accept=".png,.jpg,.jpeg,.webp" required>
            </label>
            <label class="partner-form-field partner-form-field--full">
                <span>Address Proof Back</span>
                <input type="file" name="address_proof_back_document" class="admin-input" accept=".png,.jpg,.jpeg,.webp" required>
            </label>
            <label class="partner-form-check partner-form-field--full">
                <input type="checkbox" name="accepted_legal" value="1" @checked(old('accepted_legal')) required>
                <span>I confirm that the KYC and payout details are accurate and agree to VertexExam partner terms.</span>
            </label>
            <div class="partner-form-actions partner-form-field--full">
                <button type="submit" class="primary-cta">Send OTP</button>
                <a href="{{ route('partner.login') }}" class="secondary-cta">Already a Partner?</a>
            </div>
        </form>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const methodInputs = Array.from(document.querySelectorAll('input[name="payout_method"]'));
            const upiSection = document.querySelector('[data-payout-section="upi"]');
            const bankSection = document.querySelector('[data-payout-section="bank"]');
            const upiInput = document.querySelector('input[name="upi_id"]');
            const bankInputs = Array.from(document.querySelectorAll('input[name="bank_name"], input[name="bank_account_name"], input[name="bank_account_number"], input[name="bank_ifsc"]'));

            const syncPayoutMode = () => {
                const selected = methodInputs.find((input) => input.checked)?.value ?? 'upi';
                const isUpi = selected === 'upi';

                if (upiSection) {
                    upiSection.hidden = !isUpi;
                }

                if (bankSection) {
                    bankSection.hidden = isUpi;
                }

                if (upiInput) {
                    upiInput.disabled = !isUpi;
                }

                bankInputs.forEach((input) => {
                    input.disabled = isUpi;
                });
            };

            methodInputs.forEach((input) => {
                input.addEventListener('change', syncPayoutMode);
            });

            syncPayoutMode();
        });
    </script>
</x-layouts.partner>
