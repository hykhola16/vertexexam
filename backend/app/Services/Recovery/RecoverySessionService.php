<?php
namespace App\Services\Recovery;
use App\Domain\Attempts\AttemptQuestionPresenter;
use App\Domain\Practice\PracticePolicy;
use App\Domain\QuestionBank\ResponsePolicy;
use App\Domain\Recovery\{RecoveryRules,RecoveryEvidenceLineage,RecoverySubmissionIntegrity,RecoveryRevisionPlan,RecoveryPracticeEvidence};
use App\Models\{Exam,ExamQuestionPatternVersion,PracticeEvidenceExport,PracticeSession,PracticeSubmissionReceipt,WeaknessAnalysisRun,WeaknessEvidenceItem,RecoveryResponse,
    RecoveryRevisionSchedule,RecoverySaveReceipt,RecoverySession,RecoverySessionQuestion,
    RecoveryStateEvent,RecoverySubmissionReceipt,StudentConceptRecoveryState,User,UserExamPreference};
use App\Services\Practice\PracticeSelector;
use App\Services\Questions\PatternManager;
use App\Services\Weakness\WeaknessAnalysisService;
use App\Services\Billing\Entitlements;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
/** Recovery evidence has an independent lifecycle: not official mock and not low-stakes practice. */
final class RecoverySessionService {
    public function __construct(private readonly RecoverySelector $selector,
        private readonly RecoveryRuleManager $rules,private readonly PracticeSelector $syllabusReader,
        private readonly PatternManager $patterns,private readonly WeaknessAnalysisService $weakness,
        private readonly Entitlements $entitlements){}
    private function owner(int $user,int $id,bool $lock=false):RecoverySession {
        $q=RecoverySession::whereKey($id)->where('user_id',$user);
        return ($lock?$q->lockForUpdate():$q)->firstOrFail();
    }
    private function questions(RecoverySession $s){return RecoverySessionQuestion::where('session_id',$s->id)->orderBy('position')->get();}
    private function verify(RecoverySession $s,$questions):void {
        if($questions->count()!==(int)$s->question_count ||
            !hash_equals((string)$s->paper_sha256,RecoveryRules::paperHash($questions)))
            throw new DomainException('RECOVERY_FROZEN_PAPER_TAMPERED');
        foreach($questions as $q)if((int)$q->exam_id!==(int)$s->exam_id ||
            (int)$q->concept_id!==(int)$s->concept_id)
            throw new DomainException('RECOVERY_QUESTION_SCOPE_INVALID');
    }
    private function pattern(RecoverySession $s):ExamQuestionPatternVersion {
        $p=ExamQuestionPatternVersion::whereKey($s->pattern_version_id)->where('exam_id',$s->exam_id)
            ->whereIn('state',['published','superseded'])->first();
        if(!$p)throw new DomainException('RECOVERY_PATTERN_MISSING');
        ResponsePolicy::validate((string)$p->fifth_option_mode,(int)$p->answer_choice_count);
        return $p;
    }
    private function active(RecoverySession $s):void {
        if($s->status!=='active')throw new DomainException('RECOVERY_ALREADY_FINISHED');
        if(now('UTC')->gte($s->deadline_at))throw new DomainException('RECOVERY_DEADLINE_PASSED');
    }
    /** One bounded, integrity-checked evidence scan for the entire exam, not N queries per concept. */
    private array $practiceCache=[];
    private function practiceEvidenceMap(int $user,int $exam,int $syllabus):array {
        $cacheKey="$user:$exam:$syllabus";
        if(isset($this->practiceCache[$cacheKey]))return $this->practiceCache[$cacheKey];
        $rows=PracticeEvidenceExport::where('user_id',$user)->where('exam_id',$exam)
            ->where('syllabus_version_id',$syllabus)->orderByDesc('id')->limit(101)->get();
        if($rows->count()>100)throw new DomainException('RECOVERY_PRACTICE_HISTORY_SCAN_LIMIT');
        $byConcept=[];
        foreach($rows as $e){
            if(!hash_equals((string)$e->evidence_sha256,hash('sha256',(string)$e->evidence_json)))
                throw new DomainException('RECOVERY_PRACTICE_EVIDENCE_TAMPERED');
            $body=json_decode($e->evidence_json,true,512,JSON_THROW_ON_ERROR);
            if((int)($body['user_id']??0)!==$user||(int)($body['exam_id']??0)!==$exam||
                (int)($body['syllabus_version_id']??0)!==$syllabus)
                throw new DomainException('RECOVERY_PRACTICE_EVIDENCE_SCOPE');
            $session=PracticeSession::whereKey($e->session_id)->where('user_id',$user)
                ->where('exam_id',$exam)->where('syllabus_version_id',$syllabus)->first();
            $receipt=PracticeSubmissionReceipt::where('session_id',$e->session_id)->first();
            if(!$session||!in_array($session->status,['submitted','expired'],true)||!$receipt ||
                !hash_equals($receipt->result_sha256,hash('sha256',(string)$receipt->result_json))||
                !hash_equals($receipt->answers_sha256,hash('sha256',(string)$receipt->answers_json))||
                !hash_equals((string)($body['result_sha256']??''),(string)$receipt->result_sha256)||
                !hash_equals((string)($body['receipt_id']??''),(string)$receipt->receipt_id)||
                !hash_equals((string)($body['paper_sha256']??''),(string)$session->paper_sha256))
                throw new DomainException('RECOVERY_PRACTICE_RECEIPT_MISMATCH');
            $created=$e->created_at?->getTimestamp()??0;
            foreach($body['observations']??[] as $o){
                if(($o['classification']??'')!=='correct')continue;
                $cid=(int)($o['concept_id']??0);$sha=$o['question_sha256']??'';
                if($cid<1||!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha))
                    throw new DomainException('RECOVERY_EVIDENCE_HASH_INVALID');
                $byConcept[$cid]=RecoveryPracticeEvidence::record($byConcept[$cid]??[],$sha,$created);
            }
        }
        return $this->practiceCache[$cacheKey]=$byConcept;
    }
    private function practiceEvidence(int $user,int $exam,int $syllabus,int $concept,?int $after=null):array {
        $item=$this->practiceEvidenceMap($user,$exam,$syllabus)[$concept]??null;
        return RecoveryPracticeEvidence::summarize($item,$after);
    }
    /** New UTC day does not invalidate a run; material official evidence or rule changes do. */
    /** Only corrections to THIS concept invalidate its recovery, not unrelated exam concepts.
     * A new published weakness engine version still changes its digest by design.
     */
    private array $lineageCache=[];
    private function evidenceLineage(int $runId,int $conceptId):string {
        if($conceptId<1)throw new DomainException('RECOVERY_LINEAGE_CONCEPT_INVALID');
        if(!isset($this->lineageCache[$runId])){
            $run=WeaknessAnalysisRun::whereKey($runId)->where('status','completed')->first();
            if(!$run)throw new DomainException('RECOVERY_WEAKNESS_RUN_MISSING');
            $evidence=WeaknessEvidenceItem::where('run_id',$runId)->orderBy('result_item_id')->limit(30001)
                ->get(['result_item_id','result_revision_id','concept_id','question_sha256',
                    'classification','difficulty','independent_answer']);
            if($evidence->count()>30000)throw new DomainException('RECOVERY_LINEAGE_SCAN_LIMIT');
            $byConcept=[];
            foreach($evidence as $row)$byConcept[(int)$row->concept_id][]=$row->getAttributes();
            $this->lineageCache[$runId]=['version'=>(int)$run->engine_version_id,'groups'=>$byConcept];
        }
        $entry=$this->lineageCache[$runId];
        return RecoveryEvidenceLineage::sha($entry['version'],$entry['groups'][$conceptId]??[]);
    }
    private function fresh(int $user,Exam $exam):array {
        $r=$this->weakness->report($user,$exam);
        if(($r['status']??'')==='refresh_required'){
            // Part 09 fingerprints include the UTC day. Day 15 would otherwise be
            // impossible to take unless a separate background job happened to run.
            // Recompute from released, verified results; only material per-concept
            // lineage changes can invalidate a recovery state.
            $this->weakness->recompute($user,$exam);
            $r=$this->weakness->report($user,$exam);
        }
        if(($r['status']??'')!=='ready')throw new DomainException('RECOVERY_WEAKNESS_REFRESH_REQUIRED');
        return $r;
    }
    public function dashboard(int $user,Exam $exam):array {
        $report=$this->fresh($user,$exam);
        $rules=$this->rules->active()->rules_json;
        $states=StudentConceptRecoveryState::where('user_id',$user)->where('exam_id',$exam->id)
            ->where('syllabus_version_id',$report['syllabus_version_id'])->get()->keyBy('concept_id');
        $list=[];$dueRevisions=[];$scheduledRevisions=[];$completedStages=0;$pendingStages=0;$now=now('UTC');
        foreach($report['data']['profiles']??[] as $p){
            $id=(int)$p['id'];$state=$states->get($id);
            $practice=$this->practiceEvidence($user,(int)$exam->id,(int)$report['syllabus_version_id'],$id);
            $profileEligible=RecoveryRules::profileEligible($p);
            $eligible=$profileEligible&&
                $practice['independent_correct']>=$rules['minimum_practice_correct'];
            $waitUntil=$practice['last_correct_at']?gmdate('c',$practice['last_correct_at']+$rules['minimum_delay_hours']*3600):null;
            $nowTimestamp=now('UTC')->getTimestamp();
            $delayRemaining=max(0,(int)(($practice['last_correct_at']??0)+$rules['minimum_delay_hours']*3600-$nowTimestamp));
            $schedules=$state?RecoveryRevisionSchedule::where('state_id',$state->id)
                ->where('cycle',$state->cycle)->orderBy('day_offset')
                ->get(['day_offset','due_at','status'])->toArray():[];
            $stale=$state && !hash_equals((string)$state->evidence_lineage_sha256,
                $this->evidenceLineage((int)$report['run_id'],$id));
            $latest=$state?RecoverySession::where('state_id',$state->id)->orderByDesc('id')->first():null;
            $after=$latest?->submitted_at?->getTimestamp();
            $newPracticeCorrect=$state&&$after!==null?
                $this->practiceEvidence($user,(int)$exam->id,(int)$report['syllabus_version_id'],$id,$after)['new_correct_since']:0;
            $freshPractice=!$state || ($after!==null && $newPracticeCorrect>=$rules['minimum_practice_correct']);
            $requiresFreshPractice=$state&&($stale||in_array($state->status,['needs_practice','reassessment_required'],true));
            $practiceBasis=$requiresFreshPractice?$newPracticeCorrect:$practice['independent_correct'];
            $practiceRemaining=max(0,(int)$rules['minimum_practice_correct']-(int)$practiceBasis);
            $reason=match(true){
                !$profileEligible=>'not_eligible',
                (bool)$stale=>'reassessment_required',
                $state?->status==='verified'=>'verified',
                $state?->status==='provisional'=>'revision_schedule',
                $state?->status==='ready'=>'verification_in_progress',
                !$freshPractice=>'new_practice_needed',
                $practiceRemaining>0=>'practice_needed',
                $delayRemaining>0=>'delay_pending',
                $eligible=>'ready',
                default=>'not_ready',
            };
            $recoveryStatus=$stale?'reassessment_required':($state?->status??'not_ready');
            if(!$stale)foreach($schedules as $scheduled){
                if(($scheduled['status']??'')==='completed')$completedStages++;
                elseif(($scheduled['status']??'')==='pending')$pendingStages++;
            }
            $nextStage=RecoveryRevisionPlan::nextScheduled($stale?[]:$schedules,$recoveryStatus,(bool)$stale,$now);
            if($nextStage){$stageRow=['concept_id'=>$id,'name_en'=>$p['name_en']??'',
                'name_hi'=>$p['name_hi']??'','day_offset'=>$nextStage['day_offset'],
                'mode'=>$nextStage['mode'],'due_at'=>$nextStage['due_at'],'due_now'=>$nextStage['due_now']];
                $scheduledRevisions[]=$stageRow;
                if($nextStage['due_now'])$dueRevisions[]=$stageRow;
            }
            $list[]=['concept_id'=>$id,'name_en'=>$p['name_en']??'',
                'name_hi'=>$p['name_hi']??'','severity'=>$p['severity']??'unknown',
                'evidence_status'=>$p['evidence_status']??'insufficient',
                'recovery_candidate'=>$profileEligible,'recovery_tracked'=>(bool)$state,
                'practice_correct_unique'=>$practice['independent_correct'],
                'practice_remaining'=>$practiceRemaining,'delay_remaining_seconds'=>$delayRemaining,
                'eligibility_reason'=>$reason,
                'eligible_for_initial_recovery'=>$eligible&&$freshPractice&&
                    (!$state||in_array($state->status,['needs_practice','reassessment_required'],true)||$stale)
                    &&($practice['last_correct_at']??0)+$rules['minimum_delay_hours']*3600<=$nowTimestamp,
                'earliest_initial_verification'=>$waitUntil,
                'recovery_status'=>$recoveryStatus,
                'evidence_recheck_required'=>(bool)$stale,'schedules'=>$stale?[]:$schedules];
        }
        return ['exam_id'=>(int)$exam->id,'syllabus_version_id'=>$report['syllabus_version_id'],
            'analysis_run_id'=>$report['run_id'],'requirements'=>[
                'practice_correct'=>(int)$rules['minimum_practice_correct'],
                'delay_hours'=>(int)$rules['minimum_delay_hours'],
                'verification_questions'=>(int)$rules['verification_questions'],
                'revision_days'=>$rules['revision_days'],
            ],'concepts'=>$list,'due_revisions'=>$dueRevisions,
            'scheduled_revisions'=>$scheduledRevisions,
            'revision_summary'=>['tracked_concepts'=>count(array_filter($list,static fn($c)=>$c['recovery_tracked'])),
                'due_now'=>count($dueRevisions),'upcoming'=>count($scheduledRevisions)-count($dueRevisions),
                'completed_stages'=>$completedStages,'pending_stages'=>$pendingStages],
            'tracked_concepts'=>count(array_filter($list,static fn($c)=>$c['recovery_tracked']))];
    }
    /** Only the next actionable stage is due; day 15 is gated on days 1/3/7. */
    public function due(int $user,Exam $exam):array {
        if(!$this->entitlements->active($user))return [
            'upgrade_required'=>true,'due'=>[],'scheduled'=>[],'total'=>0,
            'requirements'=>[],'tracked_concepts'=>0,
            'revision_summary'=>['tracked_concepts'=>0,'due_now'=>0,'upcoming'=>0,
                'completed_stages'=>0,'pending_stages'=>0],
        ];
        $dashboard=$this->dashboard($user,$exam);
        return ['due'=>$dashboard['due_revisions'],'scheduled'=>$dashboard['scheduled_revisions'],
            'total'=>count($dashboard['due_revisions']),'requirements'=>$dashboard['requirements'],
            'tracked_concepts'=>$dashboard['tracked_concepts'],'revision_summary'=>$dashboard['revision_summary']];
    }
    private function stateOrCreate(int $user,Exam $exam,int $concept,array $report,array $rules):StudentConceptRecoveryState {
        $state=StudentConceptRecoveryState::where('user_id',$user)->where('exam_id',$exam->id)
            ->where('syllabus_version_id',$report['syllabus_version_id'])
            ->where('concept_id',$concept)->lockForUpdate()->first();
        if($state){
            $lineage=$this->evidenceLineage((int)$report['run_id'],$concept);
            if(!hash_equals((string)$state->evidence_lineage_sha256,$lineage)){
                // Official evidence/answer-key changed. An old verified status cannot be trusted.
                // A fresh practice cycle AFTER the previous verification is required to re-arm.
                $latest=RecoverySession::where('state_id',$state->id)->orderByDesc('id')->first();
                $after=$latest?->submitted_at?->getTimestamp();
                $e=$this->practiceEvidence($user,(int)$exam->id,(int)$report['syllabus_version_id'],$concept,$after);
                $last=$e['last_correct_at']??0;
                if(!$latest||$after===null||!$last||
                    $e['new_correct_since']<$rules['minimum_practice_correct']||
                    now('UTC')->getTimestamp()<$last+$rules['minimum_delay_hours']*3600)
                    throw new DomainException('RECOVERY_OFFICIAL_EVIDENCE_CHANGED');
                RecoveryRevisionSchedule::where('state_id',$state->id)->where('status','pending')
                    ->update(['status'=>'cancelled','updated_at'=>now('UTC')]);
                $previous=$state->status;$state->cycle=(int)$state->cycle+1;
                $state->status='ready';$state->provisional_at=null;$state->verified_at=null;
                $state->last_practice_at=gmdate('Y-m-d H:i:s',$last);
                $state->weakness_run_id=$report['run_id'];
                $state->weakness_source_sha256=$report['source_sha256'];
                $state->evidence_lineage_sha256=$lineage;$state->save();
                RecoveryStateEvent::create(['state_id'=>$state->id,'session_id'=>null,
                    'previous_status'=>$previous,'next_status'=>'ready','reason'=>'official_evidence_changed',
                    'evidence_sha256'=>$lineage,'created_at'=>now('UTC')]);
            }
            // A failed verification can be retried ONLY after genuinely new successful practice
            // and the configured delay; keep each previous cycle and receipts immutable.
            if(in_array($state->status,['needs_practice','reassessment_required'],true)){
                $latest=RecoverySession::where('state_id',$state->id)->orderByDesc('id')->first();
                $after=$latest?->submitted_at?->getTimestamp();
                $e=$this->practiceEvidence($user,(int)$exam->id,(int)$report['syllabus_version_id'],$concept,$after);
                $lastPass=$e['last_correct_at']??0;
                if(!$lastPass || !$latest || $after===null ||
                    $e['new_correct_since']<$rules['minimum_practice_correct'] ||
                    now('UTC')->getTimestamp()<$lastPass+$rules['minimum_delay_hours']*3600)
                    throw new DomainException('RECOVERY_NEW_PRACTICE_REQUIRED');
                $state->cycle=(int)$state->cycle+1;
                $state->status='ready';$state->provisional_at=null;$state->verified_at=null;
                $state->last_practice_at=gmdate('Y-m-d H:i:s',$lastPass);
                $state->weakness_run_id=$report['run_id'];
                $state->weakness_source_sha256=$report['source_sha256'];
                $state->evidence_lineage_sha256=$lineage;$state->save();
            }
            return $state;
        }
        $profile=null;
        foreach($report['data']['profiles']??[] as $p)if((int)$p['id']===$concept){$profile=$p;break;}
        if(!$profile||!RecoveryRules::profileEligible($profile))
            throw new DomainException('RECOVERY_CONCEPT_NOT_WEAK_ENOUGH');
        $e=$this->practiceEvidence($user,(int)$exam->id,(int)$report['syllabus_version_id'],$concept);
        if($e['independent_correct']<$rules['minimum_practice_correct']||!$e['last_correct_at'])
            throw new DomainException('RECOVERY_NEEDS_PRACTICE_EVIDENCE');
        if(now('UTC')->getTimestamp()<$e['last_correct_at']+$rules['minimum_delay_hours']*3600)
            throw new DomainException('RECOVERY_DELAY_NOT_ELAPSED');
        return StudentConceptRecoveryState::create(['user_id'=>$user,'exam_id'=>$exam->id,
            'syllabus_version_id'=>$report['syllabus_version_id'],'concept_id'=>$concept,
            'weakness_run_id'=>$report['run_id'],'weakness_source_sha256'=>$report['source_sha256'],
            'evidence_lineage_sha256'=>$this->evidenceLineage((int)$report['run_id'],$concept),
            'status'=>'ready','last_practice_at'=>gmdate('Y-m-d H:i:s',$e['last_correct_at'])]);
    }
    public function start(User $user,Exam $exam,int $concept,string $mode):array {
        if(!in_array($mode,['recovery','revision'],true))throw new DomainException('RECOVERY_INVALID_MODE');
        return DB::transaction(function()use($user,$exam,$concept,$mode){
            $u=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if($u->status!=='active'||$exam->status!=='published')throw new DomainException('RECOVERY_ACCESS_DENIED');
            if(!UserExamPreference::where('user_id',$u->id)->where('exam_slug',$exam->slug)->exists())
                throw new DomainException('EXAM_NOT_SELECTED_BY_STUDENT');
            // Resume is tied to its original frozen paper/rule version. A newer syllabus,
            // marking pattern or weakness run must not destroy a valid in-progress session.
            $existing=RecoverySession::where('user_id',$u->id)->where('exam_id',$exam->id)
                ->where('status','active')->lockForUpdate()->first();
            if($existing){
                if(now('UTC')->gte($existing->deadline_at)){
                    $this->finishLocked($existing,'deadline');
                }elseif((int)$existing->concept_id===$concept && $existing->mode===$mode){
                    $this->verify($existing,$this->questions($existing));
                    return ['resumed'=>true,'session'=>$this->sessionData($existing)];
                }else throw new DomainException('RECOVERY_ACTIVE_SESSION_EXISTS');
            }
            if($mode==='revision'&&!$this->entitlements->active((int)$u->id))
                throw new DomainException('PREMIUM_REQUIRED_FOR_REVISION');
            $rule=$this->rules->active();$rules=$rule->rules_json;
            $tree=$this->syllabusReader->syllabus($exam);
            $report=$this->fresh((int)$u->id,$exam);
            if((int)$report['syllabus_version_id']!==(int)$tree['version']->id)
                throw new DomainException('RECOVERY_SYLLABUS_CHANGED');
            if(!isset($tree['tree']['nodes'][$concept]))throw new DomainException('RECOVERY_CONCEPT_OUTSIDE_EXAM');
            $s=$this->stateOrCreate((int)$u->id,$exam,$concept,$report,$rules);
            $schedule=null;$phase='initial';
            if($mode==='recovery' && $s->status==='ready'){
                // Initial independent verification does not require a revision stage.
            }else{
                if($s->status!=='provisional')throw new DomainException(
                    $mode==='recovery'?'RECOVERY_STATUS_NOT_ELIGIBLE':'REVISION_REQUIRES_PROVISIONAL_RECOVERY');
                $stages=RecoveryRevisionSchedule::where('state_id',$s->id)->where('cycle',$s->cycle)
                    ->orderBy('day_offset')->lockForUpdate()->get()->toArray();
                $stage=RecoveryRevisionPlan::nextDue($stages,'provisional',false,now('UTC'));
                if(!$stage || $stage['mode']!==$mode)throw new DomainException(
                    $mode==='recovery'?'RECOVERY_DELAYED_RECHECK_NOT_DUE':'REVISION_NOT_DUE');
                $schedule=RecoveryRevisionSchedule::whereKey($stage['schedule_id'])->lockForUpdate()->firstOrFail();
                if($schedule->status!=='pending')throw new DomainException('RECOVERY_SCHEDULE_STATE_CHANGED');
                $phase=$mode==='recovery'?'delayed_recheck':'day_'.$schedule->day_offset;
            }
            $pattern=$this->patterns->current($exam);
            if(!$pattern)throw new DomainException('RECOVERY_PATTERN_NOT_PUBLISHED');
            $qty=$mode==='recovery'?$rules['verification_questions']:$rules['revision_questions'];
            $node=$tree['tree']['nodes'][$concept];
            // Published Part 10 holdout allocation is authoritative for Recovery's unseen reserve.
            $practiceRules=app(\App\Services\Practice\PracticeRulesManager::class)->active()->rules_json;
            $picked=$this->selector->choose($exam,(int)$u->id,$concept,(int)$node['subject_id'],
                $tree['version'],$pattern,$mode,$qty,$rules['max_eligible_pool_scan'],
                (int)$practiceRules['recovery_holdout_bps']);
            $allowedApprovedVersions=app(\App\Services\Questions\ApprovedQuestionPool::class)->allowedSyllabusVersions($exam,(int)$tree['version']->id);
            foreach($picked as $item){
                $approved=\App\Models\QuestionExamAssignment::whereKey($item['assignment_id'])
                    ->where('exam_id',$exam->id)->lockForUpdate()->first();
                if(!$approved||$approved->status!=='approved'||
                    (int)$approved->revision_id!==(int)$item['revision_id']||
                    !in_array((int)$approved->approved_syllabus_version_id,$allowedApprovedVersions,true)||
                    (int)$approved->pattern_version_id!==(int)$pattern->id)
                    throw new DomainException('RECOVERY_QUESTION_APPROVAL_CHANGED');
            }
            $hash=RecoveryRules::paperHash($picked);$now=now();
            $end=$now->copy()->addMinutes($rules['session_minutes']);
            $session=RecoverySession::create(['state_id'=>$s->id,'user_id'=>$u->id,'exam_id'=>$exam->id,
                'syllabus_version_id'=>$tree['version']->id,'pattern_version_id'=>$pattern->id,
                'rule_version_id'=>$rule->id,'schedule_id'=>$schedule?->id,'concept_id'=>$concept,
                'mode'=>$mode,'phase'=>$phase,'status'=>'active','cycle'=>$s->cycle,'question_count'=>$qty,
                'paper_sha256'=>$hash,'started_at'=>$now,'deadline_at'=>$end]);
            foreach($picked as $item)RecoverySessionQuestion::create($item+['session_id'=>$session->id]);
            return ['resumed'=>false,'session'=>$this->sessionData($session)];
        },3);
    }
    private function sessionData(RecoverySession $s):array {
        $saved=RecoveryResponse::where('session_id',$s->id)->get()->keyBy('question_id');
        $palette=[];$counts=['answered'=>0,'blank'=>0,'explicit_skip'=>0,'not_visited'=>0];
        foreach($this->questions($s) as $q){
            $r=$saved->get($q->id);$state=$r?->response_state??'not_visited';
            $counts[$state]=($counts[$state]??0)+1;
            $palette[]=['position'=>$q->position,'state'=>$state,'selected_label'=>$r?->selected_label,
                'revision'=>(int)($r?->revision??0),'client_sequence'=>(int)($r?->client_sequence??0),
                'marked_for_review'=>(bool)($r?->marked_for_review??false)];
        }
        return ['id'=>$s->id,'exam_id'=>$s->exam_id,'concept_id'=>$s->concept_id,
            'mode'=>$s->mode,'phase'=>$s->phase,'status'=>$s->status,
            'question_count'=>$s->question_count,'deadline_at'=>$s->deadline_at?->toIso8601String(),
            'server_now'=>now('UTC')->toIso8601String(),'last_position'=>$s->last_position,
            'palette'=>$palette,'counts'=>$counts];
    }
    private function finalized(int $user,int $id):RecoverySession {
        return DB::transaction(function()use($user,$id){
            $s=$this->owner($user,$id,true);
            if($s->status==='active'&&now('UTC')->gte($s->deadline_at))$this->finishLocked($s,'deadline');
            return $s;
        },3);
    }
    public function state(int $user,int $id):array{return $this->sessionData($this->finalized($user,$id));}
    /** Discover a lost in-progress session without relying on an insecure local session ID. */
    public function resumeAvailable(int $user,Exam $exam):?array {
        $session=RecoverySession::where('user_id',$user)->where('exam_id',$exam->id)
            ->where('status','active')->orderByDesc('id')->first();
        if(!$session)return null;
        $state=$this->state($user,(int)$session->id);
        return $state['status']==='active'?$state:null;
    }
    public function question(int $user,int $id,int $position):array {
        return DB::transaction(function()use($user,$id,$position){
            $s=$this->owner($user,$id,true);$this->active($s);
            $all=$this->questions($s);$this->verify($s,$all);
            $q=$all->firstWhere('position',$position);
            if(!$q)throw new DomainException('INVALID_RECOVERY_POSITION');
            RecoveryResponse::firstOrCreate(['question_id'=>$q->id],[
                'session_id'=>$s->id,'response_state'=>'blank','visited_at'=>now('UTC')]);
            $s->last_position=$position;$s->save();
            $p=$this->pattern($s);
            $snapshot=json_decode($q->snapshot_json,true,512,JSON_THROW_ON_ERROR);
            $dto=AttemptQuestionPresenter::sanitize($snapshot,[
                'fifth_option_mode'=>$p->fifth_option_mode,
                'answer_choice_count'=>$p->answer_choice_count],$q->option_map,$position);
            $dto['concept_id']=$q->concept_id;$dto['difficulty']=$q->difficulty;
            return $dto;
        },3);
    }
    public function save(int $user,int $id,int $position,array $data):array {
        return DB::transaction(function()use($user,$id,$position,$data){
            $s=$this->owner($user,$id,true);
            $q=RecoverySessionQuestion::where('session_id',$s->id)->where('position',$position)->first();
            if(!$q)throw new DomainException('INVALID_RECOVERY_POSITION');
            $payloadSha=hash('sha256',json_encode(['position'=>$position,
                'selected_label'=>$data['selected_label']??null,
                'marked_for_review'=>$data['marked_for_review']??null,
                'expected_revision'=>$data['expected_revision'],
                'client_sequence'=>$data['client_sequence']],JSON_THROW_ON_ERROR));
            $old=RecoverySaveReceipt::where('session_id',$id)->where('idempotency_key',$data['idempotency_key'])->first();
            if($old){
                if(!hash_equals($old->payload_sha256,$payloadSha))throw new DomainException('RECOVERY_IDEMPOTENCY_REUSED');
                return $old->receipt;
            }
            $this->active($s);
            $r=RecoveryResponse::where('question_id',$q->id)->lockForUpdate()->first();
            if(!$r)$r=RecoveryResponse::create(['session_id'=>$s->id,'question_id'=>$q->id,
                'response_state'=>'blank','visited_at'=>now('UTC')]);
            if((int)$data['expected_revision']!==(int)$r->revision||
                (int)$data['client_sequence']<=(int)$r->client_sequence)
                throw new DomainException('RECOVERY_STALE_RESPONSE');
            $pattern=$this->pattern($s);
            $answer=PracticePolicy::answer($data['selected_label']??null,$q->option_map,
                $pattern->fifth_option_mode,(int)$pattern->answer_choice_count);
            $r->selected_label=$answer['selected'];$r->canonical_label=$answer['canonical'];
            $r->response_state=$answer['state'];
            $r->marked_for_review=(bool)($data['marked_for_review']??$r->marked_for_review);
            $r->revision++;$r->client_sequence=(int)$data['client_sequence'];$r->save();
            $s->last_position=$position;$s->save();
            $receipt=['position'=>$position,'state'=>$r->response_state,'selected_label'=>$r->selected_label,
                'marked_for_review'=>$r->marked_for_review,'revision'=>$r->revision,
                'client_sequence'=>$r->client_sequence];
            RecoverySaveReceipt::create(['session_id'=>$id,'question_id'=>$q->id,
                'idempotency_key'=>$data['idempotency_key'],'payload_sha256'=>$payloadSha,
                'receipt'=>$receipt,'created_at'=>now('UTC')]);
            return $receipt;
        },3);
    }
    public function currentResponse(int $user,int $id,int $position):array {
        $s=$this->owner($user,$id);
        $q=RecoverySessionQuestion::where('session_id',$s->id)->where('position',$position)->firstOrFail();
        $r=RecoveryResponse::where('question_id',$q->id)->first();
        return ['position'=>$position,'revision'=>(int)($r?->revision??0),
            'client_sequence'=>(int)($r?->client_sequence??0),
            'selected_label'=>$r?->selected_label,'response_state'=>$r?->response_state??'not_visited',
            'marked_for_review'=>(bool)($r?->marked_for_review??false)];
    }
    private function verifyReceipt(RecoverySubmissionReceipt $r,RecoverySession $s):void {
        if(!hash_equals($r->answers_sha256,hash('sha256',$r->answers_json))||
            !hash_equals($r->result_sha256,hash('sha256',$r->result_json))||
            !hash_equals($r->paper_sha256,$s->paper_sha256))
            throw new DomainException('RECOVERY_RECEIPT_INTEGRITY_FAILED');
        $questions=$this->questions($s);$this->verify($s,$questions);
        $version=\App\Models\RecoveryRuleVersion::findOrFail($s->rule_version_id);
        if(!hash_equals((string)$version->rules_sha256,RecoveryRules::sha($version->rules_json)))
            throw new DomainException('RECOVERY_FROZEN_RULES_TAMPERED');
        RecoverySubmissionIntegrity::assertConsistent(
            $questions->map(fn($q)=>$q->getAttributes())->all(),
            json_decode($r->answers_json,true,512,JSON_THROW_ON_ERROR),
            json_decode($r->result_json,true,512,JSON_THROW_ON_ERROR),
            $version->rules_json,(int)$s->id,(int)$s->exam_id,
            (int)$s->concept_id,(string)$s->mode,(string)$s->phase,
            (string)$this->pattern($s)->fifth_option_mode,(int)$this->pattern($s)->answer_choice_count);
    }
    private function finishLocked(RecoverySession $s,string $reason):array {
        $prior=RecoverySubmissionReceipt::where('session_id',$s->id)->first();
        if($prior){$this->verifyReceipt($prior,$s);return ['receipt_id'=>$prior->receipt_id,'status'=>$s->status];}
        if($s->status!=='active')throw new DomainException('RECOVERY_INCONSISTENT_FINAL_STATUS');
        $items=$this->questions($s);$this->verify($s,$items);
        $saved=RecoveryResponse::where('session_id',$s->id)->get()->keyBy('question_id');
        $answerRows=[];$counts=['correct'=>0,'wrong'=>0,'explicit_skip'=>0,'visited_blank'=>0,'not_visited'=>0];
        foreach($items as $q){
            $r=$saved->get($q->id);
            $snapshot=json_decode($q->snapshot_json,true,512,JSON_THROW_ON_ERROR);
            $classification=PracticePolicy::classification($r?->canonical_label,
                $r?->response_state??'not_visited',(string)$snapshot['correct_label']);
            $counts[$classification]++;
            $answerRows[]=['position'=>$q->position,'question_id'=>$q->canonical_question_id,
                'content_sha256'=>$q->content_sha256,'classification'=>$classification,
                'selected_label'=>$r?->selected_label,'canonical_label'=>$r?->canonical_label,
                'response_state'=>$r?->response_state??'not_visited',
                'response_revision'=>(int)($r?->revision??0),
                'marked_for_review'=>(bool)($r?->marked_for_review??false)];
        }
        $rule=\App\Models\RecoveryRuleVersion::findOrFail($s->rule_version_id);
        if(!hash_equals($rule->rules_sha256,RecoveryRules::sha($rule->rules_json)))
            throw new DomainException('RECOVERY_FROZEN_RULES_TAMPERED');
        $target=$s->mode==='recovery'?$rule->rules_json['verification_pass_bps']:$rule->rules_json['revision_pass_bps'];
        $grade=RecoveryRules::grade($counts['correct'],$counts['wrong'],$counts['explicit_skip'],
            $counts['visited_blank'],$counts['not_visited'],(int)$s->question_count,(int)$target);
        $state=StudentConceptRecoveryState::whereKey($s->state_id)->lockForUpdate()->firstOrFail();
        if((int)$state->user_id!==(int)$s->user_id ||(int)$state->exam_id!==(int)$s->exam_id ||
            (int)$state->concept_id!==(int)$s->concept_id)
            throw new DomainException('RECOVERY_STATE_SCOPE_CHANGED');
        $prev=$state->status;
        $next=RecoveryRules::nextStatus($s->mode,$prev,(bool)$grade['passed'],
            $s->phase==='delayed_recheck');
        // Official result corrections during a session invalidate its recovery claim,
        // while the scored submission remains immutable for audit.
        try{
            $latestAnalysis=$this->fresh((int)$s->user_id,Exam::findOrFail($s->exam_id));
            if(!hash_equals((string)$state->evidence_lineage_sha256,
                $this->evidenceLineage((int)$latestAnalysis['run_id'],(int)$s->concept_id)))
                $next='reassessment_required';
        }catch(DomainException $e){
            // Transient recomputation contention must retry submission atomically,
            // not permanently revoke a valid provisional/verified recovery.
            if(in_array($e->getMessage(),[
                'WEAKNESS_SOURCE_CHANGED_DURING_COMPUTE','WEAKNESS_RUN_ALREADY_PROCESSING',
                'RECOVERY_WEAKNESS_REFRESH_REQUIRED'],true))throw $e;
            $next='reassessment_required';
        }
        $result=['mode'=>$s->mode,'phase'=>$s->phase,'exam_id'=>$s->exam_id,
            'concept_id'=>$s->concept_id,'session_id'=>$s->id,'cycle'=>$s->cycle,'score'=>$grade,
            'previous_recovery_status'=>$prev,'recovery_status'=>$next,'reason'=>$reason];
        $answerJson=json_encode($answerRows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $resultJson=json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $uuid=(string)Str::uuid();
        $receipt=RecoverySubmissionReceipt::create(['session_id'=>$s->id,'receipt_id'=>$uuid,
            'answers_json'=>$answerJson,'answers_sha256'=>hash('sha256',$answerJson),
            'result_json'=>$resultJson,'result_sha256'=>hash('sha256',$resultJson),
            'paper_sha256'=>$s->paper_sha256,'created_at'=>now('UTC')]);
        $s->status=$reason==='deadline'?'expired':'submitted';$s->submitted_at=now('UTC');$s->save();
        $state->status=$next;
        if($s->mode==='recovery')$state->verification_count=(int)$state->verification_count+1;
        if($next==='provisional' && $prev==='ready'){
            $state->provisional_at=now('UTC');
            foreach($rule->rules_json['revision_days'] as $day){
                RecoveryRevisionSchedule::create(['state_id'=>$state->id,'day_offset'=>$day,'cycle'=>$state->cycle,
                    'due_at'=>now('UTC')->addDays($day),'status'=>'pending']);
            }
        }
        if($next==='verified')$state->verified_at=now('UTC');
        if($s->schedule_id){
            $schedule=RecoveryRevisionSchedule::whereKey($s->schedule_id)->lockForUpdate()->firstOrFail();
            if((int)$schedule->state_id!==(int)$state->id ||
                (int)$schedule->cycle!==(int)$s->cycle ||$schedule->status!=='pending')
                throw new DomainException('RECOVERY_SCHEDULE_STATE_CHANGED');
            $schedule->status=$grade['passed']?'completed':'failed';
            $schedule->completed_at=now('UTC');$schedule->save();
        }
        if(in_array($next,['needs_practice','reassessment_required'],true))RecoveryRevisionSchedule::where('state_id',$state->id)->where('cycle',$s->cycle)
            ->where('status','pending')->update(['status'=>'cancelled','updated_at'=>now('UTC')]);
        $state->save();
        RecoveryStateEvent::create(['state_id'=>$state->id,'session_id'=>$s->id,
            'previous_status'=>$prev,'next_status'=>$next,'reason'=>$s->mode.'_'.$s->phase,
            'evidence_sha256'=>$receipt->result_sha256,'created_at'=>now('UTC')]);
        return ['receipt_id'=>$uuid,'status'=>$s->status,'recovery_status'=>$next];
    }
    public function submit(int $user,int $id):array {
        return DB::transaction(function()use($user,$id){
            $s=$this->owner($user,$id,true);
            return $this->finishLocked($s,now('UTC')->gte($s->deadline_at)?'deadline':'student');
        },3);
    }
    public function result(int $user,int $id):array {
        $s=$this->finalized($user,$id);
        if($s->status==='active')throw new DomainException('RECOVERY_RESULT_NOT_READY');
        $this->verify($s,$this->questions($s));
        $r=RecoverySubmissionReceipt::where('session_id',$s->id)->firstOrFail();
        $this->verifyReceipt($r,$s);
        return json_decode($r->result_json,true,512,JSON_THROW_ON_ERROR);
    }
    public function review(int $user,int $id,int $position):array {
        $s=$this->finalized($user,$id);
        if($s->status==='active')throw new DomainException('RECOVERY_FEEDBACK_NOT_RELEASED');
        $all=$this->questions($s);$this->verify($s,$all);
        $q=$all->firstWhere('position',$position);
        if(!$q)throw new DomainException('INVALID_RECOVERY_POSITION');
        $p=$this->pattern($s);$snap=json_decode($q->snapshot_json,true,512,JSON_THROW_ON_ERROR);
        $dto=AttemptQuestionPresenter::sanitize($snap,[
            'fifth_option_mode'=>$p->fifth_option_mode,'answer_choice_count'=>$p->answer_choice_count],
            $q->option_map,$position);
        $display=array_search($snap['correct_label'],$q->option_map,true);
        if($display===false)throw new DomainException('RECOVERY_CORRECT_MAPPING_MISSING');
        $receipt=RecoverySubmissionReceipt::where('session_id',$s->id)->firstOrFail();
        $this->verifyReceipt($receipt,$s);
        $answers=json_decode($receipt->answers_json,true,512,JSON_THROW_ON_ERROR);
        $answer=$answers[$position-1]; // verified in order against the frozen question paper
        $dto['correct_label']=$display;$dto['selected_label']=$answer['selected_label'];
        $dto['classification']=$answer['classification'];
        $dto['response_state']=$answer['response_state'];
        $dto['marked_for_review']=$answer['marked_for_review'];
        $dto['explanation_en']=$snap['explanation_en'];$dto['explanation_hi']=$snap['explanation_hi'];
        return $dto;
    }
    public function media(int $user,int $id,int $position,int $assetId):\App\Models\MediaAsset {
        $s=$this->finalized($user,$id);
        $this->verify($s,$this->questions($s));
        $q=RecoverySessionQuestion::where('session_id',$s->id)->where('position',$position)->firstOrFail();
        if($s->status==='active'&&!RecoveryResponse::where('question_id',$q->id)->exists())
            throw new DomainException('RECOVERY_MEDIA_NOT_VISITED');
        $snap=json_decode($q->snapshot_json,true,512,JSON_THROW_ON_ERROR);
        $sha=null;
        foreach($snap['media']??[] as $m)if((int)$m['media_asset_id']===$assetId)$sha=$m['sha256'];
        foreach($snap['options']??[] as $o)if((int)($o['media_asset_id']??0)===$assetId)$sha=$o['media_sha256'];
        if(!$sha)throw new DomainException('RECOVERY_MEDIA_NOT_IN_PAPER');
        $asset=\App\Models\MediaAsset::whereKey($assetId)->where('visibility','private')->firstOrFail();
        if(!hash_equals($sha,(string)$asset->sha256))throw new DomainException('RECOVERY_MEDIA_CHANGED');
        return $asset;
    }
    public function history(int $user,int $perPage=20){
        return RecoverySession::where('user_id',$user)->whereIn('status',['submitted','expired'])
            ->orderByDesc('id')->paginate($perPage);
    }
    public function expireBatch(int $limit=100):int {
        $ids=RecoverySession::where('status','active')->where('deadline_at','<=',now('UTC'))
            ->orderBy('id')->limit(max(1,min(500,$limit)))->pluck('id');
        $count=0;
        foreach($ids as $id){
            try{DB::transaction(function()use($id,&$count){
                $s=RecoverySession::whereKey($id)->lockForUpdate()->first();
                if($s&&$s->status==='active'&&now('UTC')->gte($s->deadline_at)){
                    $this->finishLocked($s,'deadline');$count++;
                }
            },3);}catch(\Throwable $e){Log::error('RECOVERY_EXPIRY_FAILED',[
                'session_id'=>$id,'exception'=>get_class($e)]);}
        }
        return $count;
    }
}
