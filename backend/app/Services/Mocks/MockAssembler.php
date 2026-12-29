<?php
namespace App\Services\Mocks;
use App\Domain\Mocks\{BlueprintRules,FrozenPaperHash};
use App\Models\{Exam,MockTest,MockTestQuestion,MockTestVersion,QuestionExamAssignment,ExamQuestionPatternVersion,MockFixedPaperSession,User};
use App\Services\Questions\{ApprovedQuestionPool,PatternManager};
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
final class MockAssembler {
    public function __construct(private readonly ApprovedQuestionPool $pool,
        private readonly PatternManager $patterns,private readonly MockManager $manager,private readonly AuditWriter $audit,
        private readonly FrozenPaperVerifier $verifier,private readonly MockCooling $cooling){}
    /** An admin-only dry run; never returns answers or paper content. */
    public function preview(Exam $exam,MockTest $mock):array {
        $this->manager->owns($mock,$exam);
        if(!$mock->blueprint)throw new DomainException('BLUEPRINT_REQUIRED');
        return $this->assemble($exam,$mock,false);
    }
    private function publicationMatches(Exam $exam,MockTest $mock):?MockTestVersion {
        if(!$mock->active_version_id)return null;
        $active=$mock->versions()->whereKey($mock->active_version_id)->where('state','published')->first();
        if(!$active || $active->syllabus_version_id!==(int)$exam->published_syllabus_version_id ||
            $active->pattern_version_id!==(int)$this->patterns->current($exam)?->id)return null;
        $bp=$mock->blueprint;
        if(!$bp)return null;
        $snapshot=$active->blueprint_snapshot;
        $manual=$mock->manualQuestions->pluck('assignment_id')->map(fn($id)=>(int)$id)->all();
        $previous=$snapshot['manual_assignment_ids']??null;
        if($previous===null){
            $previous=$bp->selection_mode==='auto'?[]:$active->questions()->orderBy('position')
                ->limit(count($manual))->pluck('assignment_id')->map(fn($id)=>(int)$id)->all();
        }
        if($manual!==$previous)return null;
        $current=$bp->only(['question_count','duration_seconds','selection_mode','question_order_mode','option_shuffle',
            'max_attempts','is_free','show_result_immediately','instructions_en','instructions_hi','access_rules']);
        $current['allocations']=$mock->allocations->map->only(['exam_subject_id','exam_micro_concept_id','difficulty','question_count'])->all();
        unset($snapshot['manual_assignment_ids']);
        $defaults=['cooldown_mocks'=>100,'cooldown_days'=>30,'pyq_only'=>false];
        $current['access_rules']=array_replace($defaults,$current['access_rules']??[]);
        $snapshot['access_rules']=array_replace($defaults,$snapshot['access_rules']??[]);
        if($active->name_en!==$mock->name_en || $active->name_hi!==$mock->name_hi || $current!=$snapshot)return null;
        $this->verifier->verify($active);
        return $active;
    }
    public function publish(Exam $exam,MockTest $mock,int $expectedRevision,int $actor):MockTestVersion {
        return DB::transaction(function()use($exam,$mock,$expectedRevision,$actor){
            $lockedExam=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $locked=MockTest::whereKey($mock->id)->lockForUpdate()->firstOrFail();
            $this->manager->owns($locked,$lockedExam);
            if($locked->status==='archived')throw new DomainException('MOCK_ARCHIVED');
            if((int)$locked->revision!==$expectedRevision)throw new DomainException('STALE_MOCK_REVISION');
            if($locked->schedule && $locked->schedule->status==='scheduled')throw new DomainException('CANNOT_REPUBLISH_SCHEDULED_LIVE_TEST');
            if($lockedExam->status!=='published')throw new DomainException('PUBLISHED_EXAM_REQUIRED');
            if($same=$this->publicationMatches($lockedExam,$locked))return $same;
            $assembled=$this->assemble($lockedExam,$locked,true);
            $versions=MockTestVersion::where('mock_test_id',$locked->id)->orderByDesc('version')->get();
            $next=(int)($versions->first()?->version??0)+1;
            $pattern=$this->patterns->current($lockedExam);
            $bp=$locked->blueprint; $ordered=$assembled['selected'];
            $verifiedAssets=[];
            $assertMedia=function($asset)use(&$verifiedAssets):void {
                if(!$asset || $asset->visibility!=='private')throw new DomainException('INVALID_PAPER_MEDIA');
                if(isset($verifiedAssets[$asset->id]))return;
                $disk=Storage::disk($asset->disk);
                if(!$disk->exists($asset->path))throw new DomainException('PAPER_MEDIA_BLOB_MISSING');
                $stream=$disk->readStream($asset->path);
                if(!is_resource($stream))throw new DomainException('PAPER_MEDIA_READ_FAILED');
                try{$ctx=hash_init('sha256');hash_update_stream($ctx,$stream);$digest=hash_final($ctx);}
                finally{fclose($stream);}
                if(!hash_equals((string)$asset->sha256,$digest))throw new DomainException('PAPER_MEDIA_CHECKSUM_MISMATCH');
                $verifiedAssets[$asset->id]=true;
            };
            $paper=[];foreach($ordered as $i=>$q){
                $rev=$q->revision;
                $options=$rev->options->map(function($o)use($assertMedia){
                    if($o->media_asset_id){$assertMedia($o->asset);}
                    return ['label'=>$o->label,'text_en'=>$o->text_en,'text_hi'=>$o->text_hi,
                        'media_asset_id'=>$o->media_asset_id===null?null:(int)$o->media_asset_id,
                        'media_sha256'=>$o->asset?->sha256];
                })->all();
                $media=$rev->media->map(function($m)use($assertMedia){
                    $assertMedia($m->asset);
                    return ['context'=>$m->context,'media_asset_id'=>(int)$m->media_asset_id,
                        'sha256'=>$m->asset->sha256,'mime_type'=>$m->asset->mime_type,
                        'alt_en'=>$m->alt_en,'alt_hi'=>$m->alt_hi];
                })->all();
                $snapshot=['stem_en'=>$rev->stem_en,'stem_hi'=>$rev->stem_hi,
                    'options'=>$options,'media'=>$media,
                    'correct_label'=>$rev->correct_label,'explanation_en'=>$rev->explanation_en,
                    'explanation_hi'=>$rev->explanation_hi,'metadata'=>$rev->metadata];
                $paper[]=['position'=>(int)$i+1,'assignment_id'=>(int)$q->id,'revision_id'=>(int)$q->revision_id,
                    'exam_subject_id'=>(int)$q->exam_subject_id,
                    'exam_micro_concept_id'=>$q->exam_micro_concept_id===null?null:(int)$q->exam_micro_concept_id,
                    'effective_difficulty'=>$q->effective_difficulty,'content_sha256'=>$rev->content_sha256,
                    'question_snapshot'=>$snapshot];
            }
            $hash=FrozenPaperHash::paper($paper);
            $bpSnapshot=['manual_assignment_ids'=>$locked->manualQuestions->pluck('assignment_id')->map(fn($id)=>(int)$id)->all(),'question_count'=>$bp->question_count,'duration_seconds'=>$bp->duration_seconds,
                'selection_mode'=>$bp->selection_mode,'question_order_mode'=>$bp->question_order_mode,
                'option_shuffle'=>$bp->option_shuffle,'max_attempts'=>$bp->max_attempts,
                'is_free'=>$bp->is_free,'show_result_immediately'=>$bp->show_result_immediately,
                'instructions_en'=>$bp->instructions_en,'instructions_hi'=>$bp->instructions_hi,
                'access_rules'=>$bp->access_rules,'allocations'=>$locked->allocations->map->only(['exam_subject_id','exam_micro_concept_id','difficulty','question_count'])->all()];
            $patternSnapshot=$pattern->only(['id','version','answer_choice_count','fifth_option_mode','correct_marks','wrong_marks',
                'explicit_skip_marks','blank_marks','source_reference']);
            $versionData=['mock_test_id'=>$locked->id,'exam_id'=>$lockedExam->id,
                'version'=>$next,'state'=>'published','syllabus_version_id'=>$lockedExam->published_syllabus_version_id,
                'pattern_version_id'=>$pattern->id,'question_count'=>count($paper),'duration_seconds'=>$bp->duration_seconds,
                'test_type'=>$locked->test_type,'name_en'=>$locked->name_en,'name_hi'=>$locked->name_hi,
                'blueprint_snapshot'=>$bpSnapshot,'pattern_snapshot'=>$patternSnapshot,'paper_sha256'=>$hash,
                'published_by'=>$actor,'published_at'=>now()];
            $versionData['publication_sha256']=FrozenPaperHash::publication($versionData);
            $version=MockTestVersion::create($versionData);
            foreach($paper as $entry)MockTestQuestion::create($entry+['mock_test_version_id'=>$version->id,'exam_id'=>$lockedExam->id]);
            MockTestVersion::where('mock_test_id',$locked->id)->where('id','!=',$version->id)
                ->where('state','published')->update(['state'=>'superseded']);
            // Reject publication atomically if either the paper or policy snapshot fails integrity verification.
            $this->verifier->verify($version);
            $locked->active_version_id=$version->id;$locked->status='published';$locked->revision++;$locked->save();
            $this->manager->event($locked,$actor,'published',['version'=>$next,'paper_sha256'=>$hash]);
            $this->audit->record($actor,'mock.publish','mock',(string)$locked->id,['version'=>$next,'exam_id'=>$lockedExam->id]);
            return $version;
        },3);
    }
    private function assemble(Exam $exam,MockTest $mock,bool $withContent):array {
        $mock->load(['blueprint','allocations','manualQuestions']);$bp=$mock->blueprint;
        if(!$bp)throw new DomainException('BLUEPRINT_REQUIRED');
        $allocations=$mock->allocations->map->only(['exam_subject_id','exam_micro_concept_id','difficulty','question_count'])->all();
        $manual=$mock->manualQuestions->pluck('assignment_id')->map(fn($v)=>(int)$v)->all();
        BlueprintRules::validate($bp->toArray(),$allocations,$manual);
        $fixedSessionId=(int)($bp->access_rules['fixed_paper_session_id']??0);
        if($mock->test_type==='live' && ($bp->access_rules['paper_source']??'auto')==='upload' && !$fixedSessionId)
            throw new DomainException('LIVE_FIXED_PAPER_REVIEW_REQUIRED');
        if(in_array($mock->test_type,['pyq','expert','live'],true)
            && ($mock->test_type!=='live'||$fixedSessionId)
            && ($mock->test_type!=='live'||($bp->access_rules['paper_source']??'auto')==='upload') ){
            // A legacy manual configuration cannot bypass the new independent 100-question
            // editorial sign-off. Only the exact reviewed ordered paper can be frozen.
            $sessionId=(int)($bp->access_rules['fixed_paper_session_id']??0);
            $session=MockFixedPaperSession::whereKey($sessionId)->where('mock_test_id',$mock->id)
                ->where('status','attached')->first();
            $reviewer=$session?->reviewed_by?User::find((int)$session->reviewed_by):null;
            $samePerson=$session && (int)$session->reviewed_by===(int)$session->created_by;
            $trustedSelfReview=$samePerson && $reviewer?->hasRole('super_admin');
            if(!$session || !$session->reviewed_by || !$session->reviewed_at ||
                ($samePerson && !$trustedSelfReview) ||
                mb_strlen(trim((string)$session->source_reference))<8)
                throw new DomainException('INDEPENDENT_FIXED_PAPER_REVIEW_REQUIRED');
            $reviewed=$session->items()->orderBy('position')->pluck('assignment_id')->map(fn($x)=>(int)$x)->all();
            if(count($reviewed)!==100||$reviewed!==$manual)
                throw new DomainException('FIXED_PAPER_HAS_CHANGED_SINCE_REVIEW');
        }
        $this->manager->validateNodes($exam,$allocations);
        $this->manager->validateFullMockCoverage($exam,$mock->test_type,$allocations,(int)$bp->question_count);
        $currentPattern=$this->patterns->current($exam);
        if(!$currentPattern)throw new DomainException('PUBLISHED_PATTERN_REQUIRED');
        $syllabusId=(int)$exam->published_syllabus_version_id;
        $cooling=(array)($bp->access_rules??[]);
        $coolM=(int)($cooling['cooldown_mocks']??100);$coolD=(int)($cooling['cooldown_days']??30);
        if($coolM<0||$coolM>100||$coolD<0||$coolD>365)throw new DomainException('MOCK_COOLING_OUT_OF_RANGE');
        // Retain eligible assignments and their order when only metadata changes.
        $priorities=[];
        if($mock->active_version_id){
            $prior=$mock->versions()->whereKey($mock->active_version_id)->where('state','published')->first();
            if($prior && $prior->syllabus_version_id===$syllabusId && $prior->pattern_version_id===(int)$currentPattern->id
                && ($prior->blueprint_snapshot['allocations']??[])==$allocations){
                $priorities=array_flip($prior->questions()->pluck('assignment_id')->all());
            }
        }
        $selections=[];$selected=[];$issues=[];
        // Fetch all manually locked rows in one exam-scoped query; preserve configured order below.
        // Previously this executed one query + eager loads per manual question (up to 500 N+1s).
        $manualRows=collect();
        if($manual){
            $manualQuery=$this->pool->query($exam,$syllabusId,$currentPattern->id);
            if($mock->test_type==='pyq')$manualQuery->where('source_metadata->verified_pyq',true);
            $manualQuery=$this->cooling->apply($manualQuery,$mock,(int)$exam->id,$coolM,$coolD);
            $manualRows=$manualQuery->whereIn('id',$manual)
                ->with(['revision.options.asset','revision.media.asset'])
                ->when($withContent,fn($q)=>$q->lockForUpdate())->get()->keyBy('id');
        }
        foreach($manual as $id){
            $row=$manualRows->get($id);
            if(!$row)throw new DomainException('MANUAL_QUESTION_NOT_IN_APPROVED_POOL');
            $slot=BlueprintRules::matchAllocation($row->toArray(),$allocations);
            if($slot===null)throw new DomainException('MANUAL_QUESTION_OUTSIDE_BLUEPRINT');
            $selections[$slot]??=[];
            if(count($selections[$slot])>=(int)$allocations[$slot]['question_count'])throw new DomainException('MANUAL_ALLOCATION_EXCEEDED');
            $selections[$slot][]=$row;$selected[$row->id]=true;
        }
        foreach($allocations as $slot=>$a){
            $needed=(int)$a['question_count']-count($selections[$slot]??[]);
            $q=$this->pool->query($exam,$syllabusId,$currentPattern->id,
                (int)$a['exam_subject_id'],isset($a['exam_micro_concept_id'])?(int)$a['exam_micro_concept_id']:null,$a['difficulty']);
            // PYQ uses verified source metadata and never accidentally includes generic practice questions.
            if($mock->test_type==='pyq')$q->where('source_metadata->verified_pyq',true);
            $q=$this->cooling->apply($q,$mock,(int)$exam->id,$coolM,$coolD);
            if($needed===0)continue;
            $candidates=$q->whereNotIn('id',array_keys($selected))->with(['revision.options.asset','revision.media.asset'])
                ->orderBy('id')->limit(20001)->when($withContent,fn($q)=>$q->lockForUpdate())->get();
            if($candidates->count()>20000)throw new DomainException('QUESTION_POOL_TOO_LARGE_REFINE_BLUEPRINT');
            if($candidates->count()<$needed)$issues[]=['slot'=>$slot,'required'=>$needed,'available'=>$candidates->count(),
                'subject_id'=>$a['exam_subject_id'],'difficulty'=>$a['difficulty'],'concept_id'=>$a['exam_micro_concept_id']??null];
            // Deterministic, unpredictable-to-students ordering with a stable publisher-side seed.
            $seed=$exam->id.'|'.$mock->id.'|'.$mock->revision.'|'.$slot.'|'.$syllabusId.'|'.$currentPattern->id;
            $ordered=$candidates->sortBy(fn($r)=>isset($priorities[$r->id])?sprintf('A%06d',$priorities[$r->id]):'B'.hash('sha256',$seed.'|'.$r->id))->take(max(0,$needed));
            foreach($ordered as $row){$selections[$slot][]=$row;$selected[$row->id]=true;}
        }
        if($issues)throw new MockShortageException($issues);
        $paper=[];
        // Manual/hybrid paper positions are honoured, remaining questions are in bucket order.
        foreach($manual as $id)foreach($selections as $rows)foreach($rows as $row)if($row->id===$id){$paper[$row->id]=$row;break 2;}
        foreach($selections as $rows)foreach($rows as $row)$paper[$row->id]=$row;
        if(count($paper)!==(int)$bp->question_count)throw new DomainException('ASSEMBLED_COUNT_MISMATCH');
        // Frozen version preserves editorial positions. Student shuffle is committed to each attempt.
        $paper=array_values($paper);
        return ['count'=>count($paper),'exam_id'=>(int)$exam->id,'syllabus_version_id'=>$syllabusId,
            'pattern_version_id'=>$currentPattern->id,'allocation_count'=>count($allocations),
            'selected'=>$withContent?$paper:[], 'shortages'=>[]];
    }
}
