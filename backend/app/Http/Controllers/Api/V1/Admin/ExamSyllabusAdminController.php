<?php
namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Taxonomy\SyllabusRules;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Services\AuditWriter;
use App\Services\Taxonomy\ExamTreeBuilder;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ExamSyllabusAdminController
{
    public function __construct(private readonly ExamTreeBuilder $tree,private readonly AuditWriter $audit){}

    public function summary():JsonResponse
    {
        return response()->json(['ok'=>true,'data'=>[
            'total_exams'=>DB::table('exams')->count(),
            'published_exams'=>DB::table('exams')->where('status','published')->count(),
            'draft_exams'=>DB::table('exams')->where('status','draft')->count(),
            'active_subjects'=>DB::table('exam_subjects')->where('is_active',true)->count(),
            'active_categories'=>DB::table('exam_category_topics')->where('is_active',true)->count(),
            'active_concepts'=>DB::table('exam_micro_concepts')->where('is_active',true)->count(),
        ]])->header('Cache-Control','no-store');
    }

    public function readiness(Exam $exam):JsonResponse
    {
        $tree=$this->tree->working($exam);
        $subjects=$tree['subjects'];
        $issues=[];
        try { SyllabusRules::validateExamTree($subjects); }
        catch(DomainException $e) { $issues[]=$e->getMessage(); }
        if(!$exam->syllabus_source_url && !$exam->syllabus_source_reference)
            $issues[]='Add a traceable official syllabus source before publishing.';
        $concepts=[];
        foreach($subjects as $sub)
            foreach($sub['masters'] as $master)
                foreach($master['categories'] as $cat)
                    foreach($cat['concepts'] as $concept)
                        $concepts[(int)$concept['id']]=[
                            'subject'=>$sub['name_en'],'master'=>$master['name_en'],
                            'category'=>$cat['name_en'],'category_hi'=>$cat['name_hi'],
                            'name_en'=>$concept['name_en'],'name_hi'=>$concept['name_hi'],
                            'code'=>$concept['code'],'approved'=>0,
                            'easy'=>0,'medium'=>0,'hard'=>0,
                        ];
        $rows=DB::table('question_exam_assignments')->where('exam_id',$exam->id)
            ->where('status','approved')
            ->whereNotNull('exam_micro_concept_id')
            ->select('exam_micro_concept_id','effective_difficulty',DB::raw('count(*) as amount'))
            ->groupBy('exam_micro_concept_id','effective_difficulty')->get();
        foreach($rows as $r){
            $id=(int)$r->exam_micro_concept_id;
            if(!isset($concepts[$id]))continue;
            $difficulty=strtolower((string)$r->effective_difficulty);
            if(in_array($difficulty,['easy','medium','hard'],true)){
                $concepts[$id][$difficulty]+=(int)$r->amount;
                $concepts[$id]['approved']+=(int)$r->amount;
            }
        }
        $total=count($concepts);
        $uncovered=count(array_filter($concepts,fn($r)=>$r['approved']===0));
        $low=count(array_filter($concepts,fn($r)=>$r['approved']>0 && $r['approved']<10));
        $difficulty=['easy'=>0,'medium'=>0,'hard'=>0];
        foreach($concepts as $c)foreach($difficulty as $key=>$_)$difficulty[$key]+=$c[$key];
        // Question shortages are advisory: taxonomy publishing and mock readiness have different gates.
        $samples=[];
        foreach($concepts as $id=>$concept)if($concept['approved']<10){
            $samples[]=array_merge(['concept_id'=>$id],$concept);
            if(count($samples)>=100)break;
        }
        return response()->json(['ok'=>true,'data'=>[
            'exam'=>['slug'=>$exam->slug,'name'=>$exam->name_en,'revision'=>$exam->revision,'status'=>$exam->status],
            'taxonomy'=>['subjects'=>count($subjects),'masters'=>array_sum(array_map(fn($s)=>count($s['masters']),$subjects)),
                'categories'=>array_sum(array_map(fn($s)=>array_sum(array_map(fn($m)=>count($m['categories']),$s['masters'])),$subjects)),
                'concepts'=>$total],
            'question_coverage'=>[
                'approved_by_difficulty'=>$difficulty,
                'with_zero_approved_questions'=>$uncovered,
                'with_1_to_9_questions'=>$low,
                'with_10_plus_questions'=>$total-$uncovered-$low,
                'shortages_first_100'=>$samples,
            ],
            'publish_checks'=>['valid'=>count($issues)===0,'issues'=>$issues],
            'notes'=>[
                'The selected difficulty mix is fixed at Easy 20%, Medium 50%, Hard 30% for every active Subject.',
                'Question availability does not independently certify a Mock can publish. Mock Builder must validate allocation and reviewed question source.',
                'Questions, options and explanations retain their Hindi + English fields; taxonomy uses one original Hindi-or-English Name without translation.',
            ]
        ]])->header('Cache-Control','no-store');
    }

    public function dependencies(Exam $exam):JsonResponse
    {
        $counts=[
            'question_assignments'=>DB::table('question_exam_assignments')->where('exam_id',$exam->id)->count(),
            'approved_questions'=>DB::table('question_exam_assignments')->where('exam_id',$exam->id)->where('status','approved')->count(),
            'mocks'=>DB::table('mock_tests')->where('exam_id',$exam->id)->count(),
            'published_mocks'=>DB::table('mock_test_versions')->where('exam_id',$exam->id)->count(),
            'attempts'=>DB::table('test_attempts')->where('exam_id',$exam->id)->count(),
            'published_syllabus_versions'=>DB::table('exam_syllabus_versions')->where('exam_id',$exam->id)->count(),
        ];
        return response()->json(['ok'=>true,'data'=>[
            'counts'=>$counts,
            'action_guidance'=>'Do not reparent or delete used published taxonomy nodes. Versioned history and approved question mappings must remain stable.',
        ]])->header('Cache-Control','no-store');
    }

    public function applyDifficulty(Request $request,Exam $exam):JsonResponse
    {
        $d=$request->validate(['expected_revision'=>'required|integer|min:1',
            'reason'=>'required|string|min:8|max:250']);
        $count=DB::transaction(function()use($request,$exam,$d){
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if($locked->status==='archived')throw ValidationException::withMessages(['exam'=>'Archived exam is read-only.']);
            if((int)$locked->revision!==(int)$d['expected_revision'])
                throw ValidationException::withMessages(['expected_revision'=>'Exam changed in another session. Refresh first.']);
            $subjects=ExamSubject::where('exam_id',$exam->id)->where('is_active',true)
                ->where(fn($q)=>$q->where('easy_pct','!=',20)->orWhere('medium_pct','!=',50)->orWhere('hard_pct','!=',30))
                ->lockForUpdate()->get();
            foreach($subjects as $sub){
                $sub->easy_pct=20;$sub->medium_pct=50;$sub->hard_pct=30;
                $sub->revision++;$sub->save();
            }
            if($subjects->isNotEmpty()){
                $locked->revision++;$locked->save();
            }
            $this->audit->record((int)$request->user()->id,'taxonomy.difficulty_policy_applied',
                'exam',(string)$exam->id,
                ['changed_subjects'=>$subjects->count(),'policy'=>['easy'=>20,'medium'=>50,'hard'=>30],
                    'reason'=>$d['reason']],$request->attributes->get('request_id'));
            return $subjects->count();
        },3);
        return response()->json(['ok'=>true,'data'=>['updated_subjects'=>$count,'easy'=>20,'medium'=>50,'hard'=>30]]);
    }
}
