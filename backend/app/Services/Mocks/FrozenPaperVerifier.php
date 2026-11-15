<?php
namespace App\Services\Mocks;
use App\Domain\Mocks\FrozenPaperHash;
use App\Models\MockTestVersion;
use DomainException;
/** Run on admin paper reads and at Part 07 attempt start, never against mutable question bank rows. */
final class FrozenPaperVerifier {
    public function verify(MockTestVersion $version):array {
        $questions=$version->questions()->get();
        if($questions->count()!==(int)$version->question_count)throw new DomainException('FROZEN_PAPER_QUESTION_COUNT_MISMATCH');
        $paper=$questions->map(fn($q)=>[
            'position'=>(int)$q->position,'assignment_id'=>(int)$q->assignment_id,
            'revision_id'=>(int)$q->revision_id,'exam_subject_id'=>(int)$q->exam_subject_id,
            'exam_micro_concept_id'=>$q->exam_micro_concept_id===null?null:(int)$q->exam_micro_concept_id,
            'effective_difficulty'=>$q->effective_difficulty,'content_sha256'=>$q->content_sha256,
            'question_snapshot'=>$q->question_snapshot,
        ])->all();
        $paperHash=FrozenPaperHash::paper($paper);
        $storedPaperHash=(string)$version->paper_sha256;
        if(!hash_equals($storedPaperHash,$paperHash) &&
            !hash_equals($storedPaperHash,FrozenPaperHash::legacyPaper($paper)))
            throw new DomainException('FROZEN_PAPER_HASH_MISMATCH');
        if($version->publication_sha256!==null){
            $publication=$version->only([
                'mock_test_id','exam_id','version','syllabus_version_id','pattern_version_id',
                'question_count','duration_seconds','test_type','name_en','name_hi',
                'blueprint_snapshot','pattern_snapshot','paper_sha256']);
            $pubHash=FrozenPaperHash::publication($publication);
            $storedPublicationHash=(string)$version->publication_sha256;
            if(!hash_equals($storedPublicationHash,$pubHash) &&
                !hash_equals($storedPublicationHash,FrozenPaperHash::legacyPublication($publication)))
                throw new DomainException('FROZEN_PUBLICATION_HASH_MISMATCH');
        }
        return ['ok'=>true,'paper_sha256'=>$storedPaperHash,
            'publication_sha256'=>$version->publication_sha256,'questions'=>$questions->count(),
            'verified_at'=>now()->toIso8601String()];
    }
}
