<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        Schema::table('test_submission_receipts',function(Blueprint $table):void {
            // Nullable for receipts written before this migration; new Part 07 receipts always populate.
            $table->json('responses_snapshot')->nullable();
            $table->unsignedTinyInteger('snapshot_schema_version')->nullable();
            $table->unsignedSmallInteger('not_visited_count')->default(0);
        });
    }
    public function down():void {
        Schema::table('test_submission_receipts',fn(Blueprint $table)=>
            $table->dropColumn(['responses_snapshot','snapshot_schema_version','not_visited_count']));
    }
};
