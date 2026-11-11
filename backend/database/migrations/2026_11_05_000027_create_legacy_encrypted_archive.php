<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('billing_legacy_tokens',function(Blueprint $t){
            $t->id();$t->char('purchase_token_hash',64)->unique();$t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->string('legacy_purchase_id',128);$t->string('status',24)->default('awaiting_provider');
            $t->timestamps();
        });
        Schema::create('billing_legacy_records',function(Blueprint $t){
            $t->id();$t->foreignId('mapping_id')->unique()->constrained('billing_legacy_mappings')->restrictOnDelete();
            $t->longText('payload_ciphertext');$t->timestamps();
        });
    }
    public function down():void {Schema::dropIfExists('billing_legacy_records');Schema::dropIfExists('billing_legacy_tokens');}
};
