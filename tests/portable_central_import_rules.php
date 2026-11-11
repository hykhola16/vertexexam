<?php
// Portable domain-behavior tests; real DB concurrency must be tested separately.
require __DIR__.'/../backend/app/Domain/QuestionBank/ResponsePolicy.php';
require __DIR__.'/../backend/app/Domain/QuestionBank/QuestionPayload.php';
require __DIR__.'/../backend/app/Domain/QuestionBank/QuestionFingerprint.php';
use App\Domain\QuestionBank\{ResponsePolicy,QuestionPayload,QuestionFingerprint};
function test(bool $ok,string $name):void {if(!$ok)throw new RuntimeException('FAILED '.$name);echo "PASS {$name}\n";}
$row=['stem_en'=>'When was Haryana formed?','stem_hi'=>'हरियाणा का गठन कब हुआ?',
    'correct_label'=>'B','options'=>[
    ['label'=>'A','text_en'=>'1965'],['label'=>'B','text_en'=>'1966'],
    ['label'=>'C','text_en'=>'1967'],['label'=>'D','text_en'=>'1968']]];
$group=QuestionPayload::normalize($row,'decline',4);
$police=QuestionPayload::normalize($row,'none',4);
test(QuestionFingerprint::identity($group)===QuestionFingerprint::identity($police),'content independent of E decline exam policy');
test(count($group['options'])===4,'E decline is NOT in canonical options');
test(ResponsePolicy::classify('E','B','decline',4)==='explicit_skip','explicit E skip');
try{ResponsePolicy::classify('E','B','none',4);throw new RuntimeException('E erroneously allowed');}
catch(DomainException $e){test($e->getMessage()==='INVALID_RESPONSE','no E means E rejected');}

$changed=$row;$changed['correct_label']='A';
$modified=QuestionPayload::normalize($changed,'decline',4);
test(QuestionFingerprint::identity($group)===QuestionFingerprint::identity($modified),'different answer key requires conflict, not second canonical text identity');
$actualE=$row;$actualE['options'][]=['label'=>'E','text_en'=>'1969'];
$actualE['correct_label']='E';
$real=QuestionPayload::normalize($actualE,'answer',5);
test($real['choice_count']===5 && ResponsePolicy::classify('E','E','answer',5)==='correct','real E differs from explicit skip');
$pattern='/^-?\d{1,5}(?:\.\d{1,3})?$/';
foreach(['0','-0.97','-0.25','1.25','-0.125'] as $n)test(preg_match($pattern,$n)===1,'three-decimal supported '.$n);
test(preg_match($pattern,'-0.1234')===0,'four-decimal rejected');
echo "Central Import portable domain rules passed.\n";
