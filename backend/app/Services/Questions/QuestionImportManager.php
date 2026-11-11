<?php
namespace App\Services\Questions;
use App\Domain\QuestionBank\QuestionPayload;
use App\Domain\QuestionBank\QuestionFingerprint;
use App\Models\QuestionRevision;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\QuestionExamAssignment;
use App\Models\QuestionImportBatch;
use App\Models\QuestionImportRow;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
final class QuestionImportManager {
    public function __construct(private readonly ImportFileReader $reader,private readonly QuestionManager $manager,private readonly PatternManager $patterns){}
    public function stage(Exam $exam,int $subjectId,UploadedFile $file,int $actor):QuestionImportBatch {
        if($exam->status!=='published')throw new DomainException('PUBLISHED_EXAM_REQUIRED');
        if(!ExamSubject::whereKey($subjectId)->where('exam_id',$exam->id)->where('is_active',true)->exists())throw new DomainException('SUBJECT_NOT_IN_EXAM');
        $pattern=$this->patterns->current($exam);
        if(!$pattern)throw new DomainException('PUBLISHED_PATTERN_REQUIRED');
        $source=$this->reader->read($file);
        if(!$source)throw new DomainException('EMPTY_IMPORT');
        return DB::transaction(function()use($exam,$subjectId,$file,$actor,$source){
            // Pin the active syllabus/pattern together under the same EXAM lock.
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if($locked->status!=='published'||!$locked->published_syllabus_version_id)
                throw new DomainException('PUBLISHED_EXAM_REQUIRED');
            $pattern=$this->patterns->current($locked);
            if(!$pattern)throw new DomainException('PUBLISHED_PATTERN_REQUIRED');
            $this->manager->validateTaxonomyForImport($locked,$subjectId,null);
            $batch=QuestionImportBatch::create([
                'exam_id'=>$exam->id,'exam_subject_id'=>$subjectId,'created_by'=>$actor,
                'source_filename'=>substr(basename($file->getClientOriginalName()),0,200),
                'upload_sha256'=>hash_file('sha256',$file->getRealPath()),'status'=>'staged',
                'staged_syllabus_version_id'=>$locked->published_syllabus_version_id,
                'staged_pattern_version_id'=>$pattern->id,
                'total_rows'=>count($source),
            ]);
            $valid=0;$invalid=0;$seen=[];
            foreach($source as $i=>$sourceRow){
                $errors=[];$payload=[];
                try{
                    if(isset($sourceRow['exam_code'])&&$sourceRow['exam_code']!==''&&$sourceRow['exam_code']!==$exam->slug)throw new DomainException('IMPORT_EXAM_CODE_MISMATCH');
                    if(isset($sourceRow['exam_subject_id'])&&$sourceRow['exam_subject_id']!==''&&(int)$sourceRow['exam_subject_id']!==$subjectId)throw new DomainException('IMPORT_EXAM_SUBJECT_MISMATCH');
                    $payload=$this->rowToPayload($sourceRow,$subjectId);
                    if(!in_array($payload['effective_difficulty'],['easy','medium','hard'],true))throw new DomainException('INVALID_DIFFICULTY');
                    $this->manager->validateTaxonomyForImport($exam,$subjectId,$payload['exam_micro_concept_id']);
                    $normalized=QuestionPayload::normalize($payload,$pattern->fifth_option_mode,(int)$pattern->answer_choice_count);
                    if($payload['exam_micro_concept_id']===null)
                        throw new DomainException('CONCEPT_MAPPING_REQUIRED_FOR_APPROVAL');
                    $key=QuestionFingerprint::identity($normalized);
                    if(isset($seen[$key]))throw new DomainException('DUPLICATE_IN_THIS_BATCH');
                    if(\App\Models\QuestionExamAssignment::where('exam_id',$locked->id)
                        ->where('status','!=','archived')->whereHas('revision',
                            fn($q)=>$q->where('identity_sha256',$key)
                                ->orWhere('content_sha256',QuestionPayload::digest($normalized)))->exists())
                        throw new DomainException('DUPLICATE_IN_EXAM');
                    $seen[$key]=true;$valid++;
                }catch(\Throwable $e){$errors[]=$e instanceof DomainException?$e->getMessage():'INVALID_ROW';$invalid++;}
                QuestionImportRow::create(['batch_id'=>$batch->id,'row_no'=>$i+2,'status'=>$errors?'invalid':'valid',
                    'payload'=>$payload?:$sourceRow,'errors'=>$errors]);
            }
            $batch->valid_rows=$valid;$batch->invalid_rows=$invalid;$batch->save();
            return $batch;
        },3);
    }
    public function commit(QuestionImportBatch $batch,int $actor):QuestionImportBatch {
        // Entire <=500 row commit is one DB transaction. Roll back EVERY row on failure.
        // Row-level drafts are not published; independent reviewer approval follows.
        return DB::transaction(function()use($batch,$actor){
            $row=QuestionImportBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if($row->created_by!==$actor)throw new DomainException('IMPORT_OWNERSHIP_REQUIRED');
            if($row->status==='committed')return $row;
            if($row->status!=='staged'||$row->invalid_rows>0)throw new DomainException('IMPORT_NOT_READY');
            $exam=Exam::whereKey($row->exam_id)->lockForUpdate()->firstOrFail();
            $pattern=$this->patterns->current($exam);
            if(!$pattern)throw new DomainException('PUBLISHED_PATTERN_REQUIRED');
            if((int)$row->staged_pattern_version_id!==(int)$pattern->id
                ||(int)$row->staged_syllabus_version_id!==(int)$exam->published_syllabus_version_id)
                throw new DomainException('IMPORT_CONTEXT_CHANGED_RESTAGE');
            if($row->total_rows<1)throw new DomainException('EMPTY_IMPORT');
            $count=0;
            foreach(QuestionImportRow::where('batch_id',$row->id)->orderBy('row_no')->get() as $record){
                if($record->status!=='valid')throw new DomainException('INVALID_IMPORT_ROW');
                $created=$this->manager->create($exam,$record->payload,$actor);
                $record->status='imported';$record->created_question_id=$created->question_id;$record->save();$count++;
            }
            if($count!==(int)$row->total_rows)throw new DomainException('IMPORT_ROW_COUNT_MISMATCH');
            $row->status='committed';$row->imported_rows=$count;$row->save();return $row->refresh();
        },3);
    }
    public function rowToPayload(array $r,int $subjectId):array {
        if(isset($r['options'])&&is_string($r['options']))$r['options']=json_decode($r['options'],true,512,JSON_THROW_ON_ERROR);
        $options=$r['options']??null;
        if(!is_array($options)){
            $options=[];
            foreach(['A','B','C','D','E'] as $letter){
                $en=trim((string)($r['option_'.strtolower($letter).'_en']??''));
                $hi=trim((string)($r['option_'.strtolower($letter).'_hi']??''));
                if($en!==''||$hi!==''){
                    $option=['label'=>$letter,'text_en'=>$en,'text_hi'=>$hi];
                    $media=$r['option_'.strtolower($letter).'_media_asset_id']??null;
                    if($media!==null&&$media!=='')$option['media_asset_id']=$media;
                    $options[]=$option;
                }
            }
        }
        $metadata=[];
        foreach(['stem_media_asset_id','explanation_media_asset_id'] as $mediaField){
            if(isset($r[$mediaField])&&$r[$mediaField]!=='')$metadata[$mediaField]=$r[$mediaField];
        }
        return ['metadata'=>$metadata,'exam_subject_id'=>$subjectId,
            'exam_micro_concept_id'=>isset($r['exam_micro_concept_id'])&&$r['exam_micro_concept_id']!==''?(int)$r['exam_micro_concept_id']:null,
            'stem_en'=>$r['stem_en']??null,'stem_hi'=>$r['stem_hi']??null,
            'explanation_en'=>$r['explanation_en']??null,'explanation_hi'=>$r['explanation_hi']??null,
            'correct_label'=>$r['correct_label']??null,'options'=>$options,
            'effective_difficulty'=>strtolower((string)($r['effective_difficulty']??'medium')),
            'expected_seconds'=>isset($r['expected_seconds'])&&$r['expected_seconds']!==''?(int)$r['expected_seconds']:null,
            'source_metadata'=>['source_type'=>$r['source_type']??'original','year'=>$r['year']??null,'shift'=>$r['shift']??null],
        ];
    }
}
