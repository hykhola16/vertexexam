<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_play_rtdn_messages', function (Blueprint $table) {
            $table->id();
            $table->string('message_id', 191)->unique();
            $table->string('package_name', 190);
            $table->string('notification_category', 80);
            $table->unsignedInteger('notification_type')->nullable();
            $table->string('purchase_token_hash', 64)->nullable()->index();
            $table->text('purchase_token_encrypted')->nullable();
            $table->string('status', 32)->default('received')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('last_error', 190)->nullable();
            $table->json('payload');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_play_rtdn_messages');
    }
};
