<?php
namespace App\Services\Attempts;

use App\Domain\Attempts\{AttemptRules,AttemptQuestionPresenter,AttemptEvidence};
use App\Domain\Mocks\PerAttemptPaperOrder;
use App\Models\{Exam,MediaAsset,MockTest,MockTestQuestion,MockTestSchedule,MockTestVersion,
    TestAttempt,TestAttemptQuestion,TestAttemptEvent,TestQuestionTimeSegment,TestResponse,TestSaveRequest,TestSubmissionReceipt,User,UserExamPreference};
use App\Services\Mocks\FrozenPaperVerifier;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Part 07: one server-authoritative state machine for regular and scheduled live attempts.
 * Every mutation locks test_attempts first; retries are safe, and no answer key enters student DTOs.
 */
final class AttemptEngine {
    public function __construct(private readonly FrozenPaperVerifier $paperVerifier){}

    private function clock():CarbonImmutable{return CarbonImmutable::now('Asia/Kolkata');}
    private function event(TestAttempt $attempt,string $event,?int $position=null,array $details=[]):void {
        TestAttemptEvent::create(['attempt_id'=>$attempt->id,'event'=>$event,
            'position'=>$position,'details'=>$details,'created_at'=>$this->clock()]);
    }
    public function mine(int $userId,int $attemptId):TestAttempt {
        return TestAttempt::whereKey($attemptId)->where('user_id',$userId)->firstOrFail();
    }
    private function ownedLocked(int $userId,int $attemptId):TestAttempt {
        return TestAttempt::whereKey($attemptId)->where('user_id',$userId)->lockForUpdate()->firstOrFail();
    }
    private function canWork(TestAttempt $attempt):void {
        AttemptRules::canWrite($attempt->status,$attempt->deadline_at,$this->clock());
        $mock=$attempt->mock;
        if($mock->test_type==='live'){
            $schedule=MockTestSchedule::where('mock_test_id',$mock->id)->first();
            if(!$schedule || $schedule->status!=='scheduled' ||
                (int)$schedule->mock_test_version_id!==(int)$attempt->mock_test_version_id)
                throw new DomainException('LIVE_TEST_UNAVAILABLE');
            if($this->clock()->lt($schedule->starts_at))throw new DomainException('LIVE_TEST_NOT_STARTED');
            if($this->clock()->gte($schedule->ends_at))throw new DomainException('LIVE_TEST_ENDED');
        }
    }
    private function options(array $snapshot,array $pattern,bool $shuffle):array {
        $labels=array_map(fn($v)=>(string)$v['label'],$snapshot['options']??[]);
        sort($labels,SORT_STRING);
        $expected=(int)$pattern['answer_choice_count'];
        if(count($labels)!==$expected || count(array_unique($labels))!==$expected)
            throw new DomainException('FROZEN_OPTIONS_MISMATCH');
        $canonical=array_slice(['A','B','C','D','E'],0,$expected);
        if($labels!==$canonical)throw new DomainException('FROZEN_OPTION_LABELS_MISMATCH');
        $order=$labels;
        if($shuffle)shuffle($order); // Secret, per-attempt; preserve display-to-canonical mapping.
        $map=array_combine($labels,$order);
        if($pattern['fifth_option_mode']==='decline')$map['E']='E';
        return $map;
    }
    public function start(User $student,Exam $exam,MockTest $mock,?string $selectedSlug=null,?int $instructionVersionId=null,bool $accepted=false):TestAttempt {
        return DB::transaction(function()use($student,$exam,$mock,$selectedSlug,$instructionVersionId,$accepted){
            // Serialise every concurrent Start for a single student, even when different API workers race.
            $user=User::whereKey($student->id)->lockForUpdate()->firstOrFail();
            if($user->status!=='active')throw new DomainException('STUDENT_ACCOUNT_INACTIVE');
            $locked=MockTest::whereKey($mock->id)->lockForUpdate()->firstOrFail();
            if((int)$locked->exam_id!==(int)$exam->id || $exam->status!=='published')
                throw new DomainException('CROSS_EXAM_ATTEMPT');
            // Resume an existing attempt on its originally frozen version instead of consuming a new slot.
            $existing=TestAttempt::where('user_id',$user->id)->where('mock_test_id',$locked->id)
                ->whereIn('status',['active','paused'])->lockForUpdate()->latest('id')->first();
            if($existing){
                if($existing->status==='paused')return $existing;
                if($this->clock()->gte($existing->deadline_at))$this->finalizeLocked($existing,'deadline_expired');
                else {
                    $this->canWork($existing); // A cancelled/changed live schedule cannot bypass eligibility on resume.
                    $this->paperVerifier->verify($existing->version);
                    return $existing;
                }
            }
            if($locked->status!=='published'||!$locked->active_version_id)
                throw new DomainException('PUBLISHED_MOCK_REQUIRED');
            $version=MockTestVersion::whereKey($locked->active_version_id)->where('mock_test_id',$locked->id)
                ->where('exam_id',$exam->id)->firstOrFail();
            if($version->state!=='published')throw new DomainException('ACTIVE_PAPER_NOT_PUBLISHED');
            if(!$accepted || !$instructionVersionId || (int)$version->id!==$instructionVersionId)
                throw new DomainException('INSTRUCTIONS_VERSION_CHANGED');
            // An explicit catalog choice applies only to this attempt, never to the saved study target.
            $selectedHere=$selectedSlug===$exam->slug && $exam->published_syllabus_version_id;
            if(!$selectedHere && !UserExamPreference::where('user_id',$user->id)->where('exam_slug',$exam->slug)->exists())
                throw new DomainException('EXAM_NOT_SELECTED_BY_STUDENT');
            $bp=$version->blueprint_snapshot;
            // Fail closed: paid/GSM entitlement verification belongs to Part 15, never grant free access by default.
            app(\App\Services\Billing\FreePremiumPolicy::class)->assertMock($user,($bp['is_free']??false)===true,(string)$version->test_type);
            $max=(int)($bp['max_attempts']??1);
            if($max<1)throw new DomainException('INVALID_MAX_ATTEMPTS');
            if(TestAttempt::where('user_id',$user->id)->where('mock_test_id',$locked->id)->count()>=$max)
                throw new DomainException('ATTEMPT_LIMIT_REACHED');
            $this->paperVerifier->verify($version);
            $start=$this->clock();$liveEnd=null;
            if($locked->test_type==='live'){
                $schedule=MockTestSchedule::where('mock_test_id',$locked->id)->lockForUpdate()->first();
                if(!$schedule || $schedule->status!=='scheduled'||
                    (int)$schedule->mock_test_version_id!==(int)$version->id)
                    throw new DomainException('LIVE_SCHEDULE_NOT_AVAILABLE');
                if($start->lt($schedule->starts_at))throw new DomainException('LIVE_TEST_NOT_STARTED');
                // Bounded start-network tolerance, never additional test duration.
                $joinDeadline=AttemptRules::liveJoinDeadline(
                    CarbonImmutable::instance($schedule->starts_at),
                    CarbonImmutable::instance($schedule->join_closes_at),
                    (bool)$schedule->allow_late_join);
                if($start->gte($joinDeadline))throw new DomainException('LIVE_JOIN_WINDOW_CLOSED');
                if($start->gte($schedule->ends_at))throw new DomainException('LIVE_TEST_ENDED');
                $liveEnd=CarbonImmutable::instance($schedule->ends_at);
            }
            $deadline=AttemptRules::deadline($start,(int)$version->duration_seconds,$liveEnd);
            $attempt=TestAttempt::create(['user_id'=>$user->id,'exam_id'=>$exam->id,'mock_test_id'=>$locked->id,
                'mock_test_version_id'=>$version->id,'instruction_version_id'=>$version->id,
                'instructions_accepted_at'=>$start,'started_at'=>$start,'deadline_at'=>$deadline,
                'last_position'=>1,'status'=>'active',
                'access_tier_at_start'=>app(\App\Services\Billing\Entitlements::class)->active((int)$user->id)?'premium':'free']);
            $questionRows=$version->questions()->get();
            if($questionRows->count()!==(int)$version->question_count)throw new DomainException('FROZEN_PAPER_INCOMPLETE');
            $questionRows=PerAttemptPaperOrder::arrange($questionRows->sortBy('position')->values()->all(),
                (string)($bp['question_order_mode']??'fixed'));
            foreach($questionRows as $index=>$question){
                TestAttemptQuestion::create(['attempt_id'=>$attempt->id,'mock_test_version_id'=>$version->id,
                    'exam_id'=>$exam->id,'mock_test_question_id'=>$question->id,'position'=>$index+1,
                    'option_map'=>$this->options($question->question_snapshot,$version->pattern_snapshot,
                        (bool)($bp['option_shuffle']??false))]);
            }
            $this->event($attempt,'started',1,['version_id'=>$version->id,'deadline_at'=>$deadline->toIso8601String()]);
            return $attempt;
        },3);
    }
    /** Safe read. Expired attempt is finalized even if scheduled worker has not yet run. */
    public function detail(int $studentId,int $attemptId):array {
        $attempt=DB::transaction(function()use($studentId,$attemptId){
            $a=$this->ownedLocked($studentId,$attemptId);
            if($a->status==='active'&&$this->clock()->gte($a->deadline_at))$this->finalizeLocked($a,'deadline_expired');
            return $a->fresh();
        });
        return $this->state($attempt);
    }
    public function state(TestAttempt $attempt):array {
        $responses=TestResponse::where('attempt_id',$attempt->id)->get()->keyBy('position');
        $palette=[];$counts=['answered'=>0,'explicit_skip'=>0,'blank'=>0,'not_visited'=>0,'marked'=>0];
        $questions=TestAttemptQuestion::where('attempt_id',$attempt->id)->orderBy('position')->get(['position']);
        foreach($questions as $q){
            $r=$responses->get($q->position);
            $status=$r?->response_state??'not_visited';$counts[$status]++;
            $marked=(bool)($r?->marked_for_review??false);
            if($marked)$counts['marked']++;
            $palette[]=['position'=>$q->position,'status'=>$status,'marked_for_review'=>$marked,
                'selected_label'=>$r?->selected_label,'response_revision'=>(int)($r?->revision??0),
                'client_sequence'=>(int)($r?->client_sequence??0)];
        }
        return ['attempt_id'=>$attempt->id,'exam_id'=>$attempt->exam_id,'mock_test_id'=>$attempt->mock_test_id,
            'mock_test_version_id'=>$attempt->mock_test_version_id,'status'=>$attempt->status,
            'paused_remaining_seconds'=>$attempt->status==='paused'?(int)$attempt->paused_remaining_seconds:null,
            'server_now'=>$this->clock()->toIso8601String(),'deadline_at'=>$attempt->deadline_at->toIso8601String(),
            'started_at'=>$attempt->started_at->toIso8601String(),'last_position'=>$attempt->last_position,
            'counts'=>$counts,'palette'=>$palette,'receipt'=>$attempt->receipt?->only([
                'receipt_id','reason','answered_count','explicit_skip_count','blank_count','not_visited_count','marked_count','answers_sha256','snapshot_schema_version'])];
    }
    public function pause(int $studentId,int $attemptId):array {
        return DB::transaction(function()use($studentId,$attemptId){
            $attempt=$this->ownedLocked($studentId,$attemptId);
            if($attempt->status==='paused')return $this->state($attempt);
            if($attempt->status!=='active')throw new DomainException('ATTEMPT_NOT_ACTIVE');
            if($this->clock()->gte($attempt->deadline_at)){
                $this->finalizeLocked($attempt,'deadline_expired');
                throw new DomainException('ATTEMPT_DEADLINE_EXPIRED');
            }
            $remaining=max(1,$this->clock()->diffInSeconds($attempt->deadline_at,false));
            $attempt->status='paused';$attempt->paused_remaining_seconds=$remaining;$attempt->revision++;$attempt->save();
            $this->event($attempt,'paused',null,['remaining_seconds'=>$remaining]);
            return $this->state($attempt->fresh());
        },3);
    }
    public function resume(int $studentId,int $attemptId):array {
        return DB::transaction(function()use($studentId,$attemptId){
            $attempt=$this->ownedLocked($studentId,$attemptId);
            if($attempt->status==='active')return $this->state($attempt);
            if($attempt->status!=='paused')throw new DomainException('ATTEMPT_NOT_ACTIVE');
            $remaining=(int)$attempt->paused_remaining_seconds;
            if($remaining<1)throw new DomainException('ATTEMPT_DEADLINE_EXPIRED');
            $attempt->deadline_at=$this->clock()->addSeconds($remaining);
            $attempt->paused_remaining_seconds=null;$attempt->status='active';$attempt->revision++;$attempt->save();
            $this->event($attempt,'resumed',null,['remaining_seconds'=>$remaining]);
            return $this->state($attempt->fresh());
        },3);
    }
    /** Owner-scoped revision payload for conflict reconciliation; no answer key or explanation. */
    public function currentResponse(int $studentId,int $attemptId,int $position):array {
        $attempt=$this->mine($studentId,$attemptId);
        if(!TestAttemptQuestion::where('attempt_id',$attempt->id)->where('position',$position)->exists())
            throw new DomainException('INVALID_QUESTION_POSITION');
        $r=TestResponse::where('attempt_id',$attempt->id)->where('position',$position)->first();
        return ['position'=>$position,'selected_label'=>$r?->selected_label,
            'response_state'=>$r?->response_state??'not_visited',
            'marked_for_review'=>(bool)($r?->marked_for_review??false),
            'revision'=>(int)($r?->revision??0),
            'client_sequence'=>(int)($r?->client_sequence??0),
            'attempt_status'=>$attempt->status,'server_now'=>$this->clock()->toIso8601String()];
    }
    public function heartbeat(int $studentId,int $attemptId):array {
        $detail=$this->detail($studentId,$attemptId);
        $remaining=max(0,strtotime($detail['deadline_at'])-strtotime($detail['server_now']));
        return ['attempt_id'=>$attemptId,'status'=>$detail['status'],
            'deadline_at'=>$detail['deadline_at'],'server_now'=>$detail['server_now'],
            'remaining_seconds'=>$detail['status']==='active'?$remaining:0];
    }
    /** Render and mark the visit under ONE row lock to close deadline/submit races. */
    public function question(int $studentId,int $attemptId,int $position):array {
        $result=DB::transaction(function()use($studentId,$attemptId,$position){
            $attempt=$this->ownedLocked($studentId,$attemptId);
            if(!$this->requireActiveOrExpire($attempt))return ['__error'=>'ATTEMPT_DEADLINE_EXPIRED'];
            $mapping=TestAttemptQuestion::where('attempt_id',$attempt->id)->where('position',$position)
                ->with('paperQuestion')->first();
            if(!$mapping)throw new DomainException('INVALID_QUESTION_POSITION');
            $this->markVisitedLocked($attempt,$position);
            $question=AttemptQuestionPresenter::sanitize($mapping->paperQuestion->question_snapshot,
                $attempt->version->pattern_snapshot,$mapping->option_map,$position);
            $saved=TestResponse::where('attempt_id',$attempt->id)->where('position',$position)->first();
            $question['total_questions']=(int)$attempt->version->question_count;
            $question['exam_subject_id']=(int)$mapping->paperQuestion->exam_subject_id;
            $question['exam_micro_concept_id']=$mapping->paperQuestion->exam_micro_concept_id;
            $question['effective_difficulty']=$mapping->paperQuestion->effective_difficulty;
            $question['saved']=['selected_label'=>$saved?->selected_label,
                'marked_for_review'=>(bool)($saved?->marked_for_review??false),
                'revision'=>(int)($saved?->revision??0),
                'client_sequence'=>(int)($saved?->client_sequence??0)];
            return $question;
        },3);
        // Throw AFTER the DB transaction commits the expiry receipt; throwing inside rolls it back.
        if(isset($result['__error']))throw new DomainException($result['__error']);
        return $result;
    }

    /** Lock must be held; false indicates an expiry receipt has been COMMITTED by caller. */
    private function requireActiveOrExpire(TestAttempt $attempt):bool {
        if($attempt->status==='active' && $this->clock()->gte($attempt->deadline_at)) {
            $this->finalizeLocked($attempt,'deadline_expired');
            return false;
        }
        if($attempt->status!=='active')throw new DomainException('ATTEMPT_NOT_ACTIVE');
        $this->canWork($attempt);
        return true;
    }

    /** Must be called only with test_attempts locked. Log only the first visit, not every GET retry. */
    private function markVisitedLocked(TestAttempt $attempt,int $position):void {
        $r=TestResponse::where('attempt_id',$attempt->id)->where('position',$position)->first();
        if(!$r){
            TestResponse::create(['attempt_id'=>$attempt->id,'position'=>$position,
                'visited_at'=>$this->clock(),'response_state'=>'blank']);
            $this->event($attempt,'question_visited',$position,['first_visit'=>true]);
        } elseif($r->visited_at===null){
            $r->visited_at=$this->clock();$r->save();
            $this->event($attempt,'question_visited',$position,['first_visit'=>true]);
        }
        if((int)$attempt->last_position!==$position){$attempt->last_position=$position;$attempt->save();}
    }

    public function visit(int $studentId,int $attemptId,int $position):array {
        $result=DB::transaction(function()use($studentId,$attemptId,$position){
            $attempt=$this->ownedLocked($studentId,$attemptId);
            if(!$this->requireActiveOrExpire($attempt))return ['__error'=>'ATTEMPT_DEADLINE_EXPIRED'];
            if(!TestAttemptQuestion::where('attempt_id',$attempt->id)->where('position',$position)->exists())
                throw new DomainException('INVALID_QUESTION_POSITION');
            $this->markVisitedLocked($attempt,$position);
            return ['position'=>$position,'visited'=>true,'server_now'=>$this->clock()->toIso8601String()];
        },3);
        if(isset($result['__error']))throw new DomainException($result['__error']);
        return $result;
    }

    /** Save answers, mark, or clear. Duplicate idempotency key returns the original response, not a second write. */
    public function save(int $studentId,int $attemptId,int $position,array $data):array {
        return DB::transaction(function()use($studentId,$attemptId,$position,$data){
            $attempt=$this->ownedLocked($studentId,$attemptId);
            $hasChoice=array_key_exists('selected_label',$data);
            $hasMark=array_key_exists('marked_for_review',$data);
            if(!$hasChoice&&!$hasMark)throw new DomainException('EMPTY_RESPONSE_UPDATE');
            $payload=['position'=>$position,'selected_label'=>$hasChoice?$data['selected_label']:'__unchanged__',
                'marked_for_review'=>$hasMark?(bool)$data['marked_for_review']:'__unchanged__',
                'expected_revision'=>(int)$data['expected_revision'],'client_sequence'=>(int)$data['client_sequence']];
            $digest=hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR));
            $previous=TestSaveRequest::where('attempt_id',$attempt->id)->where('idempotency_key',$data['idempotency_key'])->first();
            if($previous){
                if(!hash_equals($previous->payload_sha256,$digest))throw new DomainException('IDEMPOTENCY_KEY_REUSED');
                return $previous->receipt;
            }
            $this->canWork($attempt);
            $question=TestAttemptQuestion::where('attempt_id',$attempt->id)->where('position',$position)->first();
            if(!$question)throw new DomainException('INVALID_QUESTION_POSITION');
            $response=TestResponse::where('attempt_id',$attempt->id)->where('position',$position)->first();
            $revision=(int)($response?->revision??0);
            if($revision!==(int)$data['expected_revision'])throw new DomainException('STALE_RESPONSE_REVISION');
            AttemptRules::mustAdvance((int)$data['client_sequence'],(int)($response?->client_sequence??0));
            $label=$hasChoice?$data['selected_label']:$response?->selected_label;
            $state=AttemptRules::validateSelection($label,$attempt->version->pattern_snapshot);
            $canonical=$label===null?null:($question->option_map[$label]??null);
            if($label!==null && $canonical===null)throw new DomainException('INVALID_OPTION_MAPPING');
            $marked=$hasMark?(bool)$data['marked_for_review']:(bool)($response?->marked_for_review??false);
            $fields=['selected_label'=>$label,'canonical_label'=>$canonical,'response_state'=>$state,
                'marked_for_review'=>$marked,'client_sequence'=>(int)$data['client_sequence'],
                'revision'=>$revision+1,'visited_at'=>$response?->visited_at??$this->clock(),
                'last_answered_at'=>$hasChoice?$this->clock():$response?->last_answered_at];
            if($response)$response->fill($fields)->save();
            else TestResponse::create($fields+['attempt_id'=>$attempt->id,'position'=>$position]);
            $attempt->last_position=$position;$attempt->save();
            $receipt=['attempt_id'=>$attempt->id,'position'=>$position,'selected_label'=>$label,
                'response_state'=>$state,'marked_for_review'=>$marked,'revision'=>$revision+1,
                'client_sequence'=>(int)$data['client_sequence'],'server_saved_at'=>$this->clock()->toIso8601String()];
            TestSaveRequest::create(['attempt_id'=>$attempt->id,'idempotency_key'=>$data['idempotency_key'],
                'position'=>$position,'client_sequence'=>$data['client_sequence'],'payload_sha256'=>$digest,
                'receipt'=>$receipt,'created_at'=>$this->clock()]);
            $this->event($attempt,'response_saved',$position,['state'=>$state,'revision'=>$revision+1]);
            return $receipt;
        },3);
    }
    /** Timing is an analytics signal only; it never changes answers, marks, rank, or score. */
    public function recordQuestionTime(int $studentId,int $attemptId,int $position,string $segmentId,int $seconds):array {
        return DB::transaction(function()use($studentId,$attemptId,$position,$segmentId,$seconds){
            $attempt=$this->ownedLocked($studentId,$attemptId);
            if(!$this->requireActiveOrExpire($attempt))throw new DomainException('ATTEMPT_DEADLINE_EXPIRED');
            if($seconds<1||$seconds>60)throw new DomainException('INVALID_QUESTION_TIME_SEGMENT');
            if(!TestAttemptQuestion::where('attempt_id',$attempt->id)->where('position',$position)->exists())
                throw new DomainException('INVALID_QUESTION_POSITION');
            $duplicate=TestQuestionTimeSegment::where('attempt_id',$attempt->id)->where('segment_id',$segmentId)->exists();
            if(!$duplicate){
                $total=(int)TestQuestionTimeSegment::where('attempt_id',$attempt->id)
                    ->where('position',$position)->sum('duration_seconds');
                $accepted=min($seconds,max(0,1800-$total));
                if($accepted>0)TestQuestionTimeSegment::create(['attempt_id'=>$attempt->id,'position'=>$position,
                    'segment_id'=>$segmentId,'duration_seconds'=>$accepted,'created_at'=>$this->clock()]);
            }
            $total=(int)TestQuestionTimeSegment::where('attempt_id',$attempt->id)
                ->where('position',$position)->sum('duration_seconds');
            return ['attempt_id'=>$attempt->id,'position'=>$position,'time_seconds'=>$total,
                'timing_confidence'=>$total>0?'observed_client_active':'unavailable'];
        },3);
    }
    public function submit(int $studentId,int $attemptId):array {
        return DB::transaction(function()use($studentId,$attemptId){
            $attempt=$this->ownedLocked($studentId,$attemptId);
            if($attempt->status==='paused')throw new DomainException('ATTEMPT_NOT_ACTIVE');
            if($attempt->status==='active'){
                $expired=$this->clock()->gte($attempt->deadline_at);
                $this->finalizeLocked($attempt,$expired?'deadline_expired':'student_submitted');
            }
            return $this->state($attempt->fresh());
        },3);
    }
    /** Caller MUST lock the test_attempts row. Part 08 calculates result from this exact frozen response snapshot. */
    private function finalizeLocked(TestAttempt $attempt,string $reason):void {
        if($attempt->status!=='active')return;
        $rows=TestResponse::where('attempt_id',$attempt->id)->get()->keyBy('position');
        $entries=[];
        foreach(TestAttemptQuestion::where('attempt_id',$attempt->id)->orderBy('position')->get(['position']) as $q){
            $r=$rows->get($q->position);
            $entries[]=['position'=>(int)$q->position,
                'selected_label'=>$r?->selected_label,'canonical_label'=>$r?->canonical_label,
                'response_state'=>$r?->response_state??'not_visited',
                'marked_for_review'=>(bool)($r?->marked_for_review??false),
                'visited'=>$r!==null && $r->visited_at!==null];
        }
        $evidence=AttemptEvidence::build($entries);
        $counts=$evidence['counts'];
        $attempt->status=$reason==='student_submitted'?'submitted':'auto_submitted';
        $attempt->final_reason=$reason;$attempt->submitted_at=$this->clock();
        $attempt->finalized_at=$attempt->submitted_at;$attempt->revision++;$attempt->save();
        TestSubmissionReceipt::create(['attempt_id'=>$attempt->id,'receipt_id'=>(string)Str::uuid(),
            'reason'=>$reason,'answered_count'=>$counts['answered'],
            'explicit_skip_count'=>$counts['explicit_skip'],'blank_count'=>$counts['blank'],
            'not_visited_count'=>$counts['not_visited'],'marked_count'=>$counts['marked'],
            'snapshot_schema_version'=>$evidence['schema_version'],
            'responses_snapshot'=>$evidence['snapshot'],
            'answers_sha256'=>$evidence['sha256'],
            'created_at'=>$this->clock()]);
        $this->event($attempt,'finalized',null,['reason'=>$reason]);
        // Generate a full-mock result even if the student closes the player immediately.
        DB::afterCommit(static function()use($attempt):void{
            try{
                if(\App\Models\MockTestVersion::whereKey($attempt->mock_test_version_id)->where('test_type','full')->exists())
                    app(\App\Services\Results\ResultEngine::class)->ensure((int)$attempt->id);
            }catch(\Throwable $e){report($e);}
        });
    }
    public function finalizeExpired(int $batch=100):int {
        $count=0;$batch=max(1,min($batch,250));
        TestAttempt::where('status','active')->where('deadline_at','<=',$this->clock())
            ->orderBy('id')->chunkById($batch,function($rows)use(&$count){
                foreach($rows as $row){
                    DB::transaction(function()use($row,&$count){
                        $locked=TestAttempt::whereKey($row->id)->lockForUpdate()->first();
                        if($locked && $locked->status==='active' && $this->clock()->gte($locked->deadline_at)){
                            $this->finalizeLocked($locked,'deadline_expired');$count++;
                        }
                    },3);
                }
            });
        return $count;
    }
    /** A student may request only immutable stem/option media of a question already visited. */
    public function questionMedia(int $studentId,int $attemptId,int $position,int $mediaId):MediaAsset {
        $attempt=$this->mine($studentId,$attemptId);
        if($attempt->status!=='active'||$this->clock()->gte($attempt->deadline_at))
            throw new DomainException('ATTEMPT_NOT_ACTIVE');
        if(!TestResponse::where('attempt_id',$attempt->id)->where('position',$position)
            ->whereNotNull('visited_at')->exists())throw new DomainException('QUESTION_NOT_VISITED');
        $q=TestAttemptQuestion::where('attempt_id',$attempt->id)->where('position',$position)
            ->with('paperQuestion')->firstOrFail();
        $snapshot=$q->paperQuestion->question_snapshot;
        $expectedHash=null;
        foreach(($snapshot['options']??[]) as $opt)
            if((int)($opt['media_asset_id']??0)===$mediaId)$expectedHash=$opt['media_sha256']??null;
        foreach(($snapshot['media']??[]) as $m)
            if(in_array($m['context']??'',['stem','question','question_stem'],true) &&
                (int)($m['media_asset_id']??0)===$mediaId)$expectedHash=$m['sha256']??null;
        if(!$expectedHash)throw new DomainException('MEDIA_NOT_IN_VISITED_QUESTION');
        $asset=MediaAsset::findOrFail($mediaId);
        if($asset->visibility!=='private'||!in_array($asset->mime_type,
            ['image/jpeg','image/png','image/webp','image/gif','image/avif'],true))
            throw new DomainException('INVALID_QUESTION_MEDIA');
        if(!hash_equals((string)$expectedHash,(string)$asset->sha256))
            throw new DomainException('FROZEN_MEDIA_HASH_MISMATCH');
        return $asset;
    }
}
