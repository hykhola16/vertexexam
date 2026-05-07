<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_deletion_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->string('source', 24)->default('website');
            $table->string('user_name');
            $table->string('user_email')->index();
            $table->string('user_phone', 25)->nullable();
            $table->dateTime('requested_at')->index();
            $table->dateTime('scheduled_for')->index();
            $table->dateTime('withdrawn_at')->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_for'], 'account_delete_status_schedule_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_deletion_requests');
    }
};
