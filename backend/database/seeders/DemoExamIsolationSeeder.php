<?php
namespace Database\Seeders;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\ExamMasterTopic;
use App\Models\ExamCategoryTopic;
use App\Models\ExamMicroConcept;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
/** LOCAL DEMONSTRATION ONLY. Values are invented and are not official exam blueprints. */
final class DemoExamIsolationSeeder extends Seeder {
    public function run():void {
        if(!app()->environment(['local','testing']))throw new RuntimeException('Demo exam seeder forbidden outside local/testing.');
        foreach([
            ['slug'=>'demo-haryana-police','title'=>'DEMO Haryana Police','easy'=>15,'medium'=>55,'hard'=>30],
            ['slug'=>'demo-cet-group-d','title'=>'DEMO CET Group D','easy'=>65,'medium'=>30,'hard'=>5],
        ] as $p){
            DB::transaction(function()use($p){
                $exam=Exam::firstOrCreate(['slug'=>$p['slug']],['name_en'=>$p['title'],'name_hi'=>'डेमो परीक्षा','status'=>'draft','scope'=>'state','state_code'=>'HR']);
                $math=ExamSubject::firstOrCreate(['exam_id'=>$exam->id,'code'=>'maths'],[
                    'name_en'=>'Mathematics','name_hi'=>'गणित','weight_bps'=>10000,
                    'easy_pct'=>$p['easy'],'medium_pct'=>$p['medium'],'hard_pct'=>$p['hard'],
                    'expected_time_seconds'=>60,
                ]);
                $master=ExamMasterTopic::firstOrCreate(['exam_id'=>$exam->id,'exam_subject_id'=>$math->id,'code'=>'arithmetic'],
                    ['name_en'=>'Arithmetic','name_hi'=>'अंकगणित','weight_bps'=>10000]);
                $cat=ExamCategoryTopic::firstOrCreate(['exam_id'=>$exam->id,'exam_subject_id'=>$math->id,'master_topic_id'=>$master->id,'code'=>'percentage'],
                    ['name_en'=>'Percentage','name_hi'=>'प्रतिशत','weight_bps'=>10000]);
                ExamMicroConcept::firstOrCreate(['exam_id'=>$exam->id,'exam_subject_id'=>$math->id,'category_topic_id'=>$cat->id,'code'=>'basic_percentage'],
                    ['name_en'=>'Basic Percentage','name_hi'=>'मूल प्रतिशत','weight_bps'=>10000]);
            });
        }
    }
}
