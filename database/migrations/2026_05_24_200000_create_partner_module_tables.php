<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('partner_uid')->unique();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone_country_code', 8)->default('+91');
            $table->string('phone', 25);
            $table->string('normalized_phone', 32)->unique();
            $table->string('password');
            $table->string('referral_code', 32)->unique();
            $table->string('status', 32)->default('pending_admin_review')->index();
            $table->string('fraud_status', 32)->default('clean')->index();
            $table->string('agreement_status', 32)->default('pending');
            $table->string('kyc_status', 32)->default('pending');
            $table->string('pan_number', 32)->nullable();
            $table->string('upi_id')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_ifsc', 32)->nullable();
            $table->string('kyc_pan_path')->nullable();
            $table->string('kyc_bank_proof_path')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('agreement_signed_at')->nullable();
            $table->timestamp('kyc_verified_at')->nullable();
            $table->unsignedInteger('agreement_version_signed')->nullable();
            $table->decimal('available_balance', 12, 2)->default(0);
            $table->decimal('pending_balance', 12, 2)->default(0);
            $table->decimal('paid_balance', 12, 2)->default(0);
            $table->decimal('negative_balance', 12, 2)->default(0);
            $table->rememberToken();
            $table->json('meta')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('partner_registration_verifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_token')->unique();
            $table->string('status', 32)->default('pending')->index();
            $table->string('name');
            $table->string('email');
            $table->string('phone_country_code', 8)->default('+91');
            $table->string('phone', 25);
            $table->string('normalized_phone', 32);
            $table->string('desired_referral_code', 32);
            $table->string('password_hash');
            $table->string('pan_number', 32)->nullable();
            $table->string('upi_id')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_ifsc', 32)->nullable();
            $table->string('kyc_pan_path')->nullable();
            $table->string('kyc_bank_proof_path')->nullable();
            $table->string('otp_hash')->nullable();
            $table->dateTime('otp_expires_at')->nullable();
            $table->dateTime('otp_last_sent_at')->nullable();
            $table->dateTime('resend_available_at')->nullable();
            $table->unsignedSmallInteger('verify_attempt_count')->default(0);
            $table->unsignedSmallInteger('send_count')->default(0);
            $table->string('delivery_channel', 32)->nullable();
            $table->string('delivery_destination')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['normalized_phone', 'status'], 'part_reg_verif_phone_status_idx');
            $table->index(['email', 'status'], 'part_reg_verif_email_status_idx');
        });

        Schema::create('partner_referral_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->string('referral_code', 32)->index();
            $table->string('landing_page')->nullable();
            $table->string('utm_source')->nullable();
            $table->string('utm_medium')->nullable();
            $table->string('utm_campaign')->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->text('user_agent')->nullable();
            $table->unsignedInteger('fraud_score')->default(0);
            $table->boolean('is_suspicious')->default(false)->index();
            $table->timestamp('clicked_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('partner_referred_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('first_payment_transaction_id')->nullable()->constrained('payment_transactions')->nullOnDelete();
            $table->foreignId('first_play_purchase_id')->nullable()->constrained('play_purchases')->nullOnDelete();
            $table->string('referral_code', 32)->index();
            $table->string('status', 32)->default('trial_pending')->index();
            $table->boolean('eligible_for_lifetime_commission')->default(false);
            $table->timestamp('attributed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('premium_converted_at')->nullable();
            $table->json('meta')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['partner_id', 'status'], 'part_ref_users_partner_status_idx');
            $table->index(['referral_code', 'status'], 'part_ref_users_code_status_idx');
        });

        Schema::create('partner_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32)->default('requested')->index();
            $table->decimal('gross_amount', 12, 2)->default(0);
            $table->decimal('tds_percentage', 5, 2)->default(5);
            $table->decimal('tds_amount', 12, 2)->default(0);
            $table->decimal('net_amount', 12, 2)->default(0);
            $table->string('transaction_reference')->nullable();
            $table->string('invoice_pdf_path')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['partner_id', 'status'], 'part_payouts_partner_status_idx');
        });

        Schema::create('partner_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('partner_referred_user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('play_purchase_id')->nullable()->constrained('play_purchases')->nullOnDelete();
            $table->foreignId('partner_payout_id')->nullable()->constrained('partner_payouts')->nullOnDelete();
            $table->string('status', 32)->default('pending')->index();
            $table->date('plan_period_start')->nullable();
            $table->string('payment_reference')->nullable();
            $table->decimal('gross_amount', 12, 2)->default(0);
            $table->decimal('commission_amount', 12, 2)->default(0);
            $table->json('meta')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['partner_id', 'status'], 'part_comm_partner_status_idx');
            $table->index(['payment_reference', 'partner_id', 'plan_period_start'], 'part_comm_payment_partner_period_idx');
        });

        Schema::create('partner_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('agreement_version');
            $table->string('status', 32)->default('pending')->index();
            $table->string('otp_hash')->nullable();
            $table->dateTime('otp_expires_at')->nullable();
            $table->dateTime('otp_last_sent_at')->nullable();
            $table->unsignedSmallInteger('otp_send_count')->default(0);
            $table->unsignedSmallInteger('otp_verify_attempt_count')->default(0);
            $table->string('ip_address', 64)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('pdf_path')->nullable();
            $table->string('pdf_hash', 128)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();

            $table->index(['partner_id', 'agreement_version'], 'part_agreements_partner_version_idx');
        });

        Schema::create('partner_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_type', 32)->default('system');
            $table->string('action')->index();
            $table->string('ip_address', 64)->nullable();
            $table->text('user_agent')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_audit_logs');
        Schema::dropIfExists('partner_agreements');
        Schema::dropIfExists('partner_commissions');
        Schema::dropIfExists('partner_payouts');
        Schema::dropIfExists('partner_referred_users');
        Schema::dropIfExists('partner_referral_clicks');
        Schema::dropIfExists('partner_registration_verifications');
        Schema::dropIfExists('partners');
    }
};
