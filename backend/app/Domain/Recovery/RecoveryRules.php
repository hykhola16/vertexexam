<?php
namespace App\Domain\Recovery;
use DomainException;
/** Pure deterministic contracts; runtime rules are immutable/versioned once published. */
final class RecoveryRules {
    public const DEFAULTS=[
        'verification_questions'=>6,'verification_pass_bps'=>8000,
        'minimum_practice_correct'=>3,'minimum_delay_hours'=>24,
        'revision_questions'=>5,'revision_pass_bps'=>7000,
        'revision_days'=>[1,3,7,15], 'session_minutes'=>30,
        'max_eligible_pool_scan'=>3000,
    ];
    public static function validate(array $r):array {
        if(array_keys(array_diff_key(self::DEFAULTS,$r)) || array_keys(array_diff_key($r,self::DEFAULTS)))
            throw new DomainException('RECOVERY_RULE_KEYS_INVALID');
        foreach(['verification_questions','verification_pass_bps','minimum_practice_correct',
            'minimum_delay_hours','revision_questions','revision_pass_bps','session_minutes',
            'max_eligible_pool_scan'] as $k){
            if(!is_int($r[$k]))throw new DomainException('RECOVERY_RULE_TYPE_INVALID');
        }
        if($r['verification_questions']<6||$r['verification_questions']>30||
            $r['verification_pass_bps']<5000||$r['verification_pass_bps']>10000||
            $r['minimum_practice_correct']<1||$r['minimum_practice_correct']>20||
            $r['minimum_delay_hours']<1||$r['minimum_delay_hours']>168||
            $r['revision_questions']<3||$r['revision_questions']>30||
            $r['revision_pass_bps']<5000||$r['revision_pass_bps']>10000||
            $r['session_minutes']<5||$r['session_minutes']>120||
            $r['max_eligible_pool_scan']<100||$r['max_eligible_pool_scan']>6000||
            $r['revision_days']!==[1,3,7,15])
            throw new DomainException('RECOVERY_RULE_VALUE_INVALID');
        return $r;
    }
    public static function sha(array $r):string {
        self::validate($r); ksort($r);
        return hash('sha256',json_encode($r,JSON_THROW_ON_ERROR));
    }
    public static function profileEligible(array $p):bool {
        return ($p['evidence_status']??'')==='sufficient' &&
            in_array(($p['severity']??''),['moderate','high','critical'],true);
    }
    public static function grade(int $correct,int $wrong,int $skip,int $blank,int $notVisited,
        int $total,int $passBps):array {
        if(min($correct,$wrong,$skip,$blank,$notVisited)<0 ||
            $correct+$wrong+$skip+$blank+$notVisited!==$total || $total<1)
            throw new DomainException('RECOVERY_INVALID_SCORING_COUNTS');
        $answered=$correct+$wrong;
        $accuracy=$answered?intdiv($correct*10000,$answered):null;
        // A learner cannot pass by strategically skipping the hard questions.
        $scoreBps=intdiv($correct*10000,$total);
        return ['correct'=>$correct,'wrong'=>$wrong,'explicit_skip'=>$skip,
            'visited_blank'=>$blank,'not_visited'=>$notVisited,'total'=>$total,
            'answered_accuracy_bps'=>$accuracy,'score_bps'=>$scoreBps,'passed'=>$scoreBps>=$passBps];
    }
    public static function nextStatus(string $mode,string $previous,bool $passed,bool $delayed=false):string {
        if($mode==='recovery' && $previous==='ready')return $passed?'provisional':'needs_practice';
        if($mode==='recovery' && $previous==='provisional' && $delayed)
            return $passed?'verified':'needs_practice';
        if($mode==='revision' && $previous==='provisional')return $passed?'provisional':'needs_practice';
        throw new DomainException('RECOVERY_ILLEGAL_STATE_TRANSITION');
    }
    /** Stable per exam + micro-concept reserve, identical to Part 10's holdout policy. */
    public static function holdout(string $sha,int $exam,int $concept,int $bps):bool {
        return \App\Domain\Practice\PracticePolicy::holdout($sha,$exam,$concept,$bps);
    }
    public static function paperHash(iterable $rows):string {
        $out=[];$n=0;$seen=[];
        foreach($rows as $raw){
            $q=is_array($raw)?$raw:array_intersect_key($raw->getAttributes(),array_flip([
                'position','exam_id','assignment_id','revision_id','canonical_question_id',
                'subject_id','concept_id','difficulty','content_sha256','snapshot_json','option_map']));
            foreach(['position','exam_id','assignment_id','revision_id','canonical_question_id',
                'subject_id','concept_id','difficulty','content_sha256','snapshot_json','option_map'] as $field)
                if(!array_key_exists($field,$q))throw new DomainException('RECOVERY_PAPER_FIELD_MISSING');
            foreach(['position','exam_id','assignment_id','revision_id','canonical_question_id','subject_id','concept_id'] as $field)
                $q[$field]=(int)$q[$field];
            if(++$n!==$q['position']||min($q['exam_id'],$q['assignment_id'],$q['revision_id'],
                $q['canonical_question_id'],$q['subject_id'],$q['concept_id'])<1 ||
                isset($seen[$q['canonical_question_id']]))throw new DomainException('RECOVERY_PAPER_SCOPE_OR_DUPLICATE');
            $seen[$q['canonical_question_id']]=true;
            if(!preg_match('/^[a-f0-9]{64}$/D',(string)$q['content_sha256']) ||
                !in_array($q['difficulty'],['easy','medium','hard'],true))
                throw new DomainException('RECOVERY_PAPER_METADATA_INVALID');
            if(is_string($q['option_map']))$q['option_map']=json_decode($q['option_map'],true,512,JSON_THROW_ON_ERROR);
            if(!is_array($q['option_map']) || !is_array(json_decode($q['snapshot_json'],true,512,JSON_THROW_ON_ERROR)))
                throw new DomainException('RECOVERY_PAPER_PAYLOAD_INVALID');
            $out[]=$q;
        }
        if(!$out)throw new DomainException('RECOVERY_EMPTY_PAPER');
        return hash('sha256',json_encode(['schema'=>1,'questions'=>$out],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    }
}
