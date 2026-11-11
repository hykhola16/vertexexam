<?php
namespace Tests\Feature;

use App\Domain\Recovery\{RecoverySubmissionIntegrity,RecoveryRevisionPlan,RecoveryPracticeEvidence,RecoveryEvidenceLineage};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Laravel integration checks. Not claimed to run until vendor and database are provisioned. */
final class RecoveryDeepAuditPart11Test extends TestCase {
    use RefreshDatabase;

    public function test_pending_day_15_cannot_skip_earlier_revision_stages():void {
        $now=new \DateTimeImmutable('2026-11-16T00:00:00Z');
        $stages=[];
        foreach([1,3,7,15] as $day)$stages[]=['day_offset'=>$day,'status'=>'pending',
            'due_at'=>'2026-11-09T00:00:00Z'];
        $this->assertSame(1,RecoveryRevisionPlan::nextDue($stages,'provisional',false,$now)['day_offset']);
        foreach([0,1,2] as $i)$stages[$i]['status']='completed';
        $this->assertSame(15,RecoveryRevisionPlan::nextDue($stages,'provisional',false,$now)['day_offset']);
        $this->assertNull(RecoveryRevisionPlan::nextDue($stages,'provisional',true,$now));
    }

    public function test_repeat_of_old_question_does_not_rearm_failed_recovery():void {
        $a=hash('sha256','recovery-a');$b=hash('sha256','recovery-b');
        $e=RecoveryPracticeEvidence::record([],$a,100);
        $e=RecoveryPracticeEvidence::record($e,$a,230);
        $e=RecoveryPracticeEvidence::record($e,$b,240);
        $this->assertSame(1,RecoveryPracticeEvidence::summarize($e,200)['new_correct_since']);
    }

    public function test_official_result_correction_to_other_concept_does_not_invalidate_this_one():void {
        $a=['result_item_id'=>3,'result_revision_id'=>1,'concept_id'=>17,
            'question_sha256'=>hash('sha256','aa'),'classification'=>'correct',
            'difficulty'=>'medium','independent_answer'=>true];
        $b=$a;$b['result_item_id']=4;$b['concept_id']=18;
        $before=RecoveryEvidenceLineage::sha(1,[$a]);
        $b['classification']='wrong';
        $this->assertSame($before,RecoveryEvidenceLineage::sha(1,[$a]));
        $this->assertNotSame(RecoveryEvidenceLineage::sha(1,[$a,$b]),RecoveryEvidenceLineage::sha(1,[$a]));
    }

    public function test_mysql_enforces_recovery_response_session_relationship():void {
        if(DB::getDriverName()!=='mysql')$this->markTestSkipped('MySQL constraint test');
        $rows=DB::select(<<<'SQL'
            SELECT CONSTRAINT_NAME,COUNT(*) AS columns_checked FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='recovery_responses'
              AND CONSTRAINT_NAME='fk_recovery_response_session' AND REFERENCED_TABLE_NAME='recovery_session_questions'
              AND COLUMN_NAME IN ('question_id','session_id')
            GROUP BY CONSTRAINT_NAME
        SQL);
        $this->assertCount(1,$rows);
        $this->assertSame(2,(int)$rows[0]->columns_checked);
    }
}
