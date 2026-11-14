<?php
namespace App\Services\Questions;

use App\Models\{Exam,ExamSubject,ExamMasterTopic,ExamCategoryTopic,ExamMicroConcept};
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Parent-scoped, code/name-aware taxonomy resolver. New nodes remain in the working syllabus. */
final class CentralTaxonomyResolver {
    private function norm(?string $v):string {
        $v=trim(preg_replace('/\s+/u',' ',(string)$v));
        return function_exists('mb_strtolower')?mb_strtolower($v,'UTF-8'):strtolower($v);
    }
    private function safeCode(?string $code,?string $en,?string $hi,string $prefix):string {
        $code=trim((string)$code);
        if($code!==''){
            $code=strtolower(str_replace(' ','-',$code));
            if(!preg_match('/^[a-z][a-z0-9_-]{1,79}$/',$code))throw new DomainException('INVALID_TAXONOMY_CODE');
            return $code;
        }
        $slug=Str::slug((string)$en);
        if($slug==='')$slug=$prefix.'-'.substr(hash('sha256',$this->norm($hi)),0,16);
        if(strlen($slug)<2)$slug=$prefix.'-'.$slug;
        return substr($slug,0,80);
    }
    private function findOrAdd(string $model,Exam $exam,?Model $parent,string $parentColumn,
        ?string $code,?string $nameEn,?string $nameHi,array $extra=[]):Model {
        $nameEn=trim((string)$nameEn);$nameHi=trim((string)$nameHi);
        if($nameEn===''&&$nameHi===''&&trim((string)$code)==='')throw new DomainException('TAXONOMY_NAME_OR_CODE_REQUIRED');
        $scope=$model::where('exam_id',$exam->id);
        if($parent)$scope->where($parentColumn,$parent->id);
        $rows=$scope->get();
        $desiredCode=trim((string)$code);
        $byCode=null;$byName=[];
        foreach($rows as $candidate){
            if($desiredCode!==''&&$this->norm($candidate->code)===$this->norm($desiredCode))$byCode=$candidate;
            if(($nameEn!==''&&$this->norm($candidate->name_en)===$this->norm($nameEn))||
                ($nameHi!==''&&$this->norm($candidate->name_hi)===$this->norm($nameHi)))$byName[$candidate->id]=$candidate;
        }
        if(count($byName)>1)throw new DomainException('AMBIGUOUS_TAXONOMY_NAME_REVIEW');
        $byName=$byName?reset($byName):null;
        if($byCode&&$byName&&$byCode->id!==$byName->id)throw new DomainException('TAXONOMY_CODE_NAME_CONFLICT');
        $found=$byCode??$byName;
        if($found){
            if(!$found->is_active)throw new DomainException('INACTIVE_TAXONOMY_REVIEW_REQUIRED');
            // XLSX templates can carry stable external codes while an older seeded syllabus
            // uses human-readable slugs. Unique bilingual labels under the same parent are a
            // deterministic match; one exact language plus a suffix-only translation variant
            // is accepted, while an unrelated/partial label still requires human review.
            $foundEn=$this->norm($found->name_en);$foundHi=$this->norm($found->name_hi);
            $wantedEn=$this->norm($nameEn);$wantedHi=$this->norm($nameHi);
            $enCompatible=$foundEn===$wantedEn||str_starts_with($foundEn,$wantedEn)||str_starts_with($wantedEn,$foundEn);
            $hiCompatible=$foundHi===$wantedHi||str_starts_with($foundHi,$wantedHi)||str_starts_with($wantedHi,$foundHi);
            $exactBilingual=$nameEn!==''&&$nameHi!==''&&$enCompatible&&$hiCompatible
                &&($foundEn===$wantedEn||$foundHi===$wantedHi);
            if($desiredCode!==''&&$byName&&!$byCode
                &&$this->norm($found->code)!==$this->norm($desiredCode)&&!$exactBilingual)
                throw new DomainException('TAXONOMY_ALIAS_REVIEW_REQUIRED');
            if($byCode&&(($nameEn!==''&&$this->norm($found->name_en)!==$this->norm($nameEn))&&
                ($nameHi!==''&&$this->norm($found->name_hi)!==$this->norm($nameHi))))
                throw new DomainException('TAXONOMY_CODE_LABEL_CONFLICT');
            return $found;
        }
        if($nameEn===''&&$nameHi==='')throw new DomainException('NEW_TAXONOMY_NAMES_REQUIRED');
        $newCode=$this->safeCode($code,$nameEn,$nameHi,'n');
        $values=['exam_id'=>$exam->id,'code'=>$newCode,'name_en'=>$nameEn?:$nameHi,
            'name_hi'=>$nameHi?:$nameEn,'weight_bps'=>0,'is_active'=>true,'sort_order'=>0]+$extra;
        if($parent)$values[$parentColumn]=$parent->id;
        // The caller locks the exam row. A composite unique index covers concurrent code inserts.
        $node=$model::firstOrCreate(array_intersect_key($values,array_flip(array_filter(['exam_id','code',$parentColumn]))),$values);
        // Auto-generated slugs can collide even when the labels are different.
        // Do not silently merge two distinct concepts because their generated code matches.
        if(!$node->wasRecentlyCreated &&
            $this->norm($node->name_en)!==$this->norm($values['name_en']) &&
            $this->norm($node->name_hi)!==$this->norm($values['name_hi']))
            throw new DomainException('TAXONOMY_GENERATED_CODE_COLLISION_REVIEW');
        if($node->wasRecentlyCreated){$exam->revision++;$exam->save();}
        return $node;
    }
    /** Resolve legacy numeric IDs only against the SOURCE exam, then share via stable taxonomy paths. */
    public function path(array $row,Exam $source,?int $defaultSubjectId):array {
        $subject=null;$master=null;$category=null;$concept=null;
        $conceptId=(int)($row['exam_micro_concept_id']??0);
        $subjectId=(int)($row['exam_subject_id']??$defaultSubjectId??0);
        // Negative IDs are temporary working-taxonomy references from preview/edit UI,
        // never persisted source IDs. Resolve those rows through their stable code/name path.
        if($conceptId>0){
            $concept=ExamMicroConcept::where('exam_id',$source->id)->find($conceptId);
            if(!$concept)throw new DomainException('SOURCE_CONCEPT_ID_INVALID');
            $category=ExamCategoryTopic::where('exam_id',$source->id)->findOrFail($concept->category_topic_id);
            $master=ExamMasterTopic::where('exam_id',$source->id)->findOrFail($category->master_topic_id);
            $subject=ExamSubject::where('exam_id',$source->id)->findOrFail($master->exam_subject_id);
        } elseif($subjectId>0) {
            $subject=ExamSubject::where('exam_id',$source->id)->find($subjectId);
        }
        $parts=[
            'subject'=>['code'=>$row['subject_code']??$subject?->code,'en'=>$row['subject_name_en']??$subject?->name_en,'hi'=>$row['subject_name_hi']??$subject?->name_hi],
            'master'=>['code'=>$row['master_topic_code']??$master?->code,'en'=>$row['master_topic_name_en']??$master?->name_en,'hi'=>$row['master_topic_name_hi']??$master?->name_hi],
            'category'=>['code'=>$row['category_code']??$category?->code,'en'=>$row['category_name_en']??$category?->name_en,'hi'=>$row['category_name_hi']??$category?->name_hi],
            'concept'=>['code'=>$row['micro_concept_code']??$concept?->code,'en'=>$row['micro_concept_name_en']??$concept?->name_en,'hi'=>$row['micro_concept_name_hi']??$concept?->name_hi],
        ];
        foreach($parts as $part)if(empty($part['code'])&&empty($part['en'])&&empty($part['hi']))
            throw new DomainException('FULL_TAXONOMY_PATH_REQUIRED');
        if($subject && (int)($row['exam_subject_id']??0)>0 && (int)$row['exam_subject_id']!==(int)$subject->id)
            throw new DomainException('SUBJECT_CONCEPT_MISMATCH');
        return $parts;
    }
    public function resolve(Exam $exam,array $path):array {
        $e=$exam;
        $s=$this->findOrAdd(ExamSubject::class,$e,null,'',
            $path['subject']['code'],$path['subject']['en'],$path['subject']['hi'],
            ['easy_pct'=>20,'medium_pct'=>50,'hard_pct'=>30]);
        $m=$this->findOrAdd(ExamMasterTopic::class,$e,$s,'exam_subject_id',
            $path['master']['code'],$path['master']['en'],$path['master']['hi']);
        $c=$this->findOrAdd(ExamCategoryTopic::class,$e,$m,'master_topic_id',
            $path['category']['code'],$path['category']['en'],$path['category']['hi'],['exam_subject_id'=>$s->id]);
        $k=$this->findOrAdd(ExamMicroConcept::class,$e,$c,'category_topic_id',
            $path['concept']['code'],$path['concept']['en'],$path['concept']['hi'],['exam_subject_id'=>$s->id]);
        return ['exam_subject_id'=>(int)$s->id,'exam_micro_concept_id'=>(int)$k->id];
    }
}
