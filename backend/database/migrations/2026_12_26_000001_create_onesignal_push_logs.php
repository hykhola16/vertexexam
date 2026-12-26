<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('onesignal_push_logs', function(Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('actor_user_id')->index();
            $table->string('audience_type',16)->index();
            $table->unsignedBigInteger('target_user_id')->nullable()->index();
            $table->string('title',100);
            $table->string('message',1000);
            $table->string('provider_message_id',100)->nullable()->index();
            $table->string('status',20)->index();
            $table->string('error_code',60)->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('onesignal_push_logs'); }
};
