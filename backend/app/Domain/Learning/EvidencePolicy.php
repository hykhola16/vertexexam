<?php
namespace App\Domain\Learning;

use DomainException;

/** Source reliability is a configurable heuristic, not a verified psychometric claim. */
final class EvidencePolicy {
    public const SOURCE_MULTIPLIERS = [
        'live'=>1.30,'expert'=>1.20,'full'=>1.00,'subject_mock'=>1.00,
        'topic_mock'=>1.00,'pyq'=>1.00,'subject'=>0.35,'topic'=>0.35,
        'smart_mixed'=>0.30,'weakness'=>0.30,'coverage_gap'=>0.20,
        'recovery'=>0.20,
    ];
    public static function weight(string $source):float {
        if(!array_key_exists($source,self::SOURCE_MULTIPLIERS))throw new DomainException('UNKNOWN_LEARNING_EVIDENCE_SOURCE');
        return self::SOURCE_MULTIPLIERS[$source];
    }
    public static function independent(array $observations):array {
        $seen=[];$out=[];
        // Newest first, so an already seen question never creates independent evidence twice.
        usort($observations,static fn($a,$b)=>[(int)($b['at']??0),(int)($b['event_id']??0)]<=>[(int)($a['at']??0),(int)($a['event_id']??0)]);
        foreach($observations as $o){
            $cid=(int)($o['concept_id']??0);$question=(string)($o['canonical_question_id']??$o['question_sha256']??'');
            $state=(string)($o['classification']??'');
            if($cid<1||$question===''||!in_array($state,['correct','wrong','explicit_skip','visited_blank','not_visited'],true))continue;
            // Only answered items can produce independent mastery evidence.
            if($state==='correct'||$state==='wrong'){
                $key=$cid.'|'.$question;
                if(isset($seen[$key]))continue;
                $seen[$key]=true;
            }
            $out[]=$o;
        }
        return $out;
    }
}
