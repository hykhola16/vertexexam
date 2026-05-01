<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_reset_verifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_token')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->string('email')->index();
            $table->string('phone', 25)->nullable();
            $table->string('phone_country_code', 8)->default('+91');
            $table->string('normalized_phone', 32)->nullable()->index();
            $table->string('otp_hash')->nullable();
            $table->timestamp('otp_expires_at')->nullable();
            $table->timestamp('otp_last_sent_at')->nullable();
            $table->timestamp('resend_available_at')->nullable();
            $table->unsignedSmallInteger('send_count')->default(0);
            $table->unsignedSmallInteger('verify_attempt_count')->default(0);
            $table->timestamp('verified_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['email', 'status']);
            $table->index(['normalized_phone', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_verifications');
    }
};
