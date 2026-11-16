<?php
namespace App\Domain\Learning;

/** Conservative sequential assessment estimator; only shadow until held-out calibration. */
final class PredictiveReadiness {
    public static function estimate(array $assessmentPercentages):array {
        $numbers=[];
        foreach($assessmentPercentages as $value){
            if(!is_numeric($value)||$value<0||$value>100)continue;
            $numbers[]=(float)$value;
        }
        $n=count($numbers);
        if($n<5)return ['status'=>'collecting','minimum_assessments'=>5,'available'=>$n,'range'=>null];
        $recent=array_slice($numbers,-10);$m=count($recent);
        $mean=array_sum($recent)/$m;$sum=0.0;
        foreach($recent as $v)$sum+=($v-$mean)**2;
        $sd=sqrt($sum/max(1,$m-1));
        // Interval is illustrative uncertainty, NOT a calibrated selection probability.
        $half=max(10,1.96*$sd/sqrt($m)+6);
        return ['status'=>'shadow_unvalidated','available'=>$n,'estimated_percent'=>round($mean,2),
            'range'=>[round(max(0,$mean-$half),2),round(min(100,$mean+$half),2)],
            'method'=>'uncalibrated_recent_assessment_interval','selection_probability'=>null];
    }
}
