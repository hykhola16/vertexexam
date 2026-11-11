<?php
namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\Exam;
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

final class TaxonomyImportController
{
    public function __construct(private readonly AuditWriter $audit) {}

    private static function cleanCode(string $code):string
    {
        $value=strtolower(trim($code));
        if(!preg_match('/^[a-z][a-z0-9_-]{1,79}$/D',$value))
            throw new DomainException('Stable code must start with a letter and use letters, digits, hyphens or underscores.');
        return $value;
    }
    private static function name(string $value):string
    {
        $value=trim($value);
        if($value==='' || (function_exists('mb_strlen')?mb_strlen($value,'UTF-8'):strlen($value))>160)
            throw new DomainException('Taxonomy names must be present and no longer than 160 characters.');
        return $value;
    }
    private static function columns(array $header):array
    {
        $normalized=[];
        foreach($header as $i=>$value) {
            $key=preg_replace('/[^a-z0-9]+/','_',strtolower(trim((string)$value)));
            if($key!=='')$normalized[$key]=$i;
        }
        return $normalized;
    }
    private function read(Request $request):array
    {
        $d=$request->validate(['file'=>'required|file|max:10240|mimes:xlsx']);
        $file=$d['file'];
        $reader=IOFactory::createReaderForFile($file->getRealPath());
        $reader->setReadDataOnly(true);
        $sheets=$reader->listWorksheetNames($file->getRealPath());
        $selected=in_array('445 Categories',$sheets,true)?'445 Categories':($sheets[0]??null);
        if(!$selected)throw ValidationException::withMessages(['file'=>'No worksheet found.']);
        $reader->setLoadSheetsOnly([$selected]);
        $book=$reader->load($file->getRealPath());
        try {
            $sheet=$book->getActiveSheet();$last=(int)$sheet->getHighestDataRow();
            if($last>2201)throw ValidationException::withMessages(['file'=>'Maximum 2,200 taxonomy rows per upload.']);
            $headers=self::columns($sheet->rangeToArray('A1:AF1',null,false,false)[0]);
            foreach(['subject','master_code','master_topic','category_code','diagnostic_category'] as $required)
                if(!isset($headers[$required]))
                    throw ValidationException::withMessages(['file'=>'Missing Excel column '.$required.'. Use 445 Categories or compatible sheet.']);
            $nodes=['subjects'=>[],'masters'=>[],'categories'=>[],'concepts'=>[]];
            $errors=[];$warnings=[];$rows=0;
            for($line=2;$line<=$last;$line++){
                $cells=$sheet->rangeToArray('A'.$line.':AF'.$line,null,false,false)[0];
                $cell=static function(array $keys)use($headers,$cells):string{
                    foreach($keys as $name)if(isset($headers[$name])){
                        $value=trim((string)($cells[$headers[$name]]??''));
                        if($value!=='')return $value;
                    }
                    return '';
                };
                if($cell(['subject'])==='' && $cell(['category_code'])==='')continue;
                $rows++;$rowErrors=[];
                try {
                    // One source-language name per node. No transliteration or English/Hindi pairing.
                    $subject=self::name($cell(['subject']));
                    // Never transliterate a Hindi source Name to invent an English label or code.
                    // Only ASCII subject names get readable codes; non-ASCII names use a stable hash.
                    $ascii=preg_match('/^[\\x20-\\x7E]+$/D',$subject)
                        ? strtolower(trim((string)preg_replace('/[^a-z0-9]+/i','-',$subject),'-'))
                        : '';
                    $subjectCode=self::cleanCode($cell(['subject_code']) ?: (
                        preg_match('/^[a-z][a-z0-9_-]{1,79}$/D',$ascii)
                            ? $ascii : 'subject-'.substr(hash('sha256',$subject),0,16)
                    ));
                    $masterCode=self::cleanCode($cell(['master_code']));
                    $categoryCode=self::cleanCode($cell(['category_code']));
                    $masterName=self::name($cell(['master_topic','master_topic_hi','master_topic_en','master_topic_english']));
                    $categoryName=self::name($cell(['diagnostic_category','diagnostic_category_hi',
                        'diagnostic_category_en','diagnostic_category_english']));
                    $defs=[
                        ['subjects',$subjectCode,null,$subject],
                        ['masters',$masterCode,$subjectCode,$masterName],
                        ['categories',$categoryCode,$masterCode,$categoryName],
                    ];
                    foreach($defs as [$level,$code,$parent,$originalName]){
                        if(isset($nodes[$level][$code])){
                            $old=$nodes[$level][$code];
                            if($old['parent']!==$parent || $old['name']!==$originalName)
                                throw new DomainException('Conflicting source name or parent for stable code '.$code);
                        }else {
                            $nodes[$level][$code]=[
                                'code'=>$code,
                                'source_code'=>$level==='subjects'
                                    ? ($cell(['subject_code']) ?: $subject)
                                    : ($level==='masters' ? $cell(['master_code']) : $cell(['category_code'])),
                                'parent'=>$parent,'name'=>$originalName,'row'=>$line,
                            ];
                        }
                    }
                    for($n=1;$n<=6;$n++){
                        $code=$cell(["micro_{$n}_code","micro_{$n}_stable_code"]);
                        $name=$cell(["micro_{$n}_name","micro_{$n}_name_hi",
                            "micro_{$n}_name_en","micro_{$n}_english_name"]);
                        if($code==='' && $name==='')continue;
                        if($code==='' || $name==='')throw new DomainException("Micro {$n} requires both Code and Name.");
                        $code=self::cleanCode($code);
                        $originalName=self::name($name);
                        if(isset($nodes['concepts'][$code])){
                            $old=$nodes['concepts'][$code];
                            if($old['parent']!==$categoryCode || $old['name']!==$originalName)
                                throw new DomainException('Conflicting original-language micro concept name or code '.$code);
                        }else {
                            $nodes['concepts'][$code]=[
                                'code'=>$code,'source_code'=>$cell(["micro_{$n}_code","micro_{$n}_stable_code"]),
                                'parent'=>$categoryCode,'name'=>$originalName,'row'=>$line,
                            ];
                        }
                    }
                    $expected=$cell(['micro_count']);
                    if($expected!=='' && is_numeric($expected)) {
                        $observed=0;
                        for($n=1;$n<=6;$n++)if($cell(["micro_{$n}_code"])!=='')$observed++;
                        if((int)$expected>$observed)
                            $errors[]=['row'=>$line,'errors'=>['Source lists '.$expected.' Micro Concepts but only '.$observed.' were supplied. Add all source codes before Draft Commit.']];
                    }
                }catch(DomainException $e){$rowErrors[]=$e->getMessage();}
                if($rowErrors)$errors[]=['row'=>$line,'errors'=>$rowErrors];
            }
            if($rows===0)throw ValidationException::withMessages(['file'=>'No taxonomy rows found.']);
            $existing=[];
            foreach(['subjects'=>'exam_subjects','masters'=>'exam_master_topics',
                     'categories'=>'exam_category_topics','concepts'=>'exam_micro_concepts'] as $level=>$table) {
                $examId=$request->attributes->get('taxonomy_exam_id');
                $ambiguous=DB::table($table)->where('exam_id',$examId)
                    ->select('code')->groupBy('code')->havingRaw('COUNT(*) > 1')->pluck('code')->all();
                foreach($ambiguous as $code)if(isset($nodes[$level][$code]))
                    $errors[]=['row'=>$nodes[$level][$code]['row'],
                        'errors'=>['Code '.$code.' is already used under multiple parents. Manual review required.']];
                $existing[$level]=DB::table($table)->where('exam_id',$examId)
                    ->get(['code','name_en','name_hi'])->keyBy('code')->toArray();
                foreach($nodes[$level] as $code=>$node){
                    if(!isset($existing[$level][$code]))continue;
                    $previous=$existing[$level][$code];
                    if($previous->name_hi!==$node['name'] && $previous->name_en!==$node['name'])
                        $errors[]=['row'=>$node['row'],'errors'=>[
                            'Existing '.$level.' code '.$code.' has a different name. Manual review required.']];
                }
            }
            $counts=[];
            foreach($nodes as $level=>$data){
                $counts[$level]=['total'=>count($data),'new'=>count(array_diff(array_keys($data),array_keys($existing[$level]))),'existing'=>count(array_intersect(array_keys($data),array_keys($existing[$level])))];
            }
            $sample=[];
            foreach($nodes as $level=>$group)foreach(array_slice(array_values($group),0,8) as $item){
                $sample[]=array_merge(['level'=>$level],$item);
            }
            return [
                'sheet'=>$selected,'source_rows'=>$rows,'nodes'=>$nodes,'counts'=>$counts,
                'sample_nodes'=>$sample,
                'errors'=>$errors,'warnings'=>array_slice($warnings,0,250),
                'notes'=>[
                    'Each Subject, Topic, Category and Micro Concept has one original Name, in the source language.',
                    'No translation or second language is required. Mixed Hindi and English XLSX names are preserved.',
                    'Legacy required database columns store the identical original literal for compatibility.',
                    'Stable technical codes are normalized separately; names are not transliterated.',
                    'Imported nodes remain draft-only with 0% weight until syllabus validation and publishing.',
                    'Questions, options and explanations remain under the existing Hindi + English question-bank rules.',
                ],
            ];
        }finally{$book->disconnectWorksheets();unset($book);}
    }

    public function stage(Request $request,Exam $exam):JsonResponse
    {
        abort_if($exam->status==='archived',422,'Archived exam cannot accept a taxonomy import.');
        $request->attributes->set('taxonomy_exam_id',$exam->id);
        try{$preview=$this->read($request);}
        catch(DomainException $e){throw ValidationException::withMessages(['file'=>$e->getMessage()]);}
        $file=$request->file('file');
        $id=DB::table('exam_taxonomy_import_batches')->insertGetId([
            'exam_id'=>$exam->id,'created_by'=>$request->user()->id,'base_revision'=>$exam->revision,
            'filename'=>substr(basename((string)$file->getClientOriginalName()),0,200),
            'sha256'=>hash_file('sha256',$file->getRealPath()),'status'=>'staged',
            'preview_json'=>json_encode($preview,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
            'expires_at'=>now()->addDay(),'created_at'=>now(),'updated_at'=>now()
        ]);
        $this->audit->record((int)$request->user()->id,'taxonomy.import_staged',
            'exam',(string)$exam->id,['batch'=>$id,'rows'=>$preview['source_rows'],
                'error_count'=>count($preview['errors'])],$request->attributes->get('request_id'));
        unset($preview['nodes']); // Preview panel does not need all full rows in response.
        return response()->json(['ok'=>true,'data'=>['batch_id'=>$id,'preview'=>$preview]],201)->header('Cache-Control','no-store');
    }
    public function show(Request $request,Exam $exam,int $batch):JsonResponse
    {
        $row=DB::table('exam_taxonomy_import_batches')->where('id',$batch)->where('exam_id',$exam->id)
            ->where('created_by',$request->user()->id)->first();
        if(!$row)abort(404);
        $preview=json_decode($row->preview_json,true,512,JSON_THROW_ON_ERROR);
        unset($preview['nodes']);
        return response()->json(['ok'=>true,'data'=>['batch_id'=>$row->id,
            'status'=>$row->status,'expires_at'=>$row->expires_at,'preview'=>$preview]])
            ->header('Cache-Control','no-store');
    }
    public function commit(Request $request,Exam $exam,int $batch):JsonResponse
    {
        $d=$request->validate(['expected_revision'=>'required|integer|min:1',
            'reason'=>'required|string|min:8|max:250']);
        $counts=DB::transaction(function()use($request,$exam,$batch,$d){
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if($locked->status==='archived'||(int)$locked->revision!==(int)$d['expected_revision'])
                throw ValidationException::withMessages(['expected_revision'=>'Exam archived or updated elsewhere. Refresh and restage.']);
            $entry=DB::table('exam_taxonomy_import_batches')->where('id',$batch)->where('exam_id',$exam->id)
                ->where('created_by',$request->user()->id)->lockForUpdate()->first();
            if(!$entry || $entry->status!=='staged'||now()->greaterThan($entry->expires_at)
                ||(int)$entry->base_revision!==(int)$locked->revision)
                throw ValidationException::withMessages(['batch'=>'Staged import expired, already committed or stale. Upload again.']);
            $preview=json_decode($entry->preview_json,true,512,JSON_THROW_ON_ERROR);
            if($preview['errors'])throw ValidationException::withMessages(['batch'=>'Fix all import conflicts before committing.']);
            $ids=['subjects'=>[],'masters'=>[],'categories'=>[],'concepts'=>[]];$created=0;
            foreach(['subjects'=>'exam_subjects','masters'=>'exam_master_topics','categories'=>'exam_category_topics','concepts'=>'exam_micro_concepts'] as $level=>$table){
                foreach($preview['nodes'][$level] as $code=>$node){
                    $existing=DB::table($table)->where('exam_id',$exam->id)->where('code',$code)->first();
                    $parent=$node['parent'];
                    $parentId=$level==='subjects'?null:($level==='masters'?($ids['subjects'][$parent]??null)
                         :($level==='categories'?($ids['masters'][$parent]??null):($ids['categories'][$parent]??null)));
                    if($level!=='subjects'&&!$parentId)throw ValidationException::withMessages(['batch'=>'Missing parent in staged data: '.$parent]);
                    if($existing){
                        $actual=$level==='masters'?$existing->exam_subject_id:($level==='categories'?$existing->master_topic_id:($level==='concepts'?$existing->category_topic_id:null));
                        if(($parentId!==null && (int)$actual!==(int)$parentId)
                            ||($existing->name_hi!==$node['name'] && $existing->name_en!==$node['name']))
                            throw ValidationException::withMessages(['batch'=>'Existing node conflict: '.$code]);
                        $ids[$level][$code]=(int)$existing->id;continue;
                    }
                    // Existing NOT-NULL legacy columns receive the same original literal.
                    // This is storage compatibility, not a translated second name.
                    $row=['exam_id'=>$exam->id,'code'=>$code,'name_en'=>$node['name'],
                        'name_hi'=>$node['name'],'weight_bps'=>0,'sort_order'=>count($ids[$level])*10,
                        'is_active'=>true,'revision'=>1,'created_at'=>now(),'updated_at'=>now()];
                    if($level==='subjects')$row+=['easy_pct'=>20,'medium_pct'=>50,'hard_pct'=>30];
                    if($level==='masters')$row['exam_subject_id']=$parentId;
                    if($level==='categories'){
                        $row['master_topic_id']=$parentId;
                        $row['exam_subject_id']=DB::table('exam_master_topics')->where('id',$parentId)->value('exam_subject_id');
                    }
                    if($level==='concepts'){
                        $row['category_topic_id']=$parentId;
                        $row['exam_subject_id']=DB::table('exam_category_topics')->where('id',$parentId)->value('exam_subject_id');
                    }
                    $ids[$level][$code]=DB::table($table)->insertGetId($row);
                    $created++;
                }
            }
            if($created){$locked->revision++;$locked->save();}
            DB::table('exam_taxonomy_import_batches')->where('id',$entry->id)->update([
                'status'=>'committed','committed_at'=>now(),'updated_at'=>now()
            ]);
            $this->audit->record((int)$request->user()->id,'taxonomy.import_committed',
                'exam',(string)$exam->id,['batch_id'=>$entry->id,'created_nodes'=>$created,
                    'reason'=>$d['reason']],$request->attributes->get('request_id'));
            return ['created_nodes'=>$created,'exam_revision'=>$locked->revision];
        },3);
        return response()->json(['ok'=>true,'data'=>$counts])->header('Cache-Control','no-store');
    }
}
