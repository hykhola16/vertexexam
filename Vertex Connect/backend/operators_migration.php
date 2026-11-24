<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('vc_operators',function(Blueprint $t){$t->id();$t->string('name',100);$t->string('token_hash',64)->unique();$t->text('senders');$t->unsignedBigInteger('expires_at');$t->unsignedBigInteger('revoked_at')->nullable();$t->unsignedBigInteger('created_at');});
  Schema::table('vc_messages',function(Blueprint $t){$t->unsignedBigInteger('operator_id')->nullable();});
 }
 public function down():void {throw new RuntimeException('Non-destructive upgrade; restore verified backup for rollback.');}
};
