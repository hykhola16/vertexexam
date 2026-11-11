<?php
/** Run without Laravel: php backend/tests/contract_recovery.php */
require_once __DIR__.'/../app/Domain/QuestionBank/ResponsePolicy.php';
require_once __DIR__.'/../app/Domain/Practice/PracticePolicy.php';
require_once __DIR__.'/../app/Domain/Recovery/RecoveryRules.php';
use App\Domain\Recovery\RecoveryRules as R;
use App\Domain\Practice\PracticePolicy as P;
$n=0;
function check($valid,string $why):void {global $n;$n++;if(!$valid)throw new RuntimeException('ASSERTION '.$n.' FAILED: '.$why);}
function failure(callable $fn,string $expected):void {try{$fn();throw new RuntimeException('EXPECTED FAILURE '.$expected);}catch(DomainException $e){check($e->getMessage()===$expected,'error expected '.$expected.', got '.$e->getMessage());}}
$d=R::DEFAULTS;check(R::validate($d)===$d,'valid initial rules');check(strlen(R::sha($d))===64,'rule hash length');
$reordered=array_reverse($d,true);check(R::sha($reordered)===R::sha($d),'rule order independent');
failure(fn()=>R::validate(array_slice($d,1,null,true)),'RECOVERY_RULE_KEYS_INVALID');
failure(fn()=>R::validate($d+['unexpected'=>1]),'RECOVERY_RULE_KEYS_INVALID');
foreach(['verification_questions'=>0,'verification_pass_bps'=>10001,'minimum_practice_correct'=>21,
 'minimum_delay_hours'=>0,'revision_questions'=>2,'revision_pass_bps'=>2000,
 'session_minutes'=>121,'max_eligible_pool_scan'=>7000,'revision_days'=>[1,3,7,14]] as $k=>$v){
    $r=$d;$r[$k]=$v;failure(fn()=>R::validate($r),'RECOVERY_RULE_VALUE_INVALID');
}
foreach(['verification_questions','revision_questions','session_minutes'] as $k){$r=$d;$r[$k]='6';failure(fn()=>R::validate($r),'RECOVERY_RULE_TYPE_INVALID');}
foreach([['critical',true],['high',true],['moderate',true],['strong',false],['unknown',false]] as [$status,$want])
 check(R::profileEligible(['evidence_status'=>'sufficient','severity'=>$status])===$want,'severity '.$status);
check(!R::profileEligible(['evidence_status'=>'insufficient','severity'=>'high']),'weak but insufficient evidence');
$g=R::grade(5,1,0,0,0,6,8000);check($g['passed']&&$g['score_bps']===8333,'5/6 passes');
$g=R::grade(4,0,2,0,0,6,8000);check(!$g['passed']&&$g['answered_accuracy_bps']===10000,'skip cannot game pass');
$g=R::grade(4,0,0,1,1,6,8000);check(!$g['passed']&&$g['not_visited']===1,'unseen counts once');
$g=R::grade(0,0,6,0,0,6,8000);check(!$g['passed']&&$g['answered_accuracy_bps']===null,'all E skips fail');
$g=R::grade(6,0,0,0,0,6,8000);check($g['passed']&&$g['score_bps']===10000,'all correct');
$g=R::grade(0,0,0,0,6,6,8000);check(!$g['passed']&&$g['score_bps']===0,'all not visited fails');
failure(fn()=>R::grade(7,0,0,0,0,6,8000),'RECOVERY_INVALID_SCORING_COUNTS');
failure(fn()=>R::grade(-1,0,0,0,0,6,8000),'RECOVERY_INVALID_SCORING_COUNTS');
foreach([['recovery','ready',true,false,'provisional'],['recovery','ready',false,false,'needs_practice'],
 ['recovery','provisional',true,true,'verified'],['recovery','provisional',false,true,'needs_practice'],
 ['revision','provisional',true,false,'provisional'],['revision','provisional',false,false,'needs_practice']] as $v)
 check(R::nextStatus(...array_slice($v,0,4))===$v[4],'valid state transition '.implode(':',$v));
failure(fn()=>R::nextStatus('recovery','provisional',true,false),'RECOVERY_ILLEGAL_STATE_TRANSITION');
failure(fn()=>R::nextStatus('revision','ready',true),'RECOVERY_ILLEGAL_STATE_TRANSITION');
$sha=hash('sha256','seed');
foreach([0,1,2000,5000] as $bps)check(R::holdout($sha,123,456,$bps)===P::holdout($sha,123,456,$bps),'holdout consistent '.$bps);
check(!R::holdout($sha,123,456,0),'0 holdout off');
$mk=function(int $i) {return ['position'=>$i,'exam_id'=>5,'assignment_id'=>$i,'revision_id'=>$i,
 'canonical_question_id'=>$i,'subject_id'=>7,'concept_id'=>9,'difficulty'=>'medium',
 'content_sha256'=>hash('sha256','question-'.$i),'snapshot_json'=>json_encode([
 'stem_hi'=>'प्रश्न','options'=>[['label'=>'A','text_hi'=>'हाँ'],['label'=>'B','text_hi'=>'नहीं']],
 'correct_label'=>'A','media'=>[]],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
 'option_map'=>['A'=>'B','B'=>'A']];};
$paper=[$mk(1),$mk(2),$mk(3)];$base=R::paperHash($paper);check(strlen($base)===64,'paper digest');
check(R::paperHash($paper)===$base,'deterministic paper digest');
foreach(['exam_id'=>8,'assignment_id'=>777,'revision_id'=>999,'canonical_question_id'=>222,
 'subject_id'=>11,'concept_id'=>10,'difficulty'=>'hard','option_map'=>['A'=>'A','B'=>'B'],
 'content_sha256'=>hash('sha256','different'),'snapshot_json'=>json_encode(['options'=>[],
 'correct_label'=>'B'],JSON_THROW_ON_ERROR)] as $key=>$value){$changed=$paper;$changed[1][$key]=$value;
    check(R::paperHash($changed)!==$base,'tampering changes hash for '.$key);}
$changed=$paper;$changed[1]['position']=7;
failure(fn()=>R::paperHash($changed),'RECOVERY_PAPER_SCOPE_OR_DUPLICATE');
$changed=$paper;$changed[2]['canonical_question_id']=1;
failure(fn()=>R::paperHash($changed),'RECOVERY_PAPER_SCOPE_OR_DUPLICATE');
$changed=$paper;unset($changed[1]['subject_id']);
failure(fn()=>R::paperHash($changed),'RECOVERY_PAPER_FIELD_MISSING');
$changed=$paper;$changed[2]['difficulty']='unknown';
failure(fn()=>R::paperHash($changed),'RECOVERY_PAPER_METADATA_INVALID');
$changed=$paper;$changed[1]['content_sha256']='bad';
failure(fn()=>R::paperHash($changed),'RECOVERY_PAPER_METADATA_INVALID');
$changed=$paper;$changed[1]['snapshot_json']='invalid';
try{R::paperHash($changed);throw new RuntimeException('expected invalid JSON');}catch(JsonException $e){check(true,'invalid snapshot JSON rejected');}
// Scenario-based response classification from existing Part 10 policy; Haryana E is NOT a real answer.
$map=['A'=>'C','B'=>'A','C'=>'B','D'=>'D','E'=>'E'];
$x=P::answer('E',$map,'decline',4);check($x['state']==='explicit_skip'&&$x['canonical']===null,'Haryana E skip');
$map5=['A'=>'B','B'=>'E','C'=>'C','D'=>'D','E'=>'A'];
$x=P::answer('B',$map5,'answer',5);check($x['state']==='answered'&&$x['canonical']==='E','real fifth answer');
$x=P::answer(null,$map,'decline',4);check($x['state']==='blank','null remains blank');
check(P::classification(null,'not_visited','A')==='not_visited','not visited classification');
check(P::classification(null,'explicit_skip','A')==='explicit_skip','explicit skip classification');
check(P::classification('A','answered','A')==='correct','real answer correct');
check(P::classification('B','answered','A')==='wrong','real answer wrong');
echo "PASS: $n portable Part 11 recovery/revision assertions\n";
