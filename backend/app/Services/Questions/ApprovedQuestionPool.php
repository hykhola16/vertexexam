<?php
namespace App\Services\Questions;
use App\Models\Exam;
use App\Models\ExamQuestionPatternVersion;
use App\Models\ExamSyllabusVersion;
use App\Models\QuestionExamAssignment;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
/** Mandatory filter for Parts 06/07/09/10/11. Never use global Question::all() for players. */
final class ApprovedQuestionPool {
    public function query(Exam $exam,int $syllabusVersionId,int $patternVersionId,
        ?int $examSubjectId=null,?int $conceptId=null,?string $difficulty=null):Builder {
        if(!ExamSyllabusVersion::whereKey($syllabusVersionId)->where('exam_id',$exam->id)->exists())
            throw new DomainException('CROSS_EXAM_SYLLABUS_VERSION');
        if(!ExamQuestionPatternVersion::whereKey($patternVersionId)->where('exam_id',$exam->id)->whereIn('state',['published','superseded'])->exists())
            throw new DomainException('CROSS_EXAM_MARKING_PATTERN');
        $q=QuestionExamAssignment::query()->where('exam_id',$exam->id)->where('status','approved')
            ->where('approved_syllabus_version_id',$syllabusVersionId)->where('pattern_version_id',$patternVersionId);
        if($examSubjectId!==null)$q->where('exam_subject_id',$examSubjectId);
        if($conceptId!==null)$q->where('exam_micro_concept_id',$conceptId);
        if($difficulty!==null){if(!in_array($difficulty,['easy','medium','hard'],true))throw new DomainException('BAD_DIFFICULTY');$q->where('effective_difficulty',$difficulty);}
        return $q;
    }
}
