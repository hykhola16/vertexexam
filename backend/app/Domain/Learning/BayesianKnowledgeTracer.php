<?php
namespace App\Domain\Learning;

use DomainException;

/** 4-parameter BKT with log-friendly bounded probabilities. Calibration is shadow-only. */
final class BayesianKnowledgeTracer {
    public static function trace(array $answers,array $p=['prior'=>0.20,'learn'=>0.12,'guess'=>0.20,'slip'=>0.10]):array {
        foreach(['prior','learn','guess','slip'] as $k){
            if(!isset($p[$k])||!is_numeric($p[$k])||$p[$k]<0||$p[$k]>=1)throw new DomainException('INVALID_BKT_PARAMETER_'.$k);
        }
        $mastery=(float)$p['prior'];$states=[];
        foreach($answers as $correct){
            if(!is_bool($correct))throw new DomainException('INVALID_BKT_RESPONSE');
            $likelihoodK=$correct?1-$p['slip']:$p['slip'];
            $likelihoodN=$correct?$p['guess']:1-$p['guess'];
            $den=$mastery*$likelihoodK+(1-$mastery)*$likelihoodN;
            $posterior=$den>0?($mastery*$likelihoodK/$den):$mastery;
            $mastery=$posterior+(1-$posterior)*$p['learn'];
            $mastery=max(0.00001,min(0.99999,$mastery));
            $states[]=$mastery;
        }
        return ['p_mastery'=>$mastery,'trajectory'=>$states,'observations'=>count($states),'status'=>'shadow_uncalibrated'];
    }
}
