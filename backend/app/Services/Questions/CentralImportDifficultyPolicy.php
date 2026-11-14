<?php
namespace App\Services\Questions;

use App\Models\CentralQuestionImportBatch;
/** Informational difficulty breakdown for central question imports. */
final class CentralImportDifficultyPolicy {
    /** Pure arithmetic summary, safe to test without Laravel or a live database. */
    public static function assess(array $buckets):array {
        $distributions=[];
        foreach($buckets as $code=>$bucket){
            $total=(int)($bucket['total']??0);
            if($total===0)continue;
            $valid=(array)($bucket['valid']??[]);
            $distributions[]=['category'=>$code,'total'=>$total,'actual'=>[
                'easy'=>(int)($valid['easy']??0),
                'medium'=>(int)($valid['medium']??0),
                'hard'=>(int)($valid['hard']??0),
            ]];
        }
        return ['warnings'=>[],'production_blockers'=>[],'partial_categories'=>[],
            'category_distributions'=>$distributions];
    }

    public function inspect(CentralQuestionImportBatch $batch):array {
        $buckets=[];
        foreach($batch->rows()->orderBy('row_no')->cursor() as $row){
            $src=(array)($row->source??[]);
            $category='';
            foreach(['category_code','category_topic_code','category_name_hi','category_name_en'] as $field){
                $candidate=trim((string)($src[$field]??''));
                if($candidate!==''){$category=$candidate;break;}
            }
            if($category==='')continue; // Legacy category IDs need a resolved mapping; do not infer one.
            $exam=trim((string)($src['exam_code']??''));
            $subject=trim((string)($src['subject_code']??''));
            $key=$exam.' | '.$subject.' | '.$category;
            if(!isset($buckets[$key]))$buckets[$key]=['total'=>0,'valid'=>[]];
            $buckets[$key]['total']++;
            if(in_array($row->status,['ready','processed'],true)){
                $difficulty=strtolower(trim((string)($src['effective_difficulty']??$src['difficulty']??'medium')));
                $buckets[$key]['valid'][$difficulty]=($buckets[$key]['valid'][$difficulty]??0)+1;
            }
        }
        return self::assess($buckets);
    }

    public function requireProductionReady(CentralQuestionImportBatch $batch):void {
        // Difficulty counts are informational. Any Easy/Medium/Hard mix may be submitted.
    }
}
