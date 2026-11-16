<?php
namespace App\Domain\Learning;

use DomainException;

/** Basic Rasch alternating logistic estimation, suitable for OFFLINE/shadow evaluation only. */
final class IrtCalibrator {
    /** $rows = [['student_id'=>1,'item_id'=>1,'correct'=>true], ...]; */
    public static function fit1PL(array $rows,int $iterations=60):array {
        $people=[];$items=[];$responses=[];
        foreach($rows as $r){
            $sid=(int)($r['student_id']??0);$iid=(int)($r['item_id']??0);$correct=$r['correct']??null;
            if($sid<1||$iid<1||!is_bool($correct))throw new DomainException('IRT_INVALID_RESPONSE');
            $key=$sid.'|'.$iid;
            if(isset($responses[$key]))throw new DomainException('IRT_REPEATED_STUDENT_ITEM');
            $responses[$key]=['s'=>$sid,'i'=>$iid,'y'=>$correct?1:0];$people[$sid]=0.;$items[$iid]=0.;
        }
        if(count($people)<100||count($items)<3||count($responses)<300)
            return ['status'=>'collecting','student_count'=>count($people),'item_count'=>count($items),
                'responses'=>count($responses),'minimum_students'=>100,'minimum_responses'=>300];
        if($iterations<1||$iterations>500)throw new DomainException('IRT_INVALID_ITERATIONS');
        // L2 regularization ensures finite estimates even for perfect-score persons/items.
        for($step=0;$step<$iterations;$step++){
            $pGrad=array_fill_keys(array_keys($people),0.);$iGrad=array_fill_keys(array_keys($items),0.);
            $pN=array_fill_keys(array_keys($people),0);$iN=array_fill_keys(array_keys($items),0);
            foreach($responses as $r){
                $s=$r['s'];$i=$r['i'];$z=max(-20,min(20,$people[$s]-$items[$i]));
                $prob=1/(1+exp(-$z));$err=$r['y']-$prob;
                $pGrad[$s]+=$err;$iGrad[$i]-=$err;$pN[$s]++;$iN[$i]++;
            }
            foreach($people as $sid=>&$theta)$theta=max(-4,min(4,$theta+0.5*($pGrad[$sid]-0.05*$theta)/($pN[$sid]+1)));
            unset($theta);
            foreach($items as $iid=>&$b)$b=max(-4,min(4,$b+0.5*($iGrad[$iid]-0.05*$b)/($iN[$iid]+1)));
            unset($b);
            $mean=array_sum($items)/count($items);
            foreach($items as &$b)$b-=$mean;
            unset($b);
            foreach($people as &$theta)$theta-=$mean;
            unset($theta);
        }
        return ['status'=>'shadow_requires_validation','student_count'=>count($people),
            'item_count'=>count($items),'responses'=>count($responses),
            'difficulties'=>$items,'abilities'=>$people,'model'=>'rasch_1pl_l2'];
    }
    /** 2PL item discrimination + difficulty via regularized batch gradient; SHADOW only. */
    public static function fit2PL(array $rows,int $iterations=90):array {
        $base=self::fit1PL($rows,50);
        if(($base['status']??'')!=='shadow_requires_validation')return $base;
        $count=[];foreach($rows as $r)$count[(int)$r['item_id']]=($count[(int)$r['item_id']]??0)+1;
        foreach($count as $n)if($n<200)return ['status'=>'collecting','reason'=>'insufficient_responses_per_item_for_2pl',
            'minimum_responses_per_item'=>200,'item_counts'=>$count];
        $b=$base['difficulties'];$a=array_fill_keys(array_keys($b),1.);
        $theta=$base['abilities'];$iterations=max(1,min(200,$iterations));
        for($step=0;$step<$iterations;$step++){
            $gradB=array_fill_keys(array_keys($b),0.);$gradA=array_fill_keys(array_keys($a),0.);
            foreach($rows as $r){
                $sid=(int)$r['student_id'];$iid=(int)$r['item_id'];$y=$r['correct']?1:0;
                $z=max(-20,min(20,$a[$iid]*($theta[$sid]-$b[$iid])));
                $err=$y-1/(1+exp(-$z));
                $gradB[$iid]-=$err*$a[$iid];$gradA[$iid]+=$err*($theta[$sid]-$b[$iid]);
            }
            foreach($b as $iid=>&$v){
                $n=$count[$iid];$v=max(-4,min(4,$v+0.20*($gradB[$iid]-0.10*$v)/($n+1)));
                $a[$iid]=max(0.25,min(2.5,$a[$iid]+0.15*($gradA[$iid]-0.25*($a[$iid]-1))/($n+1)));
            }
            unset($v);
        }
        return ['status'=>'shadow_requires_validation','model'=>'2pl_fixed_ability_regularized',
            'difficulties'=>$b,'discriminations'=>$a,'student_count'=>count($theta),
            'response_count'=>count($rows),
            'warning'=>'2pl_unvalidated_research_estimate_no_production_ranking'];
    }

}
