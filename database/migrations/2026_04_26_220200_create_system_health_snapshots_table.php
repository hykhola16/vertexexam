<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_health_snapshots', function (Blueprint $table) {
            $table->id();
            $table->decimal('cpu_usage', 5, 2)->nullable();
            $table->decimal('ram_usage', 5, 2)->nullable();
            $table->decimal('disk_usage', 5, 2)->nullable();
            $table->string('queue_status', 32)->default('unknown');
            $table->string('db_status', 32)->default('unknown');
            $table->unsignedInteger('recent_500_errors')->default(0);
            $table->unsignedInteger('payment_failures')->default(0);
            $table->unsignedInteger('ai_api_failures')->default(0);
            $table->timestamp('checked_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_health_snapshots');
    }
};
