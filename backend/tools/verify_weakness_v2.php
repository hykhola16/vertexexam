<?php
/** Portable domain regression: php backend/tools/verify_weakness_v2.php. No Laravel installation required. */
require __DIR__.'/../app/Domain/Taxonomy/PrerequisiteGraph.php';
require __DIR__.'/../app/Domain/Learning/EvidencePolicy.php';
require __DIR__.'/../app/Domain/Weakness/WeaknessEstimator.php';
require __DIR__.'/../app/Domain/Weakness/AnalysisClock.php';
require __DIR__.'/../app/Domain/Weakness/ReleasedResultWindow.php';
use App\Domain\Weakness\WeaknessEstimator as W;
use App\Domain\Weakness\AnalysisClock;
use App\Domain\Weakness\ReleasedResultWindow;
$checks=0;
function check(bool $ok,string $why):void {global $checks;if(!$ok)throw new RuntimeException('FAIL '.$why);$checks++;}
function invalid(callable $f,string $why):void {global $checks;try{$f();}catch(DomainException){$checks++;return;}throw new RuntimeException('FAIL missing exception '.$why);}
// 50 hidden newer results may not evict 200 older released results.
$window=ReleasedResultWindow::select(range(1,250),fn($id)=>$id>50,200);
check(count($window['results'])===200&&$window['results'][0]===51&&!$window['truncated'],
    'hidden results do not crowd out released sample');
$window=ReleasedResultWindow::select(range(1,251),fn($id)=>$id>50,200);
check(count($window['results'])===200&&$window['truncated'],
    'released sample truncation distinguishes extra eligible evidence');
invalid(fn()=>ReleasedResultWindow::select([],fn()=>true,0),'invalid result sample limit');
$rules=W::DEFAULTS;check(W::validateRules($rules)===$rules,'default rules valid');
$morning=strtotime('2026-11-06 01:01:01 UTC');
$evening=strtotime('2026-11-06 22:59:59 UTC');
check(AnalysisClock::endOfUtcDay($morning)===AnalysisClock::endOfUtcDay($evening),
    'same UTC day has reproducible as-of anchor');
check(AnalysisClock::endOfUtcDay($evening)===strtotime('2026-11-06 23:59:59 UTC'),
    'daily anchor is exact UTC day end');
check(AnalysisClock::endOfUtcDay($evening)!==AnalysisClock::endOfUtcDay($evening+86400),
    'new UTC day invalidates previous as-of');
invalid(fn()=>AnalysisClock::endOfUtcDay(0),'invalid wall clock');
invalid(fn()=>W::validateRules(array_replace($rules,['minimum_distinct_tests'=>7])),
    'impossible minimum test count');
$now=1762400000;
$nodes=[10=>['id'=>10,'subject_id'=>1,'name_en'=>'Percentage','name_hi'=>'प्रतिशत','weight_bps'=>4000],
    11=>['id'=>11,'subject_id'=>1,'name_en'=>'Profit and Loss','name_hi'=>'लाभ हानि','weight_bps'=>3000],
    20=>['id'=>20,'subject_id'=>2,'name_en'=>'Reasoning','name_hi'=>'रीजनिंग','weight_bps'=>3000]];
function obs(int $concept,int $idx,string $class,int $test=1,int $days=0,string $difficulty='medium'):array {
    global $now;
    return ['concept_id'=>$concept,'subject_id'=>$concept===20?2:1,
        'question_sha256'=>hash('sha256','frozen-question-'.$concept.'-'.$idx),
        'result_item_id'=>$concept*1000+$idx*10+$test,'test_id'=>$test,
        'difficulty'=>$difficulty,'classification'=>$class,'observed_at'=>$now-$days*86400];
}
$observations=[];
for($i=1;$i<=10;$i++)$observations[]=obs(10,$i,$i<=8?'wrong':'correct',($i%2)+1);
for($i=1;$i<=10;$i++)$observations[]=obs(11,$i,$i<=8?'wrong':'correct',($i%2)+1);
for($i=1;$i<=10;$i++)$observations[]=obs(20,$i,'correct',($i%2)+1);
$repeatAnswer=obs(10,1,'correct',2);$repeatAnswer['result_item_id']+=100000;
$observations[]=$repeatAnswer; // repeat same question, independent result item and test
$observations[]=obs(10,50,'explicit_skip',2);
$observations[]=obs(10,51,'visited_blank',2);
$observations[]=obs(10,52,'not_visited',2);
$out=W::analyze($nodes,[[11,10]],$observations,$rules,$now);
check($out['concept_count']===3,'3 concept coverage');
check($out['coverage_bps']===10000,'coverage correct');
check($out['assessed_coverage_bps']===10000,'sufficient evidence coverage');
$map=[];foreach($out['profiles'] as $p)$map[$p['id']]=$p;
check($map[10]['independent_questions']===10,'repeated question deduped');
check($map[10]['repeated_questions']===1,'repeated counted as behaviour');
check($map[10]['distinct_tests']===2,'distinct tests unaffected by repeated question');
check($map[10]['explicit_skip']===1,'explicit E skip tracked');
check($map[10]['visited_blank']===1,'visited blank tracked');
check($map[10]['not_visited']===1,'not visited tracked');
check(in_array($map[10]['severity'],['critical','high'],true),'weak concept severity');
check($map[20]['severity']==='strong','strong concept');
check($map[11]['potential_prerequisites'][0]['concept_id']===10,'prerequisite referenced');
check($map[11]['potential_prerequisites'][0]['basis']==='published_prerequisite_edge_not_proven_causation','root cause conditional');
check($out['timing_status']==='unavailable_without_verified_active_time','no fabricated timing');
$short=W::analyze($nodes,[],[obs(10,1,'wrong')],$rules,$now);
$shortMap=[];foreach($short['profiles'] as $p)$shortMap[$p['id']]=$p;
check($shortMap[10]['severity']==='unknown','one wrong answer is unknown not weak');
check($shortMap[20]['severity']==='unknown','untested concept not weak');
check($short['coverage_bps']===3333,'coverage of one of three');
$many=array_fill(0,40,obs(10,1,'wrong'));
foreach($many as $i=>&$row)$row['result_item_id']+=($i+1)*100000;unset($row);
$repeat=W::analyze($nodes,[],$many,$rules,$now);
check(current($repeat['profiles'])['id']!==null,'repeat report produced');
$rr=[];foreach($repeat['profiles'] as $p)$rr[$p['id']]=$p;
check($rr[10]['severity']==='unknown','forty duplicate answers cannot prove weakness');
invalid(fn()=>W::analyze($nodes,[],[array_replace(obs(10,1,'correct'),['subject_id'=>2])],$rules,$now),'cross-exam subject');
invalid(fn()=>W::analyze($nodes,[],[array_replace(obs(10,1,'wrong'),['concept_id'=>999])],$rules,$now),'unknown concept');
invalid(fn()=>W::analyze($nodes,[[10,11],[11,10]],[],$rules,$now),'cyclic prerequisite');
invalid(fn()=>W::analyze($nodes,[[11,999]],[],$rules,$now),'foreign prerequisite');
invalid(fn()=>W::validateRules([...$rules,'extra'=>2]),'extra rule rejected');
invalid(fn()=>W::validateRules(array_replace($rules,['critical_mastery_bps'=>6500])),'disordered thresholds');
invalid(fn()=>W::analyze($nodes,[],[array_replace(obs(10,1,'wrong'),['observed_at'=>$now+500])],$rules,$now),'future evidence');
invalid(fn()=>W::analyze($nodes,[],[array_replace(obs(10,1,'wrong'),['difficulty'=>'extreme'])],$rules,$now),'invalid difficulty');
invalid(fn()=>W::analyze($nodes,[],[obs(10,1,'wrong'),obs(10,1,'correct')],$rules,$now),'duplicated source result item');
invalid(fn()=>W::analyze($nodes,['not-an-edge'],[],$rules,$now),'malformed prerequisite');
invalid(fn()=>W::analyze($nodes,[[10]],[],$rules,$now),'short prerequisite');
invalid(fn()=>W::analyze($nodes,[],[], $rules,0),'invalid as-of timestamp');
invalid(fn()=>W::analyze([10=>[...$nodes[10],'weight_bps'=>10001]],[],[],$rules,$now),'invalid concept weight');
check(hash('sha256',json_encode($out,JSON_THROW_ON_ERROR))===hash('sha256',json_encode(W::analyze($nodes,[[11,10]],$observations,$rules,$now),JSON_THROW_ON_ERROR)), 'deterministic analysis');
echo "Weakness V2 portable domain assertions: $checks passed\n";
