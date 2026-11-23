<?php
namespace App\Services\Questions;

use App\Domain\QuestionBank\{QuestionPayload,QuestionFingerprint};
use App\Models\{Exam,ExamQuestionPatternVersion,ExamSyllabusVersionItem,QuestionRevision,QuestionExamAssignment,CentralQuestionImportBatch,CentralQuestionImportRow,QuestionReviewEvent};
use App\Jobs\ProcessCentralQuestionImport;
use App\Jobs\StageCentralQuestionImport;
use App\Models\User;
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Draft-only, idempotent canonical import. No student pool publication occurs here. */
final class CentralQuestionImportService {
    public function __construct(private readonly ImportFileReader $reader,
        private readonly QuestionImportManager $legacy,private readonly QuestionManager $questions,
        private readonly PatternManager $patterns,private readonly CentralTaxonomyResolver $taxonomy,
        private readonly CentralQuestionRegistry $identities,private readonly AuditWriter $audit,private readonly AutoPublishImportSyllabus $autoSyllabus){}

    public function stage(Exam $source,UploadedFile $file,array $ids,int $actor,array $settings=[]):CentralQuestionImportBatch {
        $targets=Exam::whereIn('id',array_unique(array_map('intval',$ids)))->orderBy('id')->get();
        if(!$targets->count()||$targets->count()!==count(array_unique(array_map('intval',$ids)))||$targets->count()>30)
            throw new DomainException('VALID_TARGET_EXAMS_REQUIRED');
        if(!$targets->contains('id',$source->id))throw new DomainException('SOURCE_EXAM_MUST_BE_SELECTED');
        $sourceRows=$this->reader->read($file,ImportFileReader::CENTRAL_MAX_ROWS,10*1024*1024);
        if(!$sourceRows)throw new DomainException('EMPTY_IMPORT');
        $production=!empty($settings['production_submit']);
        if($production){
            if(!User::findOrFail($actor)->hasPermission('questions.batch_publish'))
                throw new DomainException('BATCH_PUBLISH_PERMISSION_REQUIRED');
            if(mb_strlen(trim((string)($settings['production_reason']??'')))<10)
                throw new DomainException('PRODUCTION_REASON_REQUIRED');
        }
        $settings=[
            'partial_import'=>!empty($settings['partial_import']),
            'default_subject_id'=>isset($settings['default_subject_id'])?(int)$settings['default_subject_id']:null,
            'question_type'=>in_array(($settings['question_type']??'legacy'),['normal','pyq'],true)
                ?$settings['question_type']:'legacy',
            'production_submit'=>$production,
            'production_reason'=>$production?trim((string)$settings['production_reason']):null,
        ];
        // A 5,000-row XLSX cannot safely execute row-by-row taxonomy/database
        // resolution inside the original HTTP request. Store raw rows in a short
        // bounded transaction, then resolve 60 rows per queue job.
        if(count($sourceRows)>500)
            return $this->stageQueued($source,$file,$actor,$sourceRows,$targets,$settings);
        return DB::transaction(function()use($source,$file,$actor,$sourceRows,$targets,$settings){
            // Serialize imports in stable exam order; schema uniqueness protects parent code too.
            foreach($targets as $target){
                Exam::whereKey($target->id)->lockForUpdate()->firstOrFail();
                if($target->status==='archived')throw new DomainException('TARGET_EXAM_ARCHIVED');
                if(!$this->patterns->current($target))throw new DomainException('PUBLISH_MARKING_POLICY_FOR_'.$target->slug);
            }
            $batch=CentralQuestionImportBatch::create(['source_exam_id'=>$source->id,'created_by'=>$actor,
                'filename'=>substr(basename($file->getClientOriginalName()),0,200),
                'sha256'=>hash_file('sha256',$file->getRealPath()),'target_exam_ids'=>$targets->pluck('id')->all(),
                'settings'=>$settings,'status'=>'staged','total_rows'=>count($sourceRows)]);
            $seen=[];
            foreach($sourceRows as $index=>$input){
                $checked=$this->prepare($source,$input,$targets,$settings,$seen);
                CentralQuestionImportRow::create(['batch_id'=>$batch->id,'row_no'=>$index+2,
                    'status'=>$checked['errors']?'invalid':'ready','source'=>$checked['source'],
                    'resolved'=>$checked['resolved'],'errors'=>$checked['errors']]);
            }
            $this->counts($batch);
            $this->audit->record($actor,'question.import_staged','central_question_import_batch',(string)$batch->id,[
                'total'=>$batch->total_rows,'ready'=>$batch->ready_rows,
                'invalid'=>$batch->error_rows,'production_submit'=>$settings['production_submit']
            ]);
            return $batch->refresh();
        },3);
    }
    /**
     * No HTTP-long transaction. The request persists only raw, immutable upload
     * rows and returns immediately with status=preparing for Admin polling.
     */
    private function stageQueued(Exam $source,UploadedFile $file,int $actor,array $sourceRows,$targets,array $settings):CentralQuestionImportBatch {
        if(config('queue.default')==='sync')
            throw new DomainException('LARGE_IMPORT_NEEDS_ASYNC_QUEUE_WORKER');
        $batch=DB::transaction(function()use($source,$file,$actor,$sourceRows,$targets,$settings){
            foreach($targets as $target){
                Exam::whereKey($target->id)->lockForUpdate()->firstOrFail();
                if($target->status==='archived')throw new DomainException('TARGET_EXAM_ARCHIVED');
                if(!$this->patterns->current($target))throw new DomainException('PUBLISH_MARKING_POLICY_FOR_'.$target->slug);
            }
            $batch=CentralQuestionImportBatch::create([
                'source_exam_id'=>$source->id,'created_by'=>$actor,
                'filename'=>substr(basename($file->getClientOriginalName()),0,200),
                'sha256'=>hash_file('sha256',$file->getRealPath()),
                'target_exam_ids'=>$targets->pluck('id')->all(),'settings'=>$settings,
                'status'=>'preparing','total_rows'=>count($sourceRows),
            ]);
            $created=now();
            foreach(array_chunk($sourceRows,100,true) as $chunk){
                $rows=[];
                foreach($chunk as $index=>$input) $rows[]=[
                    'batch_id'=>$batch->id,'row_no'=>$index+2,'status'=>'pending',
                    'source'=>json_encode($input,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                    'resolved'=>null,'errors'=>null,'outcome'=>null,
                    'created_at'=>$created,'updated_at'=>$created,
                ];
                DB::table('central_question_import_rows')->insert($rows);
            }
            $this->audit->record($actor,'question.import_stage_queued','central_question_import_batch',(string)$batch->id,[
                'total'=>$batch->total_rows,'production_submit'=>$settings['production_submit'],
            ]);
            return $batch;
        },3);
        StageCentralQuestionImport::dispatch((int)$batch->id,$actor);
        return $batch->refresh();
    }

    /** Resolve one bounded chunk with one transaction per row, then enqueue next chunk. */
    public function prepareStagingChunk(int $batchId,int $actor):void {
        $batch=CentralQuestionImportBatch::whereKey($batchId)->firstOrFail();
        if((int)$batch->created_by!==$actor)throw new DomainException('IMPORT_OWNERSHIP_REQUIRED');
        if($batch->status==='staged'||$batch->status==='completed')return;
        if($batch->status!=='preparing')throw new DomainException('IMPORT_PREVIEW_STATUS_INVALID');
        $source=Exam::findOrFail($batch->source_exam_id);
        $targets=Exam::whereIn('id',$batch->target_exam_ids)->orderBy('id')->get();
        if($targets->count()!==count((array)$batch->target_exam_ids))
            throw new DomainException('TARGET_EXAM_MISSING');
        $seen=[];
        foreach(CentralQuestionImportRow::where('batch_id',$batch->id)->where('status','ready')->cursor() as $old){
            foreach((array)$old->resolved as $examId=>$data){
                if(isset($data['identity']))$seen[$examId.':'.$data['identity']]=true;
            }
        }
        // Take bounded rows to prevent PHP worker timeouts on 5,000 questions.
        $pending=CentralQuestionImportRow::where('batch_id',$batchId)->where('status','pending')
            ->orderBy('row_no')->limit(60)->get();
        foreach($pending as $item){
            DB::transaction(function()use($item,$source,$targets,$batch,&$seen){
                $row=CentralQuestionImportRow::whereKey($item->id)->lockForUpdate()->firstOrFail();
                if($row->status!=='pending')return; // idempotent after worker retry
                $checked=$this->prepare($source,(array)$row->source,$targets,(array)$batch->settings,$seen);
                $row->status=$checked['errors']?'invalid':'ready';
                $row->source=$checked['source'];$row->resolved=$checked['resolved'];
                $row->errors=$checked['errors'];$row->save();
            },3);
        }
        $this->counts($batch);
        if(CentralQuestionImportRow::where('batch_id',$batchId)->where('status','pending')->exists()){
            StageCentralQuestionImport::dispatch($batchId,$actor);
        }else{
            DB::transaction(function()use($batchId,$actor){
                $ready=CentralQuestionImportBatch::whereKey($batchId)->lockForUpdate()->firstOrFail();
                if($ready->status!=='preparing')return;
                if(CentralQuestionImportRow::where('batch_id',$batchId)->where('status','pending')->exists())return;
                $this->counts($ready);$ready->status='staged';$ready->save();
                $this->audit->record($actor,'question.import_staged','central_question_import_batch',(string)$batchId,[
                    'total'=>$ready->total_rows,'ready'=>$ready->ready_rows,'invalid'=>$ready->error_rows,
                    'production_submit'=>!empty($ready->settings['production_submit']),
                ]);
            },3);
        }
    }

    /** Per-row XLSX/CSV JSON allow/exclude controls never widen the admin-selected exam list. */
    private function eligibleTargets(array $input,$targets) {
        $tokens=function($value):array {
            if($value===null||$value==='')return [];
            $items=is_array($value)?$value:preg_split('/[,;|]+/',(string)$value);
            return array_values(array_unique(array_filter(array_map(
                fn($v)=>strtolower(trim((string)$v)),$items),fn($v)=>$v!=='')));
        };
        $include=$tokens($input['target_exam_codes']??$input['share_with_exam_codes']??$input['target_exam_ids']??null);
        $exclude=$tokens($input['exclude_exam_codes']??$input['exclude_exam_ids']??null);
        $available=[];
        foreach($targets as $exam){
            $available[strtolower($exam->slug)]=(int)$exam->id;
            $available[(string)$exam->id]=(int)$exam->id;
        }
        foreach(array_merge($include,$exclude) as $key)
            if(!isset($available[$key]))throw new DomainException('ROW_TARGET_NOT_IN_SELECTED_EXAMS');
        $included=$include?array_values(array_unique(array_map(fn($x)=>$available[$x],$include))):$targets->pluck('id')->all();
        $excluded=array_values(array_unique(array_map(fn($x)=>$available[$x],$exclude)));
        $chosen=$targets->filter(fn($exam)=>in_array((int)$exam->id,$included,true)
            &&!in_array((int)$exam->id,$excluded,true))->values();
        if($chosen->isEmpty())throw new DomainException('ROW_HAS_NO_ELIGIBLE_TARGET_EXAM');
        return $chosen;
    }
    /**
     * Preview-only deterministic checks. Publication repeats the guards against
     * the saved immutable question revision to avoid preview/submit drift.
     */
    private static function batchProductionChecks(array $content,string $mode='bilingual'):void {
        if($mode!=='bilingual'){
            QuestionImportPolicy::assertContent($content,$mode);return;
        }
        if(!trim((string)($content['stem_hi']??''))||!trim((string)($content['stem_en']??'')))
            throw new DomainException('BATCH_PRODUCTION_REQUIRES_HINDI_AND_ENGLISH_QUESTIONS');
        if(!trim((string)($content['explanation_hi']??''))||!trim((string)($content['explanation_en']??'')))
            throw new DomainException('BATCH_PRODUCTION_REQUIRES_HINDI_AND_ENGLISH_EXPLANATIONS');
        foreach(['hi','en'] as $lang){
            $seen=[];
            foreach($content['options'] as $option){
                $text=trim((string)($option['text_'.$lang]??''));
                if($text===''&&empty($option['media_asset_id']))
                    throw new DomainException('BATCH_PRODUCTION_REQUIRES_BILINGUAL_OPTIONS');
                if($text!==''){
                    $hash=hash('sha256',function_exists('mb_strtolower')
                        ?mb_strtolower($text,'UTF-8'):strtolower($text));
                    if(isset($seen[$hash]))throw new DomainException('DUPLICATE_QUESTION_OPTION_'.$lang);
                    $seen[$hash]=true;
                }
            }
        }
    }
    private function prepare(Exam $source,array $input,$targets,array $settings,array &$seen):array {
        $errors=[];$resolved=[];$normalizedSource=$input;
        try{
            // The selected admin exam is the source context for new templates. Keep an
            // explicitly supplied legacy origin for cross-exam files, but never make
            // admins type the currently selected exam code into every XLSX row.
            if(trim((string)($input['exam_code']??''))==='')$input['exam_code']=$source->slug;
            $fullContract=QuestionImportPolicy::usesFullContract($input);
            if($fullContract){
                $input=QuestionImportPolicy::hydrateFullContractOptions($input);
                // Determine the contract language before validating headers. A
                // Hindi-only legacy sheet may intentionally omit all English
                // columns; that must not be treated as a broken bilingual file.
                $inputMode=QuestionImportPolicy::subjectLanguageMode(
                    $input['subject_name_en']??null,$input['subject_name_hi']??null);
                QuestionImportPolicy::assertFullContract($input,$inputMode);
            }
            // An XLSX originally exported for Group D may be uploaded while Police is the selected exam.
            // Resolve legacy numeric concept IDs against the original exam_code, NEVER the target exam.
            $origin=$source;
            if(!empty($input['exam_code']) && $input['exam_code']!==$source->slug){
                $origin=Exam::where('slug',$input['exam_code'])->first();
                if(!$origin)throw new DomainException('IMPORT_SOURCE_EXAM_CODE_NOT_FOUND');
            }
            $path=$this->taxonomy->path($input,$origin,
                (int)$origin->id===(int)$source->id?$settings['default_subject_id']:null);
            $inputSubjectEn=trim((string)($input['subject_name_en']??''));
            $inputSubjectHi=trim((string)($input['subject_name_hi']??''));
            $mode=QuestionImportPolicy::subjectLanguageMode(
                $inputSubjectEn!==''?$inputSubjectEn:($inputSubjectHi!==''
                    ?null:($path['subject']['en']??null)),
                $inputSubjectHi!==''?$inputSubjectHi:($path['subject']['hi']??null));
            $normalizedSource=QuestionImportPolicy::normalizeRow($input,$path['subject']['en']??null,
                (string)($settings['question_type']??'legacy'),$path['subject']['hi']??null);
            if((int)($normalizedSource['exam_subject_id']??0)<=0)unset($normalizedSource['exam_subject_id']);
            if((int)($normalizedSource['exam_micro_concept_id']??0)<=0)unset($normalizedSource['exam_micro_concept_id']);
            // Validate the question BEFORE creating taxonomy nodes in the working tree.
            $rowTargets=$this->eligibleTargets($normalizedSource,$targets);
            $payload=$this->legacy->rowToPayload($normalizedSource,0);
            if(!in_array($payload['effective_difficulty'],['easy','medium','hard'],true))throw new DomainException('INVALID_DIFFICULTY');
            foreach($rowTargets as $exam){
                $pattern=$this->patterns->current($exam);
                if(!$pattern)throw new DomainException('TARGET_PATTERN_NOT_PUBLISHED');
                $content=QuestionPayload::normalize($payload,$pattern->fifth_option_mode,(int)$pattern->answer_choice_count);
                $content=QuestionImportPolicy::normalizeLanguageNeutralOptions($content,$mode);
                if($fullContract||!empty($settings['production_submit']))QuestionImportPolicy::assertContent($content,$mode);
                if($mode==='bilingual'){
                    if(!empty($settings['production_submit']))self::batchProductionChecks($content);
                }elseif(!empty($settings['production_submit']))self::batchProductionChecks($content,$mode);
                $identity=QuestionFingerprint::identity($content);
                $resolved[$exam->id]=['pattern_version_id'=>(int)$pattern->id,'identity'=>$identity,
                    'content_sha256'=>QuestionPayload::digest($content),'content'=>$content,
                    'content_language_mode'=>$mode];
            }
            foreach($resolved as $examId=>$info){
                if(isset($seen[$examId.':'.$info['identity']]))throw new DomainException('DUPLICATE_IN_THIS_UPLOAD');
            }
            // Nested transaction/savepoint: invalid row must not leave half-created taxonomy nodes.
            DB::transaction(function()use($rowTargets,$path,&$resolved){
                foreach($rowTargets as $exam){
                    $map=$this->taxonomy->resolve($exam,$path);
                    $resolved[$exam->id]['mapping']=$map;
                    $resolved[$exam->id]['preview']=$this->previewDecision($exam,$resolved[$exam->id]);
                }
                // Conflicts roll back any taxonomy nodes provisionally created for this row.
                foreach($resolved as $info){
                    $decision=$info['preview']??'';
                    if(in_array($decision,['answer_conflict','explanation_conflict',
                        'canonical_duplicate_review','mapping_change_review'],true))
                        throw new DomainException('CANONICAL_CONFLICT_'.strtoupper($decision));
                }
            },3);
            foreach($resolved as $examId=>$info)$seen[$examId.':'.$info['identity']]=true;
        } catch(\Throwable $e){$errors[]=$e instanceof DomainException?$e->getMessage():'ROW_VALIDATION_FAILED';}
        return ['errors'=>$errors,'resolved'=>$errors?null:$resolved,'source'=>$normalizedSource];
    }
    private function previewDecision(Exam $exam,array $data):string {
        $matches=QuestionRevision::where('identity_sha256',$data['identity'])->orderBy('id')->get();
        if($matches->isEmpty())return 'new_canonical';
        if($matches->pluck('question_id')->unique()->count()>1)return 'canonical_duplicate_review';
        if($matches->contains(fn($r)=>$r->correct_label!==$data['content']['correct_label']))return 'answer_conflict';
        if($matches->contains(fn($r)=>(string)($r->explanation_hi??'')!==(string)($data['content']['explanation_hi']??'') ||
            (string)($r->explanation_en??'')!==(string)($data['content']['explanation_en']??'')))return 'explanation_conflict';
        $r=$matches->first();
        $existing=QuestionExamAssignment::where('exam_id',$exam->id)->where('question_id',$r->question_id)->first();
        if($existing){
            if((int)$existing->exam_subject_id!==(int)$data['mapping']['exam_subject_id'] ||
                (int)$existing->exam_micro_concept_id!==(int)$data['mapping']['exam_micro_concept_id'])
                return 'mapping_change_review';
            return 'already_linked_skip';
        }
        return 'share_existing';
    }
    public function editRow(CentralQuestionImportBatch $batch,CentralQuestionImportRow $row,array $source,int $actor):CentralQuestionImportRow {
        if((int)$batch->created_by!==$actor || (int)$row->batch_id!==(int)$batch->id)throw new DomainException('IMPORT_OWNERSHIP_REQUIRED');
        return DB::transaction(function()use($batch,$row,$source){
            $b=CentralQuestionImportBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if(!in_array($b->status,['staged','completed_with_errors'],true))
                throw new DomainException('BATCH_NO_LONGER_EDITABLE');
            $targets=Exam::whereIn('id',$b->target_exam_ids)->orderBy('id')->get();
            foreach($targets as $exam)Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $seen=[];
            $checked=$this->prepare(Exam::findOrFail($b->source_exam_id),$source,$targets,$b->settings,$seen);
            if(!$checked['errors']){
                foreach(CentralQuestionImportRow::where('batch_id',$b->id)->where('status','ready')
                    ->where('id','!=',$row->id)->cursor() as $other){
                    foreach(($checked['resolved']??[]) as $examId=>$info){
                        $otherIdentity=($other->resolved??[])[$examId]['identity']??null;
                        if($otherIdentity!==null&&$otherIdentity===$info['identity']){
                            $checked['errors']=['DUPLICATE_IN_THIS_UPLOAD'];$checked['resolved']=null;break 2;
                        }
                    }
                }
            }
            $r=CentralQuestionImportRow::whereKey($row->id)->lockForUpdate()->firstOrFail();
            if($b->status==='completed_with_errors' && $r->status!=='invalid')
                throw new DomainException('ONLY_FAILED_ROWS_CAN_BE_RETRIED');
            $r->source=$checked['source'];$r->resolved=$checked['resolved'];$r->errors=$checked['errors'];
            $r->status=$checked['errors']?'invalid':'ready';$r->save();
            if($b->status==='completed_with_errors' && $r->status==='ready'){
                // Existing processed rows remain immutable; only corrected failed rows re-enter queue.
                $b->status='staged';$b->save();
            }
            $this->counts($b);return $r->refresh();
        },3);
    }
    /** Add one manually authored XLSX-shaped row to a staged import; never bypass taxonomy validation. */
    public function addRow(CentralQuestionImportBatch $batch,array $source,int $actor):CentralQuestionImportRow {
        return DB::transaction(function()use($batch,$source,$actor){
            $b=CentralQuestionImportBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if((int)$b->created_by!==$actor)throw new DomainException('IMPORT_OWNERSHIP_REQUIRED');
            if($b->status!=='staged')throw new DomainException('BATCH_NO_LONGER_EDITABLE');
            if($b->total_rows>=ImportFileReader::CENTRAL_MAX_ROWS)throw new DomainException('IMPORT_ROW_LIMIT');
            $targets=Exam::whereIn('id',$b->target_exam_ids)->orderBy('id')->get();
            foreach($targets as $exam)Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $seen=[];
            foreach(CentralQuestionImportRow::where('batch_id',$b->id)->where('status','ready')->cursor() as $existing){
                foreach((array)($existing->resolved??[]) as $examId=>$info){
                    if(!empty($info['identity']))$seen[$examId.':'.$info['identity']]=true;
                }
            }
            $checked=$this->prepare(Exam::findOrFail($b->source_exam_id),$source,$targets,$b->settings,$seen);
            $row=CentralQuestionImportRow::create(['batch_id'=>$b->id,
                'row_no'=>(int)$b->rows()->max('row_no')+1,
                'status'=>$checked['errors']?'invalid':'ready',
                'source'=>$checked['source'],'resolved'=>$checked['resolved'],'errors'=>$checked['errors']]);
            $b->total_rows++;$b->save();$this->counts($b);
            return $row;
        },3);
    }
    public function skipRow(CentralQuestionImportBatch $batch,CentralQuestionImportRow $row,int $actor):CentralQuestionImportRow {
        if((int)$batch->created_by!==$actor||(int)$row->batch_id!==(int)$batch->id)
            throw new DomainException('IMPORT_OWNERSHIP_REQUIRED');
        return DB::transaction(function()use($batch,$row){
            $b=CentralQuestionImportBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if(!in_array($b->status,['staged','completed_with_errors'],true))
                throw new DomainException('BATCH_NO_LONGER_EDITABLE');
            $r=CentralQuestionImportRow::whereKey($row->id)->lockForUpdate()->firstOrFail();
            if($b->status==='completed_with_errors' && $r->status!=='invalid')
                throw new DomainException('ONLY_FAILED_ROWS_CAN_BE_SKIPPED');
            $r->status='skipped';$r->errors=[];$r->resolved=null;$r->save();$this->counts($b);
            if($b->status==='completed_with_errors' && $b->error_rows===0){
                $b->status='completed';$b->save();
            }
            return $r;
        },3);
    }
    private function counts(CentralQuestionImportBatch $batch):void {
        $batch->ready_rows=CentralQuestionImportRow::where('batch_id',$batch->id)->where('status','ready')->count();
        $batch->error_rows=CentralQuestionImportRow::where('batch_id',$batch->id)->where('status','invalid')->count();
        $batch->save();
    }
    public function resumeStaging(CentralQuestionImportBatch $batch,int $actor):CentralQuestionImportBatch {
        return DB::transaction(function()use($batch,$actor){
            $b=CentralQuestionImportBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if((int)$b->created_by!==$actor)throw new DomainException('IMPORT_OWNERSHIP_REQUIRED');
            if(!in_array($b->status,['failed','preparing'],true))throw new DomainException('STAGING_NOT_RETRYABLE');
            if(!CentralQuestionImportRow::where('batch_id',$b->id)->where('status','pending')->exists()){
                $this->counts($b);$b->status='staged';$b->last_error=null;$b->save();
                return $b;
            }
            $b->status='preparing';$b->last_error=null;$b->save();
            return $b;
        },3);
    }

    /** Re-run corrected validation/taxonomy wiring for a bounded staged batch. */
    public function recheckInvalidRows(CentralQuestionImportBatch $batch,int $actor):CentralQuestionImportBatch {
        return DB::transaction(function()use($batch,$actor){
            $b=CentralQuestionImportBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if((int)$b->created_by!==$actor)throw new DomainException('IMPORT_OWNERSHIP_REQUIRED');
            if(!in_array($b->status,['staged','completed_with_errors'],true))
                throw new DomainException('BATCH_NO_LONGER_EDITABLE');
            $invalid=CentralQuestionImportRow::where('batch_id',$b->id)->where('status','invalid')->count();
            if($invalid<1)return $b;
            if($invalid>500)throw new DomainException('RECHECK_MAX_500_ROWS_AT_A_TIME');
            $targets=Exam::whereIn('id',$b->target_exam_ids)->orderBy('id')->get();
            foreach($targets as $exam)Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $seen=[];
            foreach(CentralQuestionImportRow::where('batch_id',$b->id)
                ->whereIn('status',['ready','processed'])->cursor() as $existing){
                foreach((array)($existing->resolved??[]) as $examId=>$info){
                    if(!empty($info['identity']))$seen[$examId.':'.$info['identity']]=true;
                }
            }
            $source=Exam::findOrFail($b->source_exam_id);
            foreach(CentralQuestionImportRow::where('batch_id',$b->id)->where('status','invalid')
                ->orderBy('row_no')->lockForUpdate()->get() as $row){
                $checked=$this->prepare($source,(array)$row->source,$targets,(array)$b->settings,$seen);
                $row->source=$checked['source'];$row->resolved=$checked['resolved'];
                $row->errors=$checked['errors'];$row->status=$checked['errors']?'invalid':'ready';$row->save();
            }
            if($b->status==='completed_with_errors'&&
                CentralQuestionImportRow::where('batch_id',$b->id)->where('status','ready')->exists())
                $b->status='staged';
            $b->save();$this->counts($b);
            $this->audit->record($actor,'question.import_rows_rechecked','central_question_import_batch',(string)$b->id,[
                'requested'=>$invalid,'ready'=>$b->ready_rows,'invalid'=>$b->error_rows,
            ]);
            return $b->refresh();
        },3);
    }

    private function preflight(CentralQuestionImportBatch $batch):void {
        $targets=Exam::whereIn('id',$batch->target_exam_ids)->orderBy('id')->get();
        foreach($targets as $exam){
            if($exam->status!=='published'||!$exam->published_syllabus_version_id)throw new DomainException('PUBLISH_TARGET_SYLLABUS_FIRST_'.$exam->slug);
            if(!$this->patterns->current($exam))throw new DomainException('PUBLISH_TARGET_PATTERN_FIRST');
        }
        $map=[];foreach($targets as $exam)$map[$exam->id]=$exam;
        foreach(CentralQuestionImportRow::where('batch_id',$batch->id)->where('status','ready')->cursor() as $row){
            foreach($row->resolved as $examId=>$data){
                $exam=$map[(int)$examId]??null;
                if(!$exam)throw new DomainException('TARGET_EXAM_MISSING');
                $pattern=$this->patterns->current($exam);
                if((int)$pattern->id!==(int)$data['pattern_version_id'])throw new DomainException('IMPORT_PATTERN_CHANGED_RESTAGE');
                $this->questions->validateTaxonomyForImport($exam,(int)$data['mapping']['exam_subject_id'],(int)$data['mapping']['exam_micro_concept_id']);
            }
        }
    }
    public function submit(CentralQuestionImportBatch $batch,int $actor):CentralQuestionImportBatch {
        $large=DB::transaction(function()use($batch,$actor){
            $b=CentralQuestionImportBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if((int)$b->created_by!==$actor)throw new DomainException('IMPORT_OWNERSHIP_REQUIRED');
            if($b->status==='queued')return true; // Explicit re-submit can recover lost dispatch; row processing is idempotent.
            if(in_array($b->status,['processing','completed','completed_with_errors'],true))return false;
            if($b->status!=='staged')throw new DomainException('IMPORT_STATUS_INVALID');
            if(empty($b->settings['partial_import']) && $b->error_rows>0)
                throw new DomainException('FIX_INVALID_ROWS_BEFORE_COMMIT');
            if($b->ready_rows<1)throw new DomainException('NO_READY_ROWS');
            if(!empty($b->settings['production_submit'])){
                if(!User::findOrFail($actor)->hasPermission('questions.batch_publish'))
                    throw new DomainException('BATCH_PUBLISH_PERMISSION_REQUIRED');
                if(mb_strlen(trim((string)($b->settings['production_reason']??'')))<10)
                    throw new DomainException('PRODUCTION_REASON_REQUIRED');
            }
            if(!empty($b->settings['production_submit']))$this->autoSyllabus->ensure($b,$actor);
            $this->preflight($b);
            if($b->total_rows>500){
                if(empty($b->settings['partial_import']))throw new DomainException('LARGE_BATCH_REQUIRES_PARTIAL_MODE');
                $b->status='queued';$b->save();
                return true;
            }
            return false;
        },3);
        // Only the first transition should enqueue. The job is also row-idempotent if dispatched twice.
        $current=CentralQuestionImportBatch::findOrFail($batch->id);
        if($current->status==='queued'){
            if($large)ProcessCentralQuestionImport::dispatch($current->id,$actor);
            return $current;
        }
        if($current->status==='staged')$this->process($current->id,$actor);
        return $current->refresh();
    }
    public function process(int $batchId,int $actor):void {
        $batch=DB::transaction(function()use($batchId,$actor){
            $locked=CentralQuestionImportBatch::whereKey($batchId)->lockForUpdate()->firstOrFail();
            if((int)$locked->created_by!==$actor)throw new DomainException('IMPORT_OWNERSHIP_REQUIRED');
            if(in_array($locked->status,['completed','completed_with_errors'],true))return null;
            if(!in_array($locked->status,['staged','queued','processing'],true))
                throw new DomainException('IMPORT_STATUS_INVALID');
            // Preflight the whole batch at its first transition. Subsequent
            // 60-row jobs revalidate each row's live syllabus/pattern when written.
            if($locked->status!=='processing')$this->preflight($locked);
            $locked->status='processing';$locked->save();return $locked;
        },3);
        if(!$batch)return;
        if(!empty($batch->settings['production_submit']) &&
            !User::findOrFail($actor)->hasPermission('questions.batch_publish'))
            throw new DomainException('BATCH_PUBLISH_PERMISSION_REQUIRED');
        $allOrNothing=empty($batch->settings['partial_import']);
        $chunked=$batch->total_rows>500;
        $apply=function()use($batch,$actor,$allOrNothing,$chunked){
            $rows=CentralQuestionImportRow::where('batch_id',$batch->id)->where('status','ready')->orderBy('id');
            if($chunked)$rows->limit(60);
            foreach($rows->cursor() as $pending){
                try{
                    // Both content assignment and row outcome are ONE atomic transaction.
                    // A second worker locks this row and returns without replaying side-effects.
                    DB::transaction(function()use($pending,$actor){
                        $row=CentralQuestionImportRow::whereKey($pending->id)->lockForUpdate()->firstOrFail();
                        if($row->status!=='ready')return;
                        $outcome=$this->processRow($row,$actor);
                        $row->status='processed';$row->outcome=$outcome;$row->errors=[];$row->save();
                    },3);
                }catch(\Throwable $e){
                    if($allOrNothing)throw $e;
                    CentralQuestionImportRow::whereKey($pending->id)->where('status','ready')->update([
                        'status'=>'invalid','errors'=>json_encode([
                            $e instanceof DomainException?$e->getMessage():'COMMIT_FAILED'
                        ],JSON_UNESCAPED_UNICODE),
                    ]);
                }
            }
        };
        if($allOrNothing){
            try{DB::transaction($apply,3);}catch(\Throwable $e){$batch->status='staged';$batch->save();throw $e;}
        }else{$apply();}
        $batch->processed_rows=CentralQuestionImportRow::where('batch_id',$batch->id)->where('status','processed')->count();
        $batch->error_rows=CentralQuestionImportRow::where('batch_id',$batch->id)->where('status','invalid')->count();
        if($chunked && CentralQuestionImportRow::where('batch_id',$batch->id)->where('status','ready')->exists()){
            $batch->status='processing';$batch->save();
            ProcessCentralQuestionImport::dispatch($batchId,$actor);
            return;
        }
        $batch->status=$batch->error_rows?'completed_with_errors':'completed';
        $rows=CentralQuestionImportRow::where('batch_id',$batch->id)->where('status','processed')->get();
        $batch->new_questions=$rows->sum(fn($r)=>collect($r->outcome)->where('action','created')->count());
        $batch->shared_assignments=$rows->sum(fn($r)=>collect($r->outcome)->where('action','shared')->count());
        $batch->skipped_assignments=$rows->sum(fn($r)=>collect($r->outcome)->where('action','skipped')->count());
        $batch->save();
        $this->audit->record($actor,'question.import_completed','central_question_import_batch',
            (string)$batch->id,['status'=>$batch->status,'processed'=>$batch->processed_rows,
                'errors'=>$batch->error_rows,'batch_publish'=>!empty($batch->settings['production_submit'])]);
    }
    private function processRow(CentralQuestionImportRow $row,int $actor):array {
        $out=[];$contents=[];
        $batch=CentralQuestionImportBatch::whereKey($row->batch_id)->firstOrFail();
        $publish=!empty($batch->settings['production_submit']);
        $reason=(string)($batch->settings['production_reason']??'');
        foreach($row->resolved as $examId=>$info){
            $exam=Exam::whereKey((int)$examId)->lockForUpdate()->firstOrFail();
            $pattern=$this->patterns->current($exam);
            if((int)$pattern->id!==(int)$info['pattern_version_id'])throw new DomainException('IMPORT_PATTERN_CHANGED_RESTAGE');
            $map=$info['mapping'];$this->questions->validateTaxonomyForImport($exam,$map['exam_subject_id'],$map['exam_micro_concept_id']);
            $content=$info['content'];$identity=$info['identity'];
            // Same cross-exam identity gate as manual create, revision and classic import.
            $revision=$this->identities->claim($content);
            if($revision){
                if((int)$revision->choice_count!==(int)$pattern->answer_choice_count)throw new DomainException('QUESTION_PATTERN_INCOMPATIBLE');
                $existing=QuestionExamAssignment::where('exam_id',$exam->id)->where('question_id',$revision->question_id)->first();
                if($existing){
                    if((int)$existing->exam_subject_id!==(int)$map['exam_subject_id'] ||
                        (int)$existing->exam_micro_concept_id!==(int)$map['exam_micro_concept_id'])
                        throw new DomainException('EXISTING_EXAM_MAPPING_REVIEW_REQUIRED');
                    $out[]=['exam_id'=>$exam->id,'action'=>'skipped','question_id'=>$revision->question_id];continue;
                }
                $assignment=QuestionExamAssignment::create([
                    'question_id'=>$revision->question_id,'revision_id'=>$revision->id,'exam_id'=>$exam->id,
                    'exam_subject_id'=>$map['exam_subject_id'],'exam_micro_concept_id'=>$map['exam_micro_concept_id'],
                    'effective_difficulty'=>strtolower((string)($row->source['effective_difficulty']??'medium')),
                    'expected_seconds'=>QuestionImportPolicy::expectedSeconds(
                        strtolower((string)($row->source['effective_difficulty']??'medium'))),
                    'status'=>'draft','draft_syllabus_version_id'=>$exam->published_syllabus_version_id,
                    'draft_pattern_version_id'=>$pattern->id,'source_metadata'=>array_filter([
                        'source_type'=>$row->source['source_type']??'original',
                        'year'=>$row->source['year']??null,'shift'=>$row->source['shift']??null,
                        'central_import_row_id'=>$row->id],static fn($value)=>$value!==null&&$value!==''),
                ]);
                QuestionReviewEvent::create(['assignment_id'=>$assignment->id,'actor_id'=>$actor,'action'=>'share_requested',
                    'details'=>['central_import_row_id'=>$row->id,'revision_id'=>$revision->id]]);
                if($publish)$this->questions->publishImportedBatchAssignment(
                    $exam,$assignment,$actor,(int)$batch->id,(int)$row->id,$reason);
                $out[]=['exam_id'=>$exam->id,'action'=>'shared','question_id'=>$revision->question_id];
            }else{
                $payload=$this->legacy->rowToPayload($row->source,(int)$map['exam_subject_id']);
                $payload['exam_micro_concept_id']=$map['exam_micro_concept_id'];
                $created=$this->questions->create($exam,$payload,$actor);
                if($publish)$this->questions->publishImportedBatchAssignment(
                    $exam,$created,$actor,(int)$batch->id,(int)$row->id,$reason);
                $out[]=['exam_id'=>$exam->id,'action'=>'created','question_id'=>$created->question_id];
            }
        }
        return $out;
    }
}
