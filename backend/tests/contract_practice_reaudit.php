<?php
/** Portable V2 frozen-paper integrity regression. No Laravel bootstrap required. */
require_once __DIR__.'/../app/Domain/Practice/PracticePaperIntegrity.php';
use App\Domain\Practice\PracticePaperIntegrity as I;
$n=0;
function checkV2(bool $test,string $why):void {global $n;$n++;if(!$test)throw new RuntimeException($why);}
function rejectsV2(callable $f,string $why):void {try{$f();}catch(DomainException $e){checkV2(true,$why);return;}checkV2(false,$why);}
$q=[ 'position'=>1,'assignment_id'=>70,'revision_id'=>84,'exam_id'=>9,
    'subject_id'=>15,'concept_id'=>33,'difficulty'=>'medium','bucket'=>'topic',
    'content_sha256'=>str_repeat('a',64),
    'snapshot_json'=>json_encode(['stem_hi'=>'Question','options'=>[['label'=>'A'],['label'=>'B']]],JSON_THROW_ON_ERROR),
    'option_map'=>['A'=>'B','B'=>'A']];
$baseline=I::sha([$q]);checkV2(strlen($baseline)===64,'v2 hash length');
checkV2($baseline===I::sha([$q]),'deterministic');
foreach(['subject_id'=>17,'concept_id'=>34,'exam_id'=>10,'difficulty'=>'hard','bucket'=>'coverage_gap',
    'revision_id'=>85,'assignment_id'=>71,'content_sha256'=>str_repeat('b',64)] as $field=>$value){
    $other=$q;$other[$field]=$value;
    checkV2($baseline!==I::sha([$other]),'hash must cover '.$field);
}
$other=$q;$other['option_map']=['A'=>'A','B'=>'B'];
checkV2($baseline!==I::sha([$other]),'hash covers display option mapping');
$other=$q;$other['snapshot_json']=json_encode(['stem_hi'=>'Tampered','options'=>[['label'=>'A']]],JSON_THROW_ON_ERROR);
checkV2($baseline!==I::sha([$other]),'hash covers snapshot');
$other=$q;$other['position']=2;rejectsV2(fn()=>I::sha([$other]),'non-contiguous position rejected');
$other=$q;$other['exam_id']=0;rejectsV2(fn()=>I::sha([$other]),'invalid scope rejected');
$other=$q;$other['bucket']='fake';rejectsV2(fn()=>I::sha([$other]),'invalid allocation rejected');
$other=$q;unset($other['subject_id']);rejectsV2(fn()=>I::sha([$other]),'missing field rejected');
rejectsV2(fn()=>I::sha([$q,$q]),'duplicate position rejected');
$second=$q;$second['position']=2;$second['assignment_id']=71;
checkV2(strlen(I::sha([$q,$second]))===64,'multi-question frozen paper');
checkV2(strlen(I::historicSha([$q]))===64,'historic V1 reader is available');
echo "PASS: $n Part 10 re-audit integrity assertions\n";
