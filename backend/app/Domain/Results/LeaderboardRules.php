<?php
namespace App\Domain\Results;
/** Publish a deterministic leaderboard. One best result per student; equal scores share competition rank. */
final class LeaderboardRules {
    public static function rank(array $rows):array {
        $best=[];
        foreach($rows as $row){
            $user=(int)$row['user_id'];$score=(int)$row['score_milli'];$elapsed=(int)$row['elapsed_seconds'];
            $id=(int)$row['revision_id'];
            if(!isset($best[$user])||$score>$best[$user]['score_milli']||
                ($score===$best[$user]['score_milli']&&($elapsed<$best[$user]['elapsed_seconds']||
                ($elapsed===$best[$user]['elapsed_seconds']&&$id<$best[$user]['revision_id']))))$best[$user]=$row;
        }
        $sorted=array_values($best);
        usort($sorted,fn($a,$b)=>(int)$b['score_milli']<=>(int)$a['score_milli'] ?:
            ((int)$a['elapsed_seconds']<=>(int)$b['elapsed_seconds'] ?:
            ((int)$a['user_id']<=>(int)$b['user_id'])));
        $prior=null;$rank=0;
        $groupStart=0;$n=count($sorted);
        foreach($sorted as $i=>&$row){
            if($prior===null||(int)$row['score_milli']!==$prior){$rank=$i+1;$groupStart=$i;}
            $row['rank']=$rank;$row['display_order']=$i+1;$prior=(int)$row['score_milli'];
            // ECDF: percentage of valid participants whose score is <= this score, including ties.
            $row['percentile_bps']=$n?(int)round(($n-$groupStart)*10000/$n):0;
        }unset($row);
        return $sorted;
    }
}
