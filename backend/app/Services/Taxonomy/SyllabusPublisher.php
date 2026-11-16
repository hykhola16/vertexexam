<?php
namespace App\Services\Taxonomy;
use App\Domain\Taxonomy\PrerequisiteGraph;
use App\Domain\Taxonomy\SyllabusRules;
use App\Models\Exam;
use App\Models\ExamSyllabusVersion;
use App\Models\ExamSyllabusVersionItem;
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
final class SyllabusPublisher {
    public function __construct(private readonly ExamTreeBuilder $trees, private readonly AuditWriter $audit) {}
    public function publish(Exam $exam,int $actorId,int $expectedRevision,bool $autoImport=false):ExamSyllabusVersion {
        return DB::transaction(function()use($exam,$actorId,$expectedRevision,$autoImport){
            // All taxonomy writers also lock the exam row to prevent concurrent publish/edit races.
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if($locked->status==='archived')throw new DomainException('An archived exam cannot publish.');
            if((int)$locked->revision!==$expectedRevision)throw new DomainException('STALE_REVISION');
            $data=$this->trees->working($locked);
            SyllabusRules::validateExamTree($data['subjects']);
            $active=array_fill_keys($data['active_concept_ids'],true);
            foreach($data['prerequisites'] as [$node,$pre]) {
                if(!isset($active[$node],$active[$pre]))throw new DomainException('Prerequisite references an inactive/unpublished concept.');
            }
            PrerequisiteGraph::assertAcyclic($data['prerequisites']);
            $snapshot=['exam'=>['id'=>(int)$locked->id,'slug'=>$locked->slug,'name_en'=>$locked->name_en,
                'name_hi'=>$locked->name_hi,'scope'=>$locked->scope,'state_code'=>$locked->state_code],
                'subjects'=>$data['subjects'],'prerequisites'=>$data['prerequisites']];
            $last=ExamSyllabusVersion::where('exam_id',$locked->id)->orderByDesc('version')->first();
            if($last && (int)$locked->published_syllabus_version_id===(int)$last->id){
                $previous=json_decode((string)$last->snapshot_json,true,512,JSON_THROW_ON_ERROR);
                if(self::isAdditive((array)($previous['subjects']??[]),$data['subjects'])){
                    // Safe additive updates (manual or import) keep old approved assignments eligible.
                    $ancestors=array_map('intval',(array)($previous['question_pool_ancestor_version_ids']??[]));
                    $snapshot['question_pool_ancestor_version_ids']=array_values(array_unique(array_merge([(int)$last->id],$ancestors)));
                }elseif($autoImport){
                    throw new DomainException('AUTO_SYLLABUS_NON_ADDITIVE_CHANGE_REVIEW_REQUIRED');
                }
            }
            $json=json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            $hash=hash('sha256',$json);
            if($last && $last->snapshot_sha256===$hash && $locked->published_syllabus_version_id===$last->id && $locked->status==='published')return $last;
            ExamSyllabusVersion::where('exam_id',$locked->id)->where('state','published')->update(['state'=>'superseded']);
            $version=ExamSyllabusVersion::create([
                'exam_id'=>$locked->id,'version'=>($last?->version??0)+1,'state'=>'published',
                'snapshot_sha256'=>$hash,'snapshot_json'=>$json,'published_by'=>$actorId,'published_at'=>now(),
            ]);
            foreach($data['subjects'] as $s){
                $this->item($version,'subject',$s,null,['easy_pct'=>$s['easy_pct'],'medium_pct'=>$s['medium_pct'],
                    'hard_pct'=>$s['hard_pct'],'expected_time_seconds'=>$s['expected_time_seconds']]);
                foreach($s['masters'] as $m){
                    $this->item($version,'master',$m,$s['id']);
                    foreach($m['categories'] as $c){
                        $this->item($version,'category',$c,$m['id']);
                        foreach($c['concepts'] as $k)$this->item($version,'concept',$k,$c['id']);
                    }
                }
            }
            $locked->published_syllabus_version_id=$version->id;
            $locked->status='published';$locked->revision++;$locked->save();
            $this->audit->record($actorId,'syllabus.publish','exam',(string)$locked->id,
                ['version'=>$version->version,'snapshot_sha256'=>$hash]);
            DB::afterCommit(fn()=>Cache::forget('exam:published:'.$locked->id));
            return $version;
        },3);
    }
    /** Inheriting approved questions is safe only for additive taxonomy updates. */
    private static function taxonomyIndex(array $subjects):array {
        $index=[];
        foreach($subjects as $s){
            $index['subject:'.$s['id']]=[(string)$s['code'],(string)$s['name_en'],(string)$s['name_hi'],0];
            foreach($s['masters'] as $m){
                $index['master:'.$m['id']]=[(string)$m['code'],(string)$m['name_en'],(string)$m['name_hi'],(int)$s['id']];
                foreach($m['categories'] as $c){
                    $index['category:'.$c['id']]=[(string)$c['code'],(string)$c['name_en'],(string)$c['name_hi'],(int)$m['id']];
                    foreach($c['concepts'] as $k){
                        $index['concept:'.$k['id']]=[(string)$k['code'],(string)$k['name_en'],(string)$k['name_hi'],(int)$c['id']];
                    }
                }
            }
        }
        return $index;
    }
    private static function isAdditive(array $previous,array $current):bool {
        $old=self::taxonomyIndex($previous);$new=self::taxonomyIndex($current);
        foreach($old as $key=>$value)if(!isset($new[$key]) || $new[$key]!==$value)return false;
        return true;
    }
    private function item(ExamSyllabusVersion $v,string $type,array $node,?int $parent,?array $policy=null):void {
        ExamSyllabusVersionItem::create(['syllabus_version_id'=>$v->id,'node_type'=>$type,
            'source_id'=>$node['id'],'parent_source_id'=>$parent,'code'=>$node['code'],
            'name_en'=>$node['name_en'],'name_hi'=>$node['name_hi'],
            'weight_bps'=>$node['weight_bps'],'sort_order'=>$node['sort_order'],'policy'=>$policy]);
    }
    public function published(Exam $exam):?array {
        if($exam->status!=='published' || !$exam->published_syllabus_version_id)return null;
        $versionId=$exam->published_syllabus_version_id;
        return Cache::remember('exam:syllabus:'.$exam->id.':'.$versionId,3600,function()use($versionId,$exam){
            $version=ExamSyllabusVersion::whereKey($versionId)->where('exam_id',$exam->id)->where('state','published')->first();
            if(!$version)return null;
            // Corrupted/tampered published snapshot must not be served to students.
            if(!hash_equals($version->snapshot_sha256,hash('sha256',$version->snapshot_json)))return null;
            return ['version'=>$version->version,'sha256'=>$version->snapshot_sha256,
                'published_at'=>$version->published_at?->toIso8601String(),
                'syllabus'=>json_decode($version->snapshot_json,true,512,JSON_THROW_ON_ERROR)];
        });
    }
}
