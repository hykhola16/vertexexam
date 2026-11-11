<?php
use App\Domain\Recovery\RecoveryEvidenceLineage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Part 11 deep audit: prevent cross-session response linkage and migrate legacy global
 * recovery evidence signatures to concept-scoped signatures without changing status/history.
 */
return new class extends Migration {
    public function up():void {
        // Legacy Part 11 computed one digest for the entire exam. Convert only if the
        // stored value matches that exact historical run; never 'repair' modified evidence.
        $cache=[];
        DB::table('student_concept_recovery_states')->select(['id','weakness_run_id','concept_id','evidence_lineage_sha256'])
            ->orderBy('id')->chunkById(200,function($states)use(&$cache):void {
                foreach($states as $state){
                    $runId=(int)$state->weakness_run_id;
                    if(!isset($cache[$runId])){
                        $run=DB::table('weakness_analysis_runs')->where('id',$runId)->first(['engine_version_id']);
                        if(!$run)throw new RuntimeException('RECOVERY_LEGACY_RUN_NOT_FOUND: '.$runId);
                        $items=DB::table('weakness_evidence_items')->where('run_id',$runId)
                            ->orderBy('result_item_id')->limit(30001)->get([
                                'result_item_id','result_revision_id','concept_id','question_sha256',
                                'classification','difficulty','independent_answer']);
                        if($items->count()>30000)throw new RuntimeException('RECOVERY_LEGACY_LINEAGE_SCAN_LIMIT');
                        $groups=[];$all=[];
                        foreach($items as $item){
                            $row=(array)$item;$all[]=$row;
                            $groups[(int)$item->concept_id][]=$row;
                        }
                        $cache[$runId]=['version'=>(int)$run->engine_version_id,
                            'legacy'=>RecoveryEvidenceLineage::sha((int)$run->engine_version_id,$all),
                            'groups'=>$groups];
                        if(count($cache)>24)unset($cache[array_key_first($cache)]);
                    }
                    $item=$cache[$runId];
                    if(!hash_equals($item['legacy'],(string)$state->evidence_lineage_sha256))continue;
                    $new=RecoveryEvidenceLineage::sha($item['version'],
                        $item['groups'][(int)$state->concept_id]??[]);
                    DB::table('student_concept_recovery_states')->where('id',$state->id)
                        ->where('evidence_lineage_sha256',$item['legacy'])
                        ->update(['evidence_lineage_sha256'=>$new]);
                }
            });
        // SQLite does not support ALTER TABLE adding composite FKs reliably. Runtime
        // scope checks still apply there; production MySQL gets database enforcement.
        if(DB::getDriverName()!=='mysql')return;
        Schema::table('recovery_session_questions',function(Blueprint $t):void {
            $t->unique(['id','session_id'],'uq_recovery_question_session');
        });
        Schema::table('recovery_revision_schedules',function(Blueprint $t):void {
            $t->unique(['id','state_id'],'uq_recovery_schedule_state');
        });
        Schema::table('recovery_responses',function(Blueprint $t):void {
            $t->foreign(['question_id','session_id'],'fk_recovery_response_session')
                ->references(['id','session_id'])->on('recovery_session_questions')->restrictOnDelete();
        });
        Schema::table('recovery_save_receipts',function(Blueprint $t):void {
            $t->foreign(['question_id','session_id'],'fk_recovery_save_session')
                ->references(['id','session_id'])->on('recovery_session_questions')->restrictOnDelete();
        });
        Schema::table('recovery_sessions',function(Blueprint $t):void {
            $t->foreign(['schedule_id','state_id'],'fk_recovery_schedule_same_state')
                ->references(['id','state_id'])->on('recovery_revision_schedules')->restrictOnDelete();
        });
    }
    public function down():void {
        if(DB::getDriverName()!=='mysql')return;
        Schema::table('recovery_sessions',fn(Blueprint $t)=>$t->dropForeign('fk_recovery_schedule_same_state'));
        Schema::table('recovery_save_receipts',fn(Blueprint $t)=>$t->dropForeign('fk_recovery_save_session'));
        Schema::table('recovery_responses',fn(Blueprint $t)=>$t->dropForeign('fk_recovery_response_session'));
        Schema::table('recovery_revision_schedules',fn(Blueprint $t)=>$t->dropUnique('uq_recovery_schedule_state'));
        Schema::table('recovery_session_questions',fn(Blueprint $t)=>$t->dropUnique('uq_recovery_question_session'));
        // Legacy signatures are intentionally not restored: old whole-exam lineage
        // causes unrelated-concept false invalidation; use database backup for rollback.
    }
};
