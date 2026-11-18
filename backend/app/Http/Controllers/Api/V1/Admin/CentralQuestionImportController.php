<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\{Exam,CentralQuestionImportBatch,CentralQuestionImportRow};
use Illuminate\Support\Facades\DB;
use App\Services\Questions\CentralQuestionImportService;
use App\Services\Questions\CentralImportDifficultyPolicy;
use App\Services\Questions\PatternManager;
use App\Jobs\StageCentralQuestionImport;
use App\Services\Questions\QuestionImportPolicy;
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
final class CentralQuestionImportController extends Controller {
    public function __construct(private readonly CentralQuestionImportService $imports,
        private readonly CentralImportDifficultyPolicy $difficultyPolicy,
        private readonly PatternManager $patterns){}
    public function stage(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate(['file'=>'required|file|max:10240|mimes:csv,txt,json,xlsx',
            'target_exam_ids'=>'required|array|min:1|max:30','target_exam_ids.*'=>'required|integer|min:1|distinct',
            'default_subject_id'=>'nullable|integer|min:1','partial_import'=>'sometimes|boolean',
            'question_type'=>'sometimes|in:normal,pyq',
            'production_submit'=>'sometimes|boolean',
            'production_reason'=>'required_if:production_submit,1|nullable|string|min:10|max:250']);
        try{$batch=$this->imports->stage($exam,$d['file'],$d['target_exam_ids'],$request->user()->id,$d);}
        catch(DomainException|\JsonException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        return response()->json(['ok'=>true,'data'=>$batch],201);
    }
    public function template(Request $request,Exam $exam)
    {
        $type=$request->validate(['question_type'=>'required|in:normal,pyq'])['question_type'];
        $headers=QuestionImportPolicy::FULL_COLUMNS;
        if((int)($this->patterns->current($exam)?->answer_choice_count)===5){
            array_splice($headers,array_search('correct_label',$headers,true),0,['option_e_hi']);
            array_splice($headers,array_search('explanation_en',$headers,true),0,['option_e_en']);
        }
        if($type==='pyq')array_push($headers,'year','shift');
        $taxonomy=DB::table('exam_micro_concepts as concept')
            ->join('exam_category_topics as category','category.id','=','concept.category_topic_id')
            ->join('exam_master_topics as master','master.id','=','category.master_topic_id')
            ->join('exam_subjects as subject','subject.id','=','master.exam_subject_id')
            ->where('subject.exam_id',$exam->id)
            ->orderBy('subject.sort_order')->orderBy('master.sort_order')
            ->orderBy('category.sort_order')->orderBy('concept.sort_order')
            ->get([
                'subject.code as subject_code','subject.name_en as subject_name_en','subject.name_hi as subject_name_hi',
                'master.code as master_topic_code','master.name_en as master_topic_name_en','master.name_hi as master_topic_name_hi',
                'category.code as category_code','category.name_en as category_name_en','category.name_hi as category_name_hi',
                'concept.code as micro_concept_code','concept.name_en as micro_concept_name_en','concept.name_hi as micro_concept_name_hi',
            ]);
        $book=new Spreadsheet();$questions=$book->getActiveSheet();$questions->setTitle('Questions');
        $questions->fromArray($headers,null,'A1');$questions->freezePane('A2');
        $questions->getStyle('A1:'.$questions->getHighestColumn().'1')->getFont()->setBold(true);
        for($index=1;$index<=count($headers);$index++)
            $questions->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setWidth(22);
        $reference=$book->createSheet();$reference->setTitle('Taxonomy Reference');
        $taxonomyHeaders=array_slice(QuestionImportPolicy::FULL_COLUMNS,0,12);
        $reference->fromArray($taxonomyHeaders,null,'A1');
        foreach($taxonomy as $index=>$row)$reference->fromArray(array_values((array)$row),null,'A'.($index+2));
        $reference->freezePane('A2');$reference->getStyle('A1:L1')->getFont()->setBold(true);
        $instructions=$book->createSheet();$instructions->setTitle('Instructions');
        $instructions->fromArray([
            ['VertexExam question import','Rule'],
            ['Question type',strtoupper($type)],
            ['Taxonomy','All code and Hindi/English name columns are required.'],
            ['English subject','Only English question, options and explanation are stored; Hindi content is ignored.'],
            ['Hindi subject','Only Hindi question, options and explanation are stored; English content is ignored.'],
            ['Other subjects','Hindi and English question, options and explanation are both required.'],
            ['Difficulty','easy = 30 seconds, medium = 60 seconds, hard = 100 seconds.'],
            ['Correct answer','Use A, B, C, D (or E only when the published exam pattern has five real answers).'],
            ['Fingerprint','Generated by the server; do not add a question_fingerprint column.'],
            ['PYQ', $type==='pyq'?'Year is required; shift is optional when the paper has no shift.':'Year and shift are not accepted for Normal uploads.'],
        ],null,'A1');
        $instructions->getStyle('A1:B1')->getFont()->setBold(true);
        $instructions->getColumnDimension('A')->setWidth(24);$instructions->getColumnDimension('B')->setWidth(95);
        $book->setActiveSheetIndex(0);
        $filename='vertexexam-'.$exam->slug.'-'.$type.'-questions.xlsx';
        return response()->streamDownload(static function()use($book):void {
            (new Xlsx($book))->save('php://output');$book->disconnectWorksheets();
        },$filename,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    public function batches(Request $request,Exam $exam):JsonResponse
    {
        $p=$request->validate(['page'=>'sometimes|integer|min:1']);
        return response()->json(['ok'=>true,'data'=>CentralQuestionImportBatch::query()
            ->where('source_exam_id',$exam->id)->where('created_by',$request->user()->id)
            // The import screen is a recent-activity summary, not the full
            // audit history. Keep the complete history available through the
            // batch id/API, while showing only the latest five here.
            ->orderByDesc('id')->paginate(5,['id','filename','status','total_rows',
                'ready_rows','error_rows','processed_rows','new_questions','created_at'])])
            ->header('Cache-Control','private, no-store');
    }
    public function show(Request $request,Exam $exam,CentralQuestionImportBatch $batch):JsonResponse {
        abort_unless((int)$batch->source_exam_id===(int)$exam->id,404);
        abort_unless((int)$batch->created_by===(int)$request->user()->id,403);
        $d=$request->validate(['status'=>'sometimes|in:pending,ready,invalid,skipped,processed',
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
        $uploadedDiff=['easy'=>0,'medium'=>0,'hard'=>0];
        // Background progress polling is frequent; avoid scanning/decrypting 5,000
        // large bilingual JSON rows every three seconds while queue jobs are active.
        $stable=in_array($batch->status,['staged','completed','completed_with_errors'],true);
        if($stable)foreach($batch->rows()->whereNotIn('status',['skipped'])->cursor() as $row){
            $source=(array)$row->source;
            $difficulty=strtolower((string)($source['effective_difficulty']??$source['difficulty']??'medium'));
            if(isset($uploadedDiff[$difficulty]))$uploadedDiff[$difficulty]++;
            if(in_array($row->status,['ready','processed'],true)&&isset($diff[$difficulty]))$diff[$difficulty]++;
            if(!in_array($row->status,['ready','processed'],true))continue;
            foreach((array)($row->resolved??[]) as $resolved){
                $key=(string)($resolved['preview']??'unknown');
                $previewCounts[$key]=($previewCounts[$key]??0)+1;
            }
        }
        $mix=$stable?$this->difficultyPolicy->inspect($batch):[
            'warnings'=>[],'production_blockers'=>[],'partial_categories'=>[]];
        $mixWarnings=$mix['warnings'];
        $counts=[
            'pending'=>(int)($statuses['pending']??0),
            'ready'=>(int)($statuses['ready']??0),
            'invalid'=>(int)($statuses['invalid']??0),
            'skipped'=>(int)($statuses['skipped']??0),
            'processed'=>(int)($statuses['processed']??0),
        ];
        return response()->json(['ok'=>true,'data'=>[
            'batch_id'=>$batch->id,'status'=>$batch->status,'total_rows'=>$batch->total_rows,
            'counts'=>$counts,'processing_percent'=>$batch->total_rows>0
                ?round((($batch->status==='preparing'||$batch->status==='failed')
                    ?$counts['ready']+$counts['invalid']
                    :$counts['processed']+$counts['skipped']+$counts['invalid'])/$batch->total_rows*100,1):0,
            'preview_decisions'=>$previewCounts,'uploaded_difficulty'=>$uploadedDiff,
            'ready_difficulty'=>$diff,
            'difficulty_target'=>null,
            'category_mix_warnings'=>array_slice($mixWarnings,0,100),
            // With no ready rows the failure is structural validation, not a difficulty-mix
            // failure. Keep the real row errors visible instead of showing a false 20/50/30 alert.
            'category_mix_blockers'=>$counts['ready']+$counts['processed']>0
                ?array_slice($mix['production_blockers'],0,100):[],
            'partial_category_groups'=>array_slice($mix['partial_categories'],0,100),
            'last_error'=>$batch->last_error,
            'production_submit'=>(bool)($batch->settings['production_submit']??false),
            'production_label'=>'Batch Approved — Automatic Checks Only (not independently verified)',
            'new_questions'=>$batch->new_questions,'shared_assignments'=>$batch->shared_assignments,
            'skipped_assignments'=>$batch->skipped_assignments,
            'guidance'=>'Technical validation is not factual verification. Student Question Reports remain available for corrections.'
        ]])->header('Cache-Control','private, no-store');
    }

    public function resumeStaging(Request $request,Exam $exam,CentralQuestionImportBatch $batch):JsonResponse
    {
        $this->batchForUser($request,$exam,$batch);
        try{$fresh=$this->imports->resumeStaging($batch,$request->user()->id);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        StageCentralQuestionImport::dispatch((int)$fresh->id,$request->user()->id);
        return response()->json(['ok'=>true,'data'=>$fresh->refresh()]);
    }

    public function recheckInvalid(Request $request,Exam $exam,CentralQuestionImportBatch $batch):JsonResponse
    {
        $this->batchForUser($request,$exam,$batch);
        try{$fresh=$this->imports->recheckInvalidRows($batch,$request->user()->id);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        return response()->json(['ok'=>true,'data'=>$fresh]);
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
