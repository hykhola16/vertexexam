<?php
// Portable tests; run with php tests/contract_mocks.php without Laravel/composer.
require_once __DIR__.'/../app/Domain/Mocks/BlueprintRules.php';
require_once __DIR__.'/../app/Domain/Mocks/LiveScheduleRules.php';
require_once __DIR__.'/../app/Domain/QuestionBank/ResponsePolicy.php';
use App\Domain\Mocks\{BlueprintRules,LiveScheduleRules};
use App\Domain\QuestionBank\ResponsePolicy;
$passed=0;
$check=function(bool $ok,string $message)use(&$passed){if(!$ok)throw new RuntimeException($message);$passed++;};
$reject=function(callable $fn,string $code)use(&$passed){try{$fn();}catch(DomainException $e){if($e->getMessage()===$code){$passed++;return;}throw $e;}throw new RuntimeException('Did not reject '.$code);};
$bp=['question_count'=>10,'duration_seconds'=>900,'selection_mode'=>'auto','question_order_mode'=>'fixed'];
$alloc=[['exam_subject_id'=>10,'exam_micro_concept_id'=>1,'difficulty'=>'easy','question_count'=>4],
    ['exam_subject_id'=>10,'exam_micro_concept_id'=>2,'difficulty'=>'medium','question_count'=>6]];
BlueprintRules::validate($bp,$alloc);$passed++;
$reject(fn()=>BlueprintRules::validate(array_replace($bp,['question_count'=>11]),$alloc),'BLUEPRINT_TOTAL_MISMATCH');
$reject(fn()=>BlueprintRules::validate($bp,[$alloc[0],$alloc[0]]),'DUPLICATE_BLUEPRINT_ALLOCATION');
$reject(fn()=>BlueprintRules::validate($bp,[['exam_subject_id'=>10,'exam_micro_concept_id'=>null,'difficulty'=>'medium','question_count'=>4],$alloc[1]]),'OVERLAPPING_BLUEPRINT_ALLOCATION');
$reject(fn()=>BlueprintRules::validate(array_replace($bp,['selection_mode'=>'manual']),$alloc,[1,2]),'MANUAL_COUNT_SELECTION_MODE_MISMATCH');
$reject(fn()=>BlueprintRules::validate($bp,$alloc,[1]),'MANUAL_COUNT_SELECTION_MODE_MISMATCH');
$check(BlueprintRules::matchAllocation(['exam_subject_id'=>10,'exam_micro_concept_id'=>1,'effective_difficulty'=>'easy'],$alloc)===0,'bucket 0');
$check(BlueprintRules::matchAllocation(['exam_subject_id'=>99,'exam_micro_concept_id'=>1,'effective_difficulty'=>'easy'],$alloc)===null,'reject other exam subject');
$start=new DateTimeImmutable('2027-01-15T10:00:00+05:30');
$join=new DateTimeImmutable('2027-01-15T10:10:00+05:30');
$end=new DateTimeImmutable('2027-01-15T12:00:00+05:30');
LiveScheduleRules::validate($start,$join,$end,null,5400);$passed++;
$reject(fn()=>LiveScheduleRules::validate($end,$join,$start,null,5400),'LIVE_SCHEDULE_WINDOW_INVALID');
$reject(fn()=>LiveScheduleRules::validate($start,$join,new DateTimeImmutable('2027-01-15T10:15:00+05:30'),null,5400),'LIVE_WINDOW_SHORTER_THAN_ATTEMPT');
$reject(fn()=>LiveScheduleRules::validate($start,$join,$end,new DateTimeImmutable('2027-01-15T11:00:00+05:30'),5400),'RESULT_BEFORE_LIVE_END');
$reject(fn()=>LiveScheduleRules::validate($start,$join,new DateTimeImmutable('2027-01-15T11:32:00+05:30'),null,5400),'LATE_JOIN_CANNOT_FINISH_FULL_DURATION');
$pattern=['fifth_option_mode'=>'decline','answer_choice_count'=>4,'correct_marks'=>1.0,'wrong_marks'=>0,
'explicit_skip_marks'=>0,'blank_marks'=>-1];
$check(ResponsePolicy::score('E','A',$pattern)['response_state']==='explicit_skip','E skip');
$check(ResponsePolicy::score(null,'A',$pattern)['score']==-1,'blank penalty');
$check(ResponsePolicy::score('B','A',$pattern)['score']==0,'wrong no penalty');
$five=array_replace($pattern,['fifth_option_mode'=>'answer','answer_choice_count'=>5]);
$check(ResponsePolicy::score('E','E',$five)['response_state']==='correct','E real answer');
echo "PART_06_PORTABLE_ASSERTIONS_PASS=$passed\n";
