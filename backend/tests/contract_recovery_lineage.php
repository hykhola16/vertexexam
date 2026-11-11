<?php
/** Portable invariance test: day-anchor must not invalidate unchanged result evidence. */
require_once __DIR__.'/../app/Domain/Recovery/RecoveryEvidenceLineage.php';
use App\Domain\Recovery\RecoveryEvidenceLineage as L;
$n=0;
function ok(bool $condition,string $message):void {global $n;$n++;if(!$condition)throw new RuntimeException($message);}
$rows=[];
foreach(range(1,12) as $i)$rows[]=['result_item_id'=>$i,'result_revision_id'=>17,'concept_id'=>5,
    'question_sha256'=>hash('sha256','q'.$i),'classification'=>$i%2?'correct':'wrong',
    'difficulty'=>'medium','independent_answer'=>true];
$hash=L::sha(3,$rows);
ok(strlen($hash)===64,'digest');
ok($hash===L::sha(3,array_reverse($rows)),'order independent');
ok($hash===L::sha(3,$rows),'replay deterministic');
foreach(['result_revision_id'=>22,'concept_id'=>6,'question_sha256'=>hash('sha256','changed'),
          'classification'=>'wrong','difficulty'=>'hard','independent_answer'=>false] as $key=>$value){
 $copy=$rows;$copy[0][$key]=$value;
 if($key==='classification')$copy[0][$key]='explicit_skip';
 ok(L::sha(3,$copy)!==$hash,'material change '.$key);
}
ok(L::sha(4,$rows)!==$hash,'new rules version invalidates lineage');
try{L::sha(0,$rows);throw new RuntimeException('should reject version');}
catch(DomainException $e){ok($e->getMessage()==='RECOVERY_ENGINE_VERSION_INVALID','engine invalid');}
$copy=$rows;$copy[]= $rows[0];
try{L::sha(3,$copy);throw new RuntimeException('should reject duplicate');}
catch(DomainException $e){ok($e->getMessage()==='RECOVERY_LINEAGE_INVALID_ITEM','duplicate item');}
$copy=$rows;unset($copy[0]['result_revision_id']);
try{L::sha(3,$copy);throw new RuntimeException('should reject missing field');}
catch(DomainException $e){ok($e->getMessage()==='RECOVERY_LINEAGE_FIELD_MISSING','missing field');}
$copy=$rows;$copy[0]['question_sha256']='invalid';
try{L::sha(3,$copy);throw new RuntimeException('should reject hash');}
catch(DomainException $e){ok($e->getMessage()==='RECOVERY_LINEAGE_INVALID_ITEM','malformed item');}
echo "PASS: $n portable evidence-lineage assertions\n";
