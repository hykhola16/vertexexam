<?php
namespace App\Domain\Recovery;

use App\Domain\Practice\PracticePolicy;
use DomainException;

/** Pure audit of immutable response evidence against the exact frozen question/marking contract.
 * No post-submission mutable response rows are trusted for result or answer review.
 */
final class RecoverySubmissionIntegrity {
    public static function assertConsistent(array $paper,array $answers,array $result,array $rules,
        int $sessionId,int $examId,int $conceptId,string $mode,string $phase,
        string $fifthOptionMode,int $answerChoiceCount):void {
        if(count($paper)<1 || count($paper)!==count($answers) ||
            (int)($result['session_id']??0)!==$sessionId ||
            (int)($result['exam_id']??0)!==$examId ||
            (int)($result['concept_id']??0)!==$conceptId ||
            ($result['mode']??null)!==$mode ||($result['phase']??null)!==$phase ||
            !in_array($mode,['recovery','revision'],true))
            throw new DomainException('RECOVERY_SUBMISSION_SCOPE_MISMATCH');
        $counts=['correct'=>0,'wrong'=>0,'explicit_skip'=>0,'visited_blank'=>0,'not_visited'=>0];
        foreach($paper as $index=>$raw){
            $q=is_array($raw)?$raw:(array)$raw;
            $a=$answers[$index]??null;
            if(!is_array($a) ||
                (int)($a['position']??0)!==$index+1 ||
                (int)($q['position']??0)!==$index+1 ||
                (int)($a['question_id']??0)!==(int)($q['canonical_question_id']??0) ||
                !hash_equals((string)($q['content_sha256']??''),(string)($a['content_sha256']??'')))
                throw new DomainException('RECOVERY_SUBMISSION_QUESTION_MISMATCH');
            $map=is_array($q['option_map']??null)?$q['option_map']:
                json_decode((string)($q['option_map']??''),true,512,JSON_THROW_ON_ERROR);
            $snap=json_decode((string)($q['snapshot_json']??''),true,512,JSON_THROW_ON_ERROR);
            if(!is_array($snap)||!is_array($map)||!isset($snap['correct_label']) ||
                !is_string($snap['correct_label']))
                throw new DomainException('RECOVERY_SUBMISSION_QUESTION_MISMATCH');
            $state=(string)($a['response_state']??'');
            $chosen=$a['selected_label']??null;
            $canonical=$a['canonical_label']??null;
            if($state==='not_visited'){
                if($chosen!==null||$canonical!==null||(int)($a['response_revision']??-1)!==0)
                    throw new DomainException('RECOVERY_SUBMISSION_RESPONSE_MISMATCH');
            }else{
                $decoded=PracticePolicy::answer($chosen,$map,$fifthOptionMode,$answerChoiceCount);
                if($decoded['state']!==$state || $decoded['selected']!==$chosen ||
                    $decoded['canonical']!==$canonical)
                    throw new DomainException('RECOVERY_SUBMISSION_RESPONSE_MISMATCH');
            }
            $classification=PracticePolicy::classification($canonical,$state,$snap['correct_label']);
            if($classification!==($a['classification']??null))
                throw new DomainException('RECOVERY_SUBMISSION_CLASSIFICATION_MISMATCH');
            $counts[$classification]++;
        }
        $threshold=$mode==='recovery'?(int)$rules['verification_pass_bps']:
            (int)$rules['revision_pass_bps'];
        $grade=RecoveryRules::grade($counts['correct'],$counts['wrong'],
            $counts['explicit_skip'],$counts['visited_blank'],$counts['not_visited'],count($paper),$threshold);
        foreach($grade as $key=>$value){
            if(!array_key_exists($key,$result['score']??[]) ||$result['score'][$key]!==$value)
                throw new DomainException('RECOVERY_SUBMISSION_SCORE_MISMATCH');
        }
    }
}
