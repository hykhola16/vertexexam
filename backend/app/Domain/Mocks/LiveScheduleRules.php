<?php
namespace App\Domain\Mocks;
use DomainException;
use DateTimeImmutable;
final class LiveScheduleRules {
    public static function validate(DateTimeImmutable $start,DateTimeImmutable $join,DateTimeImmutable $end,?DateTimeImmutable $result,int $durationSeconds):void {
        if($start > $join || $join > $end || $start >= $end)throw new DomainException('LIVE_SCHEDULE_WINDOW_INVALID');
        if($start->getTimestamp()+$durationSeconds>$end->getTimestamp())throw new DomainException('LIVE_WINDOW_SHORTER_THAN_ATTEMPT');
        if($join->getTimestamp()+$durationSeconds>$end->getTimestamp())throw new DomainException('LATE_JOIN_CANNOT_FINISH_FULL_DURATION');
        if($result!==null&&$result<$end)throw new DomainException('RESULT_BEFORE_LIVE_END');
    }
}
