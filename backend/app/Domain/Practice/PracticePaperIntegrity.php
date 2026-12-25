<?php
namespace App\Domain\Practice;

use DomainException;

/** V2 integrity covers the complete frozen item, not merely question content.
 * Historical V1 submissions remain readable but should be migrated/audited separately.
 */
final class PracticePaperIntegrity {
    public const SCHEMA = 2;
    public const FIELDS = [
        'position','assignment_id','revision_id','exam_id','subject_id','concept_id',
        'difficulty','bucket','content_sha256','snapshot_json','option_map',
    ];
    public static function rows(iterable $questions): array {
        $result=[];$position=0;$assignments=[];
        foreach ($questions as $q) {
            $row=[];
            foreach (self::FIELDS as $field) {
                if (is_array($q)) {
                    if (!array_key_exists($field,$q)) throw new DomainException('PRACTICE_PAPER_FIELD_MISSING');
                    $row[$field]=$q[$field];
                } else {
                    $value=$q->{$field};
                    if ($value===null) throw new DomainException('PRACTICE_PAPER_FIELD_MISSING');
                    $row[$field]=$value;
                }
            }
            foreach (['position','assignment_id','revision_id','exam_id','subject_id','concept_id'] as $key)
                $row[$key]=(int)$row[$key];
            $position++;
            if ($row['position']!==$position || min($row['assignment_id'],$row['revision_id'],
                    $row['exam_id'],$row['subject_id'],$row['concept_id'])<1)
                throw new DomainException('PRACTICE_PAPER_POSITION_OR_SCOPE_INVALID');
            if (isset($assignments[$row['assignment_id']]))
                throw new DomainException('PRACTICE_PAPER_DUPLICATE_ASSIGNMENT');
            $assignments[$row['assignment_id']]=true;
            if (!in_array($row['difficulty'],['easy','medium','hard'],true) ||
                !in_array($row['bucket'],['weakness','coverage_revision','coverage_gap','subject','topic',
                    'mistakes','skipped','coverage','revision'],true))
                throw new DomainException('PRACTICE_PAPER_ALLOCATION_INVALID');
            if (!is_string($row['content_sha256']) || !preg_match('/^[a-f0-9]{64}$/D',$row['content_sha256']))
                throw new DomainException('PRACTICE_PAPER_QUESTION_HASH_INVALID');
            if (!is_string($row['snapshot_json']) || !is_array($row['option_map']))
                throw new DomainException('PRACTICE_PAPER_FORMAT_INVALID');
            $snapshot=json_decode($row['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
            if (!is_array($snapshot) || !is_array($snapshot['options']??null))
                throw new DomainException('PRACTICE_PAPER_SNAPSHOT_INVALID');
            $result[]=$row;
        }
        if (!$result) throw new DomainException('PRACTICE_EMPTY_PAPER');
        return $result;
    }
    public static function sha(iterable $questions): string {
        $rows=self::rows($questions);
        return hash('sha256',json_encode(['schema'=>self::SCHEMA,'questions'=>$rows],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    }
    /** Only the exact historic V1 columns, for pre-upgrade active sessions. */
    public static function historicSha(iterable $questions): string {
        $rows=[];
        foreach ($questions as $q) {
            $item=[];
            foreach (['position','assignment_id','revision_id','content_sha256','snapshot_json','option_map'] as $k) {
                $item[$k]=is_array($q)?$q[$k]:$q->{$k};
            }
            foreach (['position','assignment_id','revision_id'] as $k) $item[$k]=(int)$item[$k];
            $rows[]=$item;
        }
        return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
    }
}
