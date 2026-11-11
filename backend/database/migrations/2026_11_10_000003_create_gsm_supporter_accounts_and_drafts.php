<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gsm_supporter_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('phone_e164',20)->unique();
            $table->string('status',20)->default('active')->index();
            $table->dateTime('phone_verified_at');
            $table->dateTime('last_login_at')->nullable();
            $table->timestamps();
        });
        Schema::create('gsm_supporter_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('supporter_account_id')->constrained('gsm_supporter_accounts')->cascadeOnDelete();
            $table->string('token_digest',64)->unique();
            $table->string('ip_address',45)->nullable();
            $table->string('user_agent',255)->nullable();
            $table->dateTime('last_seen_at');
            $table->dateTime('expires_at')->index();
            $table->timestamps();
        });
        Schema::create('gsm_registration_drafts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('supporter_account_id')->constrained('gsm_supporter_accounts')->cascadeOnDelete();
            $table->foreignId('district_id')->nullable()->constrained('gsm_districts')->restrictOnDelete();
            $table->foreignId('block_id')->nullable()->constrained('gsm_blocks')->restrictOnDelete();
            $table->foreignId('village_group_id')->nullable()->constrained('gsm_village_groups')->restrictOnDelete();
            $table->string('custom_village_name',160)->nullable();
            $table->string('supporter_name',160)->nullable();
            $table->string('supporter_role',32)->nullable();
            $table->string('email',191)->nullable();
            $table->string('supporter_photo_path',500)->nullable();
            $table->string('supporter_photo_mime',40)->nullable();
            $table->unsignedInteger('supporter_photo_size')->nullable();
            $table->unsignedInteger('amount_paise')->nullable();
            $table->boolean('public_recognition_consent')->default(false);
            $table->boolean('banner_photo_consent')->default(false);
            $table->string('policy_version',48)->nullable();
            $table->dateTime('terms_accepted_at')->nullable();
            $table->string('status',32)->default('location_pending')->index();
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->uuid('contribution_id')->nullable()->unique();
            $table->text('contribution_secret_ciphertext')->nullable();
            $table->dateTime('details_completed_at')->nullable();
            $table->dateTime('payment_started_at')->nullable();
            $table->dateTime('last_activity_at')->index();
            $table->timestamps();
            $table->index(['supporter_account_id','status']);
        });
        Schema::table('gsm_contributions', function (Blueprint $table): void {
            $table->foreignId('supporter_account_id')->nullable()->after('id')->constrained('gsm_supporter_accounts')->nullOnDelete();
            $table->uuid('gsm_draft_id')->nullable()->after('supporter_account_id')->index();
            $table->boolean('banner_photo_consent')->default(false)->after('public_recognition_consent');
            $table->timestamp('banner_photo_consented_at')->nullable()->after('public_recognition_consented_at');
        });
    }

    public function down(): void
    {
        Schema::table('gsm_contributions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('supporter_account_id');
            $table->dropColumn(['gsm_draft_id','banner_photo_consent','banner_photo_consented_at']);
        });
        Schema::dropIfExists('gsm_registration_drafts');
        Schema::dropIfExists('gsm_supporter_sessions');
        Schema::dropIfExists('gsm_supporter_accounts');
    }
};
