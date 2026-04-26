<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whats_app_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 32);
            $table->string('template_name', 120);
            $table->string('template_category', 32)->nullable();
            $table->string('recipient_phone', 32);
            $table->string('normalized_phone', 32)->nullable();
            $table->string('status', 24)->default('queued');
            $table->string('provider_message_id', 191)->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->text('error_message')->nullable();
            $table->json('context')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['template_name', 'status']);
            $table->index(['user_id', 'template_name']);
            $table->index(['normalized_phone', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whats_app_logs');
    }
};
