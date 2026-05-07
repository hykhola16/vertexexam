<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_update_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('public_token')->unique();
            $table->string('status')->default('pending');
            $table->string('requested_from')->nullable();
            $table->string('delivery_channel')->nullable();
            $table->string('delivery_destination')->nullable();
            $table->string('requested_phone')->nullable();
            $table->string('requested_phone_country_code', 8)->nullable();
            $table->string('requested_normalized_phone')->nullable();
            $table->json('pending_payload')->nullable();
            $table->string('otp_hash')->nullable();
            $table->dateTime('otp_expires_at')->nullable();
            $table->dateTime('otp_last_sent_at')->nullable();
            $table->dateTime('resend_available_at')->nullable();
            $table->unsignedInteger('send_count')->default(0);
            $table->unsignedInteger('verify_attempt_count')->default(0);
            $table->dateTime('verified_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_update_verifications');
    }
};
