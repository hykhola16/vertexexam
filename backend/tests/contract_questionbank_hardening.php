<?php
require __DIR__.'/../app/Domain/QuestionBank/ResponsePolicy.php';
require __DIR__.'/../app/Domain/QuestionBank/QuestionFingerprint.php';
require __DIR__.'/../app/Domain/QuestionBank/QuestionPayload.php';
use App\Domain\QuestionBank\ResponsePolicy;
use App\Domain\QuestionBank\QuestionFingerprint;
use App\Domain\QuestionBank\QuestionPayload;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$decline=['fifth_option_mode'=>'decline','answer_choice_count'=>4,
    'correct_marks'=>1,'wrong_marks'=>0,'explicit_skip_marks'=>0,'blank_marks'=>-0.97];
check(ResponsePolicy::score('E','A',$decline)['response_state']==='explicit_skip','E must skip');
check(ResponsePolicy::score(null,'A',$decline)['score']===-0.97,'blank must penalize');
check(ResponsePolicy::score('A','A',$decline)['score']===1.0,'A correct');
check(ResponsePolicy::score('B','A',$decline)['response_state']==='wrong','B wrong');
$fifth=['fifth_option_mode'=>'answer','answer_choice_count'=>5,
    'correct_marks'=>2,'wrong_marks'=>-0.5,'explicit_skip_marks'=>0,'blank_marks'=>0];
check(ResponsePolicy::score('E','E',$fifth)['score']===2.0,'E genuine correct answer');
check(ResponsePolicy::score('A','E',$fifth)['score']===-0.5,'genuine fifth wrong');
try{ResponsePolicy::score(null,'F',$decline);throw new RuntimeException('invalid key allowed');}
catch(DomainException $expected){}
function q(string $explanation):array{return QuestionPayload::normalize([
   'stem_hi'=>' 25 का 20%  कितना? ', 'correct_label'=>'A','explanation_hi'=>$explanation,
   'options'=>[['label'=>'A','text_hi'=>'5'],['label'=>'B','text_hi'=>'10'],
              ['label'=>'C','text_hi'=>'15'],['label'=>'D','text_hi'=>'20']]
], 'decline',4);}
check(QuestionFingerprint::identity(q('one'))===QuestionFingerprint::identity(q('two')),
  'fingerprint changes for explanation only');
check(QuestionPayload::digest(q('one'))!==QuestionPayload::digest(q('two')),
  'history digest should still distinguish explanation');
$tr=QuestionPayload::normalize(['stem_hi'=>'5 विकल्प','correct_label'=>'E',
  'options'=>array_map(fn($l)=>['label'=>$l,'text_hi'=>$l],['A','B','C','D','E'])], 'answer',5);
check($tr['correct_label']==='E','real five answer mode');
try{QuestionPayload::normalize(['stem_hi'=>'bad','correct_label'=>'E',
  'options'=>array_map(fn($l)=>['label'=>$l,'text_hi'=>$l],['A','B','C','D','E'])], 'decline',4);
  throw new RuntimeException('decline accepted E as actual answer');}
catch(DomainException $expected){}
echo "Part 05 portable hardening contract: 11 checks passed\n";
