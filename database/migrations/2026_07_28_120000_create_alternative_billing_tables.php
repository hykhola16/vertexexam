<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alternative_billing_intents', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 40)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_order_id')->nullable()->constrained('payment_orders')->nullOnDelete();
            $table->string('package_name', 190);
            $table->string('product_id', 190);
            $table->string('base_plan_id', 190)->nullable();
            $table->string('offer_id', 190)->nullable();
            $table->string('purchase_type', 40)->default('subscription');
            $table->text('external_transaction_token');
            $table->string('external_transaction_token_hash', 64)->unique();
            $table->string('external_transaction_id', 63)->unique();
            $table->string('program', 60)->default('USER_CHOICE_BILLING');
            $table->string('country_code', 8)->default('IN');
            $table->string('currency', 8)->default('INR');
            $table->decimal('expected_amount', 10, 2);
            $table->decimal('expected_pre_tax_amount', 10, 2);
            $table->decimal('expected_tax_amount', 10, 2);
            $table->decimal('tax_rate', 8, 5)->nullable();
            $table->string('subscription_type', 30)->nullable();
            $table->string('status', 40)->default('initiated')->index();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('order_expires_at')->nullable();
            $table->timestamp('authorized_at')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->timestamp('refund_reported_at')->nullable();
            $table->timestamp('last_report_attempt_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->string('last_error_code', 120)->nullable();
            $table->text('last_error_message')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'next_retry_at'], 'alt_bill_intents_user_status_retry_idx');
            $table->index(['payment_order_id', 'status'], 'alt_bill_intents_order_status_idx');
        });

        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->string('public_id', 40)->nullable()->after('id');
            $table->foreignId('alternative_billing_intent_id')->nullable()->after('ai_coin_pack_id')->constrained('alternative_billing_intents')->nullOnDelete();
            $table->unique('public_id', 'payment_orders_public_id_unique');
        });

        DB::table('payment_orders')
            ->select(['id'])
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('payment_orders')
                        ->where('id', $row->id)
                        ->whereNull('public_id')
                        ->update([
                            'public_id' => 'PAY-'.strtoupper(Str::random(10)),
                        ]);
                }
            });

        Schema::create('cashfree_payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alternative_billing_intent_id')->nullable()->constrained('alternative_billing_intents')->nullOnDelete();
            $table->string('order_id', 255)->index();
            $table->string('cf_payment_id', 190)->unique();
            $table->string('payment_status', 40)->index();
            $table->decimal('payment_amount', 10, 2)->nullable();
            $table->string('payment_currency', 8)->default('INR');
            $table->string('payment_message', 255)->nullable();
            $table->boolean('is_captured')->default(false);
            $table->string('payload_hash', 64)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('payment_time')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['payment_order_id', 'payment_status'], 'cashfree_attempts_order_status_idx');
            $table->index(['alternative_billing_intent_id', 'payment_status'], 'cashfree_attempts_intent_status_idx');
        });

        Schema::create('external_transaction_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('alternative_billing_intent_id')->nullable()->constrained('alternative_billing_intents')->nullOnDelete();
            $table->foreignId('payment_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cashfree_payment_attempt_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30)->index();
            $table->string('status', 30)->default('pending')->index();
            $table->string('idempotency_key', 120)->unique();
            $table->string('external_transaction_id', 63)->index();
            $table->string('cashfree_refund_id', 190)->nullable()->index();
            $table->string('cashfree_refund_reference', 190)->nullable();
            $table->decimal('refund_amount', 10, 2)->nullable();
            $table->string('refund_currency', 8)->nullable();
            $table->timestamp('refund_time')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->unsignedInteger('attempt_count')->default(0);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('error_code', 120)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_retry_at'], 'ext_tx_reports_status_retry_idx');
            $table->index(['alternative_billing_intent_id', 'type'], 'ext_tx_reports_intent_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_transaction_reports');
        Schema::dropIfExists('cashfree_payment_attempts');

        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('alternative_billing_intent_id');
            $table->dropUnique('payment_orders_public_id_unique');
            $table->dropColumn('public_id');
        });

        Schema::dropIfExists('alternative_billing_intents');
    }
};
