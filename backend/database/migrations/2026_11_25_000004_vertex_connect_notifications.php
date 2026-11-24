<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('vc_notification_devices',function(Blueprint $t){$t->id();$t->string('principal',64);$t->uuid('device_uuid');$t->unsignedBigInteger('floor_id');$t->unsignedBigInteger('last_seen_at');$t->unique(['principal','device_uuid'],'vc_notify_principal_device');});
  Schema::create('vc_notification_receipts',function(Blueprint $t){$t->foreignId('device_id')->constrained('vc_notification_devices')->cascadeOnDelete();$t->foreignId('message_id')->constrained('vc_messages')->cascadeOnDelete();$t->unsignedBigInteger('acked_at');$t->primary(['device_id','message_id'],'vc_notify_receipt_pk');});
  Schema::table('vc_messages',function(Blueprint $t){$t->index(['direction','id'],'vc_notify_inbound_id');});
 }
 public function down(): void {Schema::table('vc_messages',fn(Blueprint $t)=>$t->dropIndex('vc_notify_inbound_id'));Schema::dropIfExists('vc_notification_receipts');Schema::dropIfExists('vc_notification_devices');}
};
