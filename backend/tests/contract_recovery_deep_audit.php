<?php
/** php backend/tests/contract_recovery_deep_audit.php — portable, no Laravel DB required. */
require_once __DIR__.'/../app/Domain/QuestionBank/ResponsePolicy.php';
require_once __DIR__.'/../app/Domain/Practice/PracticePolicy.php';
require_once __DIR__.'/../app/Domain/Recovery/RecoveryRules.php';
require_once __DIR__.'/../app/Domain/Recovery/RecoverySubmissionIntegrity.php';
use App\Domain\Recovery\RecoveryRules as Rules;
use App\Domain\Recovery\RecoverySubmissionIntegrity as Integrity;
$n=0;
function assertDeep(bool $ok,string $why):void {global $n;$n++;if(!$ok)throw new RuntimeException($why);}
function rejectDeep(callable $fn,string $code):void {
    global $n;$n++;
    try{$fn();throw new RuntimeException('Expected rejection: '.$code);}
    catch(DomainException $e){if($e->getMessage()!==$code)throw $e;}
}
function fixtureDeep(string $mode='decline',int $choices=4):array {
    $paper=[];$answers=[];$correct=5;
    for($i=1;$i<=6;$i++){
        $options=[];foreach(array_slice(['A','B','C','D','E'],0,$choices) as $label)
            $options[]=['label'=>$label,'text_en'=>'Option '.$label];
        $map=array_combine(array_column($options,'label'),array_column($options,'label'));
        if($mode==='decline')$map['E']='E';
        $paper[]=['position'=>$i,'exam_id'=>9,'assignment_id'=>$i,'revision_id'=>$i,
            'canonical_question_id'=>$i,'subject_id'=>11,'concept_id'=>18,'difficulty'=>'medium',
            'content_sha256'=>hash('sha256','independent-'.$i),
            'snapshot_json'=>json_encode(['correct_label'=>'A','options'=>$options],JSON_THROW_ON_ERROR),
            'option_map'=>$map];
        $answers[]=['position'=>$i,'question_id'=>$i,'content_sha256'=>hash('sha256','independent-'.$i),
            'classification'=>$i<=5?'correct':'explicit_skip',
            'selected_label'=>$i<=5?'A':'E','canonical_label'=>$i<=5?'A':null,
            'response_state'=>$i<=5?'answered':'explicit_skip',
            'response_revision'=>1,'marked_for_review'=>false];
    }
    if($mode==='answer'){
        $answers[5]['selected_label']='B';$answers[5]['canonical_label']='B';
        $answers[5]['response_state']='answered';$answers[5]['classification']='wrong';
    }
    $grade=Rules::grade(5,$mode==='answer'?1:0,$mode==='decline'?1:0,0,0,6,8000);
    return [$paper,$answers,['session_id'=>47,'exam_id'=>9,'concept_id'=>18,'mode'=>'recovery',
        'phase'=>'initial','score'=>$grade],Rules::DEFAULTS];
}
function checkFixtureDeep(array $fixture,string $fifthMode='decline',int $choices=4):void {
    [$paper,$answers,$result,$rules]=$fixture;
    Integrity::assertConsistent($paper,$answers,$result,$rules,47,9,18,'recovery','initial',$fifthMode,$choices);
}
$x=fixtureDeep();checkFixtureDeep($x);assertDeep(true,'valid E decline');
$x=fixtureDeep('answer',5);checkFixtureDeep($x,'answer',5);assertDeep(true,'valid true-fifth answer');
foreach(['position','question_id','content_sha256'] as $field){
    $x=fixtureDeep();$x[1][2][$field]=$field==='content_sha256'?hash('sha256','changed'):123;
    rejectDeep(fn()=>checkFixtureDeep($x),'RECOVERY_SUBMISSION_QUESTION_MISMATCH');
}
foreach(['selected_label','canonical_label','response_state'] as $field){
    $x=fixtureDeep();$x[1][0][$field]=$field==='response_state'?'blank':'B';
    rejectDeep(fn()=>checkFixtureDeep($x),'RECOVERY_SUBMISSION_RESPONSE_MISMATCH');
}
$x=fixtureDeep();$x[1][0]['classification']='wrong';
rejectDeep(fn()=>checkFixtureDeep($x),'RECOVERY_SUBMISSION_CLASSIFICATION_MISMATCH');
foreach(['session_id'=>48,'exam_id'=>10,'concept_id'=>19,'mode'=>'revision','phase'=>'day_1'] as $field=>$new){
    $x=fixtureDeep();$x[2][$field]=$new;
    rejectDeep(fn()=>checkFixtureDeep($x),'RECOVERY_SUBMISSION_SCOPE_MISMATCH');
}
foreach(['correct'=>4,'score_bps'=>300,'passed'=>false,'explicit_skip'=>4] as $field=>$value){
    $x=fixtureDeep();$x[2]['score'][$field]=$value;
    rejectDeep(fn()=>checkFixtureDeep($x),'RECOVERY_SUBMISSION_SCORE_MISMATCH');
}
// Blank and not-visited are independent and never double-penalized.
$x=fixtureDeep();$x[1][5]=['position'=>6,'question_id'=>6,
    'content_sha256'=>hash('sha256','independent-6'),'classification'=>'not_visited',
    'selected_label'=>null,'canonical_label'=>null,'response_state'=>'not_visited',
    'response_revision'=>0,'marked_for_review'=>false];
$x[2]['score']=Rules::grade(5,0,0,0,1,6,8000);checkFixtureDeep($x);assertDeep(true,'not visited once');
$x[1][5]['classification']='visited_blank';$x[1][5]['response_state']='blank';
$x[2]['score']=Rules::grade(5,0,0,1,0,6,8000);checkFixtureDeep($x);assertDeep(true,'visited blank once');
$x[1][5]['response_state']='not_visited';
rejectDeep(fn()=>checkFixtureDeep($x),'RECOVERY_SUBMISSION_CLASSIFICATION_MISMATCH');
// Good fifth real answer may be E, not a skip, if the published rule says ANSWER.
$x=fixtureDeep('answer',5);$x[0][5]['snapshot_json']=json_encode(['correct_label'=>'E'],JSON_THROW_ON_ERROR);
$x[1][5]['selected_label']='E';$x[1][5]['canonical_label']='E';$x[1][5]['classification']='correct';
$x[2]['score']=Rules::grade(6,0,0,0,0,6,8000);
checkFixtureDeep($x,'answer',5);assertDeep(true,'real option E scored as answer');
echo "PASS: $n Part 11 deep-audit submission evidence assertions\n";
