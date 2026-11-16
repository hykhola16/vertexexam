<?php
namespace App\Domain\Learning;

/** No claim that timing proves guessing or a misconception. */
final class ForgettingAndErrors {
    public static function revision(float $mastery,int $daysSinceEvidence):array {
        $mastery=max(0,min(1,$mastery));$days=max(0,$daysSinceEvidence);
        $halfLife=7+83*$mastery; // configurable starting heuristic; must be calibrated.
        $retention=pow(0.5,$days/$halfLife);
        return ['retention_estimate'=>$retention,'days_since_evidence'=>$days,
            'due'=>$retention<0.72,'heuristic'=>true];
    }
    public static function errors(array $observations):array {
        $wrong=0;$correct=0;$repeatedWrong=0;$slowWrong=0;$slowEvidence=0;$seen=[];
        foreach($observations as $o){
            $state=$o['classification']??null;
            if($state==='correct')$correct++;
            if($state!=='wrong')continue;
            $wrong++;
            $key=$o['canonical_question_id']??$o['question_sha256']??null;
            if($key!==null&&isset($seen[(string)$key]))$repeatedWrong++;
            if($key!==null)$seen[(string)$key]=true;
            if(($o['time_confidence']??'')==='verified'&&isset($o['time_seconds'],$o['expected_seconds'])&&(int)$o['expected_seconds']>0){
                $slowEvidence++;
                if((float)$o['time_seconds']>1.5*(float)$o['expected_seconds'])$slowWrong++;
            }
        }
        return ['wrong'=>$wrong,'correct'=>$correct,'repeated_wrong'=>$repeatedWrong,
            'verified_timing_wrong_count'=>$slowEvidence,'slow_wrong'=>$slowWrong,
            'conceptual_error'=>'unknown_without_distractor_mapping',
            'guessing'=>'unknown_without_reliable_evidence'];
    }
    public static function prerequisiteAlerts(array $profiles,array $edges):array {
        $byId=[];foreach($profiles as $p)$byId[(int)$p['id']]=$p;
        $alerts=[];
        foreach($edges as $edge){
            if(!is_array($edge)||count($edge)!==2)continue;
            [$child,$parent]=array_map('intval',$edge);
            $c=$byId[$child]??null;$p=$byId[$parent]??null;
            if(!$c||!$p)continue;
            if(($c['evidence_status']??'')==='sufficient'&&($p['evidence_status']??'')==='sufficient'&&
                in_array($c['severity']??'',['critical','high','moderate'],true)&&
                in_array($p['severity']??'',['critical','high','moderate'],true)){
                $alerts[]=['concept_id'=>$child,'prerequisite_id'=>$parent,
                    'reason'=>'both_have_independent_weak_evidence_not_proven_causation'];
            }
        }
        return $alerts;
    }
}
