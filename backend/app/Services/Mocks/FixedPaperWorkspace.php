<?php
namespace App\Services\Mocks;

use App\Models\{Exam,MockTest,MockFixedPaperSession,MockFixedPaperItem,CentralQuestionImportBatch,
    CentralQuestionImportRow,QuestionExamAssignment,QuestionReviewEvent,User};
use App\Services\Questions\{CentralQuestionImportService,ImportFileReader,QuestionManager,PatternManager};
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Editable fixed-paper staging. Uploaded new questions are imported through CentralQuestionImportService,
 * preserving canonical identity and blocking conflicting answer keys/explanations/mappings.
 * A second authorized reviewer verifies the entire 100-question paper before it can be attached.
 */
final class FixedPaperWorkspace {
    public function __construct(private readonly CentralQuestionImportService $imports,
        private readonly ImportFileReader $reader,private readonly QuestionManager $questions,
        private readonly PatternManager $patterns,private readonly MockManager $mocks,
        private readonly AuditWriter $audit){}

    private function check(Exam $exam,MockTest $mock):void {
        $this->mocks->owns($mock,$exam);
        // Live mocks may also use an editorially uploaded paper. The source mode is
        // selected in the blueprint; this workspace remains the single audited path.
        if(!in_array($mock->test_type,['pyq','expert','live'],true))throw new DomainException('FIXED_WORKSPACE_ONLY_PYQ_EXPERT_LIVE');
        if($mock->test_type==='live' && ($mock->blueprint?->access_rules['paper_source']??null)!=='upload')
            throw new DomainException('LIVE_UPLOAD_SOURCE_REQUIRED');
        if($mock->status==='archived')throw new DomainException('MOCK_ARCHIVED');
        if($mock->schedule && $mock->schedule->status==='scheduled')throw new DomainException('SCHEDULED_PAPER_CHANGE_BLOCKED');
    }
    private function ensure(Exam $exam,MockTest $mock,MockFixedPaperSession $session):void {
        $this->check($exam,$mock);
        if((int)$session->mock_test_id!==(int)$mock->id)throw new DomainException('CROSS_MOCK_SESSION');
    }
    private function author(MockFixedPaperSession $session,int $actor):void {
        if((int)$session->created_by!==$actor)throw new DomainException('FIXED_SESSION_AUTHOR_REQUIRED');
        if($session->status!=='editing')throw new DomainException('FIXED_SESSION_LOCKED');
    }
    public function start(Exam $exam,MockTest $mock,UploadedFile $file,int $actor):MockFixedPaperSession {
        $this->check($exam,$mock);
        // Reject oversized files before the canonical importer can create any taxonomy.
        $rows=$this->reader->read($file,100,10*1024*1024);
        if(!$rows)throw new DomainException('FIXED_PAPER_FILE_EMPTY');
        // Single-exam explicit target. No implicit sharing/overwrite across exams.
        $batch=$this->imports->stage($exam,$file,[$exam->id],$actor,[
            'partial_import'=>true,
            'question_type'=>$mock->test_type==='pyq'?'pyq':'normal',
        ]);
        $rowCount=count($rows);
        return DB::transaction(function()use($mock,$batch,$actor,$rowCount){
            $s=MockFixedPaperSession::create(['mock_test_id'=>$mock->id,
                'central_import_batch_id'=>$batch->id,'created_by'=>$actor,'status'=>'editing']);
            foreach($batch->rows()->orderBy('row_no')->get() as $i=>$row){
                MockFixedPaperItem::create(['session_id'=>$s->id,'import_row_id'=>$row->id,'position'=>$i+1]);
            }
            $this->audit->record($actor,'mock.fixed_upload','mock_fixed_paper_session',(string)$s->id,
                ['mock_id'=>$mock->id,'rows'=>$rowCount]);
            return $s->load('items.uploadRow','batch');
        },3);
    }
    public function detail(Exam $exam,MockTest $mock,MockFixedPaperSession $session):array {
        $this->ensure($exam,$mock,$session);
        return ['session'=>$session->load('batch'),
            'items'=>$session->items()->with(['uploadRow','assignment.revision.options'])->orderBy('position')->get(),
            'count'=>$session->items()->count(),'target'=>100];
    }
    public function editUpload(Exam $exam,MockTest $mock,MockFixedPaperSession $session,
        MockFixedPaperItem $item,array $source,int $actor):array {
        $this->ensure($exam,$mock,$session);$this->author($session,$actor);
        if((int)$item->session_id!==(int)$session->id||!$item->import_row_id)
            throw new DomainException('IMPORTED_QUESTION_ROW_REQUIRED');
        $row=$this->imports->editRow($session->batch,CentralQuestionImportRow::findOrFail($item->import_row_id),$source,$actor);
        return ['item_id'=>$item->id,'status'=>$row->status,'errors'=>$row->errors];
    }
    public function addUpload(Exam $exam,MockTest $mock,MockFixedPaperSession $session,array $source,int $actor):MockFixedPaperItem {
        $this->ensure($exam,$mock,$session);$this->author($session,$actor);
        if($session->items()->count()>=100)throw new DomainException('FIXED_PAPER_MAX_100');
        $row=$this->imports->addRow($session->batch,$source,$actor);
        return MockFixedPaperItem::create(['session_id'=>$session->id,
            'import_row_id'=>$row->id,'position'=>(int)$session->items()->max('position')+1]);
    }
    public function addApproved(Exam $exam,MockTest $mock,MockFixedPaperSession $session,int $assignmentId,int $actor):MockFixedPaperItem {
        $this->ensure($exam,$mock,$session);$this->author($session,$actor);
        return DB::transaction(function()use($exam,$session,$assignmentId){
            $locked=MockFixedPaperSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if($locked->items()->count()>=100)throw new DomainException('FIXED_PAPER_MAX_100');
            $assignment=QuestionExamAssignment::whereKey($assignmentId)->where('exam_id',$exam->id)
                ->where('status','approved')->firstOrFail();
            if((int)$assignment->approved_syllabus_version_id!==(int)$exam->published_syllabus_version_id ||
                (int)$assignment->pattern_version_id!==(int)($this->patterns->current($exam)?->id))
                throw new DomainException('QUESTION_NOT_CURRENTLY_APPROVED');
            if($locked->items()->where('assignment_id',$assignmentId)->exists())throw new DomainException('DUPLICATE_IN_FIXED_PAPER');
            // The same canonical question may have more than one exam assignment or
            // already be present in a staged upload. Catch both BEFORE import so
            // an editor can remove the duplicate while the batch is still editable.
            $linkedIds=$locked->items()->whereNotNull('assignment_id')->pluck('assignment_id')->all();
            if($linkedIds && QuestionExamAssignment::whereIn('id',$linkedIds)
                ->where('question_id',$assignment->question_id)->exists())
                throw new DomainException('DUPLICATE_CANONICAL_IN_FIXED_PAPER');
            $revision=\App\Models\QuestionRevision::findOrFail($assignment->revision_id);
            foreach($locked->items()->with('uploadRow')->get() as $entry){
                foreach((array)($entry->uploadRow?->resolved??[]) as $resolved){
                    if(!empty($resolved['identity']) &&
                        $resolved['identity']===$revision->identity_sha256)
                        throw new DomainException('DUPLICATE_STAGED_QUESTION_IN_FIXED_PAPER');
                }
            }
            return MockFixedPaperItem::create(['session_id'=>$session->id,
                'assignment_id'=>$assignmentId,'position'=>(int)$locked->items()->max('position')+1]);
        },3);
    }
    public function remove(Exam $exam,MockTest $mock,MockFixedPaperSession $session,MockFixedPaperItem $item,int $actor):void {
        $this->ensure($exam,$mock,$session);$this->author($session,$actor);
        DB::transaction(function()use($session,$item,$actor){
            $s=MockFixedPaperSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $item=MockFixedPaperItem::whereKey($item->id)->where('session_id',$s->id)->lockForUpdate()->firstOrFail();
            if($item->import_row_id && $s->batch->status==='staged')
                $this->imports->skipRow($s->batch,CentralQuestionImportRow::findOrFail($item->import_row_id),$actor);
            $item->delete();$this->reindex($s);
        },3);
    }
    private function reindex(MockFixedPaperSession $session):void {
        $rows=$session->items()->orderBy('position')->get();
        foreach($rows as $i=>$row)$row->update(['position'=>1000+$i]);
        foreach($rows as $i=>$row)$row->update(['position'=>$i+1]);
    }
    public function reorder(Exam $exam,MockTest $mock,MockFixedPaperSession $session,array $ids,int $actor):void {
        $this->ensure($exam,$mock,$session);$this->author($session,$actor);
        DB::transaction(function()use($session,$ids){
            $s=MockFixedPaperSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $items=$s->items()->get()->keyBy('id');
            if(count($ids)!==$items->count()||count(array_unique($ids))!==count($ids))
                throw new DomainException('FIXED_REORDER_MUST_INCLUDE_EVERY_ITEM');
            foreach($ids as $id)if(!$items->has($id))throw new DomainException('CROSS_SESSION_ITEM');
            foreach($ids as $i=>$id)$items[$id]->update(['position'=>1000+$i]);
            foreach($ids as $i=>$id)$items[$id]->update(['position'=>$i+1]);
        },3);
    }
    public function import(Exam $exam,MockTest $mock,MockFixedPaperSession $session,int $actor):array {
        $this->ensure($exam,$mock,$session);$this->author($session,$actor);
        if($session->items()->count()!==100)throw new DomainException('FIXED_PAPER_REQUIRES_EXACTLY_100');
        $b=$session->batch;
        // All active imported rows must be ready; invalid rows cannot silently turn into drafts.
        foreach($session->items()->with('uploadRow')->get() as $item){
            if($item->import_row_id && !in_array($item->uploadRow?->status,['ready','processed'],true))
                throw new DomainException('FIX_ALL_UPLOAD_ROW_ERRORS_FIRST');
        }
        if($b->ready_rows>0)$this->imports->submit($b,$actor);
        $b->refresh();
        if(!in_array($b->status,['completed','completed_with_errors'],true))
            throw new DomainException('FIXED_IMPORT_NOT_COMPLETE');
        if($b->error_rows)throw new DomainException('FIXED_IMPORT_HAS_ERRORS');
        return DB::transaction(function()use($exam,$session,$actor){
            $s=MockFixedPaperSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            $canonical=[];
            foreach($s->items()->with('uploadRow')->orderBy('position')->get() as $item){
                if(!$item->assignment_id){
                    $row=$item->uploadRow;
                    if(!$row||$row->status!=='processed')throw new DomainException('FIXED_UPLOAD_ROW_NOT_IMPORTED');
                    $outcome=collect((array)$row->outcome)->first(fn($o)=>(int)($o['exam_id']??0)===(int)$exam->id);
                    $questionId=(int)($outcome['question_id']??0);
                    if(!$questionId)throw new DomainException('FIXED_ROW_NOT_LINKED_TO_CENTRAL_BANK');
                    $assignment=QuestionExamAssignment::where('exam_id',$exam->id)->where('question_id',$questionId)->firstOrFail();
                    $item->assignment_id=$assignment->id;
                    $item->save();
                }
                $questionId=(int)QuestionExamAssignment::findOrFail($item->assignment_id)->question_id;
                if(isset($canonical[$questionId]))throw new DomainException('DUPLICATE_CANONICAL_IN_FIXED_PAPER');
                $canonical[$questionId]=true;
            }
            $s->status='imported';$s->save();
            $this->audit->record($actor,'mock.fixed_imported','mock_fixed_paper_session',(string)$s->id,
                ['question_count'=>100,'canonical_linked'=>100]);
            return ['status'=>$s->status,'count'=>100];
        },3);
    }
    public function verify(Exam $exam,MockTest $mock,MockFixedPaperSession $session,int $actor,
        string $sourceReference,string $notes):MockFixedPaperSession {
        $this->ensure($exam,$mock,$session);
        $reviewer=User::findOrFail($actor);
        if(!$reviewer->hasPermission('questions.review'))throw new DomainException('REVIEW_PERMISSION_REQUIRED');
        // A normal reviewer must be independent from the uploader. Super Admin is
        // the explicitly trusted exception and may complete the full audited flow.
        if((int)$session->created_by===$actor&&!$reviewer->hasRole('super_admin'))
            throw new DomainException('INDEPENDENT_REVIEWER_REQUIRED');
        if(mb_strlen(trim($sourceReference))<8||mb_strlen(trim($notes))<25)
            throw new DomainException('VERIFICATION_EVIDENCE_AND_REVIEW_NOTES_REQUIRED');
        return DB::transaction(function()use($exam,$mock,$session,$actor,$sourceReference,$notes){
            $s=MockFixedPaperSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if($s->status!=='imported')throw new DomainException('FIXED_PAPER_NOT_READY_FOR_REVIEW');
            $items=$s->items()->with(['assignment.revision.options','uploadRow'])->orderBy('position')->get();
            if($items->count()!==100)throw new DomainException('FIXED_PAPER_REQUIRES_EXACTLY_100');
            $questions=[];
            foreach($items as $item){
                $a=$item->assignment;
                if(!$a||(int)$a->exam_id!==(int)$exam->id)throw new DomainException('CROSS_EXAM_FIXED_PAPER_ITEM');
                if(isset($questions[$a->question_id]))throw new DomainException('DUPLICATE_CANONICAL_IN_FIXED_PAPER');
                $questions[$a->question_id]=true;
                if($a->status==='draft'||$a->status==='rejected'){
                    $this->questions->submit($exam,$a,$actor);
                    $a->refresh();
                }
                if($a->status==='in_review')$this->questions->review($exam,$a,'approve',$actor);
                elseif($a->status!=='approved')throw new DomainException('FIXED_QUESTION_NOT_APPROVED');
                $a->refresh();
                if((int)$a->approved_syllabus_version_id!==(int)$exam->published_syllabus_version_id||
                    (int)$a->pattern_version_id!==(int)$this->patterns->current($exam)->id)
                    throw new DomainException('FIXED_QUESTION_CONTEXT_STALE');
                $meta=(array)($a->source_metadata??[]);
                $refs=array_values(array_filter((array)($meta['fixed_paper_sources']??[]),
                    fn($r)=>(int)($r['session_id']??0)!==(int)$s->id));
                $refs[]=['mock_id'=>(int)$mock->id,'mock_name'=>$mock->name_en,
                    'mock_type'=>$mock->test_type,'session_id'=>(int)$s->id,
                    'source_reference'=>trim($sourceReference),'reviewer_id'=>$actor];
                $meta['fixed_paper_sources']=$refs;
                if($mock->test_type==='pyq'){
                    $uploaded=(array)($item->uploadRow?->source??[]);
                    $meta['source_type']='pyq';
                    if(!empty($uploaded['year']))$meta['year']=(int)$uploaded['year'];
                    if(!empty($uploaded['shift']))$meta['shift']=trim((string)$uploaded['shift']);
                    $meta['verified_pyq']=true;
                    $meta['verified_pyq_source_reference']=trim($sourceReference);
                    $meta['verified_pyq_reviewer_id']=$actor;
                }
                $a->source_metadata=$meta;$a->save();
                QuestionReviewEvent::create(['assignment_id'=>$a->id,'actor_id'=>$actor,
                    'action'=>'fixed_paper_review','reason'=>trim($notes),
                    'details'=>['session_id'=>$s->id,'mock_id'=>$mock->id,'source_reference'=>trim($sourceReference)]]);
            }
            $s->status='reviewed';$s->reviewed_by=$actor;$s->reviewed_at=now();
            $s->source_reference=trim($sourceReference);$s->verification_notes=trim($notes);$s->save();
            $this->audit->record($actor,'mock.fixed_verified','mock_fixed_paper_session',(string)$s->id,
                ['mock_id'=>$mock->id,'count'=>100,'source_reference'=>$sourceReference]);
            return $s;
        },3);
    }
    public function apply(Exam $exam,MockTest $mock,MockFixedPaperSession $session,int $actor,
        int $revision,int $duration,string $orderMode,bool $optionShuffle):MockTest {
        $this->ensure($exam,$mock,$session);
        if($session->status!=='reviewed')throw new DomainException('FIXED_PAPER_REQUIRES_REVIEW');
        if($duration<60||$duration>86400)throw new DomainException('MOCK_DURATION_OUT_OF_RANGE');
        if(!in_array($orderMode,['fixed','shuffle'],true))throw new DomainException('INVALID_ORDER_MODE');
        $items=$session->items()->with('assignment')->orderBy('position')->get();
        if($items->count()!==100)throw new DomainException('FIXED_PAPER_REQUIRES_EXACTLY_100');
        $allocations=[];$manual=[];
        foreach($items as $item){
            $a=$item->assignment;
            if(!$a||$a->status!=='approved'||(int)$a->exam_id!==(int)$exam->id ||
                (int)$a->approved_syllabus_version_id!==(int)$exam->published_syllabus_version_id ||
                (int)$a->pattern_version_id!==(int)$this->patterns->current($exam)->id)
                throw new DomainException('FIXED_PAPER_APPROVAL_STALE');
            if($mock->test_type==='pyq' && empty($a->source_metadata['verified_pyq']))
                throw new DomainException('PYQ_REVIEW_REQUIRED');
            $manual[]=(int)$a->id;
            $key=(int)$a->exam_subject_id.'|'.(string)$a->effective_difficulty;
            if(!isset($allocations[$key]))$allocations[$key]=[
                'exam_subject_id'=>(int)$a->exam_subject_id,'exam_micro_concept_id'=>null,
                'difficulty'=>$a->effective_difficulty,'question_count'=>0];
            $allocations[$key]['question_count']++;
        }
        $configured=$this->mocks->configure($exam,$mock,[
            'expected_revision'=>$revision,
            'blueprint'=>['question_count'=>100,'duration_seconds'=>$duration,'selection_mode'=>'manual',
                'question_order_mode'=>$orderMode,'option_shuffle'=>$optionShuffle,
                'max_attempts'=>1,'is_free'=>false,'show_result_immediately'=>true,
                'access_rules'=>['pyq_only'=>$mock->test_type==='pyq','cooldown_mocks'=>0,
                    'cooldown_days'=>0,'fixed_paper_session_id'=>$session->id]],
            'allocations'=>array_values($allocations),'manual_assignment_ids'=>$manual,
        ],$actor);
        $session->status='attached';$session->save();
        $this->audit->record($actor,'mock.fixed_applied','mock_fixed_paper_session',(string)$session->id,
            ['mock_id'=>$mock->id,'order_mode'=>$orderMode,'count'=>100]);
        return $configured;
    }
}
