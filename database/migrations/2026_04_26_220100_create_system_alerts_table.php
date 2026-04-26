<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('alert_key')->index();
            $table->string('title');
            $table->text('message');
            $table->string('severity', 24)->default('info')->index();
            $table->string('status', 24)->default('open')->index();
            $table->string('source', 80)->nullable()->index();
            $table->string('metric_value')->nullable();
            $table->timestamp('cooldown_until')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_alerts');
    }
};
