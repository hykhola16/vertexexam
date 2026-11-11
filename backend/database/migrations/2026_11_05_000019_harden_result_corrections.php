<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/** Global, version-scoped answer-key corrections. Results are held during reconciliation. */
return new class extends Migration {
    public function up():void {
        Schema::create('mock_answer_key_corrections',function(Blueprint $t):void {
            $t->id();
            $t->foreignId('mock_test_version_id')->constrained('mock_test_versions')->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->json('answer_key_overrides');
            $t->char('overrides_sha256',64);
            $t->string('status',16)->default('processing');
            $t->string('reason',300);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('last_error',160)->nullable();
            $t->timestamp('created_at');
            $t->timestamp('completed_at')->nullable();
            $t->unique(['mock_test_version_id','revision'],'uq_paper_correction_revision');
            $t->index(['status','id'],'idx_paper_correction_pending');
        });
        Schema::table('test_result_disputes',function(Blueprint $t):void {
            $t->foreignId('correction_batch_id')->nullable()->constrained('mock_answer_key_corrections')->restrictOnDelete();
            $t->timestamp('resolved_at')->nullable();
        });
        Schema::table('test_result_revisions',function(Blueprint $t):void {
            $t->unsignedInteger('paper_correction_revision')->default(0)->after('revision_no');
        });
        Schema::create('test_result_live_windows',function(Blueprint $t):void {
            $t->id();$t->foreignId('mock_test_version_id')->unique()->constrained('mock_test_versions')->restrictOnDelete();
            $t->timestamp('starts_at');$t->timestamp('ends_at');
            $t->timestamp('result_releases_at')->nullable();
            $t->string('status',18)->default('scheduled');
            $t->unsignedInteger('schedule_revision');
            $t->timestamps();
        });
        // Backfill already-scheduled Part 06 live versions during upgrade.
        DB::table('mock_test_schedules')->orderBy('id')->chunkById(200,function($schedules):void {
            foreach($schedules as $row){
                DB::table('test_result_live_windows')->insert([
                    'mock_test_version_id'=>$row->mock_test_version_id,
                    'starts_at'=>$row->starts_at,'ends_at'=>$row->ends_at,
                    'result_releases_at'=>$row->result_releases_at,
                    'status'=>$row->status,'schedule_revision'=>$row->revision,
                    'created_at'=>now('UTC'),'updated_at'=>now('UTC'),
                ]);
            }
        });
        Schema::table('test_results',function(Blueprint $t):void {
            $t->index(['mock_test_version_id','current_revision_id'],'idx_results_version_current');
        });
    }
    public function down():void {
        Schema::table('test_results',fn(Blueprint $t)=>$t->dropIndex('idx_results_version_current'));
        Schema::table('test_result_revisions',fn(Blueprint $t)=>$t->dropColumn('paper_correction_revision'));
        Schema::table('test_result_disputes',function(Blueprint $t):void {
            $t->dropConstrainedForeignId('correction_batch_id');
            $t->dropColumn('resolved_at');
        });
        Schema::dropIfExists('test_result_live_windows');
        Schema::dropIfExists('mock_answer_key_corrections');
    }
};
