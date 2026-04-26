<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_alert_settings', function (Blueprint $table) {
            $table->id();
            $table->string('admin_email');
            $table->unsignedTinyInteger('cpu_threshold')->default(60);
            $table->unsignedTinyInteger('ram_threshold')->default(75);
            $table->unsignedTinyInteger('disk_threshold')->default(80);
            $table->unsignedSmallInteger('alert_cooldown_minutes')->default(15);
            $table->boolean('enable_email_alerts')->default(true);
            $table->unsignedSmallInteger('error_threshold')->default(5);
            $table->unsignedSmallInteger('payment_failure_threshold')->default(3);
            $table->unsignedSmallInteger('ai_failure_threshold')->default(5);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_alert_settings');
    }
};
