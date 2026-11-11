<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\{Exam,CentralQuestionImportBatch,CentralQuestionImportRow};
use App\Services\Questions\CentralQuestionImportService;
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
final class CentralQuestionImportController extends Controller {
    public function __construct(private readonly CentralQuestionImportService $imports){}
    public function stage(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate(['file'=>'required|file|max:10240|mimes:csv,txt,json,xlsx',
            'target_exam_ids'=>'required|array|min:1|max:30','target_exam_ids.*'=>'required|integer|min:1|distinct',
            'default_subject_id'=>'nullable|integer|min:1','partial_import'=>'sometimes|boolean',
            'production_submit'=>'sometimes|boolean',
            'production_reason'=>'required_if:production_submit,1|nullable|string|min:10|max:250']);
        try{$batch=$this->imports->stage($exam,$d['file'],$d['target_exam_ids'],$request->user()->id,$d);}
        catch(DomainException|\JsonException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        return response()->json(['ok'=>true,'data'=>$batch],201);
    }
    public function show(Request $request,Exam $exam,CentralQuestionImportBatch $batch):JsonResponse {
        abort_unless((int)$batch->source_exam_id===(int)$exam->id,404);
        abort_unless((int)$batch->created_by===(int)$request->user()->id,403);
        return response()->json(['ok'=>true,'data'=>$batch,'rows'=>$batch->rows()->orderBy('row_no')->paginate(100)]);
    }
    public function edit(Request $request,Exam $exam,CentralQuestionImportBatch $batch,CentralQuestionImportRow $row):JsonResponse {
        abort_unless((int)$batch->source_exam_id===(int)$exam->id,404);
        $d=$request->validate(['source'=>'required|array']);
        try{$result=$this->imports->editRow($batch,$row,$d['source'],$request->user()->id);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        return response()->json(['ok'=>true,'data'=>$result]);
    }
    public function skip(Request $request,Exam $exam,CentralQuestionImportBatch $batch,CentralQuestionImportRow $row):JsonResponse {
        abort_unless((int)$batch->source_exam_id===(int)$exam->id,404);
        try{$updated=$this->imports->skipRow($batch,$row,$request->user()->id);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        return response()->json(['ok'=>true,'data'=>$updated]);
    }
    public function commit(Request $request,Exam $exam,CentralQuestionImportBatch $batch):JsonResponse {
        abort_unless((int)$batch->source_exam_id===(int)$exam->id,404);
        $request->validate(['confirm_production'=>'sometimes|boolean']);
        if(!empty($batch->settings['production_submit']) && !$request->boolean('confirm_production'))
            return response()->json(['ok'=>false,'error'=>'CONFIRM_BATCH_PRODUCTION_REQUIRED'],422);
        try{$result=$this->imports->submit($batch,$request->user()->id);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        return response()->json(['ok'=>true,'data'=>$result]);
    }
}
