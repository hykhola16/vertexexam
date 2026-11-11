<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Capture the student tier at actual session creation, never infer it from current premium state.
 * Historical rows remain NULL (unknown), retaining original evidence without inventing tier.
 */
return new class extends Migration {
    public function up():void {
        Schema::table('test_attempts',static function(Blueprint $t):void {
            $t->string('access_tier_at_start',16)->nullable()->after('status');
            $t->index(['user_id','access_tier_at_start','started_at'],'idx_attempt_tier_started');
        });
        Schema::table('practice_sessions',static function(Blueprint $t):void {
            $t->string('access_tier_at_start',16)->nullable()->after('status');
            $t->index(['user_id','access_tier_at_start','started_at'],'idx_practice_tier_started');
        });
    }
    public function down():void {
        Schema::table('practice_sessions',static function(Blueprint $t):void {
            $t->dropIndex('idx_practice_tier_started');$t->dropColumn('access_tier_at_start');
        });
        Schema::table('test_attempts',static function(Blueprint $t):void {
            $t->dropIndex('idx_attempt_tier_started');$t->dropColumn('access_tier_at_start');
        });
    }
};
