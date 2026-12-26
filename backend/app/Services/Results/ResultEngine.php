<?php
namespace App\Services\Results;
use App\Domain\Attempts\AttemptEvidence;
use App\Domain\Results\{ResultScorer,ResultReleaseRules,LeaderboardRules};
use App\Models\{ExamMicroConcept,ExamCategoryTopic,ExamSubject,ExamSyllabusVersionItem,MediaAsset,MockTest,MockTestSchedule,MockTestVersion,
    TestAttempt,TestAttemptQuestion,TestSubmissionReceipt,TestResult,TestResultRevision,TestResultItem,
    TestResultReleasePolicy,TestResultDispute,TestResultAuditEvent,LeaderboardSnapshot,LeaderboardEntry,MockAnswerKeyCorrection,MockTestQuestion,TestResultLiveWindow};
use App\Services\Mocks\FrozenPaperVerifier;
use App\Services\AuditWriter;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/** Part 08; deterministic scoring from immutable Part 07 receipt + Part 06 frozen paper. */
final class ResultEngine {
    public function __construct(private readonly FrozenPaperVerifier $verifier,private readonly AuditWriter $audit){}
    private function now():CarbonImmutable{return CarbonImmutable::now('UTC');}
    private function event(?int $resultId,?int $actor,string $type,array $details=[]):void {
        TestResultAuditEvent::create(['test_result_id'=>$resultId,'actor_id'=>$actor,
            'action'=>$type,'details'=>$details,'created_at'=>$this->now()]);
    }
    public function owner(int $userId,int $attemptId):TestAttempt {
        return TestAttempt::whereKey($attemptId)->where('user_id',$userId)->firstOrFail();
    }
    public function ensure(int $attemptId):TestResult {
        return DB::transaction(function()use($attemptId){
            $attempt=TestAttempt::whereKey($attemptId)->lockForUpdate()->firstOrFail();
            if(!in_array($attempt->status,['submitted','auto_submitted'],true)||!$attempt->finalized_at)
                throw new DomainException('RESULT_ATTEMPT_NOT_FINALIZED');
            $latest=$this->latestCorrection((int)$attempt->mock_test_version_id);
            $target=(int)($latest?->revision??0);
            $overrides=$latest?->answer_key_overrides??[];
            $exists=TestResult::where('attempt_id',$attempt->id)->first();
            if($exists){
                if(!$exists->current_revision_id)throw new DomainException('INCOMPLETE_RESULT_RECORD');
                $prior=TestResultRevision::whereKey($exists->current_revision_id)->firstOrFail();
                if((int)$prior->paper_correction_revision===$target)return $exists;
                if((int)$prior->paper_correction_revision>$target)throw new DomainException('CORRECTION_REVISION_ROLLBACK');
                return $this->createRevision($attempt,$exists,$overrides,null,'paper_correction_reconciliation',$target);
            }
            return $this->createRevision($attempt,null,$overrides,null,'initial_calculation',$target);
        },3);
    }
    private function createRevision(TestAttempt $attempt,?TestResult $result,array $overrides,?int $actor,string $reason,int $correctionRevision):TestResult {
        $receipt=TestSubmissionReceipt::where('attempt_id',$attempt->id)->firstOrFail();
        if(!$receipt->responses_snapshot||!$receipt->snapshot_schema_version)
            throw new DomainException('LEGACY_SUBMISSION_REQUIRES_RECONCILIATION');
        AttemptEvidence::verify($receipt->responses_snapshot,(int)$receipt->snapshot_schema_version,(string)$receipt->answers_sha256);
        $paperVersion=MockTestVersion::whereKey($attempt->mock_test_version_id)->firstOrFail();
        if((int)$paperVersion->mock_test_id!==(int)$attempt->mock_test_id ||
            (int)$paperVersion->exam_id!==(int)$attempt->exam_id)
            throw new DomainException('CROSS_EXAM_RESULT');
        $this->verifier->verify($paperVersion);
        $mappings=TestAttemptQuestion::where('attempt_id',$attempt->id)->with('paperQuestion')
            ->orderBy('position')->get();
        if($mappings->count()!==(int)$paperVersion->question_count)
            throw new DomainException('INCOMPLETE_ATTEMPT_QUESTION_MAP');
        $questions=[];$attemptOverrides=[];
        foreach($mappings as $entry){
            $paper=$entry->paperQuestion;
            if(!$paper||(int)$paper->mock_test_version_id!==(int)$paperVersion->id||
                (int)$paper->exam_id!==(int)$attempt->exam_id)
                throw new DomainException('CROSS_EXAM_ATTEMPT_PAPER');
            if(array_key_exists((int)$paper->position,$overrides))
                $attemptOverrides[(int)$entry->position]=$overrides[(int)$paper->position];
            $questions[]=['position'=>(int)$entry->position,'question_snapshot'=>$paper->question_snapshot,
                'option_map'=>$entry->option_map,'exam_subject_id'=>(int)$paper->exam_subject_id,
                'exam_micro_concept_id'=>$paper->exam_micro_concept_id,
                'effective_difficulty'=>$paper->effective_difficulty,'content_sha256'=>$paper->content_sha256];
        }
        $calculated=ResultScorer::evaluate($paperVersion->pattern_snapshot,$questions,$receipt->responses_snapshot,$attemptOverrides);
        if(!$result)$result=TestResult::create(['attempt_id'=>$attempt->id,'user_id'=>$attempt->user_id,
            'exam_id'=>$attempt->exam_id,'mock_test_id'=>$attempt->mock_test_id,
            'mock_test_version_id'=>$attempt->mock_test_version_id]);
        else if((int)$result->attempt_id!==(int)$attempt->id)throw new DomainException('RESULT_ATTEMPT_MISMATCH');
        $version=(int)(TestResultRevision::where('test_result_id',$result->id)->max('revision_no')??0)+1;
        $revision=TestResultRevision::create([
            'test_result_id'=>$result->id,'revision_no'=>$version,'paper_correction_revision'=>$correctionRevision,
            'submission_sha256'=>$receipt->answers_sha256,
            'paper_sha256'=>$paperVersion->paper_sha256,'scoring_sha256'=>$calculated['sha256'],
            'scoring_schema_version'=>ResultScorer::SCHEMA,'answer_key_overrides'=>$overrides?:null,
            ...$calculated['summary'],'computed_by'=>$actor,'reason'=>$reason,'computed_at'=>$this->now(),
        ]);
        $rows=[];foreach($calculated['items'] as $item)$rows[]=['test_result_revision_id'=>$revision->id,...$item];
        TestResultItem::insert($rows);
        $result->current_revision_id=$revision->id;$result->save();
        // Part 09: dispatch AFTER commit so the intelligence worker sees final immutable results.
        // During a paper-wide correction it will retry only after reconciliation completes.
        DB::afterCommit(function()use($attempt):void {
            try{\App\Jobs\RecomputeStudentWeakness::dispatch((int)$attempt->user_id,
                (int)$attempt->exam_id)->onQueue('learning');}
            catch(\Throwable $e){\Illuminate\Support\Facades\Log::error('WEAKNESS_DISPATCH_FAILED',
                ['student_id'=>(int)$attempt->user_id,'exam_id'=>(int)$attempt->exam_id,
                'exception'=>get_class($e)]);}
        });

        $this->event($result->id,$actor,$version===1?'calculated':'recalculated',
            ['revision'=>$version,'score_milli'=>$calculated['summary']['total_score_milli'],'sha256'=>$calculated['sha256']]);
        return $result->fresh();
    }
    private function latestCorrection(int $versionId):?MockAnswerKeyCorrection {
        return MockAnswerKeyCorrection::where('mock_test_version_id',$versionId)->orderByDesc('revision')->first();
    }
    private function activeCorrection(int $versionId):bool {
        return MockAnswerKeyCorrection::where('mock_test_version_id',$versionId)->where('status','processing')->exists();
    }
    /** Paper-wide, canonical A-E answer key. NEVER correct only one student's answer key. */
    public function beginPaperCorrection(int $versionId,int $actor,array $changes,string $reason):MockAnswerKeyCorrection {
        if(strlen(trim($reason))<15)throw new DomainException('CORRECTION_REASON_REQUIRED');
        if(!$changes||count($changes)>1000)throw new DomainException('EXPLICIT_ANSWER_KEY_CORRECTION_REQUIRED');
        return DB::transaction(function()use($versionId,$actor,$changes,$reason){
            $version=MockTestVersion::whereKey($versionId)->lockForUpdate()->firstOrFail();
            if($this->activeCorrection($versionId))throw new DomainException('PAPER_CORRECTION_ALREADY_PROCESSING');
            $last=$this->latestCorrection($versionId);
            $current=$last?->answer_key_overrides??[];
            $answerCount=(int)($version->pattern_snapshot['answer_choice_count']??0);
            $answers=array_slice(['A','B','C','D','E'],0,$answerCount);
            $questions=MockTestQuestion::where('mock_test_version_id',$versionId)
                ->whereIn('position',array_map('intval',array_keys($changes)))
                ->get(['position','question_snapshot'])->keyBy('position');
            foreach($changes as $pos=>$answer){
                if(!ctype_digit((string)$pos)||intval($pos)<1||!$questions->has((int)$pos))
                    throw new DomainException('INVALID_CORRECTION_POSITION');
                if(!is_string($answer)||!in_array($answer,$answers,true))
                    throw new DomainException('INVALID_CORRECTION_ANSWER');
                $original=$questions[(int)$pos]->question_snapshot['correct_label']??null;
                if($answer===$original)unset($current[(int)$pos]);
                else $current[(int)$pos]=$answer;
            }
            ksort($current,SORT_NUMERIC);
            if($current===($last?->answer_key_overrides??[]))throw new DomainException('NO_ANSWER_KEY_CHANGE');
            $revision=(int)($last?->revision??0)+1;
            $hash=hash('sha256',json_encode(['version'=>$versionId,'revision'=>$revision,
                'answers'=>$current],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            $batch=MockAnswerKeyCorrection::create(['mock_test_version_id'=>$versionId,'revision'=>$revision,
                'answer_key_overrides'=>$current,'overrides_sha256'=>$hash,'reason'=>trim($reason),
                'status'=>'processing','created_by'=>$actor,'created_at'=>$this->now()]);
            $this->audit->record($actor,'results.paper_answer_key_correction','mock_version',(string)$versionId,
                ['correction_revision'=>$revision,'changed_positions'=>array_keys($changes),'batch_id'=>$batch->id]);
            return $batch;
        },3);
    }
    /** Idempotent bounded reconciliation. Scheduler retries until every finalized attempt matches. */
    public function processPaperCorrection(int $batchId,int $limit=100):array {
        $batch=MockAnswerKeyCorrection::findOrFail($batchId);
        $limit=max(1,min(500,$limit));
        if($batch->status==='completed')return ['batch_id'=>$batch->id,'status'=>'completed','processed'=>0,'remaining'=>0];
        $pending=fn()=>TestAttempt::where('mock_test_version_id',$batch->mock_test_version_id)
            ->whereIn('status',['submitted','auto_submitted'])->where(function($q)use($batch){
                $q->whereDoesntHave('result')->orWhereHas('result',function($r)use($batch){
                    $r->whereDoesntHave('currentRevision')->orWhereHas('currentRevision',
                        fn($rev)=>$rev->where('paper_correction_revision','<',(int)$batch->revision));
                });
            });
        $ids=$pending()->orderBy('id')->limit($limit)->pluck('id');
        $processed=0;$failures=[];
        foreach($ids as $id){
            try{$this->ensure((int)$id);$processed++;}
            catch(\Throwable $e){$failures[]=(int)$id;\Illuminate\Support\Facades\Log::error('PAPER_CORRECTION_RECALC_FAILED',
                ['batch_id'=>$batchId,'attempt_id'=>(int)$id,'exception'=>get_class($e)]);}
        }
        $remaining=$pending()->count();
        if($remaining===0){
            DB::transaction(function()use($batch){
                $version=MockTestVersion::whereKey($batch->mock_test_version_id)->lockForUpdate()->firstOrFail();
                $fresh=MockAnswerKeyCorrection::whereKey($batch->id)->lockForUpdate()->firstOrFail();
                if($this->latestCorrection((int)$version->id)?->id===$fresh->id){
                    $fresh->status='completed';$fresh->last_error=null;$fresh->completed_at=$this->now();$fresh->save();
                }
            },3);
        }elseif($failures){
            $batch->last_error='FAILED_ATTEMPTS: '.implode(',',array_slice($failures,0,8));$batch->save();
        }
        return ['batch_id'=>$batch->id,'status'=>$remaining===0?'completed':'processing',
            'processed'=>$processed,'remaining'=>$remaining,'failed_attempt_ids'=>$failures];
    }
    public function paperCorrectionStatus(int $versionId):array {
        $latest=$this->latestCorrection($versionId);
        if(!$latest)return ['revision'=>0,'status'=>'none'];
        return ['batch_id'=>$latest->id,'revision'=>$latest->revision,'status'=>$latest->status,
            'reason'=>$latest->reason,'created_at'=>$latest->created_at?->toIso8601String(),
            'completed_at'=>$latest->completed_at?->toIso8601String(),
            'last_error'=>$latest->last_error];
    }
    /** Compatibility entry point; now corrects the ENTIRE published paper, not one result. */
    public function correct(int $resultId,int $actor,array $overrides,string $reason,int $expectedRevision):TestResult {
        $result=TestResult::findOrFail($resultId);
        $prior=TestResultRevision::findOrFail($result->current_revision_id);
        if((int)$prior->revision_no!==$expectedRevision)throw new DomainException('STALE_RESULT_REVISION');
        $batch=$this->beginPaperCorrection((int)$result->mock_test_version_id,$actor,$overrides,$reason);
        $this->processPaperCorrection($batch->id,100);
        return $this->ensure((int)$result->attempt_id);
    }
    private function context(TestAttempt $attempt):array {
        $version=MockTestVersion::whereKey($attempt->mock_test_version_id)->firstOrFail();
        $schedule=null;
        if($version->test_type==='live'){
            $schedule=TestResultLiveWindow::where('mock_test_version_id',$version->id)->first();
            if(!$schedule){
                // Older installations: never trust the schedule of a different published version.
                $schedule=MockTestSchedule::where('mock_test_id',$attempt->mock_test_id)
                    ->where('mock_test_version_id',$version->id)->first();
            }
        }
        $policy=TestResultReleasePolicy::where('mock_test_version_id',$version->id)->first();
        return [$version,$schedule,$policy];
    }
    public function visible(TestAttempt $attempt,string $kind):bool {
        if($this->activeCorrection((int)$attempt->mock_test_version_id))return false;
        [$version,$schedule,$policy]=$this->context($attempt);
        $live=$version->test_type==='live';
        if($live && (!$schedule||$schedule->status!=='scheduled'||
            (int)$schedule->mock_test_version_id!==(int)$version->id))return false;
        return ResultReleaseRules::allowed($kind,$live,(bool)($version->blueprint_snapshot['show_result_immediately']??false),
            in_array($attempt->status,['submitted','auto_submitted'],true),
            $schedule?->ends_at?->toIso8601String(),$schedule?->result_releases_at?->toIso8601String(),
            $policy?->result_releases_at?->toIso8601String(),$policy?->review_releases_at?->toIso8601String(),
            (bool)($policy?->leaderboard_enabled??false),$policy?->leaderboard_releases_at?->toIso8601String(),$this->now());
    }
    public function requireVisible(TestAttempt $attempt,string $kind):void {
        if(!$this->visible($attempt,$kind))throw new DomainException('RESULT_NOT_RELEASED');
    }
    /** Verify stored totals AND per-question evidence against receipt, paper, and scoring policy.
     *  Does not modify the record; intended for answer review and administrative audit.
     */
    public function verifyResult(int $resultId,?int $revisionId=null):array {
        $result=TestResult::findOrFail($resultId);
        $revision=TestResultRevision::where('test_result_id',$resultId)
            ->whereKey($revisionId??$result->current_revision_id)->firstOrFail();
        $attempt=TestAttempt::whereKey($result->attempt_id)->firstOrFail();
        if((int)$revision->scoring_schema_version!==ResultScorer::SCHEMA)
            throw new DomainException('UNSUPPORTED_SCORING_SCHEMA_VERSION');
        if((int)$result->exam_id!==(int)$attempt->exam_id||
            (int)$result->user_id!==(int)$attempt->user_id||
            (int)$result->mock_test_version_id!==(int)$attempt->mock_test_version_id)
            throw new DomainException('RESULT_ATTEMPT_FOREIGN_ID_MISMATCH');
        $receipt=TestSubmissionReceipt::where('attempt_id',$attempt->id)->firstOrFail();
        AttemptEvidence::verify($receipt->responses_snapshot??[],(int)$receipt->snapshot_schema_version,
            (string)$receipt->answers_sha256);
        if(!hash_equals((string)$revision->submission_sha256,(string)$receipt->answers_sha256))
            throw new DomainException('RESULT_SUBMISSION_HASH_MISMATCH');
        $version=MockTestVersion::whereKey($attempt->mock_test_version_id)->firstOrFail();
        $this->verifier->verify($version);
        if(!hash_equals((string)$revision->paper_sha256,(string)$version->paper_sha256))
            throw new DomainException('RESULT_PAPER_HASH_MISMATCH');
        $correction=(int)$revision->paper_correction_revision;
        if($correction>0){
            $ledger=MockAnswerKeyCorrection::where('mock_test_version_id',$version->id)
                ->where('revision',$correction)->firstOrFail();
            $fingerprint=hash('sha256',json_encode(['version'=>(int)$version->id,'revision'=>$correction,
                'answers'=>$ledger->answer_key_overrides],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            if(!hash_equals((string)$ledger->overrides_sha256,$fingerprint)||
                ($revision->answer_key_overrides??[])!==$ledger->answer_key_overrides)
                throw new DomainException('RESULT_CORRECTION_LEDGER_MISMATCH');
        }elseif($revision->answer_key_overrides)throw new DomainException('RESULT_CORRECTION_LEDGER_MISSING');
        $maps=TestAttemptQuestion::where('attempt_id',$attempt->id)->with('paperQuestion')->orderBy('position')->get();
        if($maps->count()!==(int)$version->question_count)throw new DomainException('RESULT_QUESTION_MAP_MISMATCH');
        $questions=[];$attemptOverrides=[];
        foreach($maps as $m){
            $paper=$m->paperQuestion;
            if(!$paper ||(int)$paper->mock_test_version_id!==(int)$version->id||
                (int)$paper->exam_id!==(int)$attempt->exam_id)
                throw new DomainException('RESULT_CROSS_EXAM_QUESTION');
            if(array_key_exists((int)$paper->position,(array)($revision->answer_key_overrides??[])))
                $attemptOverrides[(int)$m->position]=$revision->answer_key_overrides[(int)$paper->position];
            $questions[]=['position'=>(int)$m->position,'question_snapshot'=>$paper->question_snapshot,
                'option_map'=>$m->option_map,'exam_subject_id'=>(int)$paper->exam_subject_id,
                'exam_micro_concept_id'=>$paper->exam_micro_concept_id,
                'effective_difficulty'=>$paper->effective_difficulty,'content_sha256'=>$paper->content_sha256];
        }
        $calc=ResultScorer::evaluate($version->pattern_snapshot,$questions,$receipt->responses_snapshot,
            $attemptOverrides);
        if(!hash_equals((string)$revision->scoring_sha256,$calc['sha256']))
            throw new DomainException('STORED_RESULT_SCORING_HASH_MISMATCH');
        foreach($calc['summary'] as $field=>$expected){
            if((int)$revision->$field!==(int)$expected)throw new DomainException('STORED_RESULT_SUMMARY_MISMATCH');
        }
        $rows=TestResultItem::where('test_result_revision_id',$revision->id)->orderBy('position')->get();
        if($rows->count()!==count($calc['items']))throw new DomainException('STORED_RESULT_ITEMS_COUNT_MISMATCH');
        $fields=['position','exam_subject_id','exam_micro_concept_id','effective_difficulty','response_state',
            'classification','selected_label','canonical_label','correct_label','marked_for_review',
            'score_milli','question_sha256','active_time_seconds','time_confidence'];
        foreach($calc['items'] as $i=>$expected){
            $stored=$rows[$i];
            foreach($fields as $field){
                $actual=$stored->$field;
                if(in_array($field,['position','exam_subject_id','exam_micro_concept_id','score_milli'],true)){
                    $actual=$actual===null?null:(int)$actual;
                }elseif($field==='marked_for_review')$actual=(bool)$actual;
                if($actual!==$expected[$field])throw new DomainException('STORED_RESULT_ITEM_MISMATCH');
            }
        }
        return ['valid'=>true,'result_id'=>$resultId,'revision_id'=>$revision->id,
            'paper_correction_revision'=>$correction,'items_verified'=>$rows->count(),
            'scoring_sha256'=>$calc['sha256']];
    }
    public function summary(TestResult $result):array {
        $r=$result->relationLoaded('currentRevision')?$result->currentRevision:TestResultRevision::findOrFail($result->current_revision_id);
        $attempt=TestAttempt::find($result->attempt_id);
        $version=MockTestVersion::find($result->mock_test_version_id);
        $mock=$version?null:MockTest::find($result->mock_test_id);
        $mockNameEn=$version?->name_en ?: $mock?->name_en;
        $mockNameHi=$version?->name_hi ?: $mock?->name_hi;
        $attemptNumber=$attempt?TestAttempt::where('user_id',$attempt->user_id)
            ->where('mock_test_id',$result->mock_test_id)->where('id','<=',$attempt->id)->count():null;
        return ['result_id'=>$result->id,'attempt_id'=>$result->attempt_id,'exam_id'=>$result->exam_id,
            'mock_test_id'=>$result->mock_test_id,'mock_test_version_id'=>$result->mock_test_version_id,
            'test_type'=>$version?->test_type,
            // Frozen version names keep historical results readable after a mock is renamed.
            'name_en'=>$mockNameEn,'name_hi'=>$mockNameHi,
            'mock_name_en'=>$mockNameEn,'mock_name_hi'=>$mockNameHi,
            'mock_attempt_number'=>$attemptNumber,
            'revision'=>$r->revision_no,'paper_correction_revision'=>(int)$r->paper_correction_revision,
            'score'=>ResultScorer::format((int)$r->total_score_milli),
            'maximum_score'=>ResultScorer::format((int)$r->maximum_score_milli),
            'score_milli'=>(int)$r->total_score_milli,'question_count'=>(int)$r->question_count,
            'correct'=>(int)$r->correct_count,'wrong'=>(int)$r->wrong_count,
            'explicit_skip'=>(int)$r->explicit_skip_count,'visited_blank'=>(int)$r->visited_blank_count,
            'not_visited'=>(int)$r->not_visited_count,'attempted'=>(int)$r->attempted_count,
            'marked_for_review'=>(int)$r->marked_count,
            'accuracy_bps'=>(int)$r->accuracy_bps,'accuracy_pct'=>round((int)$r->accuracy_bps/100,2),
            'computed_at'=>$r->computed_at?->toIso8601String(),
            'timing_confidence'=>'unavailable'];
    }
    /** Cohort comparison for a regular mock, computed from released results only. */
    public function cohortSummary(TestAttempt $target,TestResult $result):array {
        $version=MockTestVersion::whereKey($target->mock_test_version_id)->firstOrFail();
        if($version->test_type==='live')return ['status'=>'live_leaderboard','cohort_size'=>0];
        $this->requireVisible($target,'result');
        $records=DB::table('test_results as r')->join('test_result_revisions as rr','rr.id','=','r.current_revision_id')
            ->join('test_attempts as a','a.id','=','r.attempt_id')
            ->where('r.mock_test_version_id',$target->mock_test_version_id)
            ->whereIn('a.status',['submitted','auto_submitted'])->whereNotNull('a.finalized_at')
            ->select(['r.user_id','r.attempt_id','rr.total_score_milli','a.started_at','a.finalized_at','rr.id as revision_id'])
            ->get();
        $best=[];
        foreach($records as $row){
            $user=(int)$row->user_id;
            if($user===(int)$target->user_id)continue;
            $otherAttempt=TestAttempt::find((int)$row->attempt_id);
            if(!$otherAttempt || !$this->visible($otherAttempt,'result'))continue;
            $elapsed=max(0,CarbonImmutable::parse($row->started_at)->diffInSeconds(CarbonImmutable::parse($row->finalized_at),false));
            $candidate=['user_id'=>$user,'attempt_id'=>(int)$row->attempt_id,
                'score_milli'=>(int)$row->total_score_milli,'elapsed_seconds'=>$elapsed,'revision_id'=>(int)$row->revision_id];
            $prior=$best[$user]??null;
            if(!$prior||$candidate['score_milli']>$prior['score_milli']||
                ($candidate['score_milli']===$prior['score_milli']&&$candidate['elapsed_seconds']<$prior['elapsed_seconds']))$best[$user]=$candidate;
        }
        $started=CarbonImmutable::parse($target->started_at);
        $finished=CarbonImmutable::parse($target->finalized_at);
        $own=['user_id'=>(int)$target->user_id,'attempt_id'=>(int)$target->id,
            'score_milli'=>(int)$result->currentRevision->total_score_milli,
            'elapsed_seconds'=>max(0,$started->diffInSeconds($finished,false)),
            'revision_id'=>(int)$result->current_revision_id];
        $ranked=array_values($best);$ranked[]=$own;
        usort($ranked,fn($a,$b)=>$b['score_milli']<=>$a['score_milli'] ?: $a['elapsed_seconds']<=>$b['elapsed_seconds'] ?: $a['user_id']<=>$b['user_id']);
        $size=count($ranked);
        if($size<5)return ['status'=>'insufficient_sample','cohort_size'=>$size,'minimum_sample'=>5];
        $ownIndex=array_search((int)$target->id,array_column($ranked,'attempt_id'),true);
        if($ownIndex===false)return ['status'=>'unavailable','cohort_size'=>$size];
        $score=$own['score_milli'];$higher=0;$atOrBelow=0;
        foreach($ranked as $row){if($row['score_milli']>$score)$higher++;if($row['score_milli']<=$score)$atOrBelow++;}
        return ['status'=>'ready','cohort_size'=>$size,'your_rank'=>$higher+1,
            'your_percentile_pct'=>round($atOrBelow*100/$size,2),'percentile_method'=>'ECDF including tied scores'];
    }
    /** Question timing is separate from scoring evidence and is never used to change marks. */
    public function timingEvidence(TestResult $result):array {
        $items=TestResultItem::where('test_result_revision_id',$result->current_revision_id)
            ->get(['position','exam_subject_id','exam_micro_concept_id'])->keyBy('position');
        $totals=DB::table('test_question_time_segments')->where('attempt_id',$result->attempt_id)
            ->selectRaw('position, SUM(duration_seconds) as time_seconds, COUNT(*) as segment_count')
            ->groupBy('position')->get()->keyBy('position');
        $positions=[];$subjects=[];
        foreach($items as $item){
            $sample=$totals->get($item->position);$seconds=$sample?(int)$sample->time_seconds:null;
            $positions[]=['position'=>(int)$item->position,'subject_id'=>(int)$item->exam_subject_id,
                'concept_id'=>$item->exam_micro_concept_id===null?null:(int)$item->exam_micro_concept_id,
                'time_seconds'=>$seconds,'segment_count'=>(int)($sample?->segment_count??0),
                'timing_confidence'=>$seconds!==null?'observed_client_active':'unavailable'];
            if($seconds!==null){$key=(int)$item->exam_subject_id;if(!isset($subjects[$key]))$subjects[$key]=['subject_id'=>$key,'time_seconds'=>0,'sampled_questions'=>0];
                $subjects[$key]['time_seconds']+=$seconds;$subjects[$key]['sampled_questions']++;}
        }
        foreach($subjects as &$subject)$subject['average_time_seconds']=$subject['sampled_questions']?
            round($subject['time_seconds']/$subject['sampled_questions'],1):null;
        unset($subject);
        return ['by_position'=>$positions,'by_subject'=>array_values($subjects),
            'sampled_questions'=>count(array_filter($positions,fn($p)=>$p['time_seconds']!==null)),
            'timing_confidence'=>'observed_client_active'];
    }
    /** Published score contribution by response class, derived from immutable result items. */
    public function scoreBreakdown(TestResult $result):array {
        $rows=TestResultItem::query()->where('test_result_revision_id',$result->current_revision_id)
            ->selectRaw('classification, COUNT(*) as question_count, SUM(score_milli) as score_milli')
            ->groupBy('classification')->get()->keyBy('classification');
        $output=[];
        foreach(['correct','wrong','explicit_skip','visited_blank','not_visited'] as $class){
            $row=$rows->get($class);
            $milli=(int)($row?->score_milli??0);
            $output[$class]=['question_count'=>(int)($row?->question_count??0),
                'score_milli'=>$milli,'score'=>ResultScorer::format($milli)];
        }
        return $output;
    }
    /** Label old results from the published syllabus snapshot, never mutable live taxonomy. */
    public function breakdown(TestResult $result):array {
        $rows=TestResultItem::where('test_result_revision_id',$result->current_revision_id)->orderBy('position')->get();
        $version=MockTestVersion::whereKey($result->mock_test_version_id)->firstOrFail();
        $nodes=ExamSyllabusVersionItem::where('syllabus_version_id',$version->syllabus_version_id)
            ->whereIn('node_type',['subject','concept','category'])->get();
        $subjects=$nodes->where('node_type','subject')->keyBy('source_id');
        $concepts=$nodes->where('node_type','concept')->keyBy('source_id');
        $topics=$nodes->where('node_type','category')->keyBy('source_id');
        $output=['subjects'=>[],'concepts'=>[],'topics'=>[],'difficulty'=>[]];
        foreach($rows as $r){
            $subject=$subjects->get($r->exam_subject_id);
            if(!$subject)throw new DomainException('RESULT_SUBJECT_OUTSIDE_FROZEN_SYLLABUS');
            $labels=[
                'subjects'=>[$r->exam_subject_id,$subject->name_en,$subject->name_hi],
                'difficulty'=>[$r->effective_difficulty,$r->effective_difficulty,null],
            ];
            if($r->exam_micro_concept_id!==null){
                $concept=$concepts->get($r->exam_micro_concept_id);
                if(!$concept)throw new DomainException('RESULT_CONCEPT_OUTSIDE_FROZEN_SYLLABUS');
                $topic=$topics->get($concept->parent_source_id);
                if(!$topic)throw new DomainException('RESULT_TOPIC_OUTSIDE_FROZEN_SYLLABUS');
                $labels['concepts']=[$concept->source_id,$concept->name_en,$concept->name_hi];
                $labels['topics']=[$topic->source_id,$topic->name_en,$topic->name_hi];
            }
            foreach($labels as $group=>$label){
                $key=(string)$label[0];
                if(!isset($output[$group][$key]))$output[$group][$key]=[
                    'id'=>$label[0],'name_en'=>$label[1],'name_hi'=>$label[2],
                    'questions'=>0,'correct'=>0,'wrong'=>0,'explicit_skip'=>0,'visited_blank'=>0,
                    'not_visited'=>0,'score_milli'=>0];
                $a=&$output[$group][$key];$a['questions']++;$a[$r->classification]++;
                $a['score_milli']+=(int)$r->score_milli;unset($a);
            }
        }
        foreach($output as $group=>$records)$output[$group]=array_values($records);
        return $output;
    }
    /** Multi-test observed evidence, always keyed by exam; not a mastery estimate (Part 09). */
    public function aggregateStudent(int $studentId,string $group,?int $examId=null,int $sampleLimit=50):array {
        if(!in_array($group,['subjects','topics','concepts','difficulty'],true))
            throw new DomainException('INVALID_ANALYTICS_DIMENSION');
        $q=TestResult::where('user_id',$studentId);
        if($examId!==null)$q->where('exam_id',$examId);
        $results=$q->latest('id')->limit(max(1,min(100,$sampleLimit)))->get();
        $valid=[];$revisionToExam=[];$revisionToVersion=[];
        foreach($results as $result){
            $attempt=TestAttempt::find($result->attempt_id);
            if(!$attempt || !$this->visible($attempt,'result'))continue;
            $revisionToExam[$result->current_revision_id]=(int)$result->exam_id;
            $revisionToVersion[$result->current_revision_id]=(int)$result->mock_test_version_id;
            $valid[]=$result->current_revision_id;
        }
        if(!$valid)return ['dimension'=>$group,'exam_id'=>$examId,'samples'=>0,'records'=>[]];
        $items=TestResultItem::whereIn('test_result_revision_id',$valid)->get();
        $syllabusByMock=MockTestVersion::whereIn('id',array_values(array_unique($revisionToVersion)))
            ->pluck('syllabus_version_id','id');
        $conceptBySyllabus=[];$dimensionNames=[];
        foreach(ExamSyllabusVersionItem::whereIn('syllabus_version_id',$syllabusByMock->values()->all())
            ->whereIn('node_type',['subject','category','concept'])
            ->get(['syllabus_version_id','node_type','source_id','parent_source_id','name_en','name_hi']) as $node){
            $sv=(int)$node->syllabus_version_id;$source=(int)$node->source_id;
            if($node->node_type==='concept')$conceptBySyllabus[$sv][$source]=(int)$node->parent_source_id;
            elseif(in_array($node->node_type,['subject','category'],true))
                $dimensionNames[$sv][$node->node_type][$source]=['name_en'=>$node->name_en,'name_hi'=>$node->name_hi];
        }
        $stats=[];
        foreach($items as $item){
            $exam=(int)$revisionToExam[$item->test_result_revision_id];
            $syllabus=(int)$syllabusByMock[$revisionToVersion[$item->test_result_revision_id]];
            $conceptId=$item->exam_micro_concept_id===null?null:(int)$item->exam_micro_concept_id;
            $frozenTopic=$conceptId===null?null:($conceptBySyllabus[$syllabus][$conceptId]??null);
            if($conceptId!==null && $frozenTopic===null)throw new DomainException('RESULT_CONCEPT_OUTSIDE_FROZEN_SYLLABUS');
            $id=match($group){
                'subjects'=>(string)$item->exam_subject_id,
                'concepts'=>(string)($conceptId??'unmapped'),
                'topics'=>(string)($frozenTopic??'unmapped'),
                'difficulty'=>(string)$item->effective_difficulty,
            };
            $key=$exam.':'.$id;
            $nameType=$group==='subjects'?'subject':($group==='topics'?'category':null);
            $labels=$nameType?$dimensionNames[$syllabus][$nameType][(int)$id]??[]:[];
            if(!isset($stats[$key]))$stats[$key]=['exam_id'=>$exam,'dimension_id'=>$id,
                'name_en'=>$labels['name_en']??null,'name_hi'=>$labels['name_hi']??null,
                'questions'=>0,'correct'=>0,'wrong'=>0,'explicit_skip'=>0,'visited_blank'=>0,
                'not_visited'=>0,'score_milli'=>0];
            $stats[$key]['questions']++;$stats[$key][$item->classification]++;
            $stats[$key]['score_milli']+=(int)$item->score_milli;
        }
        foreach($stats as &$r){$attempted=$r['correct']+$r['wrong'];
            $r['accuracy_pct']=$attempted?round($r['correct']*100/$attempted,2):null;
            $r['score']=ResultScorer::format((int)$r['score_milli']);
        }unset($r);
        return ['dimension'=>$group,'exam_id'=>$examId,'samples'=>count($valid),'records'=>array_values($stats),
            'note'=>'Observed performance only; Weakness/Mastery and calibrated confidence belong to Part 09'];
    }
    public function review(int $studentId,int $attemptId,?int $position=null,int $page=1,int $perPage=25,?string $classification=null):array {
        $attempt=$this->owner($studentId,$attemptId);$this->requireVisible($attempt,'review');
        $result=$this->ensure($attemptId);
        $this->verifyResult((int)$result->id);
        $perPage=max(1,min(100,$perPage));$page=max(1,min(100000,$page));
        $classifications=['correct','wrong','explicit_skip','visited_blank','not_visited'];
        if($classification!==null&&!in_array($classification,$classifications,true))throw new DomainException('INVALID_REVIEW_FILTER');
        $allItems=TestResultItem::where('test_result_revision_id',$result->current_revision_id)->get(['position','classification']);
        $classificationCounts=$allItems->groupBy('classification')->map->count()->all();
        $filteredPositions=$classification===null?null:$allItems->where('classification',$classification)->pluck('position')->all();
        $q=TestAttemptQuestion::where('attempt_id',$attemptId)->with('paperQuestion')->orderBy('position');
        if($position!==null)$q->where('position',$position);
        if($filteredPositions!==null)$q->whereIn('position',$filteredPositions);
        $total=(clone $q)->count();
        if($position===null)$q->offset(($page-1)*$perPage)->limit($perPage);
        $selected=$q->get();
        $timings=$selected->isEmpty()?collect():DB::table('test_question_time_segments')
            ->where('attempt_id',$attemptId)->whereIn('position',$selected->pluck('position')->all())
            ->selectRaw('position, SUM(duration_seconds) as time_seconds, COUNT(*) as segment_count')
            ->groupBy('position')->get()->keyBy('position');
        $items=TestResultItem::where('test_result_revision_id',$result->current_revision_id)
            ->whereIn('position',$selected->pluck('position')->all())->get()->keyBy('position');
        $rows=[];$pattern=$attempt->version->pattern_snapshot;
        foreach($selected as $entry){
            $item=$items->get($entry->position);
            if(!$item)throw new DomainException('RESULT_ITEM_MISSING');
            $frozen=$entry->paperQuestion->question_snapshot;
            $options=[];
            foreach($entry->option_map as $display=>$canonical){
                if($pattern['fifth_option_mode']==='decline' && $display==='E'){
                    $options[]=['label'=>'E','role'=>'decline_to_attempt','text_en'=>'Not Attempted','text_hi'=>'प्रश्न नहीं करना चाहता'];continue;
                }
                $o=null;foreach($frozen['options']??[] as $candidate){if(($candidate['label']??null)===$canonical){$o=$candidate;break;}}
                if(!$o)throw new DomainException('FROZEN_REVIEW_OPTION_MISMATCH');
                $options[]=['label'=>$display,'role'=>'answer','text_en'=>$o['text_en']??null,
                    'text_hi'=>$o['text_hi']??null,'media_asset_id'=>$o['media_asset_id']??null];
            }
            $answerDisplay=array_search($item->correct_label,$entry->option_map,true);
            if($answerDisplay===false)throw new DomainException('CORRECT_OPTION_NOT_IN_ATTEMPT_MAP');
            $rows[]=['position'=>$entry->position,'stem_en'=>$frozen['stem_en']??null,
                'stem_hi'=>$frozen['stem_hi']??null,'options'=>$options,'media'=>$frozen['media']??[],
                'explanation_en'=>$frozen['explanation_en']??null,'explanation_hi'=>$frozen['explanation_hi']??null,
                'correct_label'=>$answerDisplay,'selected_label'=>$item->selected_label,
                'classification'=>$item->classification,'response_state'=>$item->response_state,
                'marked_for_review'=>(bool)$item->marked_for_review,
                'score'=>ResultScorer::format((int)$item->score_milli),
                'subject_id'=>$item->exam_subject_id,'concept_id'=>$item->exam_micro_concept_id,
                'effective_difficulty'=>$item->effective_difficulty,
                'time_seconds'=>$timings->has($entry->position)?(int)$timings->get($entry->position)->time_seconds:null,
                'timing_confidence'=>$timings->has($entry->position)?'observed_client_active':'unavailable'];
        }
        if($position!==null&&!$rows)throw (new ModelNotFoundException)->setModel(TestAttemptQuestion::class);
        return ['attempt_id'=>$attemptId,'result_revision_id'=>$result->current_revision_id,'questions'=>$rows,
            'classification_counts'=>array_replace(array_fill_keys($classifications,0),$classificationCounts),
            'filter'=>$classification,
            'pagination'=>['page'=>$position!==null?1:$page,'per_page'=>$position!==null?1:$perPage,
                'total'=>$total,'last_page'=>$position!==null?1:(int)ceil($total/$perPage)]];
    }
    public function reviewMedia(int $studentId,int $attemptId,int $position,int $mediaId):MediaAsset {
        $attempt=$this->owner($studentId,$attemptId);$this->requireVisible($attempt,'review');
        $q=TestAttemptQuestion::where('attempt_id',$attemptId)->where('position',$position)
            ->with('paperQuestion')->firstOrFail();
        $snap=$q->paperQuestion->question_snapshot;$hash=null;
        foreach($snap['options']??[] as $entry)if((int)($entry['media_asset_id']??0)===$mediaId)$hash=$entry['media_sha256']??null;
        foreach($snap['media']??[] as $entry)if((int)($entry['media_asset_id']??0)===$mediaId)$hash=$entry['sha256']??null;
        if(!$hash)throw new DomainException('REVIEW_MEDIA_NOT_IN_FROZEN_QUESTION');
        $asset=MediaAsset::findOrFail($mediaId);
        if($asset->visibility!=='private'||!in_array($asset->mime_type,['image/png','image/jpeg','image/webp','image/avif','image/gif'],true)
            ||!hash_equals((string)$hash,(string)$asset->sha256))throw new DomainException('REVIEW_MEDIA_INTEGRITY_FAILED');
        return $asset;
    }
    public function release(int $versionId,int $actor,array $settings,?int $expectedRevision):TestResultReleasePolicy {
        return DB::transaction(function()use($versionId,$actor,$settings,$expectedRevision){
            $version=MockTestVersion::whereKey($versionId)->lockForUpdate()->firstOrFail();
            $policy=TestResultReleasePolicy::where('mock_test_version_id',$versionId)->lockForUpdate()->first();
            if($policy && ($expectedRevision===null||(int)$policy->revision!==$expectedRevision))
                throw new DomainException('STALE_RELEASE_POLICY_REVISION');
            if(!$policy)$policy=new TestResultReleasePolicy(['mock_test_version_id'=>$versionId,'revision'=>0]);
            foreach(['result_releases_at','review_releases_at','leaderboard_releases_at'] as $field)
                if(array_key_exists($field,$settings))$policy->$field=$settings[$field];
            if(array_key_exists('leaderboard_enabled',$settings))$policy->leaderboard_enabled=(bool)$settings['leaderboard_enabled'];
            $policy->revision++;$policy->updated_by=$actor;$policy->save();
            $this->audit->record($actor,'results.release_policy','mock_version',(string)$versionId,['revision'=>$policy->revision]);
            return $policy;
        },3);
    }
    public function dispute(int $studentId,int $attemptId,int $position,string $reason):TestResultDispute {
        $attempt=$this->owner($studentId,$attemptId);$this->requireVisible($attempt,'review');
        if(!TestAttemptQuestion::where('attempt_id',$attemptId)->where('position',$position)->exists())
            throw new DomainException('INVALID_DISPUTE_POSITION');
        try{return DB::transaction(function()use($attemptId,$studentId,$position,$reason){
            $existing=TestResultDispute::where('attempt_id',$attemptId)->where('user_id',$studentId)
                ->where('position',$position)->lockForUpdate()->first();
            if($existing)throw new DomainException('DISPUTE_ALREADY_EXISTS');
            return TestResultDispute::create(['attempt_id'=>$attemptId,'user_id'=>$studentId,
                'position'=>$position,'reason'=>$reason,'status'=>'open']);
        },3);}catch(\Illuminate\Database\QueryException $e){
            if(in_array((int)($e->errorInfo[1]??0),[19,1062],true))
                throw new DomainException('DISPUTE_ALREADY_EXISTS');
            throw $e;
        }
    }
    public function publishLeaderboard(int $versionId,int $actor):LeaderboardSnapshot {
        return DB::transaction(function()use($versionId,$actor){
            $version=MockTestVersion::whereKey($versionId)->lockForUpdate()->firstOrFail();
            if($version->test_type!=='live')throw new DomainException('LEADERBOARD_LIVE_ONLY');
            if($this->activeCorrection($versionId))throw new DomainException('PAPER_CORRECTION_ALREADY_PROCESSING');
            $schedule=TestResultLiveWindow::where('mock_test_version_id',$versionId)->first()
                ??MockTestSchedule::where('mock_test_version_id',$versionId)->first();
            if(!$schedule||$schedule->status!=='scheduled'||$this->now()->lt($schedule->ends_at))
                throw new DomainException('LIVE_TEST_NOT_ENDED');
            $release=TestResultReleasePolicy::where('mock_test_version_id',$versionId)->first();
            if(!$release || !$release->leaderboard_enabled)throw new DomainException('LEADERBOARD_NOT_ENABLED');
            // Never exclude unfinalized participants just because a scheduler is lagging.
            if(TestAttempt::where('mock_test_version_id',$versionId)->where('status','active')->exists())
                throw new DomainException('LIVE_ATTEMPTS_PENDING_FINALIZATION');
            // Background calculation must finish before publication; never score thousands of
            // attempts while holding the published paper lock (risking long transactions).
            $unscored=TestAttempt::where('mock_test_version_id',$versionId)
                ->whereIn('status',['submitted','auto_submitted'])->whereDoesntHave('result')->exists();
            if($unscored)throw new DomainException('LIVE_RESULTS_NOT_READY');
            $latestCorrection=$this->latestCorrection($versionId);
            if($latestCorrection && TestResult::where('mock_test_version_id',$versionId)
                ->whereHas('currentRevision',fn($q)=>$q->where('paper_correction_revision','<',(int)$latestCorrection->revision))
                ->exists())throw new DomainException('PAPER_CORRECTION_ALREADY_PROCESSING');
            $results=TestResult::where('mock_test_version_id',$versionId)->with('currentRevision')->get();$entries=[];
            foreach($results as $r){
                $attempt=TestAttempt::findOrFail($r->attempt_id);
                $seconds=max(0,(int)$attempt->started_at->diffInSeconds($attempt->finalized_at));
                $entries[]=['revision_id'=>$r->current_revision_id,'user_id'=>$r->user_id,
                    'score_milli'=>(int)$r->currentRevision->total_score_milli,'elapsed_seconds'=>$seconds];
            }
            $ranked=LeaderboardRules::rank($entries);
            $rev=(int)(LeaderboardSnapshot::where('mock_test_version_id',$versionId)->max('revision')??0)+1;
            $checksum=hash('sha256',json_encode($ranked,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
            $snapshot=LeaderboardSnapshot::create(['mock_test_version_id'=>$versionId,
                'revision'=>$rev,'entry_count'=>count($ranked),'entries_sha256'=>$checksum,
                'max_result_revision_id'=>(int)TestResultRevision::whereIn('test_result_id',
                    $results->pluck('id')->all())->max('id'),
                'published_by'=>$actor,'published_at'=>$this->now()]);
            $rows=[];foreach($ranked as $entry)$rows[]=['leaderboard_snapshot_id'=>$snapshot->id,
                'test_result_revision_id'=>$entry['revision_id'],'user_id'=>$entry['user_id'],
                'rank'=>$entry['rank'],'score_milli'=>$entry['score_milli'],
                'elapsed_seconds'=>$entry['elapsed_seconds'],'display_order'=>$entry['display_order'],
                'percentile_bps'=>$entry['percentile_bps']];
            if($rows)LeaderboardEntry::insert($rows);
            $this->audit->record($actor,'results.leaderboard.publish','mock_version',(string)$versionId,['revision'=>$rev,'entries'=>count($rows)]);
            return $snapshot;
        },3);
    }
    public function leaderboard(int $versionId,int $viewerId,int $page=1):array {
        $v=MockTestVersion::whereKey($versionId)->firstOrFail();
        if($v->test_type!=='live')throw new DomainException('LEADERBOARD_LIVE_ONLY');
        $attempt=TestAttempt::where('user_id',$viewerId)->where('mock_test_version_id',$versionId)
            ->whereIn('status',['submitted','auto_submitted'])->first();
        if(!$attempt)throw new DomainException('LEADERBOARD_PARTICIPANT_ONLY');
        $this->requireVisible($attempt,'leaderboard');
        $snapshot=LeaderboardSnapshot::where('mock_test_version_id',$versionId)->orderByDesc('revision')->first();
        if(!$snapshot)throw new DomainException('LEADERBOARD_NOT_PUBLISHED');
        // Never show outdated rankings after score corrections or newly processed submissions.
        $stale=TestResultRevision::whereIn('test_result_id',TestResult::where('mock_test_version_id',$versionId)
            ->select('id'))->where('id','>',$snapshot->max_result_revision_id)->exists()
            || TestAttempt::where('mock_test_version_id',$versionId)
                ->whereIn('status',['submitted','auto_submitted'])
                ->whereDoesntHave('result')->exists();
        if($stale)throw new DomainException('LEADERBOARD_REPUBLISH_REQUIRED');
        $entries=LeaderboardEntry::where('leaderboard_snapshot_id',$snapshot->id)
            ->orderBy('display_order')->paginate(30,['id','user_id','rank','score_milli','elapsed_seconds','display_order'],'page',$page);
        // Pseudonym is stable for this leaderboard revision, without exposing database user IDs.
        $entries->getCollection()->transform(fn($e)=>['rank'=>$e->rank,
            'student_label'=>'Aspirant '.strtoupper(substr(hash_hmac('sha256',
                $snapshot->id.':'.$e->user_id,(string)config('app.key')),0,8)),
            'is_you'=>(int)$e->user_id===$viewerId,'score'=>ResultScorer::format((int)$e->score_milli),
            'elapsed_seconds'=>$e->elapsed_seconds,'percentile_pct'=>round((int)$e->percentile_bps/100,2)]);
        $own=LeaderboardEntry::where('leaderboard_snapshot_id',$snapshot->id)->where('user_id',$viewerId)->first();
        return ['snapshot_revision'=>$snapshot->revision,'published_at'=>$snapshot->published_at,
            'your_rank'=>$own?->rank,
            'your_percentile_pct'=>$own?->percentile_bps===null?null:round((int)$own->percentile_bps/100,2),
            'percentile_method'=>'ECDF including tied scores', 'entries'=>$entries];
    }
}
