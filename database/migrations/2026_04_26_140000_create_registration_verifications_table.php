<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_verifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_token')->unique();
            $table->string('status', 24)->default('pending');
            $table->string('name');
            $table->string('email')->index();
            $table->string('phone', 25);
            $table->string('normalized_phone', 32)->index();
            $table->foreignId('selected_exam_id')->nullable()->constrained('exams')->nullOnDelete();
            $table->string('referral_code', 64)->nullable();
            $table->string('password_hash');
            $table->dateTime('terms_accepted_at')->nullable();
            $table->string('delivery_channel', 16)->nullable();
            $table->string('delivery_destination', 190)->nullable();
            $table->string('otp_hash');
            $table->dateTime('otp_expires_at');
            $table->dateTime('otp_last_sent_at')->nullable();
            $table->dateTime('resend_available_at')->nullable();
            $table->unsignedTinyInteger('send_count')->default(0);
            $table->unsignedTinyInteger('verify_attempt_count')->default(0);
            $table->dateTime('verified_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['normalized_phone', 'status']);
            $table->index(['email', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_verifications');
    }
};
