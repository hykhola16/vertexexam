<?php
/** PHP portable behavioral audit of ordered revision stages and fresh-practice evidence. */
require_once __DIR__.'/../app/Domain/Recovery/RecoveryRevisionPlan.php';
require_once __DIR__.'/../app/Domain/Recovery/RecoveryPracticeEvidence.php';
require_once __DIR__.'/../app/Domain/Recovery/RecoveryEvidenceLineage.php';
use App\Domain\Recovery\{RecoveryRevisionPlan as Plan,RecoveryPracticeEvidence as Evidence,RecoveryEvidenceLineage as Lineage};
$n=0;
function checkAudit(bool $yes,string $why):void{global $n;$n++;if(!$yes)throw new RuntimeException('FAILED: '.$why);}
function noDue(array $rows,string $status='provisional',bool $stale=false):void {
    checkAudit(Plan::nextDue($rows,$status,$stale,new DateTimeImmutable('2026-11-16T00:00:00Z'))===null,'must not offer due stage');
}
$now=new DateTimeImmutable('2026-11-16T00:00:00Z');
$stages=[];foreach([1,3,7,15] as $day)$stages[]=['id'=>$day,'day_offset'=>$day,'status'=>'pending','due_at'=>'2026-11-10T00:00:00Z'];
$one=Plan::nextDue($stages,'provisional',false,$now);
checkAudit($one['day_offset']===1&&$one['mode']==='revision','day1 first');
$stages[0]['status']='completed';$stage=Plan::nextDue($stages,'provisional',false,$now);
checkAudit($stage['day_offset']===3,'day3 after day1');
$stages[1]['status']='completed';$stage=Plan::nextDue($stages,'provisional',false,$now);
checkAudit($stage['day_offset']===7,'day7 after day3');
$stages[2]['status']='completed';$stage=Plan::nextDue($stages,'provisional',false,$now);
checkAudit($stage['day_offset']===15&&$stage['mode']==='recovery','day15 only after all earlier completed');
$stages[3]['status']='completed';noDue($stages);
$stages[3]['status']='pending';noDue($stages,'verified');noDue($stages,'provisional',true);
$stages[0]['status']='pending';noDue(array_slice($stages,1));
$stages[0]['status']='failed';noDue($stages);
$stages[0]['status']='pending';$stages[0]['due_at']='2026-11-20T00:00:00Z';noDue($stages);
$stages[0]['due_at']='';noDue($stages);
$stages[0]['due_at']='2026-11-10T00:00:00Z';$stages[]=$stages[0];noDue($stages);
$stages=array_slice($stages,0,4);$stages[0]['day_offset']=2;noDue($stages);
// First successful observation, not the last repeated answer, establishes new evidence.
$a=hash('sha256','A');$b=hash('sha256','B');$c=hash('sha256','C');$d=hash('sha256','D');
$entry=[];
foreach([[$a,100],[$b,101],[$c,102],[$a,200],[$b,203],[$d,208]] as [$hash,$time])
    $entry=Evidence::record($entry,$hash,$time);
$sum=Evidence::summarize($entry,150);
checkAudit($sum['independent_correct']===4,'four distinct content fingerprints');
checkAudit($sum['new_correct_since']===1,'repeated earlier two do not count fresh');
checkAudit($sum['last_correct_at']===208,'last successful practice timestamp still advances');
checkAudit(Evidence::summarize($entry,208)['new_correct_since']===0,'strict since');
checkAudit(Evidence::summarize($entry)['new_correct_since']===0,'no baseline does not invent fresh');
$entry=Evidence::record($entry,$c,90);
checkAudit(Evidence::summarize($entry,150)['new_correct_since']===1,'first seen is earliest time');
try{Evidence::record($entry,'bad',5);throw new RuntimeException('Expected bad hash');}
catch(DomainException $e){checkAudit($e->getMessage()==='RECOVERY_INVALID_PRACTICE_OBSERVATION','bad hash rejected');}
// Exam-wide lineage must NOT invalidate an unrelated concept. Each concept is independently hashed.
$a1=['result_item_id'=>1,'result_revision_id'=>2,'concept_id'=>3,'question_sha256'=>hash('sha256','one'),
    'classification'=>'correct','difficulty'=>'medium','independent_answer'=>true];
$b1=$a1;$b1['result_item_id']=2;$b1['concept_id']=4;
$concept3=Lineage::sha(7,[$a1]);$entire=Lineage::sha(7,[$a1,$b1]);
$b1['classification']='wrong';
checkAudit(Lineage::sha(7,[$a1])===$concept3,'unrelated result changes do not affect concept');
checkAudit(Lineage::sha(7,[$a1,$b1])!==$entire,'old exam-wide hash was over-sensitive');
$a1['classification']='wrong';
checkAudit(Lineage::sha(7,[$a1])!==$concept3,'related concept change does affect recovery');
checkAudit(Lineage::sha(8,[$a1])!==Lineage::sha(7,[$a1]),'engine version changes lineage');
echo "PASS: $n Part 11 revision, fresh-practice and concept-lineage assertions\n";
