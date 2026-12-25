<?php
namespace App\Services\Practice;

use App\Domain\Attempts\AttemptQuestionPresenter;
use App\Domain\Practice\{PracticePolicy,PracticePaperIntegrity,PracticePlan};
use App\Domain\QuestionBank\ResponsePolicy;
use App\Models\{Exam,ExamQuestionPatternVersion,PracticeEvidenceExport,
    PracticeQuestionExposure,PracticeResponse,PracticeSaveReceipt,PracticeSession,
    PracticeSessionQuestion,PracticeSubmissionReceipt,User,UserExamPreference};
use App\Services\Questions\PatternManager;
use App\Services\Weakness\WeaknessAnalysisService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Part 10: independent, server-authoritative practice lifecycle. Mock attempts remain untouched. */
final class PracticeSessionService {
    public function __construct(private readonly PracticeSelector $selector,
        private readonly PracticeRulesManager $rules,private readonly PatternManager $patterns,
        private readonly WeaknessAnalysisService $weakness){}

    private function own(int $user,int $id,bool $lock=false):PracticeSession {
        $q=PracticeSession::whereKey($id)->where('user_id',$user);
        return ($lock?$q->lockForUpdate():$q)->firstOrFail();
    }
    private function questions(PracticeSession $session) {
        return PracticeSessionQuestion::where('session_id',$session->id)->orderBy('position')->get();
    }
    private function verifyPaper(PracticeSession $session,$questions):void {
        if($questions->count()!==(int)$session->question_count)
            throw new DomainException('PRACTICE_FROZEN_PAPER_INCOMPLETE');
        $integrity=(int)($session->allocation_json['integrity_schema']??1);
        $hash=$integrity>=PracticePaperIntegrity::SCHEMA
            ?PracticePaperIntegrity::sha($questions)
            :PracticePaperIntegrity::historicSha($questions);
        if(!hash_equals((string)$session->paper_sha256,$hash))
            throw new DomainException('PRACTICE_FROZEN_PAPER_TAMPERED');
        foreach($questions as $q){
            if((int)$q->exam_id!==(int)$session->exam_id ||
                ($session->mode==='subject' && (int)$q->subject_id!==(int)$session->subject_id) ||
                ($session->mode==='topic' && ((int)$q->subject_id!==(int)$session->subject_id ||
                   (int)$q->concept_id===0)))
                throw new DomainException('PRACTICE_FROZEN_PAPER_SCOPE_CHANGED');
        }
    }
    private function pattern(PracticeSession $session):ExamQuestionPatternVersion {
        $p=ExamQuestionPatternVersion::whereKey($session->pattern_version_id)
            ->where('exam_id',$session->exam_id)->whereIn('state',['published','superseded'])->first();
        if(!$p)throw new DomainException('PRACTICE_PATTERN_MISSING');
        ResponsePolicy::validate((string)$p->fifth_option_mode,(int)$p->answer_choice_count);
        return $p;
    }
    private function active(PracticeSession $s):void {
        if($s->status==='paused')throw new DomainException('PRACTICE_SESSION_PAUSED');
        if($s->status!=='active')throw new DomainException('PRACTICE_SESSION_FINALIZED');
        if(now('UTC')->gte($s->deadline_at))throw new DomainException('PRACTICE_SESSION_EXPIRED');
    }
    private static function optionMap(array $frozen,ExamQuestionPatternVersion $pattern):array {
        $labels=array_map(static fn($o)=>(string)$o['label'],$frozen['options']);
        sort($labels);
        if($labels!==array_slice(['A','B','C','D','E'],0,(int)$pattern->answer_choice_count))
            throw new DomainException('PRACTICE_OPTIONS_NOT_COMPATIBLE');
        $order=$labels;shuffle($order);
        $mapping=array_combine($labels,$order);
        if($pattern->fifth_option_mode==='decline')$mapping['E']='E';
        return $mapping;
    }
    public function modes(Exam $exam,int $student):array {
        if($exam->status!=='published')throw new DomainException('PUBLISHED_EXAM_REQUIRED');
        $syllabus=$this->selector->syllabus($exam);
        $rules=$this->rules->active();
        $report=null;
        try{$report=$this->weakness->practiceReport($student,$exam);$status=$report['status'];}
        catch(DomainException $e){$status='unavailable';} // Manual subject/topic modes remain usable.
        $profiles=$status==='ready'?($report['data']['profiles']??[]):[];
        $weaknessEligible=0;$coverageEligible=0;$mixedEligible=[];
        foreach($profiles as $profile){
            $id=(int)($profile['id']??0);if($id<=0)continue;
            if(PracticePlan::priority($profile))$weaknessEligible++;
            if(PracticePolicy::eligibleProfile($profile,'coverage_gap'))$coverageEligible++;
            $mixedEligible[$id]=true;
        }
        $adaptiveMode=static function(string $key,int $eligible)use($status):array{
            $enabled=$status==='ready'&&$eligible>0;
            return ['key'=>$key,'requires_fresh_weakness'=>true,'eligible_concepts'=>$eligible,
                'enabled'=>$enabled,'disabled_reason'=>$enabled?null:
                    ($status==='ready'?'NO_ELIGIBLE_CONCEPTS':'WEAKNESS_ANALYSIS_NOT_READY')];
        };
        // Coverage is based on syllabus coverage and can start before a weakness
        // report exists. With no current report, every syllabus concept is a gap.
        $coverageReportCurrent=$status==='ready' &&
            (int)($report['syllabus_version_id']??0)===(int)$syllabus['version']->id;
        $coverageEligibleCount=$coverageReportCurrent?$coverageEligible:count($syllabus['tree']['nodes']);
        $coverageMode=['key'=>'coverage_gap','requires_fresh_weakness'=>false,
            'eligible_concepts'=>$coverageEligibleCount,'enabled'=>$coverageEligibleCount>0,
            'disabled_reason'=>$coverageEligibleCount>0?null:'NO_SYLLABUS_CONCEPTS'];
        $active=PracticeSession::where('user_id',$student)->where('exam_id',$exam->id)
            ->where(fn($q)=>$q->where('status','paused')->orWhere(fn($a)=>$a->where('status','active')->where('deadline_at','>',now())))
            ->latest('id')->first(['id','mode','status','exam_id','question_count']);
        return ['active_session'=>$active,'analysis_stage'=>$status==='ready'?PracticePlan::stage($profiles,
                (int)($report['data']['data_quality']['released_result_revisions']??0)):'unavailable',
            'refresh_pending'=>$report['refresh_pending']??false,
            'exam_id'=>$exam->id,'syllabus_version_id'=>$syllabus['version']->id,
            'default_questions'=>$rules->rules_json['default_questions'],
            'max_questions'=>$rules->rules_json['max_questions'],
            'weakness_status'=>$status,
            'modes'=>[
                $adaptiveMode('weakness',$weaknessEligible),
                $coverageMode,
                ['key'=>'subject','requires_fresh_weakness'=>false,'eligible_concepts'=>count($syllabus['tree']['nodes']),
                    'enabled'=>true,'disabled_reason'=>null],
                ['key'=>'topic','requires_fresh_weakness'=>false,'eligible_concepts'=>count($syllabus['tree']['nodes']),
                    'enabled'=>true,'disabled_reason'=>null],
                $adaptiveMode('smart_mixed',count($mixedEligible)),
            ],'subjects'=>array_values($syllabus['tree']['subjects']),
            'topics'=>array_values($syllabus['tree']['topics'])];
    }
    public function start(User $user,Exam $exam,array $request):array {
        return DB::transaction(function()use($user,$exam,$request){
            $lockedUser=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if($lockedUser->status!=='active'||$exam->status!=='published')
                throw new DomainException('PRACTICE_STUDENT_OR_EXAM_INACTIVE');
            if(!UserExamPreference::where('user_id',$user->id)->where('exam_slug',$exam->slug)->exists())
                throw new DomainException('EXAM_NOT_SELECTED_BY_STUDENT');
            $rulesRow=$this->rules->active();$rules=$rulesRow->rules_json;
            $request['question_count']??=$rules['default_questions'];$request['difficulty']??='adaptive';
            $request['subject_id']??=null;$request['topic_id']??=null;$request['concept_id']??=null;
            PracticePolicy::validateRequest((string)$request['mode'],(int)$request['question_count'],
                $request['subject_id'], $request['topic_id'],$request['concept_id'],
                (string)$request['difficulty'],(int)$rules['max_questions']);
            // Exactly one active session per student+exam. Locked User row prevents start races.
            $previous=PracticeSession::where('user_id',$user->id)->where('exam_id',$exam->id)
                ->whereIn('status',['active','paused'])->orderByDesc('id')->lockForUpdate()->first();
            if($previous){
                if($previous->status==='paused'){
                    if($previous->mode===$request['mode'] &&
                        in_array((int)$request['question_count'],[(int)$previous->question_count,(int)($previous->allocation_json['target']??0)],true) &&
                        $previous->difficulty===$request['difficulty'] &&
                        (int)$previous->subject_id===(int)$request['subject_id'] &&
                        (int)$previous->topic_id===(int)$request['topic_id'] &&
                        (int)$previous->concept_id===(int)$request['concept_id'])
                        return ['resumed'=>true,'session'=>$this->stateData($previous)];
                    throw new DomainException('PRACTICE_ACTIVE_SESSION_RESUME_OR_FINISH');
                }
                if(now('UTC')->gte($previous->deadline_at))$this->submitLocked($previous,'deadline');
                elseif($previous->mode===$request['mode'] &&
                    in_array((int)$request['question_count'],[(int)$previous->question_count,(int)($previous->allocation_json['target']??0)],true) &&
                    $previous->difficulty===$request['difficulty'] &&
                    (int)$previous->subject_id===(int)$request['subject_id'] &&
                    (int)$previous->topic_id===(int)$request['topic_id'] &&
                    (int)$previous->concept_id===(int)$request['concept_id'])
                    return ['resumed'=>true,'session'=>$this->stateData($previous)];
                else throw new DomainException('PRACTICE_ACTIVE_SESSION_RESUME_OR_FINISH');
            }
            app(\App\Services\Billing\FreePremiumPolicy::class)->assertPractice($lockedUser,(string)$request['mode'],(int)$request['question_count']);
            $syllabus=$this->selector->syllabus($exam);
            $pattern=$this->patterns->current($exam);
            if(!$pattern)throw new DomainException('PRACTICE_PATTERN_NOT_PUBLISHED');
            $weakness=null;
            if(in_array($request['mode'],['weakness','smart_mixed'],true)){
                $weakness=$this->weakness->practiceReport((int)$user->id,$exam);
                if($weakness['status']!=='ready'||
                    (int)$weakness['syllabus_version_id']!==(int)$syllabus['version']->id)
                    throw new DomainException('PRACTICE_WEAKNESS_REFRESH_REQUIRED');
            } elseif($request['mode']==='coverage_gap') {
                try {
                    $candidate=$this->weakness->practiceReport((int)$user->id,$exam);
                    if($candidate['status']==='ready' &&
                        (int)$candidate['syllabus_version_id']===(int)$syllabus['version']->id)
                        $weakness=$candidate;
                } catch(DomainException $e) {
                    // No analysis is needed to select concepts not yet covered.
                }
            }
            $selected=$this->selector->select($exam,$user,$request,$rules,$syllabus['tree'],
                $syllabus['version'],$pattern,$weakness);
            $available=count($selected['picked']);
            if($available<(int)$request['question_count'] && !empty($request['check_size'])){
                return ['resumed'=>false,'available'=>$available,'requested'=>(int)$request['question_count']];
            }
            $allowedApprovedVersions=app(\App\Services\Questions\ApprovedQuestionPool::class)->allowedSyllabusVersions($exam,(int)$syllabus['version']->id);
            $frozen=[];
            foreach($selected['picked'] as $position=>$chosen){
                $assignment=$chosen['assignment'];
                $lockedAssignment=\App\Models\QuestionExamAssignment::whereKey($assignment->id)
                    ->where('exam_id',$exam->id)->lockForUpdate()->first();
                if(!$lockedAssignment || $lockedAssignment->status!=='approved'||
                    (int)$lockedAssignment->revision_id!==(int)$assignment->revision_id||
                    !in_array((int)$lockedAssignment->approved_syllabus_version_id,$allowedApprovedVersions,true)||
                    (int)$lockedAssignment->pattern_version_id!==(int)$pattern->id)
                    throw new DomainException('PRACTICE_APPROVAL_CHANGED_DURING_SELECTION');
                $snapshot=PracticeSelector::frozen($assignment);
                $frozen[]=['position'=>$position+1,'assignment_id'=>(int)$assignment->id,
                    'revision_id'=>(int)$assignment->revision_id,
                    'exam_id'=>(int)$exam->id,'subject_id'=>(int)$assignment->exam_subject_id,
                    'concept_id'=>(int)$assignment->exam_micro_concept_id,
                    'difficulty'=>$assignment->effective_difficulty,'bucket'=>$chosen['bucket'],
                    'content_sha256'=>$assignment->revision->content_sha256,
                    'snapshot_json'=>json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
                    'option_map'=>self::optionMap($snapshot,$pattern)];
            }
            $hash=PracticePaperIntegrity::sha($frozen);
            $now=now();
            $session=PracticeSession::create([
                'user_id'=>$user->id,'exam_id'=>$exam->id,'syllabus_version_id'=>$syllabus['version']->id,
                'pattern_version_id'=>$pattern->id,'rule_version_id'=>$rulesRow->id,
                'weakness_run_id'=>$weakness['run_id']??null,
                'weakness_source_sha256'=>$weakness['source_sha256']??null,
                'mode'=>$request['mode'],'subject_id'=>$request['subject_id'],'topic_id'=>$request['topic_id'],
                'concept_id'=>$request['concept_id'],'difficulty'=>$request['difficulty'],
                'question_count'=>count($frozen),'allocation_json'=>[
                    'target'=>$request['question_count'],'actual'=>$selected['actual'],
                    'integrity_schema'=>PracticePaperIntegrity::SCHEMA,
                    'rules_sha256'=>$rulesRow->rules_sha256,
                    'feedback_mode'=>$rules['feedback_mode']],
                'paper_sha256'=>$hash,'status'=>'active',
                'access_tier_at_start'=>app(\App\Services\Billing\Entitlements::class)->active((int)$user->id)?'premium':'free',
                'started_at'=>$now,
                'deadline_at'=>$now->copy()->addMinutes((int)$rules['session_duration_minutes'])]);
            foreach($frozen as $item){
                PracticeSessionQuestion::create($item+['session_id'=>$session->id]);
                // Selection is not an exposure: unopened questions never consume the cooldown.
            }
            return ['resumed'=>false,'session'=>$this->stateData($session)];
        },3);
    }
    private function stateData(PracticeSession $session):array {
        $answers=PracticeResponse::where('session_id',$session->id)->get()->keyBy('question_id');
        $palette=[];$counts=['answered'=>0,'explicit_skip'=>0,'blank'=>0,'not_visited'=>0,'marked'=>0];
        foreach($this->questions($session) as $q){
            $r=$answers->get($q->id);$state=$r?->response_state??'not_visited';
            if(!isset($counts[$state]))throw new DomainException('PRACTICE_INVALID_SAVED_RESPONSE');
            $counts[$state]++;
            if($r?->marked_for_review)$counts['marked']++;
            $palette[]=['position'=>$q->position,'state'=>$state,
                'selected_label'=>$r?->selected_label,'marked_for_review'=>(bool)($r?->marked_for_review),
                'revision'=>(int)($r?->revision??0),'client_sequence'=>(int)($r?->client_sequence??0)];
        }
        return ['id'=>$session->id,'exam_id'=>$session->exam_id,'mode'=>$session->mode,
            'question_count'=>$session->question_count,'status'=>$session->status,
            'paused_remaining_seconds'=>$session->status==='paused'?(int)$session->paused_remaining_seconds:null,
            'subject_id'=>$session->subject_id,'topic_id'=>$session->topic_id,'concept_id'=>$session->concept_id,
            'started_at'=>$session->started_at?->toIso8601String(),
            'deadline_at'=>$session->deadline_at?->toIso8601String(),
            'server_now'=>now('UTC')->toIso8601String(),
            'last_position'=>$session->last_position,'allocation'=>$session->allocation_json,
            'counts'=>$counts,'palette'=>$palette];
    }
    public function state(int $userId,int $sessionId):array {
        return DB::transaction(function()use($userId,$sessionId){
            $s=$this->own($userId,$sessionId,true);
            if($s->status==='active'&&now('UTC')->gte($s->deadline_at))$this->submitLocked($s,'deadline');
            return $this->stateData($s);
        },3);
    }
    private function recordExposure(PracticeSession $session, PracticeSessionQuestion $q):void {
        PracticeQuestionExposure::firstOrCreate(['question_id'=>$q->id],[
            'user_id'=>$session->user_id,'exam_id'=>$session->exam_id,'session_id'=>$session->id,
            'content_sha256'=>$q->content_sha256,'created_at'=>now('UTC'),
        ]);
    }
    /** Finalization on first read, even when production cron/queue has been delayed. */
    private function finalized(int $userId,int $sessionId):PracticeSession {
        return DB::transaction(function()use($userId,$sessionId){
            $s=$this->own($userId,$sessionId,true);
            if($s->status==='active' && now('UTC')->gte($s->deadline_at))
                $this->submitLocked($s,'deadline');
            return $s;
        },3);
    }
    public function question(int $userId,int $sessionId,int $position):array {
        return DB::transaction(function()use($userId,$sessionId,$position){
            $s=$this->own($userId,$sessionId,true);$this->active($s);
            $questions=$this->questions($s);$this->verifyPaper($s,$questions);
            $q=$questions->firstWhere('position',$position);
            if(!$q)throw new DomainException('INVALID_PRACTICE_POSITION');
            $response=PracticeResponse::where('question_id',$q->id)->first();
            if(!$response){
                PracticeResponse::create(['session_id'=>$s->id,'question_id'=>$q->id,
                    'response_state'=>'blank','visited_at'=>now('UTC')]);
            }
            $this->recordExposure($s,$q);
            $s->last_position=$position;$s->save();
            $pattern=$this->pattern($s);
            $frozen=json_decode($q->snapshot_json,true,512,JSON_THROW_ON_ERROR);
            $presented=AttemptQuestionPresenter::sanitize($frozen,[
                'fifth_option_mode'=>$pattern->fifth_option_mode,
                'answer_choice_count'=>$pattern->answer_choice_count],$q->option_map,$position);
            $presented['subject_id']=$q->subject_id;
            $presented['concept_id']=$q->concept_id;
            $presented['difficulty']=$q->difficulty;
            return $presented;
        },3);
    }
    public function save(int $userId,int $sessionId,int $position,array $data):array {
        return DB::transaction(function()use($userId,$sessionId,$position,$data){
            $s=$this->own($userId,$sessionId,true);
            $q=PracticeSessionQuestion::where('session_id',$s->id)->where('position',$position)->first();
            if(!$q)throw new DomainException('INVALID_PRACTICE_POSITION');
            $requestSha=hash('sha256',json_encode(['position'=>$position,
                'selected_label'=>$data['selected_label']??null,
                'marked_for_review'=>$data['marked_for_review']??false,
                'client_sequence'=>$data['client_sequence'],'expected_revision'=>$data['expected_revision']],
                JSON_THROW_ON_ERROR));
            $duplicate=PracticeSaveReceipt::where('session_id',$s->id)
                ->where('idempotency_key',$data['idempotency_key'])->first();
            if($duplicate){
                if(!hash_equals($duplicate->payload_sha256,$requestSha))
                    throw new DomainException('PRACTICE_IDEMPOTENCY_KEY_REUSED');
                // An acknowledged write stays idempotent after submit or deadline.
                // It must not generate a second response or change final evidence.
                return $duplicate->receipt;
            }
            $this->active($s);
            $response=PracticeResponse::where('question_id',$q->id)->lockForUpdate()->first();
            if(!$response){
                $response=PracticeResponse::create(['session_id'=>$s->id,'question_id'=>$q->id,
                    'response_state'=>'blank','visited_at'=>now('UTC')]);
            }
            $this->recordExposure($s,$q);
            // Once a practice answer/explicit skip has been accepted, it cannot be changed.
            // Repeating the same answer to update only the mark is allowed.
            if(in_array($response->response_state,['answered','explicit_skip'],true) &&
                ($data['selected_label']??null)!==$response->selected_label)
                throw new DomainException('PRACTICE_ANSWER_ALREADY_LOCKED');
            if((int)$data['expected_revision']!==(int)$response->revision)
                throw new DomainException('PRACTICE_STALE_RESPONSE_REVISION');
            if((int)$data['client_sequence']<=(int)$response->client_sequence)
                throw new DomainException('PRACTICE_STALE_RESPONSE_SEQUENCE');
            $pattern=$this->pattern($s);
            $normalized=PracticePolicy::answer($data['selected_label']??null,$q->option_map,
                $pattern->fifth_option_mode,(int)$pattern->answer_choice_count);
            $response->selected_label=$normalized['selected'];
            $response->canonical_label=$normalized['canonical'];
            $response->response_state=$normalized['state'];
            $response->marked_for_review=(bool)($data['marked_for_review']??$response->marked_for_review);
            $response->revision++;$response->client_sequence=$data['client_sequence'];$response->save();
            $s->last_position=$position;$s->save();
            $receipt=['position'=>$position,'selected_label'=>$response->selected_label,
                'response_state'=>$response->response_state,'marked_for_review'=>(bool)$response->marked_for_review,
                'revision'=>(int)$response->revision,'client_sequence'=>(int)$response->client_sequence];
            PracticeSaveReceipt::create(['session_id'=>$s->id,'idempotency_key'=>$data['idempotency_key'],
                'question_id'=>$q->id,'payload_sha256'=>$requestSha,'receipt'=>$receipt,
                'created_at'=>now('UTC')]);
            return $receipt;
        },3);
    }
    public function currentResponse(int $userId,int $sessionId,int $position):array {
        $s=$this->own($userId,$sessionId);
        $q=PracticeSessionQuestion::where('session_id',$s->id)->where('position',$position)->firstOrFail();
        $r=PracticeResponse::where('question_id',$q->id)->first();
        return ['position'=>$position,'selected_label'=>$r?->selected_label,
            'state'=>$r?->response_state??'not_visited','revision'=>(int)($r?->revision??0),
            'client_sequence'=>(int)($r?->client_sequence??0),
            'marked_for_review'=>(bool)($r?->marked_for_review??false)];
    }
    private function submitLocked(PracticeSession $s,string $reason):array {
        $old=PracticeSubmissionReceipt::where('session_id',$s->id)->first();
        if($old){
            $this->verifyReceipt($old);
            $export=PracticeEvidenceExport::where('session_id',$s->id)->first();
            if(!$export || !hash_equals((string)$export->evidence_sha256,
                hash('sha256',(string)$export->evidence_json)))
                throw new DomainException('PRACTICE_EVIDENCE_MISSING_OR_TAMPERED');
            $payload=json_decode($export->evidence_json,true,512,JSON_THROW_ON_ERROR);
            if(!hash_equals((string)$old->result_sha256,(string)($payload['result_sha256']??'')) ||
                !hash_equals((string)$old->receipt_id,(string)($payload['receipt_id']??'')))
                throw new DomainException('PRACTICE_EVIDENCE_RECEIPT_MISMATCH');
            return ['receipt_id'=>$old->receipt_id,'status'=>$s->status];
        }
        if($s->status!=='active')throw new DomainException('PRACTICE_INCONSISTENT_FINAL_STATUS');
        $questions=$this->questions($s);$this->verifyPaper($s,$questions);
        $pattern=$this->pattern($s);
        $saved=PracticeResponse::where('session_id',$s->id)->get()->keyBy('question_id');
        $details=[];$answers=[];$counts=['correct'=>0,'wrong'=>0,'explicit_skip'=>0,'visited_blank'=>0,'not_visited'=>0];
        $concepts=[];$subjects=[];
        foreach($questions as $q){
            $r=$saved->get($q->id);$snap=json_decode($q->snapshot_json,true,512,JSON_THROW_ON_ERROR);
            $state=$r?->response_state??'not_visited';
            $canonical=$r?->canonical_label;
            $classification=PracticePolicy::classification($canonical,$state,$snap['correct_label']);
            $counts[$classification]++;
            $answers[]=['position'=>$q->position,'question_id'=>$q->id,
                'selected_label'=>$r?->selected_label,'canonical_label'=>$canonical,
                'response_state'=>$state,'marked_for_review'=>(bool)($r?->marked_for_review??false),
                'response_revision'=>(int)($r?->revision??0)];
            $item=['position'=>$q->position,'subject_id'=>$q->subject_id,'concept_id'=>$q->concept_id,
                'question_sha256'=>$q->content_sha256,'difficulty'=>$q->difficulty,
                'classification'=>$classification,'correct_label'=>$snap['correct_label'],
                'selected_label'=>$r?->selected_label];
            $details[]=$item;
            foreach(['subject'=>(int)$q->subject_id,'concept'=>(int)$q->concept_id] as $kind=>$id){
                if($kind==='subject'){
                    $subjects[$id]??=['total'=>0,'correct'=>0,'wrong'=>0];$subjects[$id]['total']++;
                    if(isset($subjects[$id][$classification]))$subjects[$id][$classification]++;
                }else{
                    $concepts[$id]??=['total'=>0,'correct'=>0,'wrong'=>0];$concepts[$id]['total']++;
                    if(isset($concepts[$id][$classification]))$concepts[$id][$classification]++;
                }
            }
        }
        $answerJson=json_encode($answers,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $result=['session_id'=>$s->id,'exam_id'=>$s->exam_id,'syllabus_version_id'=>$s->syllabus_version_id,
            'mode'=>$s->mode,'question_count'=>$s->question_count,'counts'=>$counts,
            'accuracy_bps'=>($counts['correct']+$counts['wrong'])>0?
                (int)round(10000*$counts['correct']/($counts['correct']+$counts['wrong'])):null,
            'subjects'=>$subjects,'concepts'=>$concepts,'details'=>$details,
            'reason'=>$reason,'paper_sha256'=>$s->paper_sha256];
        $resultJson=json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $uuid=(string)Str::uuid();
        $receipt=PracticeSubmissionReceipt::create(['session_id'=>$s->id,'receipt_id'=>$uuid,
            'answers_json'=>$answerJson,'answers_sha256'=>hash('sha256',$answerJson),
            'result_json'=>$resultJson,'result_sha256'=>hash('sha256',$resultJson),
            'created_at'=>now('UTC')]);
        $s->status=$reason==='deadline'?'expired':'submitted';$s->submitted_at=now('UTC');$s->save();
        // Verified, versioned handoff. Does NOT masquerade as official Part 08 mock evidence.
        $evidence=json_encode(['schema'=>1,'receipt_id'=>$uuid,'session_id'=>$s->id,
            'user_id'=>$s->user_id,'exam_id'=>$s->exam_id,'syllabus_version_id'=>$s->syllabus_version_id,
            'weakness_run_id'=>$s->weakness_run_id,'mode'=>$s->mode,
            'source'=>'practice_low_stakes','paper_sha256'=>$s->paper_sha256,
            'result_sha256'=>$receipt->result_sha256,
            'observations'=>array_map(static fn($x)=>array_intersect_key($x,array_flip([
                'position','subject_id','concept_id','question_sha256','difficulty','classification'])),
                $details)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        PracticeEvidenceExport::create(['session_id'=>$s->id,'user_id'=>$s->user_id,
            'exam_id'=>$s->exam_id,'syllabus_version_id'=>$s->syllabus_version_id,
            'evidence_json'=>$evidence,'evidence_sha256'=>hash('sha256',$evidence),
            'created_at'=>now('UTC')]);
        // Lower-stakes evidence updates the learning-progress companion, not mock mastery.
        // Dispatch after commit so no worker can read an uncommitted export.
        DB::afterCommit(function()use($s):void {
            try{\App\Jobs\RecomputeStudentWeakness::dispatch((int)$s->user_id,(int)$s->exam_id)->onQueue('learning');}
            catch(\Throwable $e){\Illuminate\Support\Facades\Log::error('PRACTICE_LEARNING_DISPATCH_FAILED',[
                'exam_id'=>(int)$s->exam_id,'exception'=>get_class($e)]);}
        });
        return ['receipt_id'=>$uuid,'status'=>$s->status];
    }
    public function pause(int $userId,int $sessionId):array {
        return DB::transaction(function()use($userId,$sessionId){
            $s=$this->own($userId,$sessionId,true);
            if($s->status==='paused')return $this->stateData($s);
            if($s->status!=='active')throw new DomainException('PRACTICE_SESSION_FINALIZED');
            if(now('UTC')->gte($s->deadline_at)){
                $this->submitLocked($s,'deadline');
                throw new DomainException('PRACTICE_SESSION_EXPIRED');
            }
            $remaining=max(1,now('UTC')->diffInSeconds($s->deadline_at,false));
            $s->status='paused';$s->paused_remaining_seconds=$remaining;$s->save();
            return $this->stateData($s->fresh());
        },3);
    }
    public function resume(int $userId,int $sessionId):array {
        return DB::transaction(function()use($userId,$sessionId){
            $s=$this->own($userId,$sessionId,true);
            if($s->status==='active')return $this->stateData($s);
            if($s->status!=='paused')throw new DomainException('PRACTICE_SESSION_FINALIZED');
            $remaining=(int)$s->paused_remaining_seconds;
            if($remaining<1)throw new DomainException('PRACTICE_SESSION_EXPIRED');
            $s->deadline_at=now('UTC')->addSeconds($remaining);
            $s->paused_remaining_seconds=null;$s->status='active';$s->save();
            return $this->stateData($s->fresh());
        },3);
    }
    public function submit(int $userId,int $sessionId):array {
        return DB::transaction(function()use($userId,$sessionId){
            $s=$this->own($userId,$sessionId,true);
            return $this->submitLocked($s,now('UTC')->gte($s->deadline_at)?'deadline':'student');
        },3);
    }
    private function verifyReceipt(PracticeSubmissionReceipt $r):void {
        if(!hash_equals((string)$r->answers_sha256,hash('sha256',(string)$r->answers_json))||
            !hash_equals((string)$r->result_sha256,hash('sha256',(string)$r->result_json)))
            throw new DomainException('PRACTICE_RECEIPT_TAMPERED');
    }
    public function result(int $userId,int $sessionId):array {
        $s=$this->finalized($userId,$sessionId);
        if($s->status==='paused')throw new DomainException('PRACTICE_SESSION_PAUSED');
        if($s->status==='active')throw new DomainException('PRACTICE_RESULT_NOT_READY');
        $this->verifyPaper($s,$this->questions($s));
        $r=PracticeSubmissionReceipt::where('session_id',$s->id)->first();
        if(!$r)throw new DomainException('PRACTICE_SUBMISSION_MISSING');
        $this->verifyReceipt($r);
        $export=PracticeEvidenceExport::where('session_id',$s->id)->first();
        if(!$export||!hash_equals($export->evidence_sha256,hash('sha256',$export->evidence_json)))
            throw new DomainException('PRACTICE_EVIDENCE_TAMPERED');
        return json_decode($r->result_json,true,512,JSON_THROW_ON_ERROR);
    }
    public function reviewQuestion(int $userId,int $sessionId,int $position,bool $afterSaved=false):array {
        $s=$this->finalized($userId,$sessionId);
        if($s->status==='active'){
            if(!$afterSaved)throw new DomainException('PRACTICE_FEEDBACK_NOT_RELEASED');
            $locked=PracticeSessionQuestion::where('session_id',$s->id)->where('position',$position)->firstOrFail();
            $accepted=PracticeResponse::where('question_id',$locked->id)->first();
            if(!$accepted || $accepted->response_state!=='answered')
                throw new DomainException('PRACTICE_FEEDBACK_NOT_RELEASED');
        }
        $questions=$this->questions($s);$this->verifyPaper($s,$questions);
        $q=$questions->firstWhere('position',$position);
        if(!$q)throw new DomainException('INVALID_PRACTICE_POSITION');
        $this->recordExposure($s,$q);
        $pattern=$this->pattern($s);
        $snap=json_decode($q->snapshot_json,true,512,JSON_THROW_ON_ERROR);
        $dto=AttemptQuestionPresenter::sanitize($snap,[
            'fifth_option_mode'=>$pattern->fifth_option_mode,
            'answer_choice_count'=>$pattern->answer_choice_count],$q->option_map,$position);
        $canonicalCorrect=$snap['correct_label'];
        $display=array_search($canonicalCorrect,$q->option_map,true);
        if($display===false)throw new DomainException('PRACTICE_INVALID_CORRECT_MAPPING');
        $r=PracticeResponse::where('question_id',$q->id)->first();
        $dto['correct_label']=$display;
        $dto['selected_label']=$r?->selected_label;
        $dto['classification']=PracticePolicy::classification($r?->canonical_label,
            $r?->response_state??'not_visited',$canonicalCorrect);
        $dto['explanation_en']=$snap['explanation_en'];
        $dto['explanation_hi']=$snap['explanation_hi'];
        return $dto;
    }
    /** Per-question feedback is available only after a server-accepted ANSWER, never before. */
    public function feedbackQuestion(int $userId,int $sessionId,int $position):array {
        return $this->reviewQuestion($userId,$sessionId,$position,true);
    }
    public function media(int $userId,int $sessionId,int $position,int $mediaId):\App\Models\MediaAsset {
        $s=$this->finalized($userId,$sessionId);
        $q=PracticeSessionQuestion::where('session_id',$s->id)->where('position',$position)->firstOrFail();
        // Require visited question while active; after submission owner can review all.
        if($s->status==='active'&& !PracticeResponse::where('question_id',$q->id)->exists())
            throw new DomainException('PRACTICE_MEDIA_QUESTION_NOT_VISITED');
        $snap=json_decode($q->snapshot_json,true,512,JSON_THROW_ON_ERROR);
        $found=null;
        foreach($snap['media']??[] as $m)if((int)$m['media_asset_id']===$mediaId)$found=$m['sha256'];
        foreach($snap['options']??[] as $o)if((int)($o['media_asset_id']??0)===$mediaId)$found=$o['media_sha256'];
        if(!$found)throw new DomainException('PRACTICE_MEDIA_NOT_IN_FROZEN_QUESTION');
        $asset=\App\Models\MediaAsset::whereKey($mediaId)->where('visibility','private')->firstOrFail();
        if(!hash_equals($found,(string)$asset->sha256))throw new DomainException('PRACTICE_MEDIA_HASH_CHANGED');
        return $asset;
    }
    /** Low-stakes practice progress; never conflated with official Mock V2 mastery/confidence. */
    public function progress(int $userId,Exam $exam):array {
        $syllabus=$this->selector->syllabus($exam);
        $exports=PracticeEvidenceExport::where('user_id',$userId)->where('exam_id',$exam->id)
            ->where('syllabus_version_id',$syllabus['version']->id)
            ->orderByDesc('id')->limit(101)->get();
        $truncated=$exports->count()>100;$summary=[];$sessions=0;
        foreach($exports->take(100) as $e){
            if(!hash_equals((string)$e->evidence_sha256,hash('sha256',(string)$e->evidence_json)))
                throw new DomainException('PRACTICE_PROGRESS_EVIDENCE_TAMPERED');
            $receipt=PracticeSubmissionReceipt::where('session_id',$e->session_id)->first();
            if(!$receipt)throw new DomainException('PRACTICE_PROGRESS_RECEIPT_MISSING');
            $this->verifyReceipt($receipt);
            $source=json_decode($e->evidence_json,true,512,JSON_THROW_ON_ERROR);
            $session=PracticeSession::whereKey($e->session_id)->where('user_id',$userId)
                ->where('exam_id',$exam->id)->first();
            if(!$session || (int)($source['session_id']??0)!==(int)$session->id ||
                !hash_equals((string)$session->paper_sha256,(string)($source['paper_sha256']??'')) ||
                !hash_equals((string)$receipt->receipt_id,(string)($source['receipt_id']??'')))
                throw new DomainException('PRACTICE_PROGRESS_RECEIPT_SCOPE_MISMATCH');
            if((int)($source['exam_id']??0)!==(int)$exam->id ||
                (int)($source['user_id']??0)!==$userId ||
                (int)($source['syllabus_version_id']??0)!==(int)$syllabus['version']->id ||
                (string)($source['result_sha256']??'')!==(string)$receipt->result_sha256)
                throw new DomainException('PRACTICE_PROGRESS_EVIDENCE_SCOPE_MISMATCH');
            $sessions++;
            foreach(($source['observations']??[]) as $ob){
                $cid=(int)($ob['concept_id']??0);
                if(!isset($syllabus['tree']['nodes'][$cid]))
                    throw new DomainException('PRACTICE_PROGRESS_CROSS_SYLLABUS_CONCEPT');
                $kind=(string)($ob['classification']??'');
                if(!in_array($kind,['correct','wrong','explicit_skip','visited_blank','not_visited'],true))
                    throw new DomainException('PRACTICE_PROGRESS_CLASSIFICATION_INVALID');
                $summary[$cid]??=['concept_id'=>$cid,'total'=>0,'correct'=>0,'wrong'=>0,
                    'explicit_skip'=>0,'visited_blank'=>0,'not_visited'=>0];
                $summary[$cid]['total']++;$summary[$cid][$kind]++;
            }
        }
        return ['exam_id'=>$exam->id,'syllabus_version_id'=>$syllabus['version']->id,
            'sessions'=>$sessions,'sample_truncated'=>$truncated,'concepts'=>array_values($summary),
            'evidence_type'=>'practice_low_stakes','mastery_policy'=>
                'Not automatically merged into Part 09 high-confidence official mock evidence; Part 11 requires independent recovery verification'];
    }
    public function history(int $user,int $perPage=20) {
        return PracticeSession::where('user_id',$user)->select(['id','exam_id','mode','question_count',
            'status','started_at','submitted_at','deadline_at'])
            ->orderByDesc('id')->paginate($perPage);
    }
    public function expireBatch(int $limit=100):int {
        $ids=PracticeSession::where('status','active')->where('deadline_at','<=',now('UTC'))
            ->orderBy('id')->limit($limit)->pluck('id')->all();
        $count=0;
        foreach($ids as $id){
            DB::transaction(function()use($id,&$count){
                $s=PracticeSession::whereKey($id)->lockForUpdate()->first();
                if($s&&$s->status==='active'&&now('UTC')->gte($s->deadline_at)){
                    $this->submitLocked($s,'deadline');$count++;
                }
            },3);
        }
        return $count;
    }
}
