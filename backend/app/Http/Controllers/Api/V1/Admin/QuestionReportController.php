<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\Exam;
use App\Models\QuestionExamAssignment;
use App\Models\QuestionReport;
use App\Models\QuestionRevision;
use App\Models\QuestionRevisionMedia;
use App\Models\MediaAsset;
use App\Services\AuditWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
final class QuestionReportController extends Controller {
    public function __construct(private readonly AuditWriter $audit){}
    public function reports(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate(['status'=>'sometimes|in:open,in_review,resolved,dismissed','per_page'=>'sometimes|integer|min:1|max:100']);
        $q=QuestionReport::whereHas('assignment',fn($query)=>$query->where('exam_id',$exam->id));
        if(isset($d['status']))$q->where('status',$d['status']);
        return response()->json(['ok'=>true,'data'=>$q->orderByDesc('id')->paginate($d['per_page']??25)]);
    }
    public function resolve(Request $request,Exam $exam,QuestionReport $report):JsonResponse {
        abort_unless(QuestionExamAssignment::whereKey($report->assignment_id)->where('exam_id',$exam->id)->exists(),404);
        $d=$request->validate(['status'=>'required|in:in_review,resolved,dismissed',
            'resolution'=>'required|string|max:5000']);
        $report->status=$d['status'];$report->resolution=$d['resolution'];$report->resolved_by=$request->user()->id;$report->save();
        $this->audit->record($request->user()->id,'question_report.update','question_report',(string)$report->id,['status'=>$report->status]);
        return response()->json(['ok'=>true,'data'=>$report]);
    }
}
