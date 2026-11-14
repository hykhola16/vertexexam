<?php
require_once __DIR__.'/../app/Domain/Mocks/PerAttemptPaperOrder.php';
require_once __DIR__.'/../app/Domain/Mocks/BlueprintRules.php';
use App\Domain\Mocks\PerAttemptPaperOrder;
use App\Domain\Mocks\BlueprintRules;
$checks=0;
$assert=function(bool $ok,string $msg)use(&$checks):void {if(!$ok)throw new RuntimeException('FAILED '.$msg);$checks++;};
$source=range(1,100);
$fixed=PerAttemptPaperOrder::arrange($source,'fixed');
$assert($fixed===$source,'fixed exact order');
$orders=[];
for($i=0;$i<25;$i++){
    $shuffled=PerAttemptPaperOrder::arrange($source,'shuffle');
    $sorted=$shuffled;sort($sorted);
    $assert($sorted===$source,'shuffle preserves 100 distinct question IDs');
    $orders[implode(',',$shuffled)]=true;
}
$assert(count($orders)>1,'per-attempt shuffle generates varying orders');
try {PerAttemptPaperOrder::arrange($source,'not_real');throw new RuntimeException('Expected invalid order');}
catch(DomainException $e){$assert($e->getMessage()==='INVALID_ORDER_MODE','unknown mode rejected');}
$bp=['question_count'=>100,'duration_seconds'=>5400,'selection_mode'=>'manual','question_order_mode'=>'shuffle'];
$alloc=[['exam_subject_id'=>1,'difficulty'=>'easy','question_count'=>20],
    ['exam_subject_id'=>1,'difficulty'=>'medium','question_count'=>50],
    ['exam_subject_id'=>1,'difficulty'=>'hard','question_count'=>30]];
BlueprintRules::validate($bp,$alloc,$source);$checks++;
$assert(BlueprintRules::matchAllocation(['exam_subject_id'=>1,'exam_micro_concept_id'=>7,'effective_difficulty'=>'medium'],$alloc)===1,
    'per-subject difficulty slot');
echo 'PART_06_EXTENSIONS_PORTABLE_PASS='.$checks."\n";
