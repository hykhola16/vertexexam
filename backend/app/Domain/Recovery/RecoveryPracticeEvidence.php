<?php
namespace App\Domain\Recovery;
use DomainException;

/** Tracks unique content's FIRST successful practice, not its latest repeat.
 * Reusing an already learned question after failing recovery cannot rearm recovery.
 */
final class RecoveryPracticeEvidence {
    public static function record(array $entry,string $sha,int $timestamp):array {
        if(!preg_match('/^[a-f0-9]{64}$/D',$sha)||$timestamp<1)
            throw new DomainException('RECOVERY_INVALID_PRACTICE_OBSERVATION');
        $entry['hashes']??=[];
        $entry['hashes'][$sha]=min((int)($entry['hashes'][$sha]??$timestamp),$timestamp);
        $entry['last_correct_at']=max((int)($entry['last_correct_at']??0),$timestamp);
        return $entry;
    }
    public static function summarize(?array $entry,?int $after=null):array {
        $hashes=$entry['hashes']??[];
        return ['independent_correct'=>count($hashes),
            'new_correct_since'=>count(array_filter($hashes,
                static fn(int $first):bool=>$after!==null && $first>$after)),
            'last_correct_at'=>$entry['last_correct_at']??null];
    }
}
