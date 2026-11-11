<?php
/** Composer-free, executable Part 08 domain regression test. */
require __DIR__.'/../backend/app/Domain/QuestionBank/ResponsePolicy.php';
require __DIR__.'/../backend/app/Domain/Results/ResultScorer.php';
require __DIR__.'/../backend/app/Domain/Results/LeaderboardRules.php';
use App\Domain\Results\{ResultScorer,LeaderboardRules};
function check(bool $v,string $msg):void {if(!$v)throw new Exception('FAIL: '.$msg); echo 'PASS '.$msg."\n";}
function expects(callable $cb,string $needle):void {
    try {$cb();}catch(DomainException $e){check($e->getMessage()===$needle,'reject '.$needle);return;}
    throw new Exception('Expected '.$needle);
}
$p=['answer_choice_count'=>4,'fifth_option_mode'=>'decline','correct_marks'=>'1.000',
  'wrong_marks'=>'0','explicit_skip_marks'=>'0','blank_marks'=>'-0.970'];
function q(int $i,array $map,string $key='A'):array {
    return ['position'=>$i,'exam_subject_id'=>11,'exam_micro_concept_id'=>17,
      'effective_difficulty'=>'medium','content_sha256'=>str_repeat('a',64),
      'option_map'=>$map,'question_snapshot'=>['correct_label'=>$key,
      'options'=>array_map(fn($x)=>['label'=>$x],['A','B','C','D'])]];
}
$identity=['A'=>'A','B'=>'B','C'=>'C','D'=>'D','E'=>'E'];
$questions=[q(1,$identity),q(2,$identity),q(3,$identity),q(4,$identity)];
$answers=[
 ['position'=>1,'response_state'=>'answered','canonical_label'=>'A','selected_label'=>'A','visited'=>true],
 ['position'=>2,'response_state'=>'wrong','canonical_label'=>'B','selected_label'=>'B','visited'=>true],
 ['position'=>3,'response_state'=>'explicit_skip','canonical_label'=>'E','selected_label'=>'E','visited'=>true],
 ['position'=>4,'response_state'=>'not_visited','canonical_label'=>null,'selected_label'=>null,'visited'=>false],
];
$answers[1]['response_state']='answered';
$z=ResultScorer::evaluate($p,$questions,$answers);
check($z['summary']['total_score_milli']===30,'Haryana E=0, blank=-970, correct=1000');
check($z['summary']['correct_count']===1 && $z['summary']['wrong_count']===1,'correct/wrong counts');
check($z['summary']['not_visited_count']===1 && $z['summary']['visited_blank_count']===0,'nonvisited counted once');
check($z['summary']['explicit_skip_count']===1,'E explicit skip');
check($z['summary']['accuracy_bps']===5000,'accuracy counts only attempts');
check($z['items'][3]['score_milli']===-970,'nonvisited penalty charged exactly once');
check($z['sha256']===ResultScorer::evaluate($p,$questions,$answers)['sha256'],'deterministic score fingerprint');
$answers[3]['response_state']='blank';$answers[3]['visited']=true;
$zz=ResultScorer::evaluate($p,$questions,$answers);
check($zz['summary']['visited_blank_count']===1&&$zz['summary']['not_visited_count']===0,'visited blank distinguished');
$answers[3]['response_state']='not_visited';$answers[3]['visited']=false;
$p5=$p;$p5['fifth_option_mode']='answer';$p5['answer_choice_count']=5;
$ques5=[q(1,['A'=>'B','B'=>'C','C'=>'D','D'=>'E','E'=>'A'],'E')];
$ques5[0]['question_snapshot']['options'][]=['label'=>'E'];
$resp5=[['position'=>1,'response_state'=>'answered','canonical_label'=>'E','selected_label'=>'D','visited'=>true]];
$r=ResultScorer::evaluate($p5,$ques5,$resp5);
check($r['summary']['correct_count']===1&&$r['summary']['explicit_skip_count']===0,'real E is correct answer');
$perm=q(1,['A'=>'B','B'=>'A','C'=>'C','D'=>'D','E'=>'E']);
$r=ResultScorer::evaluate($p,[$perm],[['position'=>1,'response_state'=>'answered','selected_label'=>'B','canonical_label'=>'A','visited'=>true]]);
check($r['summary']['correct_count']===1,'shuffled displayed B maps to canonical A');
expects(fn()=>ResultScorer::evaluate($p,[$perm],[['position'=>1,'response_state'=>'answered','selected_label'=>'A','canonical_label'=>'A','visited'=>true]]),'SUBMISSION_OPTION_MAP_MISMATCH');
expects(fn()=>ResultScorer::evaluate($p,$questions,array_slice($answers,0,3)),'SUBMISSION_PAPER_POSITION_MISMATCH');
expects(fn()=>ResultScorer::evaluate($p,$questions,$answers,[999=>'A']),'INVALID_CORRECTION_POSITION');
$corrected=ResultScorer::evaluate($p,$questions,$answers,[2=>'B']);
check($corrected['summary']['total_score_milli']===1030,'explicit correction recalculates without double penalty');
$rank=LeaderboardRules::rank([
 ['user_id'=>1,'revision_id'=>1,'score_milli'=>8000,'elapsed_seconds'=>120],
 ['user_id'=>2,'revision_id'=>2,'score_milli'=>9000,'elapsed_seconds'=>130],
 ['user_id'=>3,'revision_id'=>3,'score_milli'=>9000,'elapsed_seconds'=>110],
 ['user_id'=>2,'revision_id'=>4,'score_milli'=>8500,'elapsed_seconds'=>80],
]);
check(count($rank)===3,'one best entry per student');
check($rank[0]['rank']===1&&$rank[1]['rank']===1&&$rank[2]['rank']===3,'ties use competition ranking');
check($rank[0]['user_id']===3,'stable elapsed tie display ordering');
check($rank[0]['percentile_bps']===10000 && $rank[1]['percentile_bps']===10000 && $rank[2]['percentile_bps']===3333,'ECDF percentile including score ties');
check(ResultScorer::milli('-0.945')===-945,'exact Haryana 0.945 milli-mark precision');
check(ResultScorer::milli('0.970')===970,'exact hundredth-to-milli conversion');
expects(fn()=>ResultScorer::milli('0.9457'),'INVALID_FROZEN_MARKS_PRECISION');
expects(fn()=>ResultScorer::evaluate($p,[q(1,$identity),q(3,$identity)],[$answers[0],$answers[2]]),'NON_SEQUENTIAL_PAPER_POSITIONS');
$revA=ResultScorer::evaluate($p,[q(1,$identity)],[['position'=>1,'response_state'=>'answered',
    'canonical_label'=>'A','selected_label'=>'A','visited'=>true]],[]);
$revB=ResultScorer::evaluate($p,[q(1,$identity)],[['position'=>1,'response_state'=>'answered',
    'canonical_label'=>'A','selected_label'=>'A','visited'=>true]],[1=>'B']);
check($revA['summary']['total_score_milli']===1000 && $revB['summary']['total_score_milli']===0,
    'paper correction changes scoring deterministically');
echo 'PART 08 portable assertions PASS' ."\n";
