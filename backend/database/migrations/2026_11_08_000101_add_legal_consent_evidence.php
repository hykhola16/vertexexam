<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('public_contact_inquiries',function(Blueprint $table):void {
            $table->string('category',24)->default('general');
            $table->string('privacy_notice_version',48)->nullable();
            $table->timestamp('privacy_notice_acknowledged_at')->nullable();
        });
        Schema::table('gsm_contributions',function(Blueprint $table):void {
            $table->string('policy_version',48)->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->timestamp('public_recognition_consented_at')->nullable();
        });
    }
    public function down():void {
        Schema::table('gsm_contributions',fn(Blueprint $table)=>$table->dropColumn(['policy_version','terms_accepted_at','public_recognition_consented_at']));
        Schema::table('public_contact_inquiries',fn(Blueprint $table)=>$table->dropColumn(['category','privacy_notice_version','privacy_notice_acknowledged_at']));
    }
};
