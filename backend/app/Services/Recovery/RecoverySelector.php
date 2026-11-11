<?php
namespace App\Services\Recovery;
use App\Domain\Practice\PracticePolicy;
use App\Domain\Recovery\RecoveryRules;
use App\Models\{Exam,ExamQuestionPatternVersion,ExamSyllabusVersion,User};
use App\Services\Practice\PracticeSelector;
use App\Services\Questions\ApprovedQuestionPool;
use DomainException;
use Illuminate\Support\Facades\DB;
/** Recoveries use never-seen HOLDOUT questions; revisions use previously encountered PRACTICE questions. */
final class RecoverySelector {
    public function __construct(private readonly ApprovedQuestionPool $approved){}
    private function exposures(int $user,int $exam):array {
        // Cross-exam sharing doesn't grant a second first sight of a canonical question.
        $practice=DB::table('practice_question_exposures as pe')
            ->join('practice_session_questions as pq','pq.id','=','pe.question_id')
            ->join('question_exam_assignments as a','a.id','=','pq.assignment_id')
            ->where('pe.user_id',$user)->orderByDesc('pe.id')->limit(4001)
            ->get(['a.question_id','pe.content_sha256']);
        $mocks=DB::table('test_attempt_questions as aq')
            ->join('test_attempts as ta','ta.id','=','aq.attempt_id')
            ->join('test_responses as tr',function($j){$j->on('tr.attempt_id','=','aq.attempt_id')->on('tr.position','=','aq.position');})
            ->join('mock_test_questions as mq','mq.id','=','aq.mock_test_question_id')
            ->join('question_exam_assignments as a','a.id','=','mq.assignment_id')
            ->where('ta.user_id',$user)->whereNotNull('tr.visited_at')
            ->orderByDesc('ta.id')->limit(4001)->get(['a.question_id','mq.content_sha256']);
        $recovery=DB::table('recovery_session_questions as rq')
            ->join('recovery_sessions as rs','rs.id','=','rq.session_id')
            ->where('rs.user_id',$user)->orderByDesc('rq.id')->limit(4001)
            ->get(['rq.canonical_question_id as question_id','rq.content_sha256']);
        if($practice->count()>4000||$mocks->count()>4000||$recovery->count()>4000)
            throw new DomainException('RECOVERY_EXPOSURE_SCAN_LIMIT');
        $seen=['ids'=>[],'hashes'=>[]];
        foreach([$practice,$mocks,$recovery] as $set)foreach($set as $r){
            $seen['ids'][(int)$r->question_id]=true;
            $seen['hashes'][(string)$r->content_sha256]=true;
        }
        return $seen;
    }
    public function choose(Exam $exam,int $user,int $concept,int $subject,
        ExamSyllabusVersion $syllabus,ExamQuestionPatternVersion $pattern,string $mode,
        int $count,int $maxScan,int $holdoutBps):array {
        if(!in_array($mode,['recovery','revision'],true))throw new DomainException('RECOVERY_INVALID_MODE');
        $query=$this->approved->query($exam,(int)$syllabus->id,(int)$pattern->id,$subject,$concept);
        $rows=$query->with(['revision.options.asset','revision.media.asset'])
            ->orderBy('id')->limit($maxScan+1)->get();
        if($rows->count()>$maxScan)throw new DomainException('RECOVERY_POOL_SCAN_LIMIT');
        $seen=$this->exposures($user,(int)$exam->id);
        $sourceAllowed=[];
        if($mode==='revision'){
            // Revision may deliberately reuse seen practice content; never use reserved verification content.
            $prior=DB::table('practice_question_exposures as pe')
                ->join('practice_session_questions as pq','pq.id','=','pe.question_id')
                ->join('practice_sessions as ps','ps.id','=','pq.session_id')
                ->where('pe.user_id',$user)->where('pe.exam_id',$exam->id)
                ->where('ps.syllabus_version_id',$syllabus->id)->where('pq.concept_id',$concept)
                ->orderByDesc('pe.id')->limit(4001)->get(['pq.assignment_id','pe.content_sha256']);
            if($prior->count()>4000)throw new DomainException('REVISION_HISTORY_SCAN_LIMIT');
            foreach($prior as $p){$sourceAllowed[(string)$p->content_sha256]=true;}
        }
        $candidates=[];$seenWithin=[];$seenCanonical=[];
        foreach($rows as $a){
            $rev=$a->revision;
            if(!$rev||(int)$rev->question_id!==(int)$a->question_id ||
                (int)$a->exam_id!==(int)$exam->id ||(int)$a->exam_micro_concept_id!==$concept ||
                (int)$a->exam_subject_id!==$subject)continue;
            $sha=(string)$rev->content_sha256;
            if(!preg_match('/^[a-f0-9]{64}$/D',$sha)||isset($seenWithin[$sha])||
                isset($seenCanonical[(int)$a->question_id]))continue;
            $reserved=RecoveryRules::holdout($sha,(int)$exam->id,$concept,$holdoutBps);
            if($mode==='recovery'){
                if(!$reserved||isset($seen['ids'][(int)$a->question_id])||isset($seen['hashes'][$sha]))continue;
            }else{
                if($reserved || !isset($sourceAllowed[$sha]))continue;
            }
            $labels=$rev->options->pluck('label')->sort()->values()->all();
            if($labels!==array_slice(['A','B','C','D','E'],0,(int)$pattern->answer_choice_count)||
                !in_array($rev->correct_label,$labels,true))continue;
            $seenWithin[$sha]=true;$seenCanonical[(int)$a->question_id]=true;$candidates[]=$a;
        }
        if(count($candidates)<$count)throw new DomainException($mode==='recovery'
            ?'INSUFFICIENT_INDEPENDENT_RECOVERY_QUESTIONS':'INSUFFICIENT_SEEN_REVISION_QUESTIONS');
        $seed=bin2hex(random_bytes(16));
        usort($candidates,static fn($a,$b)=>strcmp(hash('sha256',$seed.$a->id),hash('sha256',$seed.$b->id)));
        $picked=array_slice($candidates,0,$count);$result=[];
        foreach($picked as $i=>$a){
            $snapshot=PracticeSelector::frozen($a);
            $labels=array_column($snapshot['options'],'label');sort($labels);
            $mapOrder=$labels;shuffle($mapOrder);
            $map=array_combine($labels,$mapOrder);
            if($pattern->fifth_option_mode==='decline')$map['E']='E';
            $result[]=['position'=>$i+1,'exam_id'=>(int)$exam->id,'assignment_id'=>(int)$a->id,
                'revision_id'=>(int)$a->revision_id,'canonical_question_id'=>(int)$a->question_id,
                'subject_id'=>(int)$subject,'concept_id'=>(int)$concept,
                'difficulty'=>(string)$a->effective_difficulty,'content_sha256'=>(string)$a->revision->content_sha256,
                'snapshot_json'=>json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
                'option_map'=>$map];
        }
        return $result;
    }
}
