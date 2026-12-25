<?php
namespace App\Services\Practice;
use App\Domain\Practice\{PracticePolicy,PracticeSyllabus,PracticePlan};
use App\Models\{Exam,ExamSyllabusVersion,ExamQuestionPatternVersion,PracticeQuestionExposure,User,TestAttempt};
use App\Services\Questions\ApprovedQuestionPool;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Fully exam-scoped, frozen-version-aligned and duplicate-aware practice selection. */
final class PracticeSelector {
    /** Keep adaptive selection bounded without truncating the whole exam to the first rows. */
    private const MAX_CANDIDATE_SCAN=6000;
    private const MAX_PER_CONCEPT_SCAN=64;

    public function __construct(private readonly ApprovedQuestionPool $approved){}

    public function syllabus(Exam $exam):array {
        if(!$exam->published_syllabus_version_id)throw new DomainException('PRACTICE_SYLLABUS_NOT_PUBLISHED');
        $version=ExamSyllabusVersion::whereKey($exam->published_syllabus_version_id)
            ->where('exam_id',$exam->id)->where('state','published')->first();
        if(!$version||!hash_equals((string)$version->snapshot_sha256,hash('sha256',(string)$version->snapshot_json)))
            throw new DomainException('PRACTICE_SYLLABUS_INTEGRITY_FAILED');
        $raw=json_decode($version->snapshot_json,true,512,JSON_THROW_ON_ERROR);
        \App\Services\Weakness\WeaknessAnalysisService::flattenSyllabus($raw);
        return ['version'=>$version,'tree'=>PracticeSyllabus::extract($version->snapshot_json)];
    }
    /** Both exact content and canonical question ID are protected across revisions. */
    private function priorHashes(int $userId,int $examId,int $days):array {
        if($days===0)return ['contents'=>[],'questions'=>[]];
        $cooldown=now('UTC')->subDays($days);
        $practice=DB::table('practice_question_exposures as pe')
            ->join('practice_session_questions as pq','pq.id','=','pe.question_id')
            ->join('question_exam_assignments as qa','qa.id','=','pq.assignment_id')
            ->where('pe.user_id',$userId)->where('pe.exam_id',$examId)
            ->where('pe.created_at','>=',$cooldown)
            ->limit(4001)->get(['pe.content_sha256','qa.question_id']);
        $mock=DB::table('test_attempt_questions as aq')
            ->join('test_attempts as a','a.id','=','aq.attempt_id')
            ->join('test_responses as tr',function($join){
                $join->on('tr.attempt_id','=','aq.attempt_id')
                    ->on('tr.position','=','aq.position');
            })
            ->join('mock_test_questions as mq','mq.id','=','aq.mock_test_question_id')
            ->join('question_exam_assignments as qa','qa.id','=','mq.assignment_id')
            ->where('a.user_id',$userId)->where('a.exam_id',$examId)
            ->where('a.started_at','>=',$cooldown)
            ->whereNotNull('tr.visited_at')
            ->limit(4001)->get(['mq.content_sha256','qa.question_id']);
        if($practice->count()>4000||$mock->count()>4000)
            throw new DomainException('PRACTICE_EXPOSURE_WINDOW_TOO_LARGE');
        $contents=[];$questions=[];
        foreach([$practice,$mock] as $entries)foreach($entries as $item){
            $contents[(string)$item->content_sha256]=true;
            $questions[(int)$item->question_id]=true;
        }
        return compact('contents','questions');
    }
    private function groups(array $nodes,array $profiles,string $mode):array {
        $groups=['weakness'=>[],'coverage_revision'=>[]];
        if(in_array($mode,['subject','topic'],true)) {
            foreach($nodes as $id=>$node)$groups['coverage_revision'][$id]=10000;
            return $groups;
        }
        foreach($nodes as $id=>$node){
            $profile=$profiles[$id]??['evidence_status'=>'insufficient','severity'=>'unknown'];
            if(PracticePlan::priority($profile))
                $groups['weakness'][$id]=max(1,(int)($profile['priority_bps']??1000));
            if($mode==='coverage_gap'?PracticePolicy::eligibleProfile($profile,'coverage_gap'):!PracticePlan::priority($profile))
                $groups['coverage_revision'][$id]=max(1,10000-(int)($profile['independent_questions']??0)*200);
        }
        arsort($groups['weakness'],SORT_NUMERIC);arsort($groups['coverage_revision'],SORT_NUMERIC);
        if($mode==='weakness')$groups['coverage_revision']=[];
        if($mode==='coverage_gap')$groups['weakness']=[];
        return $groups;
    }
    /** Build a secure candidate set and allocate round-robin across eligible concepts. */
    public function select(Exam $exam,User $user,array $data,array $rules,array $tree,
        ExamSyllabusVersion $syllabus,ExamQuestionPatternVersion $pattern,?array $weakness):array {
        $mode=$data['mode'];$count=(int)$data['question_count'];
        $subject=isset($data['subject_id'])?(int)$data['subject_id']:null;
        $topic=isset($data['topic_id'])?(int)$data['topic_id']:null;
        $concept=isset($data['concept_id'])?(int)$data['concept_id']:null;
        $difficulty=$data['difficulty']??'adaptive';
        PracticePolicy::validateRequest($mode,$count,$subject,$topic,$concept,$difficulty,(int)$rules['max_questions']);
        $nodes=PracticeSyllabus::filter($tree,$subject,$topic,$concept);
        $profiles=[];
        foreach($weakness['data']['profiles']??[] as $p)$profiles[(int)$p['id']]=$p;
        $groups=$this->groups($nodes,$profiles,$mode);
        $allConcepts=array_unique(array_merge(array_keys($groups['weakness']),array_keys($groups['coverage_revision'])));
        if(!$allConcepts)throw new DomainException('PRACTICE_NO_ELIGIBLE_CONCEPTS');
        /*
         * Do not load the entire exam-wide pool for adaptive modes. A single
         * `whereIn(...)->limit(6001)` made a perfectly valid 15,000-question
         * bank fail before the allocator could choose its requested 20 items.
         * Read a bounded slice per eligible concept instead. This preserves
         * concept diversity while keeping the total candidate scan bounded.
         */
        $conceptIds=array_values(array_map('intval',$allConcepts));
        $conceptCount=count($conceptIds);
        $perConcept=min(self::MAX_PER_CONCEPT_SCAN,
            max(1,intdiv(self::MAX_CANDIDATE_SCAN,max(1,$conceptCount))));
        $remainder=max(0,self::MAX_CANDIDATE_SCAN-($perConcept*$conceptCount));
        $rows=collect();
        foreach($conceptIds as $index=>$conceptId){
            $subjectId=(int)($nodes[$conceptId]['subject_id']??0);
            $limit=$perConcept+($index<$remainder?1:0);
            $query=$this->approved->query($exam,(int)$syllabus->id,(int)$pattern->id);
            if($subjectId>0)$query->where('exam_subject_id',$subjectId);
            $query->where('exam_micro_concept_id',$conceptId);
            if($difficulty!=='adaptive')$query->where('effective_difficulty',$difficulty);
            foreach($query->with(['revision.options.asset','revision.media.asset'])
                ->orderBy('id')->limit($limit)->get() as $assignment)$rows->push($assignment);
        }
        $previous=$this->priorHashes((int)$user->id,(int)$exam->id,(int)$rules['repeat_cooldown_days']);
        $candidates=[];$unique=[];$seed=bin2hex(random_bytes(16));
        // An eligible concept may legitimately have no fresh approved questions after
        // syllabus, holdout and repeat-window filters. Keep an empty typed bucket so
        // allocation produces a controlled shortage instead of passing null by reference.
        foreach($allConcepts as $cid)$candidates[(int)$cid]=[];
        foreach($rows as $assignment){
            $cid=(int)$assignment->exam_micro_concept_id;
            if(!isset($nodes[$cid])||(int)$assignment->exam_subject_id!==$nodes[$cid]['subject_id'])continue;
            $rev=$assignment->revision;
            if(!$rev||(int)$rev->question_id!==(int)$assignment->question_id)continue;
            $sha=(string)$rev->content_sha256;
            if(!preg_match('/^[a-f0-9]{64}$/D',$sha))throw new DomainException('PRACTICE_REVISION_HASH_INVALID');
            if(isset($previous['contents'][$sha])||
                isset($previous['questions'][(int)$assignment->question_id])||
                isset($unique[$sha]))continue;
            if(PracticePolicy::holdout($sha,(int)$exam->id,$cid,(int)$rules['recovery_holdout_bps']))continue;
            if($rev->options->count()!==(int)$pattern->answer_choice_count)continue;
            $labels=$rev->options->pluck('label')->sort()->values()->all();
            if($labels!==array_slice(['A','B','C','D','E'],0,(int)$pattern->answer_choice_count))continue;
            if(!in_array($rev->correct_label,$labels,true))throw new DomainException('PRACTICE_INVALID_ANSWER_KEY');
            $unique[$sha]=true;$candidates[$cid][]=$assignment;
        }
        foreach($candidates as $cid=>&$list){
            usort($list,static fn($a,$b)=>strcmp(
                hash('sha256',$seed.'|'.$a->id),hash('sha256',$seed.'|'.$b->id)));
        }unset($list);
        return $this->allocate($mode,$count,$rules,$tree,$nodes,$profiles,$groups,$candidates,$difficulty,$seed,(int)$exam->id,
            (int)($weakness['data']['data_quality']['released_result_revisions']??0));
    }
    private function allocate(string $mode,int $count,array $rules,array $tree,array $nodes,array $profiles,
        array $groups,array $candidates,string $difficulty,string $seed,int $examId,int $results):array {
        $allConcepts=array_keys($candidates);
        $budgets=match($mode){
            'weakness'=>['weakness'=>$count,'coverage_revision'=>0],
            'coverage_gap','subject','topic'=>['weakness'=>0,'coverage_revision'=>$count],
            default=>PracticePolicy::budgets($count,(int)$rules['mixed_weakness_bps']),
        };
        if($mode==='smart_mixed' && PracticePlan::stage($profiles,$results)==='initial'){
            $budgets=PracticePlan::initialBudgets($count,(int)$rules['mixed_weakness_bps']);
            $groups=array_fill_keys(array_keys($budgets),[]);
            foreach($allConcepts as $cid){
                $p=$profiles[$cid]??[];
                $groups[PracticePlan::lane($p)][$cid]=(int)($p['wrong']??0)+(int)($p['not_visited']??0);
            }
            foreach($groups as &$ids)arsort($ids,SORT_NUMERIC);
            unset($ids);
        }
        $picked=[];$usedAssignments=[];$perConcept=[];$actual=[];
        $reasonFor=static fn(string $lane):string => match($mode){
            'coverage_gap'=>'coverage_gap','subject'=>'subject','topic'=>'topic',default=>$lane,
        };
        // Round-robin within a group. Only Smart Mixed may redistribute unused slots.
        $takeRound=function(string $lane,int $limit)use(&$picked,&$usedAssignments,&$perConcept,&$actual,
            &$candidates,$groups,$rules,$difficulty,$profiles,$tree,$nodes,$reasonFor):int{
            $added=0;
            foreach($groups[$lane] as $cid=>$priority){
                if($added>=$limit)break;
                $seen=$perConcept[$cid]??0;
                if(empty($candidates[$cid]) || $seen>=(int)$rules['max_questions_per_concept'])continue;
                $preferred=$difficulty==='adaptive'?PracticePolicy::difficultyTarget(
                    $profiles[$cid]['severity']??'unknown',$seen,$tree['subjects'][$nodes[$cid]['subject_id']]??[]):null;
                $item=$this->takeAdaptive($candidates[$cid],$preferred,$usedAssignments);
                if(!$item)continue;
                $usedAssignments[$item->id]=true;
                $perConcept[$cid]=$seen+1;
                $bucket=$reasonFor($lane);
                $picked[]=['assignment'=>$item,'bucket'=>$bucket];
                $actual[$bucket]=($actual[$bucket]??0)+1;
                $added++;
            }
            return $added;
        };
        foreach($budgets as $lane=>$needed){
            while($needed>0 && ($added=$takeRound($lane,$needed))>0)$needed-=$added;
        }
        if($mode==='smart_mixed'){
            do{
                $before=count($picked);
                foreach($groups as $lane=>$ids){
                    if(count($picked)>=$count)break;
                    $takeRound($lane,$count-count($picked));
                }
            }while(count($picked)>$before && count($picked)<$count);
        }
        if(!$picked)throw new PracticeShortageException([
            'requested'=>$count,'available'=>0,'missing'=>$count,
            'mode'=>$mode,'exam_id'=>$examId,'eligible_concepts'=>count($allConcepts),
            'reason'=>'INSUFFICIENT_FRESH_APPROVED_QUESTIONS',
        ]);
        return ['picked'=>$picked,'actual'=>$actual,'requested'=>$count,'seed'=>$seed];
    }
    private function takeAdaptive(array &$list,?string $preferred,array $used):mixed {
        if(!$list)return null;
        $at=null;
        foreach($list as $i=>$row){
            if(isset($used[$row->id]))continue;
            if($preferred===null || $row->effective_difficulty===$preferred){$at=$i;break;}
        }
        if($at===null){
            foreach($list as $i=>$row)if(!isset($used[$row->id])){$at=$i;break;}
        }
        if($at===null)return null;
        return array_splice($list,$at,1)[0];
    }
    public static function frozen($assignment):array {
        $rev=$assignment->revision;
        $assets=[];
        $verify=function($asset)use(&$assets):void {
            if(!$asset||$asset->visibility!=='private')throw new DomainException('PRACTICE_MEDIA_NOT_PRIVATE');
            if(isset($assets[$asset->id]))return;
            $disk=Storage::disk($asset->disk);
            if(!$disk->exists($asset->path))throw new DomainException('PRACTICE_MEDIA_MISSING');
            $stream=$disk->readStream($asset->path);
            if(!is_resource($stream))throw new DomainException('PRACTICE_MEDIA_READ_FAILED');
            try{$h=hash_init('sha256');hash_update_stream($h,$stream);$digest=hash_final($h);}
            finally{fclose($stream);}
            if(!hash_equals((string)$asset->sha256,$digest))throw new DomainException('PRACTICE_MEDIA_TAMPERED');
            $assets[$asset->id]=true;
        };
        $options=$rev->options->map(function($o)use($verify){
            if($o->media_asset_id)$verify($o->asset);
            return ['label'=>$o->label,'text_en'=>$o->text_en,'text_hi'=>$o->text_hi,
                'media_asset_id'=>$o->media_asset_id,'media_sha256'=>$o->asset?->sha256];
        })->all();
        $media=$rev->media->map(function($m)use($verify){
            $verify($m->asset);
            return ['context'=>$m->context,'media_asset_id'=>$m->media_asset_id,
                'sha256'=>$m->asset->sha256,'alt_en'=>$m->alt_en,'alt_hi'=>$m->alt_hi];
        })->all();
        return ['stem_en'=>$rev->stem_en,'stem_hi'=>$rev->stem_hi,'options'=>$options,
            'media'=>$media,'correct_label'=>$rev->correct_label,
            'explanation_en'=>$rev->explanation_en,'explanation_hi'=>$rev->explanation_hi,
            'metadata'=>$rev->metadata];
    }
}
