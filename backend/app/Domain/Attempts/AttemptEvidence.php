<?php
namespace App\Domain\Attempts;

use DomainException;

/** Pure evidence builder; Part 08 consumes a final immutable snapshot, never mutable live answers. */
final class AttemptEvidence {
    public const SCHEMA_VERSION = 2;

    /** @param array<array{position:int,canonical_label?:?string,selected_label?:?string,response_state?:?string,marked_for_review?:bool,visited?:bool}> $entries */
    public static function build(array $entries): array {
        $counts=['answered'=>0,'explicit_skip'=>0,'blank'=>0,'not_visited'=>0,'marked'=>0];
        $snapshot=[];$positions=[];
        foreach ($entries as $entry) {
            $position=(int)($entry['position']??0);
            if ($position<1 || isset($positions[$position])) throw new DomainException('INVALID_EVIDENCE_POSITION');
            $positions[$position]=true;
            $state=(string)($entry['response_state']??'not_visited');
            if (!in_array($state,['answered','explicit_skip','blank','not_visited'],true))
                throw new DomainException('INVALID_FINAL_RESPONSE_STATE');
            $visited=(bool)($entry['visited']??false);
            if (($state==='not_visited' && $visited) || ($state!=='not_visited' && !$visited))
                throw new DomainException('INVALID_VISIT_EVIDENCE');
            $canonical=$entry['canonical_label']??null;
            $display=$entry['selected_label']??null;
            if (in_array($state,['answered','explicit_skip'],true)) {
                if (!in_array($canonical,['A','B','C','D','E'],true) || !in_array($display,['A','B','C','D','E'],true))
                    throw new DomainException('MISSING_SUBMITTED_ANSWER');
                if ($state==='explicit_skip' && ($canonical!=='E'||$display!=='E'))
                    throw new DomainException('INVALID_EXPLICIT_SKIP_EVIDENCE');
            } elseif ($canonical!==null||$display!==null) {
                throw new DomainException('ANSWER_PRESENT_ON_BLANK');
            }
            $counts[$state==='not_visited'?'blank':$state]++;
            if ($state==='not_visited') $counts['not_visited']++;
            $marked=(bool)($entry['marked_for_review']??false);
            if ($marked) $counts['marked']++;
            $snapshot[]=['position'=>$position,'response_state'=>$state,
                'selected_label'=>$display,'canonical_label'=>$canonical,
                'marked_for_review'=>$marked,'visited'=>$visited];
        }
        usort($snapshot,fn($a,$b)=>$a['position']<=>$b['position']);
        $json=json_encode(['schema_version'=>self::SCHEMA_VERSION,'responses'=>$snapshot],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        return ['schema_version'=>self::SCHEMA_VERSION,'snapshot'=>$snapshot,'counts'=>$counts,'sha256'=>hash('sha256',$json)];
    }

    public static function verify(array $snapshot,int $schemaVersion,string $expectedHash):void {
        if ($schemaVersion!==self::SCHEMA_VERSION) throw new DomainException('UNSUPPORTED_SUBMISSION_EVIDENCE_VERSION');
        $actual=self::build($snapshot);
        if (!hash_equals($expectedHash,$actual['sha256'])) throw new DomainException('SUBMISSION_EVIDENCE_TAMPERED');
    }
}
