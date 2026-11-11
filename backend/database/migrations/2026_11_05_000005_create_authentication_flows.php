<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('otp_challenges', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('phone_e164',20)->index();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('purpose',32)->index();
            $t->string('code_digest',64);
            $t->text('payload_ciphertext')->nullable();
            $t->string('state',20)->default('queued')->index();
            $t->unsignedInteger('generation')->default(1);
            $t->unsignedTinyInteger('wrong_attempts')->default(0);
            $t->unsignedTinyInteger('send_count')->default(1);
            $t->timestamp('last_requested_at');
            $t->timestamp('expires_at');
            $t->timestamp('consumed_at')->nullable();
            $t->timestamps();
            $t->index(['phone_e164','purpose','created_at']);
        });
        Schema::create('otp_delivery_attempts', function (Blueprint $t): void {
            $t->id();
            $t->uuid('challenge_id');
            $t->foreign('challenge_id')->references('id')->on('otp_challenges')->cascadeOnDelete();
            $t->unsignedInteger('generation');
            $t->string('channel',16)->default('whatsapp');
            $t->string('provider',32)->default('msg91');
            $t->string('status',24);
            $t->string('provider_request_id',120)->nullable();
            $t->string('failure_code',80)->nullable();
            $t->timestamps();
            $t->unique(['challenge_id','generation','channel']);
        });
        Schema::create('password_reset_grants', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('token_digest',64)->unique();
            $t->timestamp('expires_at');
            $t->timestamp('consumed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('auth_device_sessions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('personal_access_token_id')->unique();
            $t->string('device_name',100);
            $t->string('ip_address',45)->nullable();
            $t->string('user_agent',255)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
        });
        Schema::create('user_exam_preferences', function(Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('exam_slug',80);
            $t->boolean('is_primary')->default(true);
            $t->timestamps();
            $t->unique(['user_id','exam_slug']);
        });
        Schema::create('user_consents', function(Blueprint $t): void {
            $t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('consent_type',40);$t->string('document_version',40);
            $t->timestamp('accepted_at');$t->timestamps();
        });
        Schema::create('account_deletion_requests', function(Blueprint $t): void {
            $t->id();$t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('status',32)->default('pending');$t->timestamp('requested_at');
            $t->timestamp('processed_at')->nullable();$t->timestamps();
            $t->index(['status','requested_at']);
        });
        Schema::create('auth_security_events', function(Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('event_type',64)->index();
            $t->char('phone_fingerprint',64)->nullable();
            $t->string('ip_address',45)->nullable();
            $t->timestamps();
            $t->index(['event_type','created_at']);
        });
    }
    public function down(): void {
        foreach(['account_deletion_requests','user_consents','auth_security_events','user_exam_preferences','auth_device_sessions','password_reset_grants','otp_delivery_attempts','otp_challenges'] as $table) Schema::dropIfExists($table);
    }
};
