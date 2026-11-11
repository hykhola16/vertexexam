<?php
namespace App\Domain\Results;
use Carbon\CarbonImmutable;
final class ResultReleaseRules {
    /** No client clock. The server passes current UTC. A missing policy does not override an explicit hold. */
    public static function allowed(string $kind,bool $live,bool $immediate,bool $finalized,
        ?string $liveEnd,?string $scheduledResultRelease,?string $manualRelease,
        ?string $manualReviewRelease,bool $leaderboardEnabled,?string $manualLeaderboardRelease,
        CarbonImmutable $now):bool {
        if(!$finalized)return false;
        if($live && (!$liveEnd||$now->lt(CarbonImmutable::parse($liveEnd))))return false;
        $base=$live?($scheduledResultRelease??$liveEnd):($immediate?null:'held');
        if($kind==='result'){
            if($manualRelease!==null)$base=$manualRelease;
            return $base!== 'held' && ($base===null||$now->gte(CarbonImmutable::parse($base)));
        }
        if($kind==='review'){
            if(!self::allowed('result',$live,$immediate,$finalized,$liveEnd,$scheduledResultRelease,
                $manualRelease,$manualReviewRelease,$leaderboardEnabled,$manualLeaderboardRelease,$now))return false;
            if($manualReviewRelease===null)return $live?false:$immediate;
            return $now->gte(CarbonImmutable::parse($manualReviewRelease));
        }
        if($kind==='leaderboard'){
            if(!$live||!$leaderboardEnabled||$manualLeaderboardRelease===null)return false;
            return self::allowed('result',$live,$immediate,$finalized,$liveEnd,$scheduledResultRelease,
                $manualRelease,$manualReviewRelease,$leaderboardEnabled,$manualLeaderboardRelease,$now)
                &&$now->gte(CarbonImmutable::parse($manualLeaderboardRelease));
        }
        return false;
    }
}
