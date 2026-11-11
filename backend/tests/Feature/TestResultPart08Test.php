<?php
namespace Tests\Feature;
use App\Models\{Role,User,UserExamPreference,TestAttempt,TestResult,TestResultRevision,TestResultItem};
use Carbon\Carbon;
use Database\Seeders\{BillingPlanSeeder,RolePermissionSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
/** Requires real Laravel + MySQL. Not counted as passed until a database run. */
final class TestResultPart08Test extends TestCase {
    use RefreshDatabase;
    private User $editor;private User $reviewer;private User $student;
    protected function setUp():void {
        parent::setUp();$this->seed(RolePermissionSeeder::class);$this->seed(BillingPlanSeeder::class);
        $this->editor=User::create(['name'=>'Part7 Editor','phone_e164'=>'+919887700001','status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->reviewer=User::create(['name'=>'Part7 Reviewer','phone_e164'=>'+919887700002','status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->student=User::create(['name'=>'Part7 Student','phone_e164'=>'+919887700003','status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        DB::table('billing_purchases')->insert([
            'user_id'=>$this->student->id,'billing_plan_id'=>DB::table('billing_plans')->value('id'),
            'provider'=>'test','provider_ref_hash'=>hash('sha256','result-part08-premium'),
            'status'=>'active','expires_at'=>now()->addMonth(),'last_verified_at'=>now(),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->editor->roles()->attach(Role::where('slug','content_manager')->firstOrFail()->id);
        $this->reviewer->roles()->attach(Role::where('slug','question_reviewer')->firstOrFail()->id);
        $this->asEditor();
    }
    protected function tearDown():void{Carbon::setTestNow();parent::tearDown();}
    private function asEditor():void{Sanctum::actingAs($this->editor,['admin','student']);}
    private function asReviewer():void{Sanctum::actingAs($this->reviewer,['admin','student']);}
    private function asStudent(?User $user=null):void{
        $student=$user??$this->student;
        DB::table('gsm_student_addresses')->insertOrIgnore([
            'user_id'=>$student->id,'area'=>'other','other_state'=>'Delhi','other_district'=>'New Delhi',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        Sanctum::actingAs($student,['student']);
    }
    private function fixture(string $slug='part7-police',string $mode='decline',bool $free=true,string $type='subject',int $questions=2,bool $immediate=true):array {
        $examId=(int)$this->postJson('/api/v1/admin/exams',['slug'=>$slug,'name_en'=>$slug,'name_hi'=>'परीक्षा '.$slug])->assertCreated()->json('data.id');
        $subject=(int)$this->postJson("/api/v1/admin/exams/$slug/taxonomy/subjects",[
            'code'=>'math','name'=>'Math','weight_bps'=>10000,
            'easy_pct'=>20,'medium_pct'=>50,'hard_pct'=>30])->assertCreated()->json('data.id');
        $master=(int)$this->postJson("/api/v1/admin/exams/$slug/taxonomy/masters",[
            'code'=>'arith','name'=>'Arithmetic','weight_bps'=>10000,
            'parent_id'=>$subject])->assertCreated()->json('data.id');
        $category=(int)$this->postJson("/api/v1/admin/exams/$slug/taxonomy/categories",[
            'code'=>'percent','name'=>'Percentage','weight_bps'=>10000,
            'parent_id'=>$master])->assertCreated()->json('data.id');
        $concept=(int)$this->postJson("/api/v1/admin/exams/$slug/taxonomy/concepts",[
            'code'=>'basic','name'=>'Basic','weight_bps'=>10000,
            'parent_id'=>$category])->assertCreated()->json('data.id');
        $revision=(int)$this->getJson("/api/v1/admin/exams/$slug")->assertOk()->json('data.revision');
        $this->postJson("/api/v1/admin/exams/$slug/publish",['expected_revision'=>$revision])->assertOk();
        $pattern=(int)$this->postJson("/api/v1/admin/exams/$slug/question-patterns",[
            'fifth_option_mode'=>$mode,'answer_choice_count'=>$mode==='answer'?5:4,
            'correct_marks'=>1,'wrong_marks'=>0,'explicit_skip_marks'=>0,'blank_marks'=>-0.97,
            'source_reference'=>'Official fixture policy'])->assertCreated()->json('data.version');
        $this->asReviewer();
        $this->postJson("/api/v1/admin/exams/$slug/question-patterns/$pattern/publish",[])->assertOk();
        $this->asEditor();
        $qids=[];
        for($i=1;$i<=$questions;$i++){
            $opts=[['label'=>'A','text_hi'=>'पहला'],['label'=>'B','text_hi'=>'दूसरा'],
                ['label'=>'C','text_hi'=>'तीसरा'],['label'=>'D','text_hi'=>'चौथा']];
            if($mode==='answer')$opts[]=['label'=>'E','text_hi'=>'पाँचवाँ'];
            $id=(int)$this->postJson("/api/v1/admin/exams/$slug/questions",[
                'exam_subject_id'=>$subject,'exam_micro_concept_id'=>$concept,
                'stem_hi'=>"परीक्षा प्रश्न $i",'correct_label'=>$mode==='answer'?'E':'A',
                'explanation_hi'=>'उत्तर की गुप्त व्याख्या।','options'=>$opts,
                'effective_difficulty'=>'medium'])->assertCreated()->json('data.id');
            $this->postJson("/api/v1/admin/exams/$slug/questions/$id/submit",[])->assertOk();
            $this->asReviewer();$this->postJson("/api/v1/admin/exams/$slug/questions/$id/review",[
                'action'=>'approve'])->assertOk();$this->asEditor();
            $qids[]=$id;
        }
        $mockId=(int)$this->postJson("/api/v1/admin/exams/$slug/mocks",[
            'slug'=>'test','name_en'=>'Live Mock Player Fixture','test_type'=>$type])->assertCreated()->json('data.id');
        // Subject mock avoids unrelated full-mock official difficulty distribution constraints.
        $this->putJson("/api/v1/admin/exams/$slug/mocks/$mockId/blueprint",[
            'expected_revision'=>1,'blueprint'=>[
                'question_count'=>$questions,'duration_seconds'=>600,'selection_mode'=>'manual',
                'question_order_mode'=>'fixed','max_attempts'=>2,'option_shuffle'=>true,'is_free'=>$free,'show_result_immediately'=>$immediate],
            'allocations'=>[['exam_subject_id'=>$subject,'exam_micro_concept_id'=>$concept,
                'difficulty'=>'medium','question_count'=>$questions]],
            'manual_assignment_ids'=>$qids])->assertOk();
        $this->postJson("/api/v1/admin/exams/$slug/mocks/$mockId/publish",[
            'expected_revision'=>2])->assertCreated();
        UserExamPreference::create(['user_id'=>$this->student->id,'exam_slug'=>$slug,'is_primary'=>true]);
        return ['exam'=>$examId,'mock'=>$mockId,'slug'=>$slug];
    }
    private function start(array $f,?User $student=null):int {
        $this->asStudent($student);
        return (int)$this->postJson("/api/v1/exams/{$f['slug']}/mocks/{$f['mock']}/attempts",[])
            ->assertCreated()->assertJsonPath('data.status','active')->json('data.attempt_id');
    }

    public function test_result_from_frozen_submission_handles_explicit_skip_and_nonvisited_once():void {
        $this->asEditor();$f=$this->fixture('p8-decline','decline',true,'subject',3);$id=$this->start($f);
        // Option shuffle is frozen independently per attempt. Select the displayed option for canonical A.
        $options=$this->getJson("/api/v1/attempts/$id/questions/1")->assertOk()->json('data.options');
        $display=null;foreach($options as $o)if(($o['text_hi']??null)==='पहला')$display=$o['label'];
        $this->assertNotNull($display);
        $this->putJson("/api/v1/attempts/$id/responses/1",[
            'selected_label'=>$display,'client_sequence'=>1,'expected_revision'=>0,
            'idempotency_key'=>'caa38072-2d4b-4a9f-bcb4-fb6616c7d101'])->assertOk();
        $this->getJson("/api/v1/attempts/$id/questions/2")->assertOk();
        $this->putJson("/api/v1/attempts/$id/responses/2",[
            'selected_label'=>'E','client_sequence'=>1,'expected_revision'=>0,
            'idempotency_key'=>'caa38072-2d4b-4a9f-bcb4-fb6616c7d102'])->assertOk()
            ->assertJsonPath('data.response_state','explicit_skip');
        $this->postJson("/api/v1/attempts/$id/submit",[])->assertOk();
        $res=$this->getJson("/api/v1/attempts/$id/result")->assertOk()
            ->assertJsonPath('data.summary.score','0.030')
            ->assertJsonPath('data.summary.correct',1)
            ->assertJsonPath('data.summary.explicit_skip',1)
            ->assertJsonPath('data.summary.not_visited',1)
            ->assertJsonPath('data.summary.visited_blank',0);
        $this->assertDatabaseCount('test_results',1);
        $this->assertDatabaseCount('test_result_items',3);
        $this->getJson("/api/v1/attempts/$id/result")->assertOk();
        $this->assertDatabaseCount('test_result_revisions',1);
        $this->getJson("/api/v1/attempts/$id/review/1")->assertOk()
            ->assertJsonPath('data.questions.0.correct_label',$display)
            ->assertJsonPath('data.questions.0.selected_label',$display);
        $this->getJson("/api/v1/student/analytics/progress")->assertOk();
        $this->asReviewer();
        $result=TestResult::where('attempt_id',$id)->firstOrFail();
        $this->postJson("/api/v1/admin/results/{$result->id}/recalculate",[
            'expected_revision'=>1,'reason'=>'Verified correction with official answer key',
            'corrections'=>['1'=>'B']])->assertOk()->assertJsonPath('data.revision',2);
        $this->assertDatabaseCount('test_result_revisions',2);
        $this->asStudent();$this->getJson("/api/v1/attempts/$id/result")->assertOk()
            ->assertJsonPath('data.summary.score','-0.970');
    }
    public function test_result_and_answer_review_remain_held_until_authorized_release():void {
        $this->asEditor();$f=$this->fixture('p8-hold','decline',true,'subject',1,false);$id=$this->start($f);
        $this->postJson("/api/v1/attempts/$id/submit",[])->assertOk();
        $this->getJson("/api/v1/attempts/$id/result")->assertStatus(423);
        $this->getJson("/api/v1/attempts/$id/review")->assertStatus(423);
        $this->editor->roles()->attach(Role::where('slug','test_manager')->firstOrFail()->id);
        $this->asEditor();$version=\App\Models\MockTest::findOrFail($f['mock'])->active_version_id;
        $past=now('UTC')->subMinute()->toIso8601String();
        $this->putJson("/api/v1/admin/result-releases/$version",[
            'result_releases_at'=>$past,'review_releases_at'=>$past])->assertOk();
        $this->asStudent();
        $this->getJson("/api/v1/attempts/$id/result")->assertOk();
        $this->getJson("/api/v1/attempts/$id/review")->assertOk();
    }
    public function test_correction_requires_separate_permission():void {
        $this->asEditor();$f=$this->fixture('p8-correction-role','decline',true,'subject',1);$id=$this->start($f);
        $this->postJson("/api/v1/attempts/$id/submit",[])->assertOk();
        $this->getJson("/api/v1/attempts/$id/result")->assertOk();
        $result=TestResult::where('attempt_id',$id)->firstOrFail();
        $this->asEditor();
        $this->postJson("/api/v1/admin/results/{$result->id}/recalculate",[
            'expected_revision'=>1,'reason'=>'Official correction has been verified',
            'corrections'=>['1'=>'B']])->assertForbidden();
        $this->assertDatabaseCount('test_result_revisions',1);
    }
    public function test_non_owner_cannot_view_results_or_released_answers():void {
        $this->asEditor();$f=$this->fixture('p8-private','decline',true,'subject',1);$id=$this->start($f);
        $this->postJson("/api/v1/attempts/$id/submit",[])->assertOk();
        $outsider=User::create(['name'=>'Other User','phone_e164'=>'+919887700088','status'=>'active',
            'phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->asStudent($outsider);
        $this->getJson("/api/v1/attempts/$id/result")->assertNotFound();
        $this->getJson("/api/v1/attempts/$id/review")->assertNotFound();
        $this->postJson("/api/v1/attempts/$id/result-disputes",['position'=>1,'reason'=>'This was incorrectly marked'])->assertNotFound();
    }
    public function test_unsubmitted_attempt_never_exposes_correct_answer_or_result():void {
        $this->asEditor();$f=$this->fixture('p8-unsubmitted','answer',true,'subject',1);$id=$this->start($f);
        $this->getJson("/api/v1/attempts/$id/questions/1")->assertOk()
            ->assertDontSee('correct_label')->assertDontSee('explanation_hi');
        $this->getJson("/api/v1/attempts/$id/result")->assertStatus(423);
        $this->getJson("/api/v1/attempts/$id/review")->assertStatus(423);
    }

    public function test_published_paper_correction_recalculates_every_students_result():void {
        $this->asEditor();$f=$this->fixture('p8-global-correct','decline',true,'subject',1);
        $first=$this->start($f);
        $opts=$this->getJson("/api/v1/attempts/$first/questions/1")->assertOk()->json('data.options');
        $answerA=null;
        foreach($opts as $o)if(($o['text_hi']??null)==='पहला')$answerA=$o['label'];
        $this->assertNotNull($answerA);
        $this->putJson("/api/v1/attempts/$first/responses/1",[
            'selected_label'=>$answerA,'client_sequence'=>1,'expected_revision'=>0,
            'idempotency_key'=>'caa38072-2d4b-4a9f-bcb4-fb6616c7d301'])->assertOk();
        $this->postJson("/api/v1/attempts/$first/submit",[])->assertOk();
        $this->getJson("/api/v1/attempts/$first/result")->assertOk()->assertJsonPath('data.summary.score','1.000');
        $other=User::create(['name'=>'Second P8 Student','phone_e164'=>'+919887700061',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        UserExamPreference::create(['user_id'=>$other->id,'exam_slug'=>$f['slug'],'is_primary'=>true]);
        $this->asStudent($other);
        $second=$this->start($f,$other);
        $opts=$this->getJson("/api/v1/attempts/$second/questions/1")->assertOk()->json('data.options');
        $answerB=null;
        foreach($opts as $o)if(($o['text_hi']??null)==='दूसरा')$answerB=$o['label'];
        $this->assertNotNull($answerB);
        $this->putJson("/api/v1/attempts/$second/responses/1",[
            'selected_label'=>$answerB,'client_sequence'=>1,'expected_revision'=>0,
            'idempotency_key'=>'caa38072-2d4b-4a9f-bcb4-fb6616c7d302'])->assertOk();
        $this->postJson("/api/v1/attempts/$second/submit",[])->assertOk();
        $this->getJson("/api/v1/attempts/$second/result")->assertOk()->assertJsonPath('data.summary.score','0.000');
        $this->asReviewer();
        $version=(int)\App\Models\MockTest::findOrFail($f['mock'])->active_version_id;
        $this->postJson("/api/v1/admin/result-papers/$version/correct-key",[
            'reason'=>'Verified corrected official answer key for all candidates',
            'corrections'=>['1'=>'B']])->assertStatus(201)->assertJsonPath('data.status','completed');
        $this->assertDatabaseCount('test_result_revisions',4);
        $this->getJson('/api/v1/admin/results/'.TestResult::where('attempt_id',$first)->firstOrFail()->id.'/integrity')
            ->assertOk()->assertJsonPath('data.valid',true);
        $this->asStudent();
        $this->getJson("/api/v1/attempts/$first/result")->assertOk()
            ->assertJsonPath('data.summary.score','0.000')->assertJsonPath('data.summary.paper_correction_revision',1);
        $this->asStudent($other);
        $this->getJson("/api/v1/attempts/$second/result")->assertOk()
            ->assertJsonPath('data.summary.score','1.000')->assertJsonPath('data.summary.paper_correction_revision',1);
        $this->asReviewer();
        $this->postJson("/api/v1/admin/result-papers/$version/correct-key",[
            'reason'=>'Second correction cannot be identical to previous',
            'corrections'=>['1'=>'B']])->assertStatus(409);
    }
    public function test_stored_question_score_tampering_is_rejected_at_result_and_review_apis():void {
        $this->asEditor();$f=$this->fixture('p8-tamper','decline',true,'subject',1);$id=$this->start($f);
        $this->getJson("/api/v1/attempts/$id/questions/1")->assertOk();
        $this->postJson("/api/v1/attempts/$id/submit",[])->assertOk();
        $this->getJson("/api/v1/attempts/$id/result")->assertOk();
        $revision=TestResult::where('attempt_id',$id)->firstOrFail()->current_revision_id;
        \Illuminate\Support\Facades\DB::table('test_result_items')
            ->where('test_result_revision_id',$revision)->update(['score_milli'=>5000000]);
        $this->getJson("/api/v1/attempts/$id/result")->assertStatus(422)
            ->assertJsonPath('error','STORED_RESULT_ITEM_MISMATCH');
        $this->getJson("/api/v1/attempts/$id/review")->assertStatus(422)
            ->assertJsonPath('error','STORED_RESULT_ITEM_MISMATCH');
    }
    public function test_review_uses_pagination_and_does_not_reveal_another_students_answers():void {
        $this->asEditor();$f=$this->fixture('p8-review-pages','decline',true,'subject',3);$id=$this->start($f);
        $this->postJson("/api/v1/attempts/$id/submit",[])->assertOk();
        $this->getJson("/api/v1/attempts/$id/review?per_page=1&page=2")->assertOk()
            ->assertJsonPath('data.pagination.page',2)
            ->assertJsonPath('data.pagination.total',3)
            ->assertJsonPath('data.questions.0.position',2);
        $outsider=User::create(['name'=>'Outside P8','phone_e164'=>'+919887700065',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->asStudent($outsider);
        $this->getJson("/api/v1/attempts/$id/review?per_page=1&page=2")->assertNotFound();
    }

    public function test_historical_subject_and_topic_labels_come_from_frozen_syllabus():void {
        $this->asEditor();$f=$this->fixture('p8-frozen-labels','decline',true,'subject',1);
        $id=$this->start($f);$this->postJson("/api/v1/attempts/$id/submit",[])->assertOk();
        $this->getJson("/api/v1/attempts/$id/result")->assertOk()
            ->assertJsonPath('data.breakdown.subjects.0.name_en','Math')
            ->assertJsonPath('data.breakdown.topics.0.name_en','Percentage');
        \Illuminate\Support\Facades\DB::table('exam_subjects')->where('exam_id',$f['exam'])
            ->update(['name_en'=>'Changed Live Label']);
        \Illuminate\Support\Facades\DB::table('exam_category_topics')->where('exam_id',$f['exam'])
            ->update(['name_en'=>'Changed Live Topic']);
        $this->getJson("/api/v1/attempts/$id/result")->assertOk()
            ->assertJsonPath('data.breakdown.subjects.0.name_en','Math')
            ->assertJsonPath('data.breakdown.topics.0.name_en','Percentage');
    }
}
