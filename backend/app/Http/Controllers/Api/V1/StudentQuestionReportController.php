<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\Exam;
use App\Models\QuestionExamAssignment;
use App\Models\QuestionReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
final class StudentQuestionReportController extends Controller {
    public function store(Request $request,Exam $exam,QuestionExamAssignment $assignment):JsonResponse {
        abort_unless($exam->status==='published' && (int)$assignment->exam_id===(int)$exam->id
            && $assignment->status==='approved',404);
        $d=$request->validate([
            'reason'=>'required|in:wrong_answer,translation,explanation,typo,image,other',
            'description'=>'nullable|string|max:2000',
        ]);
        $report=DB::transaction(function()use($assignment,$request,$d){
            // Serialize reports against this assignment to avoid simultaneous duplicate submissions.
            $locked=QuestionExamAssignment::whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status==='approved',404);
            $existing=QuestionReport::where('assignment_id',$locked->id)->where('reported_by',$request->user()->id)
                ->whereIn('status',['open','in_review'])->first();
            if($existing)return $existing;
            return QuestionReport::create([
                'assignment_id'=>$locked->id,'reported_by'=>$request->user()->id,
                'reason'=>$d['reason'],'description'=>$d['description']??null,'status'=>'open',
            ]);
        },3);
        return response()->json(['ok'=>true,'data'=>[
            'id'=>$report->id,'status'=>$report->status,'reason'=>$report->reason,
            'created_at'=>$report->created_at,
        ]],$report->wasRecentlyCreated?201:200);
    }
}
