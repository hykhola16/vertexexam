<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_app_error_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('platform', 20)->default('android')->index();
            $table->string('severity', 20)->default('error')->index();
            $table->string('category', 80)->default('runtime_error')->index();
            $table->string('fingerprint', 64)->index();
            $table->string('screen', 80)->nullable()->index();
            $table->string('action', 120)->nullable();
            $table->string('app_version', 40)->nullable()->index();
            $table->string('app_build', 40)->nullable();
            $table->string('release_channel', 40)->nullable();
            $table->string('error_class', 255)->nullable();
            $table->text('message');
            $table->longText('stack_trace')->nullable();
            $table->json('context')->nullable();
            $table->json('device')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->unsignedInteger('occurrence_count')->default(1);
            $table->timestamp('first_seen_at')->nullable()->index();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamp('reviewed_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_app_error_reports');
    }
};
