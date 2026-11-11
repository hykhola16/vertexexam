<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\Exam;
use App\Models\QuestionExamAssignment;
use App\Services\Questions\QuestionManager;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
final class QuestionBankController extends Controller {
    public function __construct(private readonly QuestionManager $manager){}
    private function rules(bool $revision=false):array {
        $r=[
            'stem_en'=>'nullable|string|max:20000','stem_hi'=>'nullable|string|max:20000',
            'explanation_en'=>'nullable|string|max:20000','explanation_hi'=>'nullable|string|max:20000',
            'options'=>'required|array|min:4|max:5','options.*.label'=>'required|string|size:1|in:A,B,C,D,E',
            'options.*.media_asset_id'=>'nullable|integer|exists:media_assets,id',
            'options.*.text_en'=>'nullable|string|max:10000','options.*.text_hi'=>'nullable|string|max:10000',
            'correct_label'=>'required|in:A,B,C,D,E','metadata'=>'sometimes|array',
        ];
        if(!$revision)$r+=[
            'exam_subject_id'=>'required|integer|min:1','exam_micro_concept_id'=>'nullable|integer|min:1',
            'effective_difficulty'=>'required|in:easy,medium,hard',
            'expected_seconds'=>'nullable|integer|min:1|max:7200',
            'source_metadata'=>'sometimes|array','misconception_tags'=>'sometimes|array|max:20',
            'misconception_tags.*'=>'string|max:120',
        ];
        return $r;
    }
    public function index(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate(['status'=>'sometimes|in:draft,in_review,approved,rejected,archived',
            'difficulty'=>'sometimes|in:easy,medium,hard','exam_subject_id'=>'sometimes|integer|min:1',
            'per_page'=>'sometimes|integer|min:1|max:100']);
        $query=QuestionExamAssignment::query()->where('exam_id',$exam->id)->with(['revision.options']);
        if(isset($d['status']))$query->where('status',$d['status']);
        if(isset($d['difficulty']))$query->where('effective_difficulty',$d['difficulty']);
        if(isset($d['exam_subject_id']))$query->where('exam_subject_id',$d['exam_subject_id']);
        return response()->json(['ok'=>true,'data'=>$query->orderByDesc('id')->paginate($d['per_page']??25)]);
    }
    public function store(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate($this->rules());
        try{$row=$this->manager->create($exam,$d,$request->user()->id);}
        catch(DomainException $e){return $this->error($e);}
        return response()->json(['ok'=>true,'data'=>$row],201);
    }
    public function show(Exam $exam,QuestionExamAssignment $assignment):JsonResponse {
        abort_unless((int)$assignment->exam_id===(int)$exam->id,404);
        return response()->json(['ok'=>true,'data'=>$assignment->load(['revision.options','question.revisions'])]);
    }
    public function revise(Request $request,Exam $exam,QuestionExamAssignment $assignment):JsonResponse {
        abort_unless((int)$assignment->exam_id===(int)$exam->id,404);
        $d=$request->validate($this->rules(true));
        try{$row=$this->manager->revise($exam,$assignment,$d,$request->user()->id);}
        catch(DomainException $e){return $this->error($e);}
        return response()->json(['ok'=>true,'data'=>$row]);
    }
    public function reviseMapping(Request $request,Exam $exam,QuestionExamAssignment $assignment):JsonResponse {
        abort_unless((int)$assignment->exam_id===(int)$exam->id,404);
        $d=$request->validate(['exam_subject_id'=>'sometimes|integer|min:1',
            'exam_micro_concept_id'=>'nullable|integer|min:1',
            'effective_difficulty'=>'sometimes|in:easy,medium,hard',
            'expected_seconds'=>'nullable|integer|min:1|max:7200',
            'source_metadata'=>'sometimes|array','misconception_tags'=>'sometimes|array|max:20',
            'misconception_tags.*'=>'string|max:120']);
        try{$row=$this->manager->reviseMapping($exam,$assignment,$d,$request->user()->id);}
        catch(DomainException $e){return $this->error($e);}
        return response()->json(['ok'=>true,'data'=>$row]);
    }
    public function submit(Request $request,Exam $exam,QuestionExamAssignment $assignment):JsonResponse {
        abort_unless((int)$assignment->exam_id===(int)$exam->id,404);
        try{$row=$this->manager->submit($exam,$assignment,$request->user()->id);}
        catch(DomainException $e){return $this->error($e);}
        return response()->json(['ok'=>true,'data'=>$row]);
    }
    public function review(Request $request,Exam $exam,QuestionExamAssignment $assignment):JsonResponse {
        abort_unless((int)$assignment->exam_id===(int)$exam->id,404);
        $d=$request->validate(['action'=>'required|in:approve,reject','reason'=>'nullable|string|max:4000']);
        try{$row=$this->manager->review($exam,$assignment,$d['action'],$request->user()->id,$d['reason']??null);}
        catch(DomainException $e){return $this->error($e);}
        return response()->json(['ok'=>true,'data'=>$row]);
    }
    public function share(Request $request,Exam $exam,QuestionExamAssignment $assignment):JsonResponse {
        abort_unless((int)$assignment->exam_id===(int)$exam->id,404);
        $d=$request->validate(['target_exam_id'=>['required','integer',Rule::exists('exams','id')],
            'exam_subject_id'=>'required|integer|min:1','exam_micro_concept_id'=>'nullable|integer|min:1',
            'effective_difficulty'=>'required|in:easy,medium,hard','expected_seconds'=>'nullable|integer|min:1|max:7200']);
        try{$row=$this->manager->share($assignment,Exam::findOrFail($d['target_exam_id']),$d,$request->user()->id);}
        catch(DomainException $e){return $this->error($e);}
        return response()->json(['ok'=>true,'data'=>$row],201);
    }
    public function archive(Request $request,Exam $exam,QuestionExamAssignment $assignment):JsonResponse {
        abort_unless((int)$assignment->exam_id===(int)$exam->id,404);
        try{$row=$this->manager->archive($exam,$assignment,$request->user()->id);}
        catch(DomainException $e){return $this->error($e);}
        return response()->json(['ok'=>true,'data'=>$row]);
    }
    private function error(DomainException $e):JsonResponse {
        return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);
    }
}
