<?php
namespace App\Services\Weakness;

use App\Domain\Weakness\{AnalysisClock,ReleasedResultWindow,WeaknessEstimator};
use App\Models\{Exam,ExamSyllabusVersion,MockAnswerKeyCorrection,MockTestVersion,
    StudentExamWeaknessProfile,TestAttempt,TestResult,TestResultItem,WeaknessAnalysisRun,
    WeaknessConceptScore,WeaknessEvidenceItem};
use App\Services\Results\ResultEngine;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Part 09: provenance-checked, exam-scoped and published-syllabus-scoped weakness snapshots. */
final class WeaknessAnalysisService {
    private const MAX_RESULTS = 200; // number of RELEASED eligible results used as evidence
    private const MAX_SCANNED_RESULTS = 2000; // bounded scan before release-policy filtering
    public function __construct(private readonly ResultEngine $results,private readonly WeaknessRulesManager $rules){}

    private function syllabus(Exam $exam):ExamSyllabusVersion {
        if(!$exam->published_syllabus_version_id)throw new DomainException('EXAM_SYLLABUS_NOT_PUBLISHED');
        $s=ExamSyllabusVersion::whereKey($exam->published_syllabus_version_id)
            ->where('exam_id',$exam->id)->where('state','published')->first();
        if(!$s)throw new DomainException('EXAM_SYLLABUS_NOT_PUBLISHED');
        if(!hash_equals((string)$s->snapshot_sha256,hash('sha256',(string)$s->snapshot_json)))
            throw new DomainException('PUBLISHED_SYLLABUS_TAMPERED');
        return $s;
    }
    /** No queries to mutable ExamMicroConcept: names, parent edges and weights from frozen JSON. */
    public static function flattenSyllabus(array $snapshot):array {
        $nodes=[];
        foreach($snapshot['subjects']??[] as $subject){
            $sid=(int)($subject['id']??0);
            foreach([$subject['weight_bps']??null] as $w)
                if(!is_numeric($w)||(int)$w<0||(int)$w>10000)
                    throw new DomainException('INVALID_FROZEN_SYLLABUS_WEIGHT');
            foreach($subject['masters']??[] as $master){
                if(!is_numeric($master['weight_bps']??null)||(int)$master['weight_bps']<0||
                    (int)$master['weight_bps']>10000)throw new DomainException('INVALID_FROZEN_SYLLABUS_WEIGHT');
                foreach($master['categories']??[] as $category){
                    if(!is_numeric($category['weight_bps']??null)||(int)$category['weight_bps']<0||
                        (int)$category['weight_bps']>10000)throw new DomainException('INVALID_FROZEN_SYLLABUS_WEIGHT');
                    foreach($category['concepts']??[] as $concept){
                        $cid=(int)($concept['id']??0);
                        if(!is_numeric($concept['weight_bps']??null)||
                            (int)$concept['weight_bps']<0||(int)$concept['weight_bps']>10000)
                            throw new DomainException('INVALID_FROZEN_SYLLABUS_WEIGHT');
                        if($cid<1||$sid<1||isset($nodes[$cid]))throw new DomainException('INVALID_FROZEN_SYLLABUS_TREE');
                        $combined=(int)round((int)$subject['weight_bps']*(int)$master['weight_bps']
                            *(int)$category['weight_bps']*(int)$concept['weight_bps']/1000000000000);
                        $nodes[$cid]=['id'=>$cid,'subject_id'=>$sid,
                            'category_id'=>(int)$category['id'],
                            'name_en'=>(string)($concept['name_en']??$concept['name_hi']??''),
                            'name_hi'=>(string)($concept['name_hi']??$concept['name_en']??''),
                            'weight_bps'=>max(0,min(10000,$combined))];
                    }
                }
            }
        }
        if(!$nodes)throw new DomainException('EMPTY_PUBLISHED_CONCEPT_TREE');
        $edges=$snapshot['prerequisites']??[];
        foreach($edges as $edge)if(!is_array($edge)||count($edge)!==2||
            !is_numeric($edge[0])||!is_numeric($edge[1])||
            !isset($nodes[(int)$edge[0]],$nodes[(int)$edge[1]]))
            throw new DomainException('CROSS_SYLLABUS_PREREQUISITE');
        return [$nodes,$edges];
    }
    /** The same source signature powers freshness checks and materialisation.
     * Pending paper-wide corrections BLOCK all analyses of the affected syllabus,
     * rather than silently computing from a mixed correction batch.
     */
    private function collect(int $userId,Exam $exam,bool $verify):array {
        $syllabus=$this->syllabus($exam);
        $rules=$this->rules->active();
        [$nodes,$edges]=self::flattenSyllabus(json_decode($syllabus->snapshot_json,true,512,JSON_THROW_ON_ERROR));
        // Only operator-authorized, additive ancestry may carry historical verified evidence.
        $compatible=app(\App\Services\Questions\ApprovedQuestionPool::class)
            ->allowedSyllabusVersions($exam,(int)$syllabus->id);
        $versionIds=MockTestVersion::where('exam_id',$exam->id)
            ->whereIn('syllabus_version_id',$compatible)->pluck('id')->all();
        if($versionIds&&MockAnswerKeyCorrection::whereIn('mock_test_version_id',$versionIds)
            ->where('status','processing')->exists())throw new DomainException('WEAKNESS_CORRECTION_IN_PROGRESS');
        // Filter release eligibility BEFORE the 200-result evidence cap: an unreleased
        // live test must not crowd out an older, already released eligible result.
        // The scan itself is bounded to prevent unbounded DB work under many live tests.
        $candidateResults=TestResult::where('user_id',$userId)->where('exam_id',$exam->id)
            ->whereIn('mock_test_version_id',$versionIds)->with(['currentRevision','attempt'])
            ->orderByDesc('id')->limit(self::MAX_SCANNED_RESULTS+1)->get();
        $scanTruncated=$candidateResults->count()>self::MAX_SCANNED_RESULTS;
        $scanned=min($candidateResults->count(),self::MAX_SCANNED_RESULTS);
        $latestCorrections=MockAnswerKeyCorrection::whereIn('mock_test_version_id',
            $candidateResults->pluck('mock_test_version_id')->unique()->all())
            ->orderByDesc('revision')->get()->unique('mock_test_version_id')->keyBy('mock_test_version_id');
        $selection=ReleasedResultWindow::select(
            $candidateResults->take(self::MAX_SCANNED_RESULTS),
            function(TestResult $result)use($userId,$exam):bool {
                $attempt=$result->attempt;
                if(!$attempt)throw new DomainException('WEAKNESS_ATTEMPT_MISSING');
                if((int)$attempt->user_id!==$userId||(int)$attempt->exam_id!==(int)$exam->id||
                    (int)$attempt->mock_test_version_id!==(int)$result->mock_test_version_id)
                    throw new DomainException('WEAKNESS_RESULT_SCOPE_MISMATCH');
                return $this->results->visible($attempt,'result');
            },self::MAX_RESULTS);
        $truncated=$scanTruncated||$selection['truncated'];
        $observations=[];$sources=[];$included=[];$unmapped=0;$assessmentPercents=[];
        $assessmentTypes=MockTestVersion::whereIn('id',$versionIds)->pluck('test_type','id')->all();
        foreach($selection['results'] as $result){
            $attempt=$result->attempt;
            $revision=$result->currentRevision;
            if(!$revision)throw new DomainException('WEAKNESS_RESULT_REVISION_MISSING');
            if((int)$revision->test_result_id!==(int)$result->id)
                throw new DomainException('WEAKNESS_RESULT_REVISION_SCOPE_MISMATCH');
            $latest=$latestCorrections->get($result->mock_test_version_id);
            if($latest && ($latest->status!=='completed'||
                (int)$revision->paper_correction_revision!==(int)$latest->revision))
                throw new DomainException('WEAKNESS_CORRECTION_NOT_RECONCILED');
            if($verify)$this->results->verifyResult((int)$result->id);
            $included[]=$result->id;
            // Score-based predictions are shadow estimates, not guaranteed rank/selection.
            $maxScore=(int)($revision->maximum_score_milli??0);
            $achieved=(int)($revision->total_score_milli??-1);
            if($maxScore>0 && $achieved>=0 && $achieved<=$maxScore)
                $assessmentPercents[]=100*$achieved/$maxScore;
            $sources[]=[(int)$result->id,(int)$revision->id,(string)$revision->scoring_sha256,
                (int)$revision->paper_correction_revision,(string)$revision->submission_sha256];
            $items=TestResultItem::where('test_result_revision_id',$revision->id)
                ->orderBy('position')->get();
            foreach($items as $item){
                if($item->exam_micro_concept_id===null){$unmapped++;continue;} // no invented concept assignment
                $conceptId=(int)$item->exam_micro_concept_id;
                if(!isset($nodes[$conceptId])||$nodes[$conceptId]['subject_id']!==(int)$item->exam_subject_id)
                    throw new DomainException('WEAKNESS_CONCEPT_OUTSIDE_FROZEN_SYLLABUS');
                $observedAt=(int)($attempt->finalized_at?->getTimestamp()??0);
                if($observedAt<1||$observedAt>time()+300)
                    throw new DomainException('WEAKNESS_INVALID_FINALIZATION_TIME');
                $observations[]=[
                    'result_revision_id'=>(int)$revision->id,'result_item_id'=>(int)$item->id,
                    'test_id'=>(int)$result->attempt_id,'concept_id'=>$conceptId,
                    'subject_id'=>(int)$item->exam_subject_id,
                    'question_sha256'=>(string)$item->question_sha256,
                    'difficulty'=>(string)$item->effective_difficulty,
                    // Keep assessment types distinct from lower-stakes practice modes.
                    'source_type'=>match((string)($assessmentTypes[$result->mock_test_version_id]??'full')){
                        'expert'=>'expert','live'=>'live','subject'=>'subject_mock',
                        'topic'=>'topic_mock','pyq'=>'pyq',default=>'full'},
                    'classification'=>(string)$item->classification,
                    'time_confidence'=>(string)$item->time_confidence,
                    'observed_at'=>$observedAt,
                ];
            }
        }
        // Identical newest-first order in estimator and persisted independent-answer flags.
        usort($observations,static fn($a,$b)=>
            [$b['observed_at'],$b['result_item_id']]<=>[$a['observed_at'],$a['result_item_id']]);
        // Verified practice receipt exports remain separately weighted learning-progress signals.
        $practiceEvents=[];$practiceSources=[];
        $exports=\App\Models\PracticeEvidenceExport::where('user_id',$userId)
            ->where('exam_id',$exam->id)->whereIn('syllabus_version_id',$compatible)
            ->orderByDesc('id')->limit(200)->get();
        foreach($exports as $export){
            $raw=(string)$export->evidence_json;
            if(!hash_equals((string)$export->evidence_sha256,hash('sha256',$raw)))
                throw new DomainException('PRACTICE_EVIDENCE_INTEGRITY_FAILED');
            $payload=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
            if((int)($payload['user_id']??0)!==$userId ||
                (int)($payload['exam_id']??0)!==(int)$exam->id ||
                (int)($payload['session_id']??0)!==(int)$export->session_id)
                throw new DomainException('PRACTICE_EVIDENCE_SCOPE_MISMATCH');
            $mode=(string)($payload['mode']??'');
            if(!in_array($mode,\App\Domain\Practice\PracticePolicy::MODES,true))
                throw new DomainException('PRACTICE_EVIDENCE_INVALID_MODE');
            $practiceSources[]=[(int)$export->id,(string)$export->evidence_sha256];
            foreach((array)($payload['observations']??[]) as $item){
                $cid=(int)($item['concept_id']??0);
                $sid=(int)($item['subject_id']??0);
                $hash=(string)($item['question_sha256']??'');
                $class=(string)($item['classification']??'');
                $pos=(int)($item['position']??0);
                if($cid<=0||!isset($nodes[$cid])||$nodes[$cid]['subject_id']!==$sid ||
                    !preg_match('/^[0-9a-f]{64}$/D',$hash)||$pos<1||
                    !in_array($class,['correct','wrong','explicit_skip','visited_blank','not_visited'],true))
                    throw new DomainException('PRACTICE_EVIDENCE_INVALID_ITEM');
                $practiceEvents[]=['event_id'=>(int)$export->id*1000+$pos,
                    'concept_id'=>$cid,'question_sha256'=>$hash,
                    'classification'=>$class,'source'=>$mode,
                    'at'=>(int)$export->created_at->getTimestamp()];
            }
        }
        // DAY-LOCKED as-of anchor makes recomputation bit-for-bit reproducible
        // for the same source fingerprint; no moving sub-second recency weights.
        $asOf=AnalysisClock::endOfUtcDay(time());
        $fingerprint=hash('sha256',json_encode(['scope'=>[$userId,(int)$exam->id,(int)$syllabus->id],
            'syllabus_sha256'=>$syllabus->snapshot_sha256,'engine'=>[$rules->id,$rules->rules_sha256],
            'as_of'=>$asOf,'schema'=>WeaknessEstimator::SCHEMA,
            'max_results'=>self::MAX_RESULTS,'max_scan'=>self::MAX_SCANNED_RESULTS,
            'truncated'=>$truncated,'unmapped'=>$unmapped,'sources'=>$sources,
            'practice_sources'=>$practiceSources],JSON_THROW_ON_ERROR));
        return compact('syllabus','rules','nodes','edges','observations','practiceEvents','assessmentPercents',
            'fingerprint','truncated','included','unmapped','asOf','scanned');
    }
    /** Read never exposes an older run after a result correction, ruleset or day changed. */
    public function practiceReport(int $userId,Exam $exam):array {
        // Repair a pre-upgrade submission whose result page was never opened.
        $latest=TestAttempt::where('user_id',$userId)->where('exam_id',$exam->id)
            ->whereIn('status',['submitted','auto_submitted'])->whereNotNull('finalized_at')
            ->whereIn('mock_test_version_id',MockTestVersion::where('exam_id',$exam->id)->where('test_type','full')->select('id'))
            ->orderByDesc('finalized_at')->orderByDesc('id')->value('id');
        if($latest && !TestResult::where('attempt_id',$latest)->exists())$this->results->ensure((int)$latest);
        return $this->report($userId,$exam,true);
    }
    public function report(int $userId,Exam $exam,bool $forPractice=false):array {
        $data=$this->collect($userId,$exam,false);
        $current=StudentExamWeaknessProfile::where('user_id',$userId)->where('exam_id',$exam->id)
            ->where('syllabus_version_id',$data['syllabus']->id)->first();
        $run=$current?->current_run_id?WeaknessAnalysisRun::find($current->current_run_id):null;
        if(!$run||$run->status!=='completed'||!hash_equals($run->source_sha256,$data['fingerprint'])||
            (int)$run->engine_version_id!==(int)$data['rules']->id){
            if($forPractice){
                // Reuse the same release, correction and syllabus checks during a queue delay.
                foreach($data['included'] as $id)$this->results->verifyResult((int)$id);
                $analysis=WeaknessEstimator::analyze($data['nodes'],$data['edges'],$data['observations'],
                    $data['rules']->rules_json,$data['asOf']);
                return ['status'=>'ready','refresh_pending'=>true,'run_id'=>null,'engine_version'=>$data['rules']->version,
                    'source_sha256'=>$data['fingerprint'],'syllabus_version_id'=>$data['syllabus']->id,
                    'data'=>['profiles'=>$analysis['profiles'],'data_quality'=>['released_result_revisions'=>count($data['included'])]]];
            }
            return ['status'=>'refresh_required','exam_id'=>$exam->id,
                'syllabus_version_id'=>$data['syllabus']->id];
        }
        if(!$run->report_json||!hash_equals((string)$run->report_sha256,hash('sha256',(string)$run->report_json)))
            throw new DomainException('WEAKNESS_REPORT_INTEGRITY_FAILED');
        $payload=json_decode($run->report_json,true,512,JSON_THROW_ON_ERROR);
        if((int)$run->user_id!==$userId||(int)$run->exam_id!==(int)$exam->id)
            throw new DomainException('WEAKNESS_REPORT_OWNER_MISMATCH');
        return ['status'=>'ready','run_id'=>$run->id,'source_sha256'=>$run->source_sha256,
            'syllabus_version_id'=>$data['syllabus']->id,'engine_version'=>$data['rules']->version,
            'sample_truncated'=>(bool)$run->sample_truncated,'data'=>$payload];
    }
    /** Atomic publish; failed work cannot change the current student snapshot. */
    public function recompute(int $userId,Exam $exam):WeaknessAnalysisRun {
        $data=$this->collect($userId,$exam,true);
        $report=WeaknessEstimator::analyze($data['nodes'],$data['edges'],$data['observations'],
            $data['rules']->rules_json,$data['asOf']);
        $report['learning_intelligence']=app(\App\Services\Learning\LearningIntelligenceService::class)
            ->analyze($report['profiles'],$data['practiceEvents'],$data['edges'],
                $data['asOf'],$data['assessmentPercents']);
        $report['data_quality']=['released_result_revisions'=>count($data['included']),
            'mapped_evidence_items'=>count($data['observations']),'unmapped_result_items'=>$data['unmapped'],
            'newest_released_results_only'=>self::MAX_RESULTS,
            'candidate_scan_limit'=>self::MAX_SCANNED_RESULTS,
            'candidate_results_scanned'=>$data['scanned'],
            'sample_truncated'=>$data['truncated']];
        $payload=json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $reportHash=hash('sha256',$payload);
        return DB::transaction(function()use($userId,$exam,$data,$payload,$reportHash,$report){
            $now=now('UTC');
            DB::table('student_exam_weakness_profiles')->insertOrIgnore([
                'user_id'=>$userId,'exam_id'=>$exam->id,'syllabus_version_id'=>$data['syllabus']->id,
                'created_at'=>$now,'updated_at'=>$now]);
            $profile=StudentExamWeaknessProfile::where('user_id',$userId)->where('exam_id',$exam->id)
                ->where('syllabus_version_id',$data['syllabus']->id)->lockForUpdate()->firstOrFail();
            // If a correction completes mid-computation, never publish the now-stale snapshot.
            $current=$this->collect($userId,$exam,false);
            if(!hash_equals($data['fingerprint'],$current['fingerprint']))
                throw new DomainException('WEAKNESS_SOURCE_CHANGED_DURING_COMPUTE');
            $run=WeaknessAnalysisRun::where('user_id',$userId)->where('exam_id',$exam->id)
                ->where('syllabus_version_id',$data['syllabus']->id)
                ->where('engine_version_id',$data['rules']->id)
                ->where('source_sha256',$data['fingerprint'])->first();
            if(!$run){
                $run=WeaknessAnalysisRun::create(['user_id'=>$userId,'exam_id'=>$exam->id,
                    'syllabus_version_id'=>$data['syllabus']->id,'engine_version_id'=>$data['rules']->id,
                    'source_sha256'=>$data['fingerprint'],'status'=>'processing',
                    'result_count'=>count($data['included']),'evidence_count'=>count($data['observations']),
                    'sample_truncated'=>$data['truncated']]);
                $rows=[];
                // Mark only the newest answered occurrence as independent; skips never increase mastery confidence.
                $seen=[];
                foreach($data['observations'] as $o){
                    $answered=in_array($o['classification'],['correct','wrong'],true);
                    $key=$o['concept_id'].':'.$o['question_sha256'];
                    $isIndependent=$answered&&!isset($seen[$key]);
                    if($isIndependent)$seen[$key]=true;
                    $rows[]=['run_id'=>$run->id,'result_revision_id'=>$o['result_revision_id'],
                        'result_item_id'=>$o['result_item_id'],'concept_id'=>$o['concept_id'],
                        'exam_subject_id'=>$o['subject_id'],'question_sha256'=>$o['question_sha256'],
                        'classification'=>$o['classification'],'difficulty'=>$o['difficulty'],
                        'time_confidence'=>$o['time_confidence'],'independent_answer'=>$isIndependent,
                        'observed_at'=>gmdate('Y-m-d H:i:s',$o['observed_at'])];
                }
                foreach(array_chunk($rows,400) as $chunk)WeaknessEvidenceItem::insert($chunk);
                $rows=[];
                foreach($report['profiles'] as $p){
                    $rows[]=['run_id'=>$run->id,'concept_id'=>$p['id'],
                        'exam_subject_id'=>$p['subject_id'],'category_id'=>$p['category_id'],
                        'name_en'=>$p['name_en'],'name_hi'=>$p['name_hi'],
                        'severity'=>$p['severity'],'evidence_status'=>$p['evidence_status'],
                        'mastery_bps'=>$p['mastery_bps'],'confidence_bps'=>$p['confidence_bps'],
                        'priority_bps'=>$p['priority_bps'],'independent_questions'=>$p['independent_questions'],
                        'distinct_tests'=>$p['distinct_tests'],'correct_count'=>$p['correct'],
                        'wrong_count'=>$p['wrong'],'explicit_skip_count'=>$p['explicit_skip'],
                        'visited_blank_count'=>$p['visited_blank'],'not_visited_count'=>$p['not_visited'],
                        'repeated_question_count'=>$p['repeated_questions'],'trend'=>$p['trend'],
                        'recommendation'=>$p['recommendation'],
                        'prerequisite_candidates'=>json_encode($p['potential_prerequisites'],JSON_THROW_ON_ERROR)];
                }
                foreach(array_chunk($rows,400) as $chunk)WeaknessConceptScore::insert($chunk);
                $run->status='completed';$run->report_sha256=$reportHash;$run->report_json=$payload;
                $run->coverage_bps=$report['coverage_bps'];
                $run->assessed_coverage_bps=$report['assessed_coverage_bps'];
                $run->concept_count=$report['concept_count'];$run->completed_at=now('UTC');$run->save();
            }elseif($run->status!=='completed'){
                throw new DomainException('WEAKNESS_RUN_ALREADY_PROCESSING');
            }elseif(!hash_equals((string)$run->report_sha256,$reportHash)){
                // Never silently return a differing report for identical immutable inputs.
                throw new DomainException('WEAKNESS_NONDETERMINISTIC_RECOMPUTE');
            }
            if(!$run->report_json||!hash_equals((string)$run->report_sha256,hash('sha256',$run->report_json)))
                throw new DomainException('WEAKNESS_REPORT_INTEGRITY_FAILED');
            $profile->current_run_id=$run->id;$profile->save();
            return $run;
        },3);
    }
}
