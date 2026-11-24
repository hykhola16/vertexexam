<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
 Schema::create('vc_settings',function(Blueprint $t){$t->string('key')->primary();$t->text('value');});
 Schema::create('vc_chats',function(Blueprint $t){$t->id();$t->string('sender',16);$t->string('customer',16);$t->string('name')->default('');$t->unsignedBigInteger('last_inbound')->default(0);$t->unsignedBigInteger('last_activity')->default(0);$t->unsignedBigInteger('last_read_id')->default(0);$t->unique(['sender','customer']);$t->index('last_activity');});
 Schema::create('vc_messages',function(Blueprint $t){$t->id();$t->foreignId('chat_id')->constrained('vc_chats')->cascadeOnDelete();$t->string('direction',3);$t->string('kind',32);$t->text('body');$t->text('media_url')->nullable();$t->text('buttons')->nullable();$t->string('provider_id',191)->nullable();$t->uuid('client_id')->nullable()->unique();$t->string('status',24);$t->unsignedBigInteger('sent_at');$t->unique(['chat_id','direction','provider_id']);$t->index(['chat_id','id']);});
 }
 public function down(): void {Schema::dropIfExists('vc_messages');Schema::dropIfExists('vc_chats');Schema::dropIfExists('vc_settings');}
};
