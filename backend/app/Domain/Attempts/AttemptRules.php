<?php
namespace App\Domain\Attempts;
use DateTimeImmutable;
use DomainException;

/** Pure, portable policies; server time is always authoritative. */
final class AttemptRules {
    public const LIVE_START_ADMISSION_GRACE_SECONDS = 30;

    public static function liveJoinDeadline(DateTimeImmutable $start,DateTimeImmutable $joinCloses,bool $allowLate):DateTimeImmutable {
        return $allowLate ? $joinCloses : $start->modify('+'.self::LIVE_START_ADMISSION_GRACE_SECONDS.' seconds');
    }
    public static function deadline(DateTimeImmutable $start,int $seconds,?DateTimeImmutable $liveEnds=null):DateTimeImmutable {
        if($seconds<1)throw new DomainException('INVALID_TEST_DURATION');
        $end=$start->modify('+'.$seconds.' seconds');
        return $liveEnds && $liveEnds<$end?$liveEnds:$end;
    }
    public static function canWrite(string $status,DateTimeImmutable $deadline,DateTimeImmutable $now):void {
        if($status!=='active')throw new DomainException('ATTEMPT_ALREADY_FINALIZED');
        if($now >= $deadline)throw new DomainException('ATTEMPT_DEADLINE_EXPIRED');
    }
    public static function validateSelection(?string $label,array $pattern):string {
        $mode=(string)($pattern['fifth_option_mode']??'');
        $count=(int)($pattern['answer_choice_count']??0);
        \App\Domain\QuestionBank\ResponsePolicy::validate($mode,$count);
        if($label===null)return 'blank';
        if(!preg_match('/^[A-E]$/',$label))throw new DomainException('INVALID_RESPONSE_OPTION');
        if($mode==='decline'&&$label==='E')return 'explicit_skip';
        if(ord($label)-ord('A') >= $count)throw new DomainException('INVALID_RESPONSE_OPTION');
        return 'answered';
    }
    public static function mustAdvance(int $incoming,int $stored):void {
        if($incoming<1 || $incoming<=$stored)throw new DomainException('STALE_RESPONSE_SEQUENCE');
    }
}
