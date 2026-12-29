<?php
namespace App\Services\Questions;
use App\Domain\QuestionBank\QuestionPayload;
use App\Domain\QuestionBank\QuestionFingerprint;
use App\Domain\QuestionBank\ResponsePolicy;
use App\Models\Exam;
use App\Models\ExamSubject;
use App\Models\ExamMicroConcept;
use App\Models\ExamSyllabusVersionItem;
use App\Models\Question;
use App\Models\QuestionRevision;
use App\Models\QuestionRevisionOption;
use App\Models\QuestionExamAssignment;
use App\Models\QuestionReviewEvent;
use App\Models\MediaAsset;
use App\Models\QuestionRevisionMedia;
use App\Models\User;
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Support\Facades\DB;
final class QuestionManager {
    public function __construct(private readonly PatternManager $patterns,private readonly AuditWriter $audit,
        private readonly CentralQuestionRegistry $identities){}
    private function assertTaxonomy(Exam $exam,int $subjectId,?int $conceptId):void {
        if($exam->status!=='published'||!$exam->published_syllabus_version_id)throw new DomainException('PUBLISHED_SYLLABUS_REQUIRED');
        $subject=ExamSubject::whereKey($subjectId)->where('exam_id',$exam->id)->where('is_active',true)->first();
        if(!$subject)throw new DomainException('SUBJECT_NOT_IN_EXAM');
        $version=(int)$exam->published_syllabus_version_id;
        if(!ExamSyllabusVersionItem::where('syllabus_version_id',$version)->where('node_type','subject')->where('source_id',$subjectId)->exists())throw new DomainException('SUBJECT_NOT_IN_PUBLISHED_SYLLABUS');
        if($conceptId!==null){
            $concept=ExamMicroConcept::whereKey($conceptId)->where('exam_id',$exam->id)->where('exam_subject_id',$subjectId)->where('is_active',true)->first();
            if(!$concept)throw new DomainException('CONCEPT_NOT_IN_EXAM_SUBJECT');
            if(!ExamSyllabusVersionItem::where('syllabus_version_id',$version)->where('node_type','concept')->where('source_id',$conceptId)->exists())throw new DomainException('CONCEPT_NOT_IN_PUBLISHED_SYLLABUS');
        }
    }
    public function validateTaxonomyForImport(Exam $exam,int $subjectId,?int $conceptId):void { $this->assertTaxonomy($exam,$subjectId,$conceptId); }
    private function revision(Question $question,array $content,int $actor,int $number):QuestionRevision {
        $digest=QuestionPayload::digest($content);
        $rev=QuestionRevision::create([
            'question_id'=>$question->id,'revision_no'=>$number,'stem_en'=>$content['stem_en'],'stem_hi'=>$content['stem_hi'],
            'explanation_en'=>$content['explanation_en'],'explanation_hi'=>$content['explanation_hi'],
            'correct_label'=>$content['correct_label'],'choice_count'=>$content['choice_count'],
            'metadata'=>$content['metadata'],'content_sha256'=>$digest,
            'identity_sha256'=>QuestionFingerprint::identity($content),'created_by'=>$actor,
        ]);
        $mediaIds=[];
        foreach($content['options'] as $option){
            if($option['media_asset_id'])$mediaIds[]=['id'=>$option['media_asset_id'],'context'=>'option_'.$option['label']];
        }
        foreach(['stem_media_asset_id'=>'stem','explanation_media_asset_id'=>'explanation'] as $key=>$context){
            if(isset($content['metadata'][$key]))$mediaIds[]=['id'=>(int)$content['metadata'][$key],'context'=>$context];
        }
        foreach($mediaIds as $ref){
            if(!MediaAsset::whereKey($ref['id'])->where('visibility','private')->whereIn('mime_type',['image/png','image/jpeg','image/webp'])->exists())throw new DomainException('INVALID_QUESTION_MEDIA');
            QuestionRevisionMedia::create(['revision_id'=>$rev->id,'media_asset_id'=>$ref['id'],'context'=>$ref['context']]);
        }
        foreach($content['options'] as $option)QuestionRevisionOption::create(['revision_id'=>$rev->id]+$option);
        $question->latest_revision_id=$rev->id;$question->save();return $rev;
    }
    public function create(Exam $exam,array $data,int $actor):QuestionExamAssignment {
        return DB::transaction(function()use($exam,$data,$actor){
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $this->assertTaxonomy($locked,(int)$data['exam_subject_id'],isset($data['exam_micro_concept_id'])?(int)$data['exam_micro_concept_id']:null);
            $pattern=$this->patterns->current($locked);
            if(!$pattern)throw new DomainException('PUBLISHED_QUESTION_PATTERN_REQUIRED');
            $content=QuestionPayload::normalize($data,$pattern->fifth_option_mode,(int)$pattern->answer_choice_count);
            if(!in_array($data['effective_difficulty'],['easy','medium','hard'],true))throw new DomainException('INVALID_DIFFICULTY');
            $existing=$this->identities->claim($content);
            $identity=QuestionFingerprint::identity($content);
            if(QuestionExamAssignment::where('exam_id',$locked->id)
                ->whereHas('revision',fn($q)=>$q->where('identity_sha256',$identity))->exists())
                throw new DomainException('DUPLICATE_IN_EXAM');
            if($existing){
                if(QuestionExamAssignment::where('exam_id',$locked->id)
                    ->where('question_id',$existing->question_id)->exists())
                    throw new DomainException('DUPLICATE_IN_EXAM');
                $question=Question::findOrFail($existing->question_id);
                $rev=$existing;
            }else{
                $question=Question::create(['owner_exam_id'=>$locked->id,'created_by'=>$actor,'status'=>'draft']);
                $rev=$this->revision($question,$content,$actor,1);
                $this->identities->attachNew($content,(int)$question->id);
            }
            $assignment=QuestionExamAssignment::create([
                'question_id'=>$question->id,'exam_id'=>$locked->id,'exam_subject_id'=>(int)$data['exam_subject_id'],
                'exam_micro_concept_id'=>$data['exam_micro_concept_id']??null,
                'revision_id'=>$rev->id,'effective_difficulty'=>$data['effective_difficulty'],
                'expected_seconds'=>$data['expected_seconds']??null,'status'=>'draft',
                'draft_syllabus_version_id'=>$locked->published_syllabus_version_id,'draft_pattern_version_id'=>$pattern->id,
                'source_metadata'=>$data['source_metadata']??[],'misconception_tags'=>$data['misconception_tags']??[],
            ]);
            $action=$existing?'share_requested':'create';
            $this->event($assignment,$actor,$action);
            $this->audit->record($actor,'question.'.$action,'question',(string)$question->id,
                ['exam_id'=>$locked->id,'canonical_reused'=>(bool)$existing]);
            return $assignment->load('revision.options');
        },3);
    }
    public function revise(Exam $exam,QuestionExamAssignment $assignment,array $data,int $actor):QuestionExamAssignment {
        return DB::transaction(function()use($exam,$assignment,$data,$actor){
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $row=QuestionExamAssignment::whereKey($assignment->id)->where('exam_id',$locked->id)->lockForUpdate()->firstOrFail();
            $question=Question::whereKey($row->question_id)->lockForUpdate()->firstOrFail();
            if((int)$question->owner_exam_id!==(int)$locked->id)throw new DomainException('SHARED_QUESTION_CANNOT_BE_REWRITTEN');
            if($row->status==='archived')throw new DomainException('ARCHIVED_QUESTION');
            $pattern=$this->patterns->current($locked);
            if(!$pattern)throw new DomainException('PUBLISHED_QUESTION_PATTERN_REQUIRED');
            $content=QuestionPayload::normalize($data,$pattern->fifth_option_mode,(int)$pattern->answer_choice_count);
            $last=QuestionRevision::where('question_id',$question->id)->orderByDesc('revision_no')->firstOrFail();
            if($last->content_sha256===QuestionPayload::digest($content))throw new DomainException('NO_CONTENT_CHANGE');
            $digest=QuestionPayload::digest($content);
            if(QuestionExamAssignment::where('exam_id',$locked->id)->where('question_id','!=',$question->id)
                ->where('status','!=','archived')->whereHas('revision',fn($q)=>$q->where(fn($f)=>$f->where('content_sha256',$digest)
                    ->orWhere('identity_sha256',QuestionFingerprint::identity($content))))->exists())throw new DomainException('DUPLICATE_IN_EXAM');
            // A revision cannot steal another canonical question's identity.
            $this->identities->claim($content,(int)$question->id);
            $new=$this->revision($question,$content,$actor,$last->revision_no+1);
            $row->revision_id=$new->id;$row->status='draft';
            $row->draft_syllabus_version_id=$locked->published_syllabus_version_id;
            $row->draft_pattern_version_id=$pattern->id;$row->approved_syllabus_version_id=null;
            $row->pattern_version_id=null;$row->reviewed_by=null;$row->reviewed_at=null;$row->save();
            $this->event($row,$actor,'revision');
            $this->audit->record($actor,'question.revise','question',(string)$question->id,['revision'=>$new->revision_no]);
            // IMPORTANT: explicitly shared exam mappings remain pinned to old approved revisions.
            return $row->load('revision.options');
        },3);
    }
    public function reviseMapping(Exam $exam,QuestionExamAssignment $assignment,array $d,int $actor):QuestionExamAssignment {
        return DB::transaction(function()use($exam,$assignment,$d,$actor){
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $row=QuestionExamAssignment::whereKey($assignment->id)->where('exam_id',$locked->id)->lockForUpdate()->firstOrFail();
            if($row->status==='archived')throw new DomainException('ARCHIVED_QUESTION');
            $subject=(int)($d['exam_subject_id']??$row->exam_subject_id);
            $concept=array_key_exists('exam_micro_concept_id',$d)?($d['exam_micro_concept_id']!==null?(int)$d['exam_micro_concept_id']:null):($row->exam_micro_concept_id!==null?(int)$row->exam_micro_concept_id:null);
            $this->assertTaxonomy($locked,$subject,$concept);
            $row->exam_subject_id=$subject;$row->exam_micro_concept_id=$concept;
            foreach(['effective_difficulty','expected_seconds','source_metadata','misconception_tags'] as $key)if(array_key_exists($key,$d))$row->$key=$d[$key];
            $pattern=$this->patterns->current($locked);
            if(!$pattern)throw new DomainException('PUBLISHED_QUESTION_PATTERN_REQUIRED');
            $row->status='draft';$row->draft_syllabus_version_id=$locked->published_syllabus_version_id;
            $row->draft_pattern_version_id=$pattern->id;
            $row->approved_syllabus_version_id=null;$row->pattern_version_id=null;
            $row->reviewed_by=null;$row->reviewed_at=null;$row->save();
            $this->event($row,$actor,'mapping_update');
            $this->audit->record($actor,'question.mapping_update','assignment',(string)$row->id);
            return $row;
        },3);
    }
    public function submit(Exam $exam,QuestionExamAssignment $assignment,int $actor):QuestionExamAssignment {
        return DB::transaction(function()use($exam,$assignment,$actor){
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $row=QuestionExamAssignment::where('exam_id',$locked->id)->lockForUpdate()->findOrFail($assignment->id);
            if(!in_array($row->status,['draft','rejected'],true))throw new DomainException('CANNOT_SUBMIT_THIS_STATUS');
            $current=$this->patterns->current($locked);
            if(!$current || (int)$row->draft_pattern_version_id!==(int)$current->id
                ||(int)$row->draft_syllabus_version_id!==(int)$locked->published_syllabus_version_id)
                throw new DomainException('QUESTION_DRAFT_CONTEXT_STALE_REVISE_REQUIRED');
            $row->status='in_review';$row->save();$this->event($row,$actor,'submit');return $row;
        },3);
    }
    public function review(Exam $exam,QuestionExamAssignment $assignment,string $action,int $actor,?string $reason=null):QuestionExamAssignment {
        return DB::transaction(function()use($exam,$assignment,$action,$actor,$reason){
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $row=QuestionExamAssignment::whereKey($assignment->id)->where('exam_id',$locked->id)->lockForUpdate()->firstOrFail();
            if($row->status!=='in_review')throw new DomainException('QUESTION_NOT_IN_REVIEW');
            if(!in_array($action,['approve','reject'],true))throw new DomainException('INVALID_REVIEW_ACTION');
            $revision=QuestionRevision::whereKey($row->revision_id)->firstOrFail();
            // Super Admin is the explicitly trusted exception for audited local
            // imports; all other reviewers must differ from the question author.
            $reviewer=User::findOrFail($actor);
            if((int)$revision->created_by===$actor&&!$reviewer->hasRole('super_admin'))
                throw new DomainException('REVIEWER_MUST_DIFFER_FROM_AUTHOR');
            if($action==='approve'){
                if($row->exam_micro_concept_id===null)throw new DomainException('CONCEPT_MAPPING_REQUIRED_FOR_APPROVAL');
                $this->assertTaxonomy($locked,(int)$row->exam_subject_id,$row->exam_micro_concept_id!==null?(int)$row->exam_micro_concept_id:null);
                $pattern=$this->patterns->current($locked);
                if(!$pattern || (int)$row->draft_pattern_version_id!==(int)$pattern->id
                    || (int)$row->draft_syllabus_version_id!==(int)$locked->published_syllabus_version_id)
                    throw new DomainException('QUESTION_DRAFT_CONTEXT_STALE_REVISE_REQUIRED');
                if((int)$revision->choice_count!==(int)$pattern->answer_choice_count)throw new DomainException('QUESTION_PATTERN_INCOMPATIBLE');
                ResponsePolicy::validate($pattern->fifth_option_mode,(int)$pattern->answer_choice_count);
                if(!$revision->explanation_hi&&!$revision->explanation_en)throw new DomainException('EXPLANATION_REQUIRED_FOR_APPROVAL');
                if(QuestionRevisionOption::where('revision_id',$revision->id)->count()!==(int)$revision->choice_count)throw new DomainException('QUESTION_OPTIONS_INCOMPLETE');
                $row->status='approved';$row->pattern_version_id=$pattern->id;
                $row->approved_syllabus_version_id=$locked->published_syllabus_version_id;
            }else{
                if(!$reason)throw new DomainException('REJECTION_REASON_REQUIRED');
                $row->status='rejected';$row->pattern_version_id=null;$row->approved_syllabus_version_id=null;
            }
            $row->reviewed_by=$actor;$row->reviewed_at=now();$row->save();
            $question=Question::findOrFail($row->question_id);
            if((int)$question->owner_exam_id===(int)$locked->id&&(int)$question->latest_revision_id===(int)$row->revision_id){
                $question->status=$row->status;$question->save();
            }
            $this->event($row,$actor,$action,$reason);
            $this->audit->record($actor,'question.'.$action,'assignment',(string)$row->id,['exam_id'=>$locked->id]);
            return $row;
        },3);
    }
    /**
     * Explicit privileged batch publication, NOT independent human verification.
     * Called only for freshly inserted central-import assignments after an authorized
     * operator opts into the batch workflow. Ordinary manual reviews are unaffected.
     */
    public function publishImportedBatchAssignment(Exam $exam,QuestionExamAssignment $assignment,
        int $actor,int $batchId,int $rowId,string $reason):QuestionExamAssignment {
        return DB::transaction(function()use($exam,$assignment,$actor,$batchId,$rowId,$reason){
            $user=\App\Models\User::findOrFail($actor);
            if(!$user->hasPermission('questions.batch_publish'))
                throw new DomainException('BATCH_PUBLISH_PERMISSION_REQUIRED');
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $row=QuestionExamAssignment::whereKey($assignment->id)->where('exam_id',$locked->id)
                ->lockForUpdate()->firstOrFail();
            if($row->status!=='draft')throw new DomainException('BATCH_PUBLISH_DRAFT_ONLY');
            $revision=QuestionRevision::whereKey($row->revision_id)->firstOrFail();
            $this->assertTaxonomy($locked,(int)$row->exam_subject_id,
                $row->exam_micro_concept_id===null?null:(int)$row->exam_micro_concept_id);
            if($row->exam_micro_concept_id===null)
                throw new DomainException('CONCEPT_MAPPING_REQUIRED_FOR_APPROVAL');
            $pattern=$this->patterns->current($locked);
            if(!$pattern || (int)$row->draft_pattern_version_id!==(int)$pattern->id
                || (int)$row->draft_syllabus_version_id!==(int)$locked->published_syllabus_version_id)
                throw new DomainException('QUESTION_DRAFT_CONTEXT_STALE_REVISE_REQUIRED');
            if((int)$revision->choice_count!==(int)$pattern->answer_choice_count)
                throw new DomainException('QUESTION_PATTERN_INCOMPATIBLE');
            ResponsePolicy::validate($pattern->fifth_option_mode,(int)$pattern->answer_choice_count);
            $options=QuestionRevisionOption::where('revision_id',$revision->id)->get();
            if($options->count()!==(int)$revision->choice_count
                ||$options->pluck('label')->unique()->count()!==$options->count()
                ||!$options->contains('label',$revision->correct_label))
                throw new DomainException('QUESTION_OPTIONS_INCOMPLETE');
            $subject=ExamSubject::whereKey($row->exam_subject_id)->where('exam_id',$locked->id)->firstOrFail();
            $languageMode=QuestionImportPolicy::subjectLanguageMode($subject->name_en,$subject->name_hi);
            if($languageMode==='bilingual'){
                $normalized=QuestionImportPolicy::normalizeLanguageNeutralOptions([
                    'options'=>$options->map(fn($option)=>[
                        'text_en'=>$option->text_en,'text_hi'=>$option->text_hi,
                        'media_asset_id'=>$option->media_asset_id])->all(),
                ],$languageMode);
                foreach($options as $index=>$option){
                    $values=$normalized['options'][$index]??[];
                    $changed=false;
                    foreach(['text_en','text_hi'] as $field){
                        if(array_key_exists($field,$values)&&$option->$field!==$values[$field]){
                            $option->$field=$values[$field];$changed=true;
                        }
                    }
                    if($changed)$option->save();
                }
                if($options->isNotEmpty())$options=QuestionRevisionOption::where('revision_id',$revision->id)->get();
            }
            if($languageMode==='bilingual'){
                if(!trim((string)$revision->stem_hi)||!trim((string)$revision->stem_en))
                    throw new DomainException('BATCH_PRODUCTION_REQUIRES_HINDI_AND_ENGLISH_QUESTIONS');
                if(!trim((string)$revision->explanation_hi)||!trim((string)$revision->explanation_en))
                    throw new DomainException('BATCH_PRODUCTION_REQUIRES_HINDI_AND_ENGLISH_EXPLANATIONS');
                $seenOptions=['en'=>[],'hi'=>[]];
                foreach($options as $option){
                    // Do not use boolean negation on trimmed strings here:
                    // PHP treats the valid numeric answer "0" as false.
                    if(!$option->media_asset_id && (trim((string)$option->text_hi)===''
                        ||trim((string)$option->text_en)===''))
                        throw new DomainException('BATCH_PRODUCTION_REQUIRES_BILINGUAL_OPTIONS');
                    foreach(['hi','en'] as $lang){
                        $text=trim((string)$option->{'text_'.$lang});
                        if($text==='')continue;
                        $fingerprint=hash('sha256',function_exists('mb_strtolower')
                            ?mb_strtolower($text,'UTF-8'):strtolower($text));
                        if(isset($seenOptions[$lang][$fingerprint]))
                            throw new DomainException('DUPLICATE_QUESTION_OPTION_'.$lang);
                        $seenOptions[$lang][$fingerprint]=true;
                    }
                }
            }else{
                QuestionImportPolicy::assertContent([
                    'stem_en'=>$revision->stem_en,'stem_hi'=>$revision->stem_hi,
                    'explanation_en'=>$revision->explanation_en,'explanation_hi'=>$revision->explanation_hi,
                    'options'=>$options->map(fn($option)=>[
                        'text_en'=>$option->text_en,'text_hi'=>$option->text_hi,
                        'media_asset_id'=>$option->media_asset_id])->all(),
                ],$languageMode);
            }
            $metadata=(array)($row->source_metadata??[]);
            $metadata['approval_mode']='batch_automatic_checks';
            $metadata['independently_verified']=false;
            $metadata['central_import_batch_id']=$batchId;
            $metadata['central_import_row_id']=$rowId;
            $row->source_metadata=$metadata;
            $row->status='approved';
            $row->approved_syllabus_version_id=$locked->published_syllabus_version_id;
            $row->pattern_version_id=$pattern->id;
            $row->reviewed_by=$actor;
            $row->reviewed_at=now();$row->save();
            $question=Question::whereKey($row->question_id)->firstOrFail();
            if((int)$question->owner_exam_id===(int)$locked->id
                &&(int)$question->latest_revision_id===(int)$row->revision_id){
                $question->status='approved';$question->save();
            }
            QuestionReviewEvent::create([
                'assignment_id'=>$row->id,'actor_id'=>$actor,'action'=>'batch_approved',
                'reason'=>$reason,
                'details'=>['batch_id'=>$batchId,'row_id'=>$rowId,'revision_id'=>$revision->id,
                    'approval_mode'=>'batch_automatic_checks','independently_verified'=>false],
            ]);
            $this->audit->record($actor,'question.batch_publish','assignment',(string)$row->id,
                ['batch_id'=>$batchId,'row_id'=>$rowId,'verification'=>'automatic_checks_only']);
            return $row;
        },3);
    }
    public function share(QuestionExamAssignment $source,Exam $target,array $d,int $actor):QuestionExamAssignment {
        return DB::transaction(function()use($source,$target,$d,$actor){
            $locked=Exam::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $source=QuestionExamAssignment::whereKey($source->id)->lockForUpdate()->firstOrFail();
            if($source->status!=='approved')throw new DomainException('SOURCE_QUESTION_NOT_APPROVED');
            if((int)$source->exam_id===(int)$target->id)throw new DomainException('SAME_EXAM');
            if(QuestionExamAssignment::where('exam_id',$locked->id)->where('question_id',$source->question_id)->exists())throw new DomainException('SHARE_ALREADY_EXISTS');
            $this->assertTaxonomy($locked,(int)$d['exam_subject_id'],isset($d['exam_micro_concept_id'])?(int)$d['exam_micro_concept_id']:null);
            $pattern=$this->patterns->current($locked);
            $revision=QuestionRevision::with('options')->findOrFail($source->revision_id);
            // Explicit sharing must also participate in the global fingerprint lock.
            $this->identities->claim(CentralQuestionRegistry::revisionContent($revision),(int)$revision->question_id);
            if(QuestionExamAssignment::where('exam_id',$locked->id)
                ->whereHas('revision',fn($q)=>$q->where('identity_sha256',$revision->identity_sha256))->exists())
                throw new DomainException('DUPLICATE_IN_EXAM');
            if(!$pattern||(int)$pattern->answer_choice_count!==(int)$revision->choice_count)throw new DomainException('SHARED_QUESTION_PATTERN_INCOMPATIBLE');
            $row=QuestionExamAssignment::create([
                'question_id'=>$source->question_id,'exam_id'=>$locked->id,'exam_subject_id'=>$d['exam_subject_id'],
                'exam_micro_concept_id'=>$d['exam_micro_concept_id']??null,'revision_id'=>$revision->id,
                'effective_difficulty'=>$d['effective_difficulty'],'expected_seconds'=>$d['expected_seconds']??null,
                'status'=>'draft',
                'draft_syllabus_version_id'=>$locked->published_syllabus_version_id,'draft_pattern_version_id'=>$pattern->id,
                'source_metadata'=>['shared_from_exam_id'=>$source->exam_id],
            ]);
            $this->event($row,$actor,'share_requested');
            return $row;
        },3);
    }
    public function archive(Exam $exam,QuestionExamAssignment $assignment,int $actor):QuestionExamAssignment {
        return DB::transaction(function()use($exam,$assignment,$actor){
            $row=QuestionExamAssignment::where('exam_id',$exam->id)->lockForUpdate()->findOrFail($assignment->id);
            if($row->status==='archived')throw new DomainException('ALREADY_ARCHIVED');
            $row->status='archived';$row->save();$this->event($row,$actor,'archive');return $row;
        },3);
    }
    private function event(QuestionExamAssignment $row,int $actor,string $action,?string $reason=null):void {
        QuestionReviewEvent::create(['assignment_id'=>$row->id,'actor_id'=>$actor,'action'=>$action,'reason'=>$reason,
            'details'=>['revision_id'=>$row->revision_id,'exam_id'=>$row->exam_id,
                'syllabus_version_id'=>$row->approved_syllabus_version_id,
                'pattern_version_id'=>$row->pattern_version_id,'status'=>$row->status]]);
    }
}
