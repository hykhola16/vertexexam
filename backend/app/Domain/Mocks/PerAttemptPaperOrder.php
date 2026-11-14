<?php
namespace App\Domain\Mocks;
use DomainException;

/** One persisted ordering per attempt; never reorder the immutable published version. */
final class PerAttemptPaperOrder {
    public static function arrange(array $frozenOrdered,string $mode):array {
        if(!in_array($mode,['fixed','shuffle'],true))throw new DomainException('INVALID_ORDER_MODE');
        $ordered=array_values($frozenOrdered);
        if($mode==='fixed')return $ordered;
        // Fisher-Yates with cryptographic uniform RNG; do not use student-controlled seeds.
        for($i=count($ordered)-1;$i>0;$i--){
            $j=random_int(0,$i);
            [$ordered[$i],$ordered[$j]]=[$ordered[$j],$ordered[$i]];
        }
        return $ordered;
    }
}
