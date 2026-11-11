<?php
namespace App\Domain\Weakness;

use DomainException;

/**
 * Stable UTC-day analysis anchor. No wall-clock drift inside an immutable daily run.
 * A fresh source fingerprint is generated on the next UTC date.
 */
final class AnalysisClock {
    public static function endOfUtcDay(int $now):int {
        if($now<1)throw new DomainException('INVALID_ANALYSIS_CLOCK');
        $day=gmdate('Y-m-d',$now);
        $end=strtotime($day.' 23:59:59 UTC');
        if($end===false||$end<$now)throw new DomainException('INVALID_ANALYSIS_CLOCK');
        return $end;
    }
}
