<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\{Exam,CentralQuestionImportBatch,CentralQuestionImportRow};
use Illuminate\Support\Facades\DB;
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
    public function batches(Request $request,Exam $exam):JsonResponse
    {
        $p=$request->validate(['page'=>'sometimes|integer|min:1']);
        return response()->json(['ok'=>true,'data'=>CentralQuestionImportBatch::query()
            ->where('source_exam_id',$exam->id)->where('created_by',$request->user()->id)
            ->orderByDesc('id')->paginate(15,['id','filename','status','total_rows',
                'ready_rows','error_rows','processed_rows','new_questions','created_at'])])
            ->header('Cache-Control','private, no-store');
    }
    public function show(Request $request,Exam $exam,CentralQuestionImportBatch $batch):JsonResponse {
        abort_unless((int)$batch->source_exam_id===(int)$exam->id,404);
        abort_unless((int)$batch->created_by===(int)$request->user()->id,403);
        $d=$request->validate(['status'=>'sometimes|in:ready,invalid,skipped,processed',
            'search'=>'sometimes|string|max:80','row'=>'sometimes|integer|min:1']);
        $query=$batch->rows()->orderBy('row_no');
        if(!empty($d['status']))$query->where('status',$d['status']);
        if(isset($d['row']))$query->where('row_no',$d['row']);
        if(!empty($d['search'])){
            $term=addcslashes(trim($d['search']),"%_\\");
            $query->where('source','like','%'.$term.'%');
        }
        return response()->json(['ok'=>true,'data'=>$batch,
            'rows'=>$query->paginate(100)])->header('Cache-Control','private, no-store');
    }
    private function batchForUser(Request $request,Exam $exam,CentralQuestionImportBatch $batch):void
    {
        abort_unless((int)$batch->source_exam_id===(int)$exam->id,404);
        abort_unless((int)$batch->created_by===(int)$request->user()->id,403);
    }

    public function summary(Request $request,Exam $exam,CentralQuestionImportBatch $batch):JsonResponse
    {
        $this->batchForUser($request,$exam,$batch);
        $statuses=$batch->rows()->select('status',DB::raw('COUNT(*) as amount'))
            ->groupBy('status')->pluck('amount','status')->all();
        $previewCounts=[];$diff=['easy'=>0,'medium'=>0,'hard'=>0];
        $categoryStats=[];
        foreach($batch->rows()->orderBy('id')->cursor() as $row){
            if($row->status!=='ready')continue;
            $source=(array)$row->source;
            $difficulty=strtolower((string)($source['effective_difficulty']??$source['difficulty']??'medium'));
            if(isset($diff[$difficulty]))$diff[$difficulty]++;
            $category=(string)($source['category_code']??$source['category_topic_code']??'unmapped');
            $categoryStats[$category][$difficulty]=($categoryStats[$category][$difficulty]??0)+1;
            foreach((array)($row->resolved??[]) as $resolved){
                $key=(string)($resolved['preview']??'unknown');
                $previewCounts[$key]=($previewCounts[$key]??0)+1;
            }
        }
        $mixWarnings=[];
        foreach($categoryStats as $code=>$distribution) {
            $total=array_sum($distribution);
            if($total!==100)continue; // The 100-question category target is an editorial rule.
            foreach(['easy'=>20,'medium'=>50,'hard'=>30] as $difficulty=>$target)
                if(($distribution[$difficulty]??0)!==$target){
                    $mixWarnings[]=['category'=>$code,'actual'=>$distribution,'target'=>[
                        'easy'=>20,'medium'=>50,'hard'=>30]];
                    break;
                }
        }
        $counts=[
            'ready'=>(int)($statuses['ready']??0),
            'invalid'=>(int)($statuses['invalid']??0),
            'skipped'=>(int)($statuses['skipped']??0),
            'processed'=>(int)($statuses['processed']??0),
        ];
        return response()->json(['ok'=>true,'data'=>[
            'batch_id'=>$batch->id,'status'=>$batch->status,'total_rows'=>$batch->total_rows,
            'counts'=>$counts,'processing_percent'=>$batch->total_rows>0
                ?round(($counts['processed']+$counts['skipped']+$counts['invalid'])/$batch->total_rows*100,1):0,
            'preview_decisions'=>$previewCounts,'ready_difficulty'=>$diff,
            'difficulty_target'=>['easy'=>20,'medium'=>50,'hard'=>30],
            'category_mix_warnings'=>array_slice($mixWarnings,0,100),
            'production_submit'=>(bool)($batch->settings['production_submit']??false),
            'production_label'=>'Batch Approved — Automatic Checks Only (not independently verified)',
            'new_questions'=>$batch->new_questions,'shared_assignments'=>$batch->shared_assignments,
            'skipped_assignments'=>$batch->skipped_assignments,
            'guidance'=>'Technical validation is not factual verification. Student Question Reports remain available for corrections.'
        ]])->header('Cache-Control','private, no-store');
    }

    public function errorsCsv(Request $request,Exam $exam,CentralQuestionImportBatch $batch)
    {
        $this->batchForUser($request,$exam,$batch);
        return response()->streamDownload(static function()use($batch):void {
            $fp=fopen('php://output','w');fwrite($fp,"\xEF\xBB\xBF");
            fputcsv($fp,['Excel Row','Status','Issue']);
            foreach($batch->rows()->where('status','invalid')->orderBy('row_no')->cursor() as $row){
                $error=implode('; ',array_map('strval',(array)($row->errors??[])));
                // Avoid spreadsheet formula execution if imported data appears in an error.
                if(preg_match('/^[\s]*[=+\-@]/u',$error))$error="'".$error;
                fputcsv($fp,[(int)$row->row_no,'invalid',$error]);
            }
            fclose($fp);
        },'vertexexam-import-errors-'.$batch->id.'.csv',[
            'Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store',
            'X-Content-Type-Options'=>'nosniff'
        ]);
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
