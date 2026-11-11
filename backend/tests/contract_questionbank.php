<?php
// Portable PHP 8.2+ contract assertions, no vendor or DB required.
require __DIR__.'/../app/Domain/QuestionBank/ResponsePolicy.php';
require __DIR__.'/../app/Domain/QuestionBank/QuestionPayload.php';
require __DIR__.'/../app/Domain/QuestionBank/StudentQuestionPresenter.php';
use App\Domain\QuestionBank\ResponsePolicy as P;
use App\Domain\QuestionBank\QuestionPayload as Q;
use App\Domain\QuestionBank\StudentQuestionPresenter as R;
function chk(bool $yes,string $description):void{if(!$yes)throw new RuntimeException('FAILED '.$description);echo "PASS $description\n";}
$p=['fifth_option_mode'=>'decline','answer_choice_count'=>4,'correct_marks'=>'0.970',
    'wrong_marks'=>'0.000','explicit_skip_marks'=>'0.000','blank_marks'=>'-0.970'];
chk(P::classify('A','A','decline',4)==='correct','A correct');
chk(P::classify('B','A','decline',4)==='wrong','wrong is different state');
chk(P::classify('E','A','decline',4)==='explicit_skip','Haryana E is explicit skip');
chk(P::classify(null,'A','decline',4)==='blank','null means blank');
chk(P::score('E','A',$p)['score']===0.0,'decline scoring');
chk(P::score(null,'A',$p)['score']===-0.97,'blank penalty 0.97');
chk(P::score('A','A',$p)['score']===0.97,'correct 0.97');
$p['blank_marks']='-1.000';chk(P::score(null,'A',$p)['score']===-1.0,'CET blank penalty example');
chk(P::classify('E','E','answer',5)==='correct','real fifth answer E can be correct');
chk(P::classify('E','A','answer',5)==='wrong','real fifth answer E can be wrong');
try{P::classify('E','A','none',4);throw new RuntimeException('Expected failure');}
catch(DomainException $e){chk($e->getMessage()==='INVALID_RESPONSE','A-D exam rejects E');}
try{P::validate('decline',5);throw new RuntimeException('Expected failure');}
catch(DomainException $e){chk($e->getMessage()==='ANSWER_COUNT_POLICY_MISMATCH','decline not a fifth answer');}
$q=['stem_hi'=>'25 का 20 प्रतिशत कितना?','correct_label'=>'A','options'=>[
    ['label'=>'A','text_hi'=>'5'],['label'=>'B','text_hi'=>'10'],['label'=>'C','text_hi'=>'15'],['label'=>'D','text_hi'=>'20']]];
$n=Q::normalize($q,'decline',4);chk(count($n['options'])===4,'content stores exactly four answers for E decline');
$hash=Q::digest($n);chk(strlen($hash)===64&&$hash===Q::digest($n),'stable immutable revision hash');
$visible=R::forPlayer(['question_id'=>1,'stem_hi'=>$n['stem_hi'],'stem_en'=>$n['stem_en'],
    'correct_label'=>'A','explanation_hi'=>'5 is correct','options'=>$n['options']],['fifth_option_mode'=>'decline','answer_choice_count'=>4]);
chk(count($visible['options'])===5,'player receives E skip display');
chk($visible['options'][4]['role']==='decline_to_attempt','player E is skip role');
chk(!str_contains(json_encode($visible),'correct_label')&&!str_contains(json_encode($visible),'explanation'), 'answer key/explanation never leak to player');
$q['options'][2]['label']='D';try{Q::normalize($q,'decline',4);throw new RuntimeException('Expected failure');}
catch(DomainException $e){chk($e->getMessage()==='OPTION_ORDER_INVALID','options enforce A-D order');}
print "All Part 05 portable contract tests passed.\n";
