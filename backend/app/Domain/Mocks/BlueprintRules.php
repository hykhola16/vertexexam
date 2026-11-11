<?php
namespace App\Domain\Mocks;
use DomainException;
/** Pure rules: no question pool may silently supply questions from another exam. */
final class BlueprintRules {
    public const TYPES=['full','subject','topic','expert','pyq','live'];
    public const DIFFICULTIES=['easy','medium','hard'];
    public static function validate(array $blueprint,array $allocations,array $manual=[]):void {
        $count=(int)($blueprint['question_count']??0);
        $duration=(int)($blueprint['duration_seconds']??0);
        if($count<1||$count>500)throw new DomainException('MOCK_QUESTION_COUNT_OUT_OF_RANGE');
        if($duration<60||$duration>86400)throw new DomainException('MOCK_DURATION_OUT_OF_RANGE');
        if(!in_array($blueprint['selection_mode']??null,['auto','manual','hybrid'],true))throw new DomainException('INVALID_SELECTION_MODE');
        if(!in_array($blueprint['question_order_mode']??null,['fixed','shuffle'],true))throw new DomainException('INVALID_ORDER_MODE');
        $total=0;$keys=[];
        foreach($allocations as $allocation){
            $n=(int)($allocation['question_count']??0);
            if($n<1||$n>$count)throw new DomainException('INVALID_BLUEPRINT_ALLOCATION');
            if(!in_array($allocation['difficulty']??'',self::DIFFICULTIES,true))throw new DomainException('INVALID_BLUEPRINT_DIFFICULTY');
            $subject=(int)($allocation['exam_subject_id']??0);$concept=(int)($allocation['exam_micro_concept_id']??0);
            if($subject<1||$concept<0)throw new DomainException('INVALID_BLUEPRINT_NODE');
            $key=$subject.'|'.$concept.'|'.$allocation['difficulty'];
            if(isset($keys[$key]))throw new DomainException('DUPLICATE_BLUEPRINT_ALLOCATION');
            $keys[$key]=true;$total+=$n;
        }
        foreach($allocations as $i=>$left){ foreach($allocations as $j=>$right){
            if($i >= $j)continue;
            if((int)$left['exam_subject_id']===(int)$right['exam_subject_id'] && $left['difficulty']===$right['difficulty'] &&
                (($left['exam_micro_concept_id']??null)===null||($right['exam_micro_concept_id']??null)===null))
                throw new DomainException('OVERLAPPING_BLUEPRINT_ALLOCATION');
        }}
        if($total!==$count)throw new DomainException('BLUEPRINT_TOTAL_MISMATCH');
        if(count($manual)>$count||count($manual)!==count(array_unique(array_map('intval',$manual))))throw new DomainException('DUPLICATE_OR_EXCESS_MANUAL_QUESTIONS');
        $mode=$blueprint['selection_mode'];
        if(($mode==='manual'&&count($manual)!==$count)||($mode==='auto'&&count($manual)>0)||($mode==='hybrid'&&count($manual)<1))
            throw new DomainException('MANUAL_COUNT_SELECTION_MODE_MISMATCH');
    }
    /** Slots reserved by manually selected questions must be exact-match to quota rows. */
    public static function matchAllocation(array $assignment,array $allocations):?int {
        foreach($allocations as $i=>$a){
            if((int)$assignment['exam_subject_id']!==(int)$a['exam_subject_id'])continue;
            if(($a['exam_micro_concept_id']??null)!==null&&(int)$assignment['exam_micro_concept_id']!==(int)$a['exam_micro_concept_id'])continue;
            if($assignment['effective_difficulty']!==$a['difficulty'])continue;
            return (int)$i;
        }
        return null;
    }
}
