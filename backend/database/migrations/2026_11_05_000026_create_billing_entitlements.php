<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('billing_plans',function(Blueprint $t){
            $t->id();$t->string('slug',32)->unique();$t->string('name',80);$t->unsignedSmallInteger('duration_days');
            $t->unsignedInteger('web_price_paise');$t->char('currency',3)->default('INR');
            $t->string('play_product_id',100)->unique();$t->string('play_base_plan_id',100);
            $t->boolean('active')->default(true);$t->timestamps();
        });
        Schema::create('billing_orders',function(Blueprint $t){
            $t->uuid('id')->primary();$t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('billing_plan_id')->constrained('billing_plans')->restrictOnDelete();
            $t->string('provider',20)->default('cashfree');$t->unsignedInteger('amount_paise');
            $t->char('currency',3)->default('INR');$t->string('status',20)->default('created')->index();
            $t->string('cf_order_id',65)->nullable()->unique();$t->string('cf_payment_id',100)->nullable()->unique();
            $t->string('cf_payment_session_ciphertext',4096)->nullable();$t->timestamp('paid_at')->nullable();
            $t->text('external_transaction_token_ciphertext')->nullable();
            $t->string('external_transaction_id',63)->nullable()->unique();
            $t->string('external_transaction_tax_state',80)->nullable();
            $t->string('external_report_status',24)->default('not_applicable')->index();
            $t->timestamp('external_reported_at')->nullable();
            $t->timestamps();$t->index(['user_id','created_at']);
        });
        Schema::create('billing_purchases',function(Blueprint $t){
            $t->id();$t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('billing_plan_id')->constrained('billing_plans')->restrictOnDelete();
            $t->string('provider',24);$t->char('provider_ref_hash',64);
            $t->text('token_ciphertext')->nullable();$t->uuid('billing_order_id')->nullable();
            $t->foreign('billing_order_id')->references('id')->on('billing_orders')->nullOnDelete();
            $t->string('product_id',100)->nullable();$t->string('provider_state',80)->nullable();
            $t->string('status',20)->default('pending');$t->timestamp('starts_at')->nullable();
            $t->timestamp('expires_at')->nullable()->index();$t->timestamp('revoked_at')->nullable();
            $t->timestamp('last_verified_at')->nullable();$t->string('provider_order_id',130)->nullable();
            $t->json('provider_summary')->nullable();$t->timestamps();
            $t->unique(['provider','provider_ref_hash']);$t->index(['user_id','status','expires_at']);
        });
        Schema::create('billing_provider_events',function(Blueprint $t){
            $t->id();$t->string('provider',24);$t->char('event_key_hash',64);$t->string('event_type',100);
            $t->text('token_ciphertext')->nullable();$t->string('reference',130)->nullable();
            $t->string('status',22)->default('received')->index();$t->unsignedSmallInteger('attempts')->default(0);
            $t->text('last_error')->nullable();$t->timestamp('processed_at')->nullable();$t->timestamps();
            $t->unique(['provider','event_key_hash']);
        });
        Schema::create('billing_legacy_mappings',function(Blueprint $t){
            $t->id();$t->string('source',60);$t->string('entity',70);$t->string('legacy_id',128);
            $t->string('target_type',80)->nullable();$t->unsignedBigInteger('target_id')->nullable();
            $t->string('status',24)->default('review');$t->char('source_row_sha256',64);
            $t->string('reason',240)->nullable();$t->timestamps();$t->unique(['source','entity','legacy_id']);
        });
        Schema::create('billing_migration_batches',function(Blueprint $t){
            $t->id();$t->string('source',60);$t->string('batch_sha256',64)->unique();
            $t->string('status',24)->default('dry_run');$t->json('counts')->nullable();
            $t->text('report_path')->nullable();$t->timestamps();
        });
        Schema::create('billing_policy',function(Blueprint $t){
            $t->id();$t->string('key',80)->unique();$t->string('value',240);$t->timestamps();
        });
    }
    public function down():void {foreach(['billing_policy','billing_migration_batches','billing_legacy_mappings','billing_provider_events','billing_purchases','billing_orders','billing_plans'] as $t)Schema::dropIfExists($t);}
};
