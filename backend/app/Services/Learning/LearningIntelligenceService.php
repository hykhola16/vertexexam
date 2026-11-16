<?php
namespace App\Services\Learning;

use App\Domain\Learning\{BayesianKnowledgeTracer,ForgettingAndErrors,PredictiveReadiness,EvidencePolicy};

/**
 * Evidence-driven companion to the authoritative Mock Assessment Weakness engine.
 * Low-stakes practice NEVER reclassifies an assessed concept as strong/weak.
 * Shadow algorithms are calculated, but cannot change production mastery.
 */
final class LearningIntelligenceService {
    public function analyze(array $assessmentProfiles,array $practiceEvents,array $edges,int $asOf,array $assessments=[]):array {
        $normalized=EvidencePolicy::independent($practiceEvents);
        $grouped=[];
        foreach($normalized as $e){
            $cid=(int)$e['concept_id'];
            $grouped[$cid][]=$e;
        }
        $progress=[];$bkt=[];$errors=[];$revision=[];
        foreach($assessmentProfiles as $p){
            $cid=(int)$p['id'];$items=$grouped[$cid]??[];
            usort($items,static fn($a,$b)=>(int)$a['at']<=>(int)$b['at']);
            $correct=0;$wrong=0;$scoreCorrect=0.;$scoreTotal=0.;$sequence=[];$newest=0;
            foreach($items as $item){
                $class=$item['classification'];
                if($class!=='correct'&&$class!=='wrong')continue;
                $newest=max($newest,(int)$item['at']);
                $source=(string)($item['source']??'smart_mixed');
                $w=EvidencePolicy::weight($source);
                $scoreTotal+=$w;$correct+=(int)($class==='correct');$wrong+=(int)($class==='wrong');
                $scoreCorrect+=$class==='correct'?$w:0;
                $sequence[]=$class==='correct';
            }
            $progress[$cid]=['concept_id'=>$cid,'independent_practice_questions'=>count($sequence),
                'practice_correct'=>$correct,'practice_wrong'=>$wrong,
                'practice_mastery_bps'=>count($sequence)>0?(int)round(10000*(1+$scoreCorrect)/(2+$scoreTotal)):null,
                'evidence_status'=>count($sequence)>=5?'practice_progress_available':'insufficient_practice_evidence',
                'assessment_severity_unchanged'=>$p['severity']??'unknown'];
            $bkt[$cid]=BayesianKnowledgeTracer::trace($sequence);
            $errors[$cid]=ForgettingAndErrors::errors($items);
            $mastery=((int)($p['mastery_bps']??5000))/10000;
            $latest=max($newest,(int)($p['last_evidence_at']??0));
            $latest=$latest?:$asOf;
            $revision[$cid]=ForgettingAndErrors::revision($mastery,(int)floor(max(0,$asOf-$latest)/86400));
        }
        $due=array_values(array_map('intval',array_keys(array_filter($revision,static fn($r)=>$r['due']))));
        return ['schema_version'=>1,'status'=>'computed','practice_progress'=>$progress,
            'bkt_shadow'=>$bkt,'error_patterns'=>$errors,'revision_due'=>$due,
            'prerequisite_alerts'=>ForgettingAndErrors::prerequisiteAlerts($assessmentProfiles,$edges),
            'predictive_readiness'=>PredictiveReadiness::estimate($assessments),
            'irt'=>['status'=>'collecting','reason'=>'requires_cross_student_verified_item_calibration'],
            'model_activation'=>['bkt'=>'shadow_uncalibrated','irt'=>'collecting','predictive'=>'shadow_or_collecting'],
            'assurance'=>'mock_assessment_mastery_is_authoritative_practice_is_separate_low_stakes'];
    }
}
