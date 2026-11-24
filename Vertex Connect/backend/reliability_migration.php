<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('vc_messages',function(Blueprint $t){$t->string('request_id',191)->nullable();$t->string('reply_to',191)->nullable();$t->text('failure_reason')->nullable();$t->text('header')->nullable();$t->text('footer')->nullable();$t->index(['chat_id','direction','request_id'],'vc_request_lookup');$t->index(['chat_id','sent_at','id'],'vc_chronological');});
  Schema::create('vc_events',function(Blueprint $t){$t->id();$t->string('fingerprint',64)->unique();$t->string('direction',12);$t->string('source',12);$t->longText('payload');$t->string('state',20)->default('pending');$t->unsignedInteger('attempts')->default(0);$t->unsignedBigInteger('available_at');$t->unsignedBigInteger('received_at');$t->text('error')->nullable();$t->index(['state','available_at']);});
  Schema::create('vc_sync_runs',function(Blueprint $t){$t->id();$t->string('kind',40);$t->string('state',20);$t->unsignedBigInteger('started_at');$t->unsignedBigInteger('finished_at')->nullable();$t->text('summary')->nullable();});
 }
 public function down(): void {throw new RuntimeException('Vertex Connect history-preserving migration: restore a verified backup instead of destructive rollback.');}
};
