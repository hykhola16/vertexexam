<?php
/** Part 07 re-audit: pure-domain checks that run even without PDO drivers. */
require_once __DIR__.'/../app/Domain/QuestionBank/ResponsePolicy.php';
require_once __DIR__.'/../app/Domain/Attempts/AttemptRules.php';
require_once __DIR__.'/../app/Domain/Attempts/AttemptEvidence.php';
use App\Domain\Attempts\{AttemptEvidence,AttemptRules};
$passed=0;
$ok=function(bool $condition,string $label)use(&$passed):void {
    if(!$condition)throw new RuntimeException('FAIL: '.$label);
    $passed++;
};
$fail=function(callable $call,string $expected)use(&$passed):void {
    try{$call();}catch(DomainException $error){
        if($error->getMessage()!==$expected)throw $error;
        $passed++;return;
    }
    throw new RuntimeException('Not rejected: '.$expected);
};
$e=AttemptEvidence::build([
    ['position'=>3,'response_state'=>'not_visited','visited'=>false],
    ['position'=>1,'response_state'=>'explicit_skip','selected_label'=>'E','canonical_label'=>'E','visited'=>true],
    ['position'=>2,'response_state'=>'blank','visited'=>true,'marked_for_review'=>true],
    ['position'=>4,'response_state'=>'answered','selected_label'=>'B','canonical_label'=>'D','visited'=>true],
]);
$ok($e['counts']['answered']===1,'answered');
$ok($e['counts']['explicit_skip']===1,'explicit_skip');
$ok($e['counts']['blank']===2,'blank includes unvisited for marking');
$ok($e['counts']['not_visited']===1,'independent not visited count');
$ok($e['counts']['marked']===1,'marked flag');
$ok($e['snapshot'][0]['position']===1 && $e['snapshot'][3]['position']===4,'deterministic ordering');
AttemptEvidence::verify($e['snapshot'],2,$e['sha256']);$passed++;
$again=AttemptEvidence::build(array_reverse($e['snapshot']));
$ok($again['sha256']===$e['sha256'],'ordering stable across retries');
$mutated=$e['snapshot'];$mutated[3]['canonical_label']='C';
$fail(fn()=>AttemptEvidence::verify($mutated,2,$e['sha256']),'SUBMISSION_EVIDENCE_TAMPERED');
$fail(fn()=>AttemptEvidence::verify($e['snapshot'],1,$e['sha256']),'UNSUPPORTED_SUBMISSION_EVIDENCE_VERSION');
$fail(fn()=>AttemptEvidence::build([['position'=>1,'response_state'=>'not_visited','visited'=>true]]),'INVALID_VISIT_EVIDENCE');
$fail(fn()=>AttemptEvidence::build([['position'=>1,'response_state'=>'explicit_skip','selected_label'=>'E','canonical_label'=>'A','visited'=>true]]),'INVALID_EXPLICIT_SKIP_EVIDENCE');
$fail(fn()=>AttemptEvidence::build([['position'=>1,'response_state'=>'blank','selected_label'=>'A','canonical_label'=>'A','visited'=>true]]),'ANSWER_PRESENT_ON_BLANK');
$fail(fn()=>AttemptEvidence::build([['position'=>1,'response_state'=>'blank','visited'=>true],['position'=>1,'response_state'=>'blank','visited'=>true]]),'INVALID_EVIDENCE_POSITION');
$begin=new DateTimeImmutable('2027-02-20T10:00:00+05:30');
$close=new DateTimeImmutable('2027-02-20T10:15:00+05:30');
$grace=AttemptRules::liveJoinDeadline($begin,$begin,false);
$ok($grace->format('H:i:s')==='10:00:30','bounded no-late-join grace');
$ok(AttemptRules::liveJoinDeadline($begin,$close,true)->format('H:i:s')==='10:15:00','late join explicit window');
$ok(AttemptRules::deadline($begin,900,$close)->format('H:i:s')==='10:15:00','live end bounds deadline');
echo "PART_07_DEEP_AUDIT_PORTABLE_ASSERTIONS_PASSED=$passed\n";
