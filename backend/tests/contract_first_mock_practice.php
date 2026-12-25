<?php
/** Run from the source checkout with PHP 8.3. No network or database required. */
foreach(['Domain/Taxonomy/PrerequisiteGraph','Domain/Learning/EvidencePolicy','Domain/Weakness/WeaknessEstimator',
    'Domain/Practice/PracticePaperIntegrity','Domain/Practice/PracticePolicy','Domain/Practice/PracticePlan','Domain/Practice/PracticeSyllabus',
    'Services/Practice/PracticeShortageException','Services/Practice/PracticeSelector'] as $file)
    require_once __DIR__.'/../app/'.$file.'.php';
use App\Domain\Practice\{PracticePolicy,PracticePlan,PracticeSyllabus};
use App\Domain\Weakness\WeaknessEstimator;
use App\Services\Practice\{PracticeSelector,PracticeShortageException};

function checkPractice(bool $ok,string $message):void {
    if(!$ok)throw new RuntimeException($message);
    echo "PASS $message\n";
}
$nodes=$observations=[];
foreach(['wrong','wrong','explicit_skip','visited_blank','not_visited','correct'] as $index=>$answer){
    $id=$index+1;
    $nodes[$id]=['id'=>$id,'subject_id'=>1,'topic_id'=>2];
    $observations[]=['concept_id'=>$id,'subject_id'=>1,'result_item_id'=>$id,'test_id'=>1,'source_type'=>'full',
        'difficulty'=>'medium','classification'=>$answer,'observed_at'=>1000,'question_sha256'=>hash('sha256',"q$id")];
}
$report=WeaknessEstimator::analyze($nodes,[],$observations,WeaknessEstimator::DEFAULTS,1100);
$profiles=array_column($report['profiles'],null,'id');
checkPractice($report['assessed_coverage_bps']===0 && PracticePlan::stage($profiles,1)==='initial','first mock with zero assessed coverage');
checkPractice(PracticePlan::priority($profiles[1]) && !PracticePolicy::eligibleProfile($profiles[1],'weakness'),'initial recommendation preserves evidence threshold');
checkPractice(PracticePlan::lane($profiles[4])==='skipped' && PracticePlan::lane($profiles[5])==='coverage','blank and unvisited use distinct groups');
$tree=['nodes'=>$nodes,'subjects'=>[1=>[]],'topics'=>[2=>['subject_id'=>1]]];
checkPractice(array_keys(PracticeSyllabus::filter($tree,null,null,1))===[1],'focused practice without subject');
try{PracticeSyllabus::filter($tree,null,null,99);throw new RuntimeException('unknown concept accepted');}
catch(DomainException $e){checkPractice($e->getMessage()==='CONCEPT_OUTSIDE_PUBLISHED_SYLLABUS','unknown concept blocked');}
$class=new ReflectionClass(PracticeSelector::class);
$selector=$class->newInstanceWithoutConstructor();
$run=function(array $profiles,int $results,array $sizes,string $mode='smart_mixed')use($selector,$class,$tree,$nodes){
    $groups=$class->getMethod('groups')->invoke($selector,$nodes,$profiles,$mode);
    $rows=[];
    foreach($sizes as $id=>$size){
        $rows[$id]=[];
        for($i=0;$i<$size;$i++)$rows[$id][]=(object)['id'=>$id*100+$i,'effective_difficulty'=>'medium'];
    }
    return $class->getMethod('allocate')->invoke($selector,$mode,20,PracticePolicy::DEFAULTS,$tree,$nodes,
        $profiles,$groups,$rows,'adaptive','fixture',7,$results);
};
function testPaper(array $picked):void{
    $paper=[];
    foreach($picked as $i=>$item){
        $paper[]=['position'=>$i+1,'assignment_id'=>$item['assignment']->id,'revision_id'=>$i+1,
            'exam_id'=>7,'subject_id'=>1,'concept_id'=>intdiv($item['assignment']->id,100),
            'difficulty'=>$item['assignment']->effective_difficulty,'bucket'=>$item['bucket'],
            'content_sha256'=>hash('sha256',"fixture$i"),'snapshot_json'=>'{"options":[{"label":"A"},{"label":"B"}]}',
            'option_map'=>['A'=>'B','B'=>'A']];
    }
    $hash=\App\Domain\Practice\PracticePaperIntegrity::sha($paper);
    checkPractice($hash===\App\Domain\Practice\PracticePaperIntegrity::sha(array_map(fn($r)=>(object)$r,$paper)),
        'paper integrity round trip for '.count($paper).' questions');
}
$pool=array_fill(1,6,10);
$first=$run($profiles,1,$pool);
testPaper($first['picked']);
testPaper($run($profiles,1,[1=>6,2=>6,3=>6])['picked']);
checkPractice($first['actual']===['mistakes'=>10,'skipped'=>4,'coverage'=>4,'revision'=>2],'first 20 questions split 10/4/4/2');
checkPractice(count(array_unique(array_map(fn($v)=>$v['assignment']->id,$first['picked'])))===20,'no duplicate assignments');
checkPractice(count($run($profiles,1,[1=>20],'weakness')['picked'])===8,'focused session honours concept cap');
checkPractice(count($run($profiles,1,[1=>6,2=>6,3=>6])['picked'])===18,'18 available of 20');
checkPractice(count($run($profiles,1,[1=>7,2=>7,3=>7])['picked'])===20,'no coverage candidates required');
foreach($profiles as &$p){$p['wrong']=$p['visited_blank']=$p['explicit_skip']=0;$p['independent_questions']=1;}
unset($p);
checkPractice(count($run($profiles,1,$pool)['picked'])===20,'all correct revision fallback');
checkPractice(count($run([],0,$pool)['picked'])===20,'new student syllabus fallback');
foreach($profiles as $i=>&$p){$p['evidence_status']='sufficient';$p['severity']=$i<3?'high':'strong';}
unset($p);
checkPractice($run($profiles,2,$pool)['actual']===['weakness'=>13,'coverage_revision'=>7],'established mix follows admin setting');
try{$run($profiles,2,[]);throw new RuntimeException('empty session accepted');}
catch(PracticeShortageException $e){checkPractice($e->shortage['available']===0 && $e->shortage['exam_id']===7,'empty pool returns shortage');}
