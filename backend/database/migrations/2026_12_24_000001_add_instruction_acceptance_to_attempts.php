<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('test_attempts',function(Blueprint $t):void {
            $t->unsignedBigInteger('instruction_version_id')->nullable();
            $t->timestamp('instructions_accepted_at')->nullable();
            $t->foreign('instruction_version_id','fk_attempt_instruction_version')
                ->references('id')->on('mock_test_versions')->restrictOnDelete();
        });
    }
    public function down():void {
        Schema::table('test_attempts',function(Blueprint $t):void {
            $t->dropForeign('fk_attempt_instruction_version');
            $t->dropColumn(['instruction_version_id','instructions_accepted_at']);
        });
    }
};
