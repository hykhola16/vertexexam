<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('integration_activity_logs', function(Blueprint $t): void {
            $t->id();
            $t->string('provider', 24)->index();
            $t->string('action', 70);
            $t->string('status', 24)->index(); // accepted is not delivered
            $t->char('recipient_hash', 64)->nullable();
            $t->string('provider_request_id', 128)->nullable();
            $t->string('error_code', 70)->nullable(); // fixed category, no raw exception or secrets
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['provider','created_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('integration_activity_logs'); }
};
