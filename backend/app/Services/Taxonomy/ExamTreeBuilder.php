<?php
namespace App\Services\Taxonomy;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\ExamMasterTopic;
use App\Models\ExamCategoryTopic;
use App\Models\ExamMicroConcept;
use App\Models\ExamConceptPrerequisite;
use Illuminate\Support\Collection;

/** Build a stable working snapshot with FIVE bounded queries, never N+1 per topic. */
final class ExamTreeBuilder {
    public function working(Exam $exam): array {
        $subjects=ExamSubject::where('exam_id',$exam->id)->where('is_active',true)
            ->orderBy('sort_order')->orderBy('id')->get();
        $subjectIds=$subjects->pluck('id')->all();
        $masters=ExamMasterTopic::where('exam_id',$exam->id)->where('is_active',true)
            ->whereIn('exam_subject_id',$subjectIds)->orderBy('sort_order')->orderBy('id')->get();
        $masterIds=$masters->pluck('id')->all();
        $categories=ExamCategoryTopic::where('exam_id',$exam->id)->where('is_active',true)
            ->whereIn('master_topic_id',$masterIds)->orderBy('sort_order')->orderBy('id')->get();
        $categoryIds=$categories->pluck('id')->all();
        $concepts=ExamMicroConcept::where('exam_id',$exam->id)->where('is_active',true)
            ->whereIn('category_topic_id',$categoryIds)->orderBy('sort_order')->orderBy('id')->get();
        $mastersBySubject=$masters->groupBy('exam_subject_id');
        $categoriesByMaster=$categories->groupBy('master_topic_id');
        $conceptsByCategory=$concepts->groupBy('category_topic_id');
        $tree=[];
        foreach($subjects as $s){
            $masterRows=[];
            foreach($mastersBySubject->get($s->id,collect()) as $m){
                $categoryRows=[];
                foreach($categoriesByMaster->get($m->id,collect()) as $c){
                    $row=$this->node($c);
                    $row['concepts']=$conceptsByCategory->get($c->id,collect())->map(fn($k)=>$this->node($k))->values()->all();
                    $categoryRows[]=$row;
                }
                $row=$this->node($m);$row['categories']=$categoryRows;$masterRows[]=$row;
            }
            $row=$this->node($s);
            $row['easy_pct']=(int)$s->easy_pct;$row['medium_pct']=(int)$s->medium_pct;
            $row['hard_pct']=(int)$s->hard_pct;$row['expected_time_seconds']=$s->expected_time_seconds;
            $row['masters']=$masterRows;$tree[]=$row;
        }
        $edges=ExamConceptPrerequisite::where('exam_id',$exam->id)
            ->orderBy('concept_id')->orderBy('prerequisite_concept_id')->get(['concept_id','prerequisite_concept_id'])
            ->map(fn($e)=>[(int)$e->concept_id,(int)$e->prerequisite_concept_id])->all();
        $tree=\App\Domain\Taxonomy\AutomaticTaxonomyWeights::normalizeSubjects($tree);
        return ['subjects'=>$tree,'prerequisites'=>$edges,'active_concept_ids'=>$concepts->pluck('id')->map(fn($id)=>(int)$id)->all()];
    }
    private function node($m):array {
        return ['id'=>(int)$m->id,'code'=>$m->code,'name_en'=>$m->name_en,'name_hi'=>$m->name_hi,
            'weight_bps'=>(int)$m->weight_bps,'sort_order'=>(int)$m->sort_order];
    }
}
