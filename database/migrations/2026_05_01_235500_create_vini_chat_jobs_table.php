<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vini_chat_jobs')) {
            return;
        }

        Schema::create('vini_chat_jobs', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('session_id');
            $table->string('request_id', 64)->index();
            $table->string('status', 20)->default('pending');
            $table->json('response')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'session_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vini_chat_jobs');
    }
};
