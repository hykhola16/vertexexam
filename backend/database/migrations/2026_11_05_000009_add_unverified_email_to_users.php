<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('users',function(Blueprint $t):void {
            // A phone-verified student must not reserve another person's email until email OTP succeeds.
            $t->string('pending_email',191)->nullable();
        });
    }
    public function down():void {
        Schema::table('users',function(Blueprint $t):void {$t->dropColumn('pending_email');});
    }
};
