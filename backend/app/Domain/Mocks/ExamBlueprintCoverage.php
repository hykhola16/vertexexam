<?php
namespace App\Domain\Mocks;
use DomainException;
/** Exact largest-remainder rounding: full mocks respect the published exam syllabus. */
final class ExamBlueprintCoverage {
    /** @param array<int,int> $weights Map of stable subject IDs to basis points (or difficulty percentages). */
    public static function apportion(int $total,array $weights):array {
        if($total<0||$weights===[]||array_sum($weights)<=0)throw new DomainException('INVALID_EXAM_WEIGHTAGE');
        foreach($weights as $weight)if(!is_int($weight)||$weight<0)throw new DomainException('INVALID_EXAM_WEIGHTAGE');
        $sum=array_sum($weights);$target=[];$fractions=[];$allocated=0;
        foreach($weights as $key=>$weight){
            $numerator=$total*$weight;
            $target[$key]=intdiv($numerator,$sum);
            $fractions[$key]=$numerator%$sum;
            $allocated+=$target[$key];
        }
        $keys=array_keys($weights);
        usort($keys,static fn($a,$b)=>($fractions[$b]<=>$fractions[$a]) ?: ((int)$a<=>(int)$b));
        for($i=0;$i<$total-$allocated;$i++)$target[$keys[$i]]++;
        return $target;
    }
    /** Published snapshot is the ONLY source of weights, not mutable current subject records. */
    public static function assertFullMock(array $subjects,array $allocations,int $count):void {
        $weights=[];
        foreach($subjects as $subject)$weights[(int)$subject['id']]=(int)$subject['weight_bps'];
        $expected=self::apportion($count,$weights);
        $actual=[];
        foreach($allocations as $row){
            $sid=(int)$row['exam_subject_id'];
            $actual[$sid]=($actual[$sid]??0)+(int)$row['question_count'];
        }
        foreach($expected as $sid=>$required){
            if(($actual[$sid]??0)!==$required)throw new DomainException('FULL_MOCK_SUBJECT_WEIGHTAGE_MISMATCH');
        }
        foreach($actual as $sid=>$n)if(!array_key_exists($sid,$expected))throw new DomainException('FULL_MOCK_SUBJECT_WEIGHTAGE_MISMATCH');
        // Full exams use each subject's independently published difficulty profile, not global defaults.
        foreach($subjects as $subject){
            $sid=(int)$subject['id'];$total=$expected[$sid];
            if($total===0)continue;
            $policy=$subject['policy']??[];
            $difficultyWeights=['easy'=>(int)($policy['easy_pct']??0),
                'medium'=>(int)($policy['medium_pct']??0),'hard'=>(int)($policy['hard_pct']??0)];
            if(array_sum($difficultyWeights)!==100)throw new DomainException('INVALID_PUBLISHED_DIFFICULTY_PROFILE');
            $expectedDifficulty=self::apportion($total,$difficultyWeights);
            $actualDifficulty=['easy'=>0,'medium'=>0,'hard'=>0];
            foreach($allocations as $row)if((int)$row['exam_subject_id']===$sid)
                $actualDifficulty[$row['difficulty']]+=(int)$row['question_count'];
            foreach($expectedDifficulty as $difficulty=>$quantity){
                if($actualDifficulty[$difficulty]!==$quantity)throw new DomainException('FULL_MOCK_DIFFICULTY_PROFILE_MISMATCH');
            }
        }
    }
}
