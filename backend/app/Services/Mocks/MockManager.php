<?php
namespace App\Services\Mocks;
use App\Domain\Mocks\{BlueprintRules,ExamBlueprintCoverage};
use App\Models\{Exam,ExamSubject,ExamMicroConcept,ExamSyllabusVersionItem,MockTest,MockBlueprint,MockBlueprintAllocation,MockManualQuestion,MockTestEvent,QuestionExamAssignment};
use App\Services\AuditWriter;
use DomainException;
use Illuminate\Support\Facades\DB;
final class MockManager {
    public function __construct(private readonly AuditWriter $audit){}
    public function create(Exam $exam,array $data,int $actor):MockTest {
        return DB::transaction(function()use($exam,$data,$actor){
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if($locked->status!=='published')throw new DomainException('PUBLISHED_EXAM_REQUIRED');
            if(!in_array($data['test_type'],BlueprintRules::TYPES,true))throw new DomainException('INVALID_MOCK_TYPE');
            $mock=MockTest::create(['exam_id'=>$locked->id,'slug'=>$data['slug'],'name_en'=>$data['name_en'],
                'name_hi'=>$data['name_hi']??null,'test_type'=>$data['test_type'],'created_by'=>$actor]);
            $this->event($mock,$actor,'created');return $mock;
        },3);
    }
    public function configure(Exam $exam,MockTest $mock,array $data,int $actor):MockTest {
        return DB::transaction(function()use($exam,$mock,$data,$actor){
            $locked=MockTest::whereKey($mock->id)->lockForUpdate()->firstOrFail();$this->owns($locked,$exam);
            if($locked->status==='archived')throw new DomainException('MOCK_ARCHIVED');
            if((int)$locked->revision!==(int)$data['expected_revision'])throw new DomainException('STALE_MOCK_REVISION');
            if($locked->schedule && $locked->schedule->status==='scheduled')throw new DomainException('SCHEDULED_PAPER_CHANGE_BLOCKED');
            $bp=$data['blueprint'];$allocations=$data['allocations'];$manual=$data['manual_assignment_ids']??[];
            if($locked->test_type==='live' && ($bp['access_rules']['paper_source']??'auto')==='upload'
                && (int)($bp['question_count']??0)!==100)
                throw new DomainException('LIVE_FIXED_PAPER_REQUIRES_100_QUESTIONS');
            BlueprintRules::validate($bp,$allocations,$manual);
            if($locked->test_type==='subject'&&count(array_unique(array_column($allocations,'exam_subject_id')))!==1)
                throw new DomainException('SUBJECT_MOCK_NEEDS_ONE_SUBJECT');
            if($locked->test_type==='subject' && collect($allocations)->contains(fn($a)=>!empty($a['exam_micro_concept_id'])))
                throw new DomainException('SUBJECT_MODE_UNEXPECTED_FILTER');
            if($locked->test_type==='topic'){
                $concepts=collect($allocations)->pluck('exam_micro_concept_id')->filter()->unique();
                $parents=ExamSyllabusVersionItem::where('syllabus_version_id',$exam->published_syllabus_version_id)
                    ->where('node_type','concept')->whereIn('source_id',$concepts)->pluck('parent_source_id');
                if($parents->count()!==$concepts->count() || $parents->unique()->count()!==1)
                    throw new DomainException('TOPIC_MOCK_REQUIRES_ONE_CATEGORY');
            }
            if($locked->test_type==='topic' && (
                count(array_unique(array_column($allocations,'exam_subject_id')))!==1 ||
                collect($allocations)->contains(fn($a)=>empty($a['exam_micro_concept_id']))))
                throw new DomainException('TOPIC_MOCK_REQUIRES_CONCEPTS_IN_ONE_SUBJECT');
            if($locked->test_type==='pyq'&&(($bp['access_rules']['pyq_only']??false)!==true))throw new DomainException('PYQ_REQUIRES_SOURCE_FILTER');
            // Fixed means the same stored order for every student; Shuffle is per-attempt even for Live/PYQ.
            $rules=$bp['access_rules']??[];
            $coolM=(int)($rules['cooldown_mocks']??100);$coolD=(int)($rules['cooldown_days']??30);
            if($coolM<0||$coolM>100||$coolD<0||$coolD>365)throw new DomainException('MOCK_COOLING_OUT_OF_RANGE');
            $this->validateNodes($exam,$allocations);
            $this->validateFullMockCoverage($exam,$locked->test_type,$allocations,(int)$bp['question_count']);
            foreach($manual as $id){
                if(!QuestionExamAssignment::whereKey((int)$id)->where('exam_id',$exam->id)->exists())throw new DomainException('CROSS_EXAM_MANUAL_QUESTION');
            }
            if(in_array($locked->test_type,['pyq','expert','live'],true) && $locked->blueprint){
                $existing=$locked->blueprint->access_rules['fixed_paper_session_id']??null;
                if($existing && !isset($bp['access_rules']['fixed_paper_session_id']))$bp['access_rules']['fixed_paper_session_id']=$existing;
            }
            $record=MockBlueprint::updateOrCreate(['mock_test_id'=>$locked->id],[
                'question_count'=>$bp['question_count'],'duration_seconds'=>$bp['duration_seconds'],
                'selection_mode'=>$bp['selection_mode'],'question_order_mode'=>$bp['question_order_mode'],
                'option_shuffle'=>$bp['option_shuffle']??false,'max_attempts'=>$bp['max_attempts']??1,
                'is_free'=>$bp['is_free']??false,'show_result_immediately'=>$bp['show_result_immediately']??true,
                'instructions_en'=>$bp['instructions_en']??null,'instructions_hi'=>$bp['instructions_hi']??null,
                'access_rules'=>$bp['access_rules']??[],
            ]);
            MockBlueprintAllocation::where('mock_test_id',$locked->id)->delete();
            foreach($allocations as $allocation){MockBlueprintAllocation::create([
                'mock_test_id'=>$locked->id,'exam_id'=>$locked->exam_id,
                'exam_subject_id'=>$allocation['exam_subject_id'],
                'exam_micro_concept_id'=>$allocation['exam_micro_concept_id']??null,
                'difficulty'=>$allocation['difficulty'],'question_count'=>$allocation['question_count'],
            ]);}
            MockManualQuestion::where('mock_test_id',$locked->id)->delete();
            foreach(array_values($manual) as $i=>$id)MockManualQuestion::create([
                'mock_test_id'=>$locked->id,'exam_id'=>$locked->exam_id,'assignment_id'=>$id,'position'=>$i+1,
            ]);
            if(isset($data['name_en']))$locked->name_en=$data['name_en'];
            if(array_key_exists('name_hi',$data))$locked->name_hi=$data['name_hi'];
            $locked->revision++;$locked->save();$this->event($locked,$actor,'configured',['revision'=>$locked->revision]);
            $this->audit->record($actor,'mock.configure','mock',(string)$locked->id,['exam_id'=>$locked->exam_id]);
            return $locked->fresh()->load(['blueprint','allocations','manualQuestions']);
        },3);
    }
    /** Copy authoring settings only. No frozen paper version or live schedule is reused. */
    public function cloneMock(Exam $exam,MockTest $source,array $data,int $actor):MockTest {
        return DB::transaction(function()use($exam,$source,$data,$actor){
            $locked=Exam::whereKey($exam->id)->lockForUpdate()->firstOrFail();
            if($locked->status!=='published')throw new DomainException('PUBLISHED_EXAM_REQUIRED');
            $this->owns($source,$locked);
            $source->load(['blueprint','allocations','manualQuestions']);
            $clone=MockTest::create(['exam_id'=>$locked->id,'slug'=>$data['slug'],
                'name_en'=>$data['name_en'],'name_hi'=>$data['name_hi']??null,
                'test_type'=>$source->test_type,'status'=>'draft','created_by'=>$actor]);
            if($source->blueprint){
                $bp=$source->blueprint->replicate(['mock_test_id']);
                $bp->mock_test_id=$clone->id;$bp->save();
                foreach($source->allocations as $a){
                    $copy=$a->replicate(['mock_test_id']);$copy->mock_test_id=$clone->id;$copy->save();
                }
                foreach($source->manualQuestions as $a){
                    $copy=$a->replicate(['mock_test_id']);$copy->mock_test_id=$clone->id;$copy->save();
                }
            }
            $this->event($clone,$actor,'cloned',['source_mock_id'=>$source->id]);
            $this->audit->record($actor,'mock.clone','mock',(string)$clone->id,['source_id'=>$source->id]);
            return $clone;
        },3);
    }
    public function archive(Exam $exam,MockTest $mock,int $actor,int $expectedRevision):MockTest {
        return DB::transaction(function()use($exam,$mock,$actor,$expectedRevision){
            $locked=MockTest::whereKey($mock->id)->lockForUpdate()->firstOrFail();$this->owns($locked,$exam);
            if($locked->revision!==$expectedRevision)throw new DomainException('STALE_MOCK_REVISION');
            if($locked->schedule && $locked->schedule->status==='scheduled' && $locked->schedule->ends_at->isFuture())throw new DomainException('CANCEL_LIVE_SCHEDULE_BEFORE_ARCHIVE');
            if($locked->status==='archived')throw new DomainException('ALREADY_ARCHIVED');
            if(DB::table('test_attempts')->where('mock_test_id',$locked->id)->whereIn('status',['active','paused'])->exists())
                throw new DomainException('ACTIVE_OR_PAUSED_ATTEMPTS');
            $locked->status='archived';$locked->revision++;$locked->save();$this->event($locked,$actor,'archived');return $locked;
        },3);
    }
    public function restore(Exam $exam,MockTest $mock,int $actor,int $revision):MockTest {
        return DB::transaction(function() use($exam,$mock,$actor,$revision){
            $row=MockTest::whereKey($mock->id)->lockForUpdate()->firstOrFail();
            $this->owns($row,$exam);
            if($row->revision!==$revision)throw new DomainException('STALE_MOCK_REVISION');
            if($row->status!=='archived')throw new DomainException('MOCK_NOT_ARCHIVED');
            if($row->active_version_id){
                if($exam->status!=='published')throw new DomainException('PUBLISHED_EXAM_REQUIRED');
                $active=$row->versions()->whereKey($row->active_version_id)->where('state','published')->first();
                if(!$active)throw new DomainException('MISSING_ACTIVE_VERSION');
                app(FrozenPaperVerifier::class)->verify($active);
            }
            $row->status=$row->active_version_id?'published':'draft';
            $row->revision++;
            $row->save();
            $this->event($row,$actor,'restored');
            $this->audit->record($actor,'mock.restore','mock',(string)$row->id);
            return $row;
        },3);
    }

    public function deleteMock(Exam $exam,MockTest $mock,int $actor,int $revision,bool $permanent):string {
        return DB::transaction(function() use($exam,$mock,$actor,$revision,$permanent){
            $row=MockTest::whereKey($mock->id)->lockForUpdate()->firstOrFail();
            $this->owns($row,$exam);
            if($row->revision!==$revision)throw new DomainException('STALE_MOCK_REVISION');
            $attempts=DB::table('test_attempts')->where('mock_test_id',$row->id);
            if((clone $attempts)->whereIn('status',['active','paused'])->exists())
                throw new DomainException('ACTIVE_OR_PAUSED_ATTEMPTS');
            if($row->schedule?->status==='scheduled' && $row->schedule->ends_at->isFuture())
                throw new DomainException('CANCEL_LIVE_SCHEDULE_FIRST');
            if(!$permanent){
                if($row->status==='archived')throw new DomainException('ALREADY_ARCHIVED');
                $row->status='archived';
                $row->revision++;
                $row->save();
                $this->event($row,$actor,'trashed');
                $this->audit->record($actor,'mock.trash','mock',(string)$row->id);
                return 'archived';
            }
            if($row->status!=='archived')throw new DomainException('MOVE_TO_TRASH_FIRST');
            if($attempts->exists())throw new DomainException('STUDENT_HISTORY_PROTECTED');
            if($row->schedule || DB::table('mock_fixed_paper_sessions')->where('mock_test_id',$row->id)->exists())
                throw new DomainException('LINKED_SCHEDULE_OR_EDITORIAL_HISTORY');
            $versions=$row->versions()->lockForUpdate()->get(['id','version','paper_sha256','publication_sha256']);
            // Preserve the audit trail outside this unused catalog entry before removing owned rows.
            $events=DB::table('mock_test_events')->where('mock_test_id',$row->id)->orderBy('id')->lockForUpdate()->get();
            $this->audit->record($actor,'mock.purge','mock',(string)$row->id,[
                'exam_id'=>$exam->id,'slug'=>$row->slug,'versions'=>$versions->toArray(),
                'events'=>$events->map(fn($event)=>(array)$event)->all()
            ]);
            DB::table('mock_test_questions')->whereIn('mock_test_version_id',$versions->pluck('id'))->delete();
            DB::table('mock_test_versions')->where('mock_test_id',$row->id)->delete();
            DB::table('mock_test_events')->where('mock_test_id',$row->id)->delete();
            $row->delete();
            return 'deleted';
        },3);
    }
    public function owns(MockTest $mock,Exam $exam):void {
        if((int)$mock->exam_id!==(int)$exam->id)throw new DomainException('CROSS_EXAM_MOCK');
    }
    public function validateNodes(Exam $exam,array $allocations):void {
        $syllabusId=$exam->published_syllabus_version_id;
        if(!$syllabusId)throw new DomainException('PUBLISHED_SYLLABUS_REQUIRED');
        $subjects=ExamSyllabusVersionItem::where('syllabus_version_id',$syllabusId)->where('node_type','subject')->pluck('source_id')->map(fn($id)=>(int)$id)->all();
        $concepts=ExamSyllabusVersionItem::where('syllabus_version_id',$syllabusId)->where('node_type','concept')->pluck('source_id')->map(fn($id)=>(int)$id)->all();
        foreach($allocations as $a){
            if(!in_array((int)$a['exam_subject_id'],$subjects,true))throw new DomainException('SUBJECT_NOT_IN_PUBLISHED_SYLLABUS');
            if(!ExamSubject::whereKey($a['exam_subject_id'])->where('exam_id',$exam->id)->where('is_active',true)->exists())throw new DomainException('SUBJECT_NOT_IN_EXAM');
            if(!empty($a['exam_micro_concept_id'])){
                if(!in_array((int)$a['exam_micro_concept_id'],$concepts,true))throw new DomainException('CONCEPT_NOT_IN_PUBLISHED_SYLLABUS');
                if(!ExamMicroConcept::whereKey($a['exam_micro_concept_id'])->where('exam_id',$exam->id)
                    ->where('exam_subject_id',$a['exam_subject_id'])->where('is_active',true)->exists())
                    throw new DomainException('CONCEPT_NOT_IN_EXAM_SUBJECT');
            }
        }
    }
    public function validateFullMockCoverage(Exam $exam,string $type,array $allocations,int $count):void {
        if($type!=='full')return;
        if(!$exam->published_syllabus_version_id)throw new DomainException('PUBLISHED_SYLLABUS_REQUIRED');
        $subjects=ExamSyllabusVersionItem::where('syllabus_version_id',$exam->published_syllabus_version_id)
            ->where('node_type','subject')->get(['source_id','weight_bps','policy']);
        ExamBlueprintCoverage::assertFullMock($subjects->map(fn($s)=>[
            'id'=>(int)$s->source_id,'weight_bps'=>(int)$s->weight_bps,
            'policy'=>$s->policy])->all(),$allocations,$count);
    }
    public function event(MockTest $mock,?int $actor,string $type,array $details=[]):void {
        MockTestEvent::create(['mock_test_id'=>$mock->id,'actor_id'=>$actor,'event'=>$type,
            'details'=>$details,'created_at'=>now()]);
    }
}
