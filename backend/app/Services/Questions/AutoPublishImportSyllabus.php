<?php
namespace App\Services\Questions;

use App\Models\{CentralQuestionImportBatch,Exam,ExamSubject,ExamMasterTopic,ExamCategoryTopic,ExamMicroConcept,ExamSyllabusVersionItem,User};
use App\Services\Taxonomy\SyllabusPublisher;
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Publish only additive, operator-authorized central-import taxonomy extensions. */
final class AutoPublishImportSyllabus {
    public function __construct(private readonly SyllabusPublisher $publisher,private readonly AuditWriter $audit) {}

    /**
     * New guided imports intentionally have no syllabus-source column: the
     * selected exam, uploaded file hash and immutable batch are their audited
     * provenance. Keep the older source requirement only for legacy clients.
     */
    public static function requiresOfficialSource(array $settings):bool {
        return (string)($settings['question_type']??'legacy')==='legacy';
    }

    /** Preserve old weights, including intentionally zero-weight published topics. */
    public static function normalizedWeights(array $weights,array $newFlags=[]):array {
        $count=count($weights);
        if($count<1||$count>10000)throw new DomainException('AUTO_SYLLABUS_INVALID_CHILD_COUNT');
        foreach($weights as $w)if(!is_int($w)||$w<0||$w>10000)throw new DomainException('AUTO_SYLLABUS_INVALID_WEIGHT');
        if(!$newFlags)$newFlags=array_map(static fn($w)=>$w===0,$weights);
        if(count($newFlags)!==$count)throw new DomainException('AUTO_SYLLABUS_MISSING_WEIGHT_CONTEXT');
        $newIndices=[];$oldPositive=[];$total=array_sum($weights);
        foreach($weights as $i=>$w){
            if($newFlags[$i]){
                $newIndices[]=$i;
                if($w!==0){
                    if($total===10000)return $weights; // Explicit, already valid operator weights.
                    throw new DomainException('AUTO_SYLLABUS_NEW_WEIGHT_EDITED_REVIEW_REQUIRED');
                }
            }elseif($w>0)$oldPositive[]=$i;
        }
        if(!$newIndices){
            if($total!==10000)throw new DomainException('AUTO_SYLLABUS_EXISTING_WEIGHTS_NEED_REVIEW');
            return $weights;
        }
        $result=array_fill(0,$count,0);
        if(!$oldPositive){
            // A new parent (or entirely zero-weight legacy group) allocates equally to new nodes only.
            $base=intdiv(10000,count($newIndices));$remain=10000-$base*count($newIndices);
            foreach($newIndices as $i=>$index)$result[$index]=$base+($i<$remain?1:0);
            return $result;
        }
        if(count($newIndices)+count($oldPositive)>10000)
            throw new DomainException('AUTO_SYLLABUS_TOO_MANY_POSITIVE_CHILDREN');
        foreach($newIndices as $i)$result[$i]=1;
        foreach($oldPositive as $i)$result[$i]=1;
        $available=10000-count($newIndices)-count($oldPositive);
        $original=array_sum(array_map(static fn($i)=>$weights[$i],$oldPositive));
        $fractions=[];$used=0;
        foreach($oldPositive as $index){
            $precise=$available*$weights[$index]/$original;
            $whole=(int)floor($precise);$result[$index]+=$whole;$used+=$whole;
            $fractions[]=['index'=>$index,'fraction'=>$precise-$whole];
        }
        usort($fractions,static fn($a,$b)=>($b['fraction']<=>$a['fraction'])?:($a['index']<=>$b['index']));
        for($i=0;$i<$available-$used;$i++)$result[$fractions[$i]['index']]++;
        return $result;
    }

    private function adjustGroup($rows,Exam $exam,array $publishedIds):int {
        if($rows->isEmpty())return 0;
        $ordered=$rows->values();
        $current=$ordered->pluck('weight_bps')->map(static fn($v)=>(int)$v)->all();
        $flags=$ordered->map(static fn($node)=>!isset($publishedIds[(int)$node->id]))->all();
        $target=self::normalizedWeights($current,$flags);$changed=0;
        foreach($ordered as $i=>$row){
            if((int)$row->weight_bps===$target[$i])continue;
            $row->weight_bps=$target[$i];$row->save();$changed++;
        }
        if($changed){$exam->revision++;$exam->save();}
        return $changed;
    }
    private function reconcileWeights(Exam $exam):int {
        $published=['subject'=>[],'master'=>[],'category'=>[],'concept'=>[]];
        if($exam->published_syllabus_version_id){
            foreach(ExamSyllabusVersionItem::where('syllabus_version_id',$exam->published_syllabus_version_id)
                ->get(['node_type','source_id']) as $item){
                if(isset($published[$item->node_type]))$published[$item->node_type][(int)$item->source_id]=true;
            }
        }
        $subjects=ExamSubject::where('exam_id',$exam->id)->where('is_active',true)->orderBy('id')->get();
        $masters=ExamMasterTopic::where('exam_id',$exam->id)->where('is_active',true)->whereIn('exam_subject_id',$subjects->pluck('id'))->orderBy('id')->get();
        $categories=ExamCategoryTopic::where('exam_id',$exam->id)->where('is_active',true)->whereIn('master_topic_id',$masters->pluck('id'))->orderBy('id')->get();
        $concepts=ExamMicroConcept::where('exam_id',$exam->id)->where('is_active',true)->whereIn('category_topic_id',$categories->pluck('id'))->orderBy('id')->get();
        $changed=$this->adjustGroup($subjects,$exam,$published['subject']);
        $mastersByParent=$masters->groupBy('exam_subject_id');
        $catsByParent=$categories->groupBy('master_topic_id');
        $conceptsByParent=$concepts->groupBy('category_topic_id');
        foreach($subjects as $s)$changed+=$this->adjustGroup($mastersByParent->get($s->id,collect()),$exam,$published['master']);
        foreach($masters as $m)$changed+=$this->adjustGroup($catsByParent->get($m->id,collect()),$exam,$published['category']);
        foreach($categories as $c)$changed+=$this->adjustGroup($conceptsByParent->get($c->id,collect()),$exam,$published['concept']);
        return $changed;
    }

    public function ensure(CentralQuestionImportBatch $batch,int $actor):void {
        if(empty($batch->settings['production_submit']))return;
        $needed=[];
        foreach($batch->rows()->where('status','ready')->cursor() as $row){
            foreach((array)$row->resolved as $examId=>$target){
                $concept=(int)($target['mapping']['exam_micro_concept_id']??0);
                if($concept<=0)throw new DomainException('IMPORT_CONCEPT_MAPPING_REQUIRED');
                $needed[(int)$examId][$concept]=true;
            }
        }
        if(!$needed)return;
        $targets=Exam::whereIn('id',array_keys($needed))->orderBy('id')->lockForUpdate()->get();
        if($targets->count()!==count($needed))throw new DomainException('TARGET_EXAM_MISSING');
        foreach($targets as $exam){
            if($exam->status==='archived')throw new DomainException('TARGET_EXAM_ARCHIVED');
            $ids=array_keys($needed[(int)$exam->id]);
            $present=$exam->published_syllabus_version_id
                ?ExamSyllabusVersionItem::where('syllabus_version_id',$exam->published_syllabus_version_id)
                    ->where('node_type','concept')->whereIn('source_id',$ids)->pluck('source_id')->map(static fn($v)=>(int)$v)->all()
                :[];
            if(!array_diff($ids,$present))continue;
            $user=User::findOrFail($actor);
            if(!$user->hasPermission('exams.manage'))throw new DomainException('AUTO_SYLLABUS_PUBLISH_PERMISSION_REQUIRED');
            if(self::requiresOfficialSource((array)$batch->settings) &&
                !trim((string)$exam->syllabus_source_url) && !trim((string)$exam->syllabus_source_reference))
                throw new DomainException('AUTO_SYLLABUS_OFFICIAL_SOURCE_REQUIRED_'.$exam->slug);
            $changed=$this->reconcileWeights($exam);
            // Publisher checks complete tree weights, prerequisites, and stale revision under exam lock.
            $version=$this->publisher->publish($exam,$actor,(int)$exam->revision,true);
            $this->audit->record($actor,'question.import_auto_syllabus_publish','exam',(string)$exam->id,
                ['batch_id'=>$batch->id,'filename'=>$batch->filename,'file_sha256'=>$batch->sha256,
                 'question_type'=>$batch->settings['question_type']??'legacy',
                 'version_id'=>$version->id,'version'=>$version->version,
                 'auto_reweighted_nodes'=>$changed,'approval'=>'automatic_taxonomy_checks_only']);
        }
    }
}
