<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        Schema::table('test_attempts',function(Blueprint $t):void {
            $t->unsignedInteger('paused_remaining_seconds')->nullable()->after('deadline_at');
        });
        Schema::table('practice_sessions',function(Blueprint $t):void {
            $t->unsignedInteger('paused_remaining_seconds')->nullable()->after('deadline_at');
        });
    }
    public function down():void {
        Schema::table('practice_sessions',fn(Blueprint $t)=>$t->dropColumn('paused_remaining_seconds'));
        Schema::table('test_attempts',fn(Blueprint $t)=>$t->dropColumn('paused_remaining_seconds'));
    }
};
