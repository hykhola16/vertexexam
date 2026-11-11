<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('email_verification_challenges',function(Blueprint $t):void {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('email',191);
            $t->char('code_digest',64); // HMAC, NEVER plaintext
            $t->unsignedTinyInteger('wrong_attempts')->default(0);
            $t->string('state',20)->default('queued');
            $t->timestamp('expires_at');$t->timestamp('consumed_at')->nullable();
            $t->timestamps();$t->index(['user_id','created_at']);
        });
    }
    public function down():void {Schema::dropIfExists('email_verification_challenges');}
};
