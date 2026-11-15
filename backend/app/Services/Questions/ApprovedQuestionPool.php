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
    /** Old approved assignments may remain eligible only across additive auto-import versions. */
    public function allowedSyllabusVersions(Exam $exam,int $versionId):array {
        $version=ExamSyllabusVersion::whereKey($versionId)->where('exam_id',$exam->id)->first();
        if(!$version)throw new DomainException('CROSS_EXAM_SYLLABUS_VERSION');
        if(!hash_equals((string)$version->snapshot_sha256,hash('sha256',(string)$version->snapshot_json)))
            throw new DomainException('INVALID_SYLLABUS_SNAPSHOT');
        $snapshot=json_decode((string)$version->snapshot_json,true,512,JSON_THROW_ON_ERROR);
        $ancestors=array_values(array_unique(array_filter(array_map('intval',
            (array)($snapshot['question_pool_ancestor_version_ids']??[])),
            static fn($id)=>$id>0&&$id!==$versionId)));
        if($ancestors){
            $ids=ExamSyllabusVersion::where('exam_id',$exam->id)->whereIn('id',$ancestors)
                ->pluck('id')->map(static fn($id)=>(int)$id)->all();
            if(count($ids)!==count($ancestors))throw new DomainException('INVALID_SYLLABUS_ANCESTRY');
        }
        return array_merge([$versionId],$ancestors);
    }
    public function query(Exam $exam,int $syllabusVersionId,int $patternVersionId,
        ?int $examSubjectId=null,?int $conceptId=null,?string $difficulty=null):Builder {
        $allowedVersions=$this->allowedSyllabusVersions($exam,$syllabusVersionId);
        $ancestors=array_slice($allowedVersions,1);
        if(!ExamQuestionPatternVersion::whereKey($patternVersionId)->where('exam_id',$exam->id)->whereIn('state',['published','superseded'])->exists())
            throw new DomainException('CROSS_EXAM_MARKING_PATTERN');
        $q=QuestionExamAssignment::query()->where('exam_id',$exam->id)->where('status','approved')
            ->where('pattern_version_id',$patternVersionId);
        if(!$ancestors){
            $q->where('approved_syllabus_version_id',$syllabusVersionId);
        }else{
            $q->where(function($scope)use($syllabusVersionId,$ancestors){
                $scope->where('approved_syllabus_version_id',$syllabusVersionId)
                    ->orWhere(function($old)use($syllabusVersionId,$ancestors){
                        $old->whereIn('approved_syllabus_version_id',$ancestors)
                            ->whereExists(function($items)use($syllabusVersionId){
                                $items->selectRaw('1')->from('exam_syllabus_version_items as valid_concept')
                                    ->where('valid_concept.syllabus_version_id',$syllabusVersionId)
                                    ->where('valid_concept.node_type','concept')
                                    ->whereColumn('valid_concept.source_id','question_exam_assignments.exam_micro_concept_id');
                            })->whereExists(function($items)use($syllabusVersionId){
                                $items->selectRaw('1')->from('exam_syllabus_version_items as valid_subject')
                                    ->where('valid_subject.syllabus_version_id',$syllabusVersionId)
                                    ->where('valid_subject.node_type','subject')
                                    ->whereColumn('valid_subject.source_id','question_exam_assignments.exam_subject_id');
                            });
                    });
            });
        }
        if($examSubjectId!==null)$q->where('exam_subject_id',$examSubjectId);
        if($conceptId!==null)$q->where('exam_micro_concept_id',$conceptId);
        if($difficulty!==null){if(!in_array($difficulty,['easy','medium','hard'],true))throw new DomainException('BAD_DIFFICULTY');$q->where('effective_difficulty',$difficulty);}
        return $q;
    }
}
