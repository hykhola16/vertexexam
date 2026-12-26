<?php
namespace App\Services\Taxonomy;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\ExamMasterTopic;
use App\Models\ExamCategoryTopic;
use App\Models\ExamMicroConcept;
use App\Models\QuestionExamAssignment;
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
final class TaxonomyWriter {
    private const TYPES=[
        'subjects'=>[ExamSubject::class,null,null],
        'masters'=>[ExamMasterTopic::class,ExamSubject::class,'exam_subject_id'],
        'categories'=>[ExamCategoryTopic::class,ExamMasterTopic::class,'master_topic_id'],
        'concepts'=>[ExamMicroConcept::class,ExamCategoryTopic::class,'category_topic_id'],
    ];
    public function __construct(private readonly AuditWriter $audit){}
    private function info(string $level):array {
        if(!isset(self::TYPES[$level]))throw new DomainException('Unknown taxonomy level.');
        return self::TYPES[$level];
    }
    public function list(Exam $exam,string $level):array {
        [$model]=$this->info($level);
        $query=$model::where('exam_id',$exam->id);
        if($level==='subjects')$query->withCount(['questionAssignments as question_count']);
        return $query->orderBy('sort_order')->orderBy('id')->get()->toArray();
    }
    public function delete(Exam $exam,string $level,int $id,int $actor):void {
        [$model]=$this->info($level);
        if($level!=='subjects')throw new DomainException('Only subjects can be deleted from this screen.');
        DB::transaction(function()use($exam,$level,$id,$actor,$model){
            $locked=$this->lockExam($exam);
            $record=$model::where('exam_id',$exam->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            if(QuestionExamAssignment::where('exam_id',$exam->id)->where('exam_subject_id',$record->id)->exists())
                throw new DomainException('SUBJECT_HAS_QUESTIONS');
            $record->delete();
            $locked->revision++;$locked->save();
            $this->audit->record($actor,'taxonomy.delete',$level,(string)$record->id,['exam_id'=>$exam->id]);
        },3);
    }
    public function create(Exam $exam,string $level,array $payload,int $actor):Model {
        [$model,$parentModel,$parentColumn]=$this->info($level);
        return DB::transaction(function()use($exam,$level,$payload,$actor,$model,$parentModel,$parentColumn){
            $locked=$this->lockExam($exam);
            $values=$this->attributes($payload,$level);
            $values['exam_id']=$exam->id;
            if($parentModel){
                $parent=$parentModel::where('exam_id',$exam->id)->where('is_active',true)->findOrFail($payload['parent_id']);
                $values[$parentColumn]=$parent->id;
                if($level==='categories'||$level==='concepts')$values['exam_subject_id']=$parent->exam_subject_id;
            }
            // Reject duplicate codes within THIS exam/parent, never globally across unrelated exams.
            $uniqueQuery=$model::where('code',$values['code']);
            $uniqueQuery=$parentColumn ? $uniqueQuery->where($parentColumn,$values[$parentColumn]) : $uniqueQuery->where('exam_id',$exam->id);
            if($uniqueQuery->exists())throw new DomainException('Duplicate code within selected exam or parent.');
            $record=$model::create($values);
            $locked->revision++;$locked->save();
            $this->audit->record($actor,'taxonomy.create',$level,(string)$record->id,['exam_id'=>$exam->id]);
            return $record;
        },3);
    }
    public function update(Exam $exam,string $level,int $id,array $payload,int $actor):Model {
        [$model]=$this->info($level);
        return DB::transaction(function()use($exam,$level,$id,$payload,$actor,$model){
            $locked=$this->lockExam($exam);
            $record=$model::where('exam_id',$exam->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            if((int)$record->revision !== (int)$payload['revision'])throw new DomainException('STALE_REVISION');
            // Existing legacy rows may have two different historical labels.
            // Updating weight/order must not overwrite either label when the
            // selected visible Name was not changed by the operator.
            if(array_key_exists('name',$payload)){
                $hi=(string)($record->name_hi??'');
                $en=(string)($record->name_en??'');
                $visible=($hi!=='' && preg_match('/[\\x{0900}-\\x{097F}]/u',$hi)) ? $hi : ($en!==''?$en:$hi);
                if($payload['name']===$visible)unset($payload['name']);
            }
            $values=$this->attributes($payload,$level,false);
            // Parent changes are intentionally forbidden: archive/recreate to avoid silent hierarchy corruption.
            $record->fill($values);$record->revision++;$record->save();
            $locked->revision++;$locked->save();
            $this->audit->record($actor,'taxonomy.update',$level,(string)$record->id,['exam_id'=>$exam->id]);
            return $record;
        },3);
    }
    private function lockExam(Exam $exam): Exam {
        $row=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
        if($row->status==='archived')throw new DomainException('Archived exam cannot be edited.');
        return $row;
    }
    private function attributes(array $p,string $level,bool $creating=true):array {
        $allowed=['code','name_en','name_hi','weight_bps','sort_order','is_active'];
        if($level==='subjects')$allowed=array_merge($allowed,['catalog_subject_id','easy_pct','medium_pct','hard_pct','expected_time_seconds']);
        if(array_key_exists('name',$p)){
            // Legacy schema requires both columns. Reuse the EXACT original string;
            // duplicating for compatibility is not language translation.
            $original=$p['name'];
            $p['name_en']=$original;
            $p['name_hi']=$original;
            unset($p['name']);
        }
        if($level==='subjects'){
            $p['easy_pct']=20;$p['medium_pct']=50;$p['hard_pct']=30;
        }
        if(!$creating)$allowed=array_diff($allowed,['code']); // Stable codes for references, update labels instead.
        return array_intersect_key($p,array_flip($allowed));
    }
}
