<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\Exam;
use App\Models\QuestionImportBatch;
use App\Services\Questions\QuestionImportManager;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
final class QuestionImportController extends Controller {
    public function __construct(private readonly QuestionImportManager $imports){}
    public function stage(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate(['exam_subject_id'=>'required|integer|min:1',
            'file'=>'required|file|max:2048|mimes:csv,txt,json,xlsx']);
        try{$batch=$this->imports->stage($exam,(int)$d['exam_subject_id'],$d['file'],$request->user()->id);}
        catch(DomainException|\JsonException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        return response()->json(['ok'=>true,'data'=>$batch],201);
    }
    public function show(Exam $exam,QuestionImportBatch $batch):JsonResponse {
        abort_unless((int)$batch->exam_id===(int)$exam->id,404);
        return response()->json(['ok'=>true,'data'=>$batch,'rows'=>$batch->rows()->orderBy('row_no')->paginate(100)]);
    }
    public function commit(Request $request,Exam $exam,QuestionImportBatch $batch):JsonResponse {
        abort_unless((int)$batch->exam_id===(int)$exam->id,404);
        try{$updated=$this->imports->commit($batch,$request->user()->id);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        return response()->json(['ok'=>true,'data'=>$updated]);
    }
}
