<?php
/** Portable, actual-executed Part 10 domain checks. No Laravel bootstrap needed. */
require_once __DIR__.'/../app/Domain/QuestionBank/ResponsePolicy.php';
require_once __DIR__.'/../app/Domain/Practice/PracticePolicy.php';
require_once __DIR__.'/../app/Domain/Practice/PracticeSyllabus.php';
use App\Domain\Practice\{PracticePolicy as P,PracticeSyllabus as S};
$count=0;
function yes(bool $c,string $m):void {global $count;$count++;if(!$c)throw new RuntimeException('FAIL '.$m);}
function fails(callable $fn,string $m):void {try{$fn();}catch(DomainException $e){yes(true,$m);return;}yes(false,$m);}
foreach(P::MODES as $mode)yes(in_array($mode,P::MODES,true),'mode '.$mode);
$r=P::validateRules(P::DEFAULTS);
yes($r['default_questions']===20,'default 20');
yes(P::budgets(20,6500)===['weakness'=>13,'coverage_revision'=>7],'strict 13/7 only mixed');
yes(P::budgets(10,6500)===['weakness'=>7,'coverage_revision'=>3],'rounded mix');
yes(P::budgets(1,6500)===['weakness'=>1,'coverage_revision'=>0],'small mixed');
fails(fn()=>P::validateRequest('weakness',20,4,null,null,'adaptive',50),'no scope in weakness');
fails(fn()=>P::validateRequest('coverage_gap',20,4,null,null,'adaptive',50),'no scope coverage');
fails(fn()=>P::validateRequest('subject',20,null,null,null,'adaptive',50),'subject required');
fails(fn()=>P::validateRequest('topic',20,3,null,null,'adaptive',50),'topic required');
fails(fn()=>P::validateRequest('topic',20,3,4,null,'impossible',50),'bad difficulty');
fails(fn()=>P::validateRequest('subject',51,3,null,null,'adaptive',50),'count bounded');
fails(fn()=>P::validateRequest('subject',1,3,4,null,'adaptive',50),'subject unexpected topic');
P::validateRequest('subject',20,3,null,null,'easy',50);yes(true,'subject valid');
P::validateRequest('topic',20,3,4,5,'hard',50);yes(true,'topic valid');
P::validateRequest('weakness',20,null,null,null,'adaptive',50);yes(true,'weakness valid');
P::validateRequest('coverage_gap',20,null,null,null,'adaptive',50);yes(true,'coverage valid');
P::validateRequest('smart_mixed',20,null,null,null,'adaptive',50);yes(true,'mixed valid');
fails(fn()=>P::validateRules(array_replace(P::DEFAULTS,['max_questions'=>100])),'max count');
fails(fn()=>P::validateRules(array_replace(P::DEFAULTS,['recovery_holdout_bps'=>8000])),'recovery bound');
fails(fn()=>P::validateRules(array_replace(P::DEFAULTS,['feedback_mode'=>'immediate'])),'no early feedback');
fails(fn()=>P::validateRules(array_replace(P::DEFAULTS,['new_unsafe_flag'=>true])),'no unknown flags');
$high=['severity'=>'high','evidence_status'=>'sufficient'];$unknown=['severity'=>'unknown','evidence_status'=>'insufficient'];
$strong=['severity'=>'strong','evidence_status'=>'sufficient'];
yes(P::eligibleProfile($high,'weakness'),'weak high');
yes(!P::eligibleProfile($high,'coverage_gap'),'high not coverage');
yes(!P::eligibleProfile($unknown,'weakness'),'unknown not weak');
yes(P::eligibleProfile($unknown,'coverage_gap'),'unknown coverage');
yes(P::eligibleProfile($strong,'coverage_revision'),'strong revision');
yes(!P::eligibleProfile($strong,'weakness'),'strong not weak');
yes(!P::eligibleProfile($high,'coverage_revision'),'high separate mixed buckets');
yes(P::holdout(str_repeat('a',64),1,2,0)===false,'zero holdout');
yes(P::difficultyTarget('critical',0)==='easy','critical starts easy');
yes(P::difficultyTarget('strong',1)==='hard','strong includes hard');
yes(P::difficultyTarget('unknown',0,['easy_pct'=>0,'medium_pct'=>100,'hard_pct'=>0])==='medium','unknown uses exam mix');
fails(fn()=>P::difficultyTarget('critical',-1),'invalid adaptive position');
yes(P::holdout(str_repeat('a',64),1,2,10000)===true,'full deterministic holdout');
yes(P::holdout(str_repeat('a',64),1,2,2000)===P::holdout(str_repeat('a',64),1,2,2000),'stable reservation');
fails(fn()=>P::holdout('bad',1,2,2000),'malformed content hash');
$map=['A'=>'B','B'=>'A','C'=>'C','D'=>'D','E'=>'E'];
$ans=P::answer('A',$map,'decline',4);yes($ans['canonical']==='B'&&$ans['state']==='answered','shuffled mapping');
yes(P::answer('E',$map,'decline',4)['state']==='explicit_skip','E skip');
yes(P::answer('E',$map,'decline',4)['canonical']===null,'E is not real answer');
yes(P::answer('E',$map,'answer',5)['canonical']==='E','E real answer');
yes(P::answer(null,$map,'none',4)['state']==='blank','blank separate');
fails(fn()=>P::answer('F',$map,'none',4),'invalid selected option');
yes(P::classification('E','answered','E')==='correct','real E correctly graded');
yes(P::classification(null,'explicit_skip','A')==='explicit_skip','skip classification');
yes(P::classification(null,'not_visited','A')==='not_visited','not visited');
yes(P::classification(null,'blank','A')==='visited_blank','visited blank');
yes(P::classification('B','answered','A')==='wrong','wrong');
fails(fn()=>P::classification(null,'answered','A'),'broken canonical answer');
$tree=['subjects'=>[[ 'id'=>1,'name_en'=>'Math','masters'=>[[
 'id'=>10,'categories'=>[['id'=>20,'name_en'=>'Percentage','concepts'=>[
 ['id'=>30,'name_en'=>'Basics','weight_bps'=>10000],['id'=>31,'name_en'=>'Advanced','weight_bps'=>10000]]]]]]],
 ['id'=>2,'name_en'=>'GK','masters'=>[['id'=>11,'categories'=>[['id'=>21,'name_en'=>'History','concepts'=>[
 ['id'=>32,'name_en'=>'Haryana','weight_bps'=>10000]]]]]]]]];
$parsed=S::extract(json_encode($tree,JSON_THROW_ON_ERROR));
yes(count($parsed['nodes'])===3,'concept count');
yes(count(S::filter($parsed,1,null,null))===2,'subject isolation');
yes(count(S::filter($parsed,1,20,null))===2,'topic isolation');
yes(count(S::filter($parsed,1,20,31))===1,'micro concept isolation');
yes(count(S::filter($parsed,2,null,null))===1,'second exam subject');
fails(fn()=>S::filter($parsed,1,21,null),'cross subject topic rejected');
fails(fn()=>S::filter($parsed,1,20,32),'cross subject concept rejected');
fails(fn()=>S::filter($parsed,9,null,null),'foreign subject rejected');
fails(fn()=>S::extract('{"subjects":[]}'),'empty tree rejected');
echo "PASS: $count portable practice assertions\n";
