<?php
namespace App\Domain\Results;
use App\Domain\QuestionBank\ResponsePolicy;
use DomainException;
/** Pure deterministic evaluator: no SQL, mutable authoring questions, or client-supplied marks. */
final class ResultScorer {
    public const SCHEMA=1;
    /** Exact decimal-to-milli conversion without float-rounding on Haryana 0.945 patterns. */
    public static function milli(mixed $value):int {
        if(!is_int($value)&&!is_float($value)&&!is_string($value))
            throw new DomainException('INVALID_FROZEN_MARKS');
        $literal=(string)$value;
        if(!preg_match('/^-?(?:0|[1-9][0-9]{0,4})(?:\.[0-9]{1,3})?$/D',$literal))
            throw new DomainException('INVALID_FROZEN_MARKS_PRECISION');
        $negative=str_starts_with($literal,'-');
        $parts=explode('.',ltrim($literal,'-'));
        $millis=(int)$parts[0]*1000+(int)str_pad($parts[1]??'',3,'0',STR_PAD_RIGHT);
        if($millis>10000000)throw new DomainException('INVALID_FROZEN_MARKS');
        return $negative?-$millis:$millis;
    }
    public static function format(int $milli):string {return number_format($milli/1000,3,'.','');}
    public static function evaluate(array $pattern,array $questions,array $snapshot,array $overrides=[]):array {
        foreach(['correct_marks','wrong_marks','blank_marks','explicit_skip_marks','fifth_option_mode','answer_choice_count'] as $field)
            if(!array_key_exists($field,$pattern))throw new DomainException('INCOMPLETE_FROZEN_MARKING');
        $answerCount=(int)$pattern['answer_choice_count'];
        ResponsePolicy::validate((string)$pattern['fifth_option_mode'],$answerCount);
        $marking=[];
        foreach(['correct','wrong','blank','explicit_skip'] as $type)$marking[$type]=self::milli($pattern[$type.'_marks']);
        if($marking['correct']<=0)throw new DomainException('INVALID_FROZEN_CORRECT_MARKS');
        $paper=[];
        foreach($questions as $q){
            $pos=(int)($q['position']??0);
            if($pos<1||isset($paper[$pos]))throw new DomainException('DUPLICATE_PAPER_POSITION');
            $paper[$pos]=$q;
        }
        if(!$paper||count($paper)>1000)throw new DomainException('INVALID_RESULT_PAPER_SIZE');
        $byPosition=[];
        foreach($snapshot as $row){
            $pos=(int)($row['position']??0);
            if(!$pos||isset($byPosition[$pos]))throw new DomainException('DUPLICATE_SUBMITTED_POSITION');
            $byPosition[$pos]=$row;
        }
        if(count($paper)!==count($byPosition)||array_diff_key($paper,$byPosition)||array_diff_key($byPosition,$paper))
            throw new DomainException('SUBMISSION_PAPER_POSITION_MISMATCH');
        foreach($overrides as $pos=>$correct){
            if(!ctype_digit((string)$pos)||!isset($paper[(int)$pos]))throw new DomainException('INVALID_CORRECTION_POSITION');
            if(!in_array($correct,['A','B','C','D','E'],true))throw new DomainException('INVALID_CORRECTION_ANSWER');
        }
        ksort($paper,SORT_NUMERIC);
        if(array_keys($paper)!==range(1,count($paper)))throw new DomainException('NON_SEQUENTIAL_PAPER_POSITIONS');
        $counts=array_fill_keys(['correct','wrong','explicit_skip','visited_blank','not_visited'],0);
        $items=[];$total=0;$markedTotal=0;
        foreach($paper as $pos=>$q){
            $r=$byPosition[$pos];$content=$q['question_snapshot']??[];
            if(!is_array($content)||!is_array($content['options']??null)||!is_array($q['option_map']??null))
                throw new DomainException('INVALID_FROZEN_QUESTION_SNAPSHOT');
            $labels=array_column($content['options'],'label');sort($labels);
            $expected=array_slice(['A','B','C','D','E'],0,$answerCount);
            if($labels!==$expected)throw new DomainException('FROZEN_QUESTION_OPTIONS_INVALID');
            $map=$q['option_map'];$displayLabels=($pattern['fifth_option_mode']==='decline')?array_merge($expected,['E']):$expected;
            if(array_keys($map)!==$displayLabels && (function()use($map,$displayLabels){$a=array_keys($map);sort($a);$b=$displayLabels;sort($b);return $a!==$b;})())
                throw new DomainException('OPTION_DISPLAY_MAP_INVALID');
            if($pattern['fifth_option_mode']==='decline' && ($map['E']??null)!=='E')
                throw new DomainException('SKIP_OPTION_MAP_INVALID');
            $canonicalValues=array_values(array_filter($map,fn($v)=>$v!=='E'||$pattern['fifth_option_mode']!=='decline'));
            sort($canonicalValues);$expectedAnswers=$expected;sort($expectedAnswers);
            if($canonicalValues!==$expectedAnswers)throw new DomainException('SHUFFLED_OPTIONS_NOT_PERMUTATION');
            $key=$overrides[$pos]??$content['correct_label']??null;
            if(!in_array($key,$expected,true))throw new DomainException('INVALID_FROZEN_ANSWER_KEY');
            $state=$r['response_state']??null;$selected=$r['selected_label']??null;$canonical=$r['canonical_label']??null;
            if(!in_array($state,['answered','explicit_skip','blank','not_visited'],true))throw new DomainException('BAD_SUBMISSION_STATE');
            if(in_array($state,['answered','explicit_skip'],true)){
                if(!in_array($selected,$displayLabels,true)||($map[$selected]??null)!==$canonical)
                    throw new DomainException('SUBMISSION_OPTION_MAP_MISMATCH');
                if($state==='explicit_skip' && ($pattern['fifth_option_mode']!=='decline'||$selected!=='E'||$canonical!=='E'))
                    throw new DomainException('INVALID_SUBMITTED_SKIP');
                if($state==='answered' && $pattern['fifth_option_mode']==='decline' && $canonical==='E')
                    throw new DomainException('SKIP_TREATED_AS_ANSWER');
            }elseif($selected!==null||$canonical!==null)throw new DomainException('ANSWER_ON_BLANK');
            $classified=ResponsePolicy::classify($canonical,(string)$key,(string)$pattern['fifth_option_mode'],$answerCount);
            if(($state==='answered'&&!in_array($classified,['correct','wrong'],true))||
                ($state==='explicit_skip'&&$classified!=='explicit_skip')||
                (in_array($state,['blank','not_visited'],true)&&$classified!=='blank'))
                throw new DomainException('RESPONSE_CLASSIFICATION_MISMATCH');
            $bucket=$state==='not_visited'?'not_visited':($state==='blank'?'visited_blank':$classified);
            $counts[$bucket]++;
            $points=$marking[$classified];$total+=$points;
            $markedTotal+=(int)(bool)($r['marked_for_review']??false);
            $items[]=[
                'position'=>$pos,'exam_subject_id'=>(int)$q['exam_subject_id'],
                'exam_micro_concept_id'=>isset($q['exam_micro_concept_id'])?(int)$q['exam_micro_concept_id']:null,
                'effective_difficulty'=>(string)$q['effective_difficulty'],
                'response_state'=>$state,'classification'=>$bucket,
                'selected_label'=>$selected,'canonical_label'=>$canonical,'correct_label'=>$key,
                'marked_for_review'=>(bool)($r['marked_for_review']??false),
                'score_milli'=>$points,'question_sha256'=>(string)$q['content_sha256'],
                'active_time_seconds'=>null,'time_confidence'=>'unavailable',
            ];
        }
        $attempted=$counts['correct']+$counts['wrong'];
        $accuracy=$attempted>0?(int)round($counts['correct']*10000/$attempted):0;
        $summary=['total_score_milli'=>$total,'maximum_score_milli'=>count($paper)*$marking['correct'],
            'question_count'=>count($paper),'correct_count'=>$counts['correct'],'wrong_count'=>$counts['wrong'],
            'explicit_skip_count'=>$counts['explicit_skip'],'visited_blank_count'=>$counts['visited_blank'],
            'not_visited_count'=>$counts['not_visited'],'attempted_count'=>$attempted,'accuracy_bps'=>$accuracy,
            'marked_count'=>$markedTotal];
        $fingerprint=hash('sha256',json_encode(['schema'=>self::SCHEMA,'summary'=>$summary,
            'items'=>$items],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        return ['summary'=>$summary,'items'=>$items,'sha256'=>$fingerprint];
    }
}
