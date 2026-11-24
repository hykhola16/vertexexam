<?php
namespace App\Domain\Practice;

use DomainException;

/** Only mixed mode may blend weakness and coverage; modes are independent contracts. */
final class PracticePolicy {
    public const MODES=['weakness','coverage_gap','subject','topic','smart_mixed'];
    public const DEFAULTS=[
        'default_questions'=>20,'max_questions'=>50,'mixed_weakness_bps'=>6500,
        'repeat_cooldown_days'=>30,'recovery_holdout_bps'=>2000,
        'max_questions_per_concept'=>8,'session_duration_minutes'=>45,
        'feedback_mode'=>'after_submit',
    ];
    public static function validateRules(array $values):array {
        if(array_keys(array_diff_key(self::DEFAULTS,$values)) || array_keys(array_diff_key($values,self::DEFAULTS)))
            throw new DomainException('PRACTICE_RULE_KEYS_INVALID');
        foreach(['default_questions','max_questions','mixed_weakness_bps','repeat_cooldown_days',
            'recovery_holdout_bps','max_questions_per_concept','session_duration_minutes'] as $key)
            if(!is_int($values[$key]))throw new DomainException('PRACTICE_RULE_TYPE_INVALID');
        if($values['default_questions']<1 || $values['max_questions']<1 || $values['max_questions']>50 ||
            $values['default_questions']>$values['max_questions'] || $values['mixed_weakness_bps']<1 ||
            $values['mixed_weakness_bps']>9999 || $values['recovery_holdout_bps']<0 ||
            $values['recovery_holdout_bps']>5000 || $values['repeat_cooldown_days']<0 ||
            $values['repeat_cooldown_days']>365 || $values['max_questions_per_concept']<1 ||
            $values['max_questions_per_concept']>50 || $values['session_duration_minutes']<5 ||
            $values['session_duration_minutes']>180 || $values['feedback_mode']!=='after_submit')
            throw new DomainException('PRACTICE_RULE_VALUE_INVALID');
        return $values;
    }
    public static function validateRequest(string $mode,int $count,?int $subject,?int $topic,
        ?int $concept,string $difficulty,int $max):void {
        if(!in_array($mode,self::MODES,true))throw new DomainException('INVALID_PRACTICE_MODE');
        if($count<1 || $count>$max)throw new DomainException('INVALID_PRACTICE_COUNT');
        if(!in_array($difficulty,['adaptive','easy','medium','hard'],true))throw new DomainException('INVALID_PRACTICE_DIFFICULTY');
        if(($mode==='subject'||$mode==='topic') && !$subject)throw new DomainException('SUBJECT_REQUIRED');
        if($mode==='topic' && !$topic && !$concept)throw new DomainException('TOPIC_REQUIRED');
        // Adaptive modes may be narrowed to one server-verified concept from
        // the Weakness/Assessment screen. Subject/topic filters remain invalid
        // here because their taxonomy semantics belong to the explicit modes.
        if(($mode==='weakness'||$mode==='coverage_gap'||$mode==='smart_mixed') && ($subject||$topic))
            throw new DomainException('MODE_DOES_NOT_ACCEPT_SUBJECT_FILTER');
        if($mode==='subject' && ($topic||$concept))throw new DomainException('SUBJECT_MODE_UNEXPECTED_FILTER');
    }
    public static function budgets(int $count,int $weaknessBps):array {
        $weak=(int)round($count*$weaknessBps/10000);
        return ['weakness'=>$weak,'coverage_revision'=>$count-$weak];
    }
    public static function eligibleProfile(array $profile,string $bucket):bool {
        $status=(string)($profile['evidence_status']??'insufficient');
        if($bucket==='weakness')return $status==='sufficient' &&
            in_array(($profile['severity']??'unknown'),['critical','high','moderate'],true);
        if($bucket==='coverage_gap')return $status!=='sufficient';
        if($bucket==='coverage_revision')return $status!=='sufficient'||($profile['severity']??'')==='strong';
        throw new DomainException('INVALID_PRACTICE_BUCKET');
    }
    /** Heuristic, frozen-syllabus-scoped adaptive difficulty ladder (not a psychometric model). */
    public static function difficultyTarget(string $severity,int $ordinal,array $subject=[]):string {
        if($ordinal<0)throw new DomainException('INVALID_ADAPTIVE_ORDINAL');
        $ladders=[
            'critical'=>['easy','easy','medium','easy','easy','medium','easy','hard','medium','easy'],
            'high'=>['easy','medium','easy','medium','easy','medium','hard','medium','easy','medium'],
            'moderate'=>['medium','easy','medium','hard','medium','medium','easy','medium','hard','medium'],
            'strong'=>['medium','hard','medium','hard','easy','hard','medium','hard','medium','easy'],
        ];
        if(isset($ladders[$severity]))return $ladders[$severity][$ordinal%10];
        // Unknown/insufficient evidence: use only the subject's published difficulty mix.
        $easy=(int)($subject['easy_pct']??35);$medium=(int)($subject['medium_pct']??45);
        $hard=(int)($subject['hard_pct']??20);
        if($easy<0||$medium<0||$hard<0||($easy+$medium+$hard)!==100){
            $easy=35;$medium=45;
        }
        $point=($ordinal*37+13)%100;
        return $point<$easy?'easy':($point<$easy+$medium?'medium':'hard');
    }
    public static function holdout(string $contentSha,int $examId,int $conceptId,int $bps):bool {
        if(!preg_match('/^[a-f0-9]{64}$/D',$contentSha))throw new DomainException('INVALID_PRACTICE_QUESTION_HASH');
        // Same question is reserved consistently per exam + concept; never expose it in practice.
        $key=hash('sha256',"recovery|$examId|$conceptId|$contentSha");
        return (hexdec(substr($key,0,7))%10000)<$bps;
    }
    public static function answer(?string $label,array $mapping,string $mode,int $choices):array {
        \App\Domain\QuestionBank\ResponsePolicy::validate($mode,$choices);
        if($label===null||$label==='')return ['selected'=>null,'canonical'=>null,'state'=>'blank'];
        $label=strtoupper(trim($label));
        $allowed=\App\Domain\QuestionBank\ResponsePolicy::displayLabels($mode,$choices);
        if(!in_array($label,$allowed,true))throw new DomainException('INVALID_PRACTICE_RESPONSE');
        if($mode==='decline'&&$label==='E')return ['selected'=>'E','canonical'=>null,'state'=>'explicit_skip'];
        $canonical=$mapping[$label]??null;
        if(!in_array($canonical,array_slice(['A','B','C','D','E'],0,$choices),true))
            throw new DomainException('INVALID_PRACTICE_OPTION_MAP');
        return ['selected'=>$label,'canonical'=>$canonical,'state'=>'answered'];
    }
    public static function classification(?string $canonical,string $state,string $correct):string {
        if($state==='explicit_skip')return 'explicit_skip';
        if($state==='not_visited')return 'not_visited';
        if($state==='blank')return 'visited_blank';
        if($state!=='answered'||$canonical===null)throw new DomainException('INVALID_PRACTICE_FINAL_STATE');
        return $canonical===$correct?'correct':'wrong';
    }
}
