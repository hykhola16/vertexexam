<?php
namespace Tests\Feature;
use App\Domain\Practice\PracticePolicy;
use App\Models\{Exam,ExamSyllabusVersion,ExamQuestionPatternVersion,ExamSubject,ExamMasterTopic,
    ExamCategoryTopic,ExamMicroConcept,Question,QuestionRevision,QuestionRevisionOption,
    QuestionExamAssignment,PracticeRuleVersion,PracticeSession,PracticeSubmissionReceipt,
    Role,User,UserExamPreference};
use Database\Seeders\{BillingPlanSeeder,RolePermissionSeeder,WeaknessEngineSeeder,PracticeRuleSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Executable MySQL feature contracts, not declared run in this artifact environment. */
final class PracticePart10Test extends TestCase {
    use RefreshDatabase;
    private User $student;private User $other;private User $admin;
    protected function setUp():void {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);$this->seed(WeaknessEngineSeeder::class);$this->seed(PracticeRuleSeeder::class);$this->seed(BillingPlanSeeder::class);
        $this->student=User::create(['name'=>'Practice Student','phone_e164'=>'+919988887001',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->other=User::create(['name'=>'Other Practice Student','phone_e164'=>'+919988887002',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        foreach([$this->student,$this->other] as $user)DB::table('gsm_student_addresses')->insert([
            'user_id'=>$user->id,'area'=>'other','other_state'=>'Delhi','other_district'=>'New Delhi',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('billing_purchases')->insert([
            'user_id'=>$this->student->id,'billing_plan_id'=>DB::table('billing_plans')->value('id'),
            'provider'=>'test','provider_ref_hash'=>hash('sha256','practice-part10-premium'),
            'status'=>'active','expires_at'=>now()->addMonth(),'last_verified_at'=>now(),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->admin=User::create(['name'=>'Practice Admin','phone_e164'=>'+919988887003',
            'status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->admin->roles()->attach(Role::where('slug','content_manager')->firstOrFail()->id);
        $rules=PracticePolicy::DEFAULTS;$rules['recovery_holdout_bps']=0;
        $rules['max_questions_per_concept']=50;
        DB::table('practice_rule_versions')->where('version',1)->update([
            'rules_json'=>json_encode($rules,JSON_THROW_ON_ERROR),
            'rules_sha256'=>\App\Services\Practice\PracticeRulesManager::sha($rules)]);
        Sanctum::actingAs($this->student,['student']);
    }
    private function fixture(string $slug,string $mode='decline'):array {
        $e=Exam::create(['slug'=>$slug,'name_en'=>$slug,'name_hi'=>'परीक्षा','status'=>'draft']);
        $subject=ExamSubject::create(['exam_id'=>$e->id,'code'=>'math','name_en'=>'Math',
            'name_hi'=>'गणित','weight_bps'=>10000,'easy_pct'=>30,'medium_pct'=>40,'hard_pct'=>30]);
        $master=ExamMasterTopic::create(['exam_id'=>$e->id,'exam_subject_id'=>$subject->id,'code'=>'arith',
            'name_en'=>'Arithmetic','name_hi'=>'अंक','weight_bps'=>10000]);
        $topic=ExamCategoryTopic::create(['exam_id'=>$e->id,'exam_subject_id'=>$subject->id,
            'master_topic_id'=>$master->id,'code'=>'percentage','name_en'=>'Percentage',
            'name_hi'=>'प्रतिशत','weight_bps'=>10000]);
        $concept=ExamMicroConcept::create(['exam_id'=>$e->id,'exam_subject_id'=>$subject->id,
            'category_topic_id'=>$topic->id,'code'=>'percent-basic','name_en'=>'Basic Percentage',
            'name_hi'=>'मूल प्रतिशत','weight_bps'=>10000]);
        $tree=['exam'=>['id'=>$e->id,'slug'=>$slug],'subjects'=>[ ['id'=>$subject->id,
            'name_en'=>'Math','name_hi'=>'गणित','weight_bps'=>10000,
            'masters'=>[['id'=>$master->id,'weight_bps'=>10000,'categories'=>[['id'=>$topic->id,
                'weight_bps'=>10000,'name_en'=>'Percentage','concepts'=>[['id'=>$concept->id,
                    'name_en'=>'Basic Percentage','name_hi'=>'मूल प्रतिशत','weight_bps'=>10000]]]]]]]],
            'prerequisites'=>[]];
        $json=json_encode($tree,JSON_THROW_ON_ERROR);
        $v=ExamSyllabusVersion::create(['exam_id'=>$e->id,'version'=>1,'state'=>'published',
            'snapshot_json'=>$json,'snapshot_sha256'=>hash('sha256',$json),'published_at'=>now('UTC')]);
        $e->published_syllabus_version_id=$v->id;$e->status='published';$e->save();
        $p=ExamQuestionPatternVersion::create(['exam_id'=>$e->id,'version'=>1,'state'=>'published',
            'fifth_option_mode'=>$mode,'answer_choice_count'=>$mode==='answer'?5:4,
            'correct_marks'=>1,'wrong_marks'=>0,'blank_marks'=>-1,'explicit_skip_marks'=>0,
            'source_reference'=>'Test fixture only','published_at'=>now('UTC')]);
        foreach(range(1,5) as $n){
            $q=Question::create(['owner_exam_id'=>$e->id,'status'=>'approved']);
            $r=QuestionRevision::create(['question_id'=>$q->id,'revision_no'=>1,
                'stem_hi'=>"प्रश्न $n",'correct_label'=>$mode==='answer'?'E':'A',
                'choice_count'=>$mode==='answer'?5:4,'explanation_hi'=>'समाधान',
                'content_sha256'=>hash('sha256',$slug.'|'.$n)]);
            foreach(array_slice(['A','B','C','D','E'],0,$mode==='answer'?5:4) as $label)
                QuestionRevisionOption::create(['revision_id'=>$r->id,'label'=>$label,'text_hi'=>'उत्तर '.$label]);
            $q->latest_revision_id=$r->id;$q->save();
            QuestionExamAssignment::create(['question_id'=>$q->id,'exam_id'=>$e->id,
                'exam_subject_id'=>$subject->id,'exam_micro_concept_id'=>$concept->id,
                'revision_id'=>$r->id,'approved_syllabus_version_id'=>$v->id,
                'pattern_version_id'=>$p->id,'effective_difficulty'=>'medium','status'=>'approved']);
        }
        UserExamPreference::create(['user_id'=>$this->student->id,'exam_slug'=>$slug,'is_primary'=>true]);
        return ['exam'=>$e,'subject'=>$subject,'topic'=>$topic,'concept'=>$concept];
    }
    public function test_four_independent_modes_and_no_cross_exam_scope():void {
        $a=$this->fixture('p10-cet');$b=$this->fixture('p10-police');
        $this->getJson('/api/v1/exams/p10-cet/practice/modes')->assertOk()
            ->assertJsonCount(5,'data.modes');
        $this->postJson('/api/v1/exams/p10-cet/practice/sessions',[
            'mode'=>'topic','subject_id'=>$b['subject']->id,'topic_id'=>$b['topic']->id,
            'question_count'=>1])->assertStatus(422)
            ->assertJsonPath('error','SUBJECT_OUTSIDE_PUBLISHED_SYLLABUS');
        $this->postJson('/api/v1/exams/p10-cet/practice/sessions',[
            'mode'=>'weakness','question_count'=>1])
            ->assertJsonPath('error','PRACTICE_NO_ELIGIBLE_CONCEPTS')->assertUnprocessable();
        $coverage=$this->postJson('/api/v1/exams/p10-cet/practice/sessions',[
            'mode'=>'coverage_gap','question_count'=>1])->assertCreated()->json('data.session.id');
        $this->postJson('/api/v1/student/practice/sessions/'.$coverage.'/submit')->assertOk();
        $this->postJson('/api/v1/exams/p10-cet/practice/sessions',[
            'mode'=>'subject','subject_id'=>$a['subject']->id,'question_count'=>1])->assertCreated()
            ->assertJsonPath('data.session.mode','subject');
        $this->assertDatabaseCount('practice_sessions',2);
    }
    public function test_topic_session_E_skip_autosave_receipt_and_private_review():void {
        $f=$this->fixture('p10-haryana-skip');
        $url='/api/v1/exams/p10-haryana-skip/practice/sessions';
        $body=['mode'=>'topic','subject_id'=>$f['subject']->id,'topic_id'=>$f['topic']->id,'question_count'=>1];
        $id=$this->postJson($url,$body)->assertCreated()->json('data.session.id');
        $this->assertDatabaseHas('practice_sessions',['id'=>$id,'status'=>'active']);
        $this->postJson($url,$body)->assertOk()->assertJsonPath('data.resumed',true);
        $root="/api/v1/student/practice/sessions/$id";
        $question=$this->getJson("$root/questions/1")->assertOk()->assertJsonMissingPath('data.correct_label')
            ->assertJsonMissingPath('data.explanation_hi')->json('data');
        $this->assertSame('decline_to_attempt',$question['options'][4]['role']);
        $key='fa7ea56e-e9fd-4f1e-8a5f-6c4e5cda30c8';
        $req=['idempotency_key'=>$key,'expected_revision'=>0,'client_sequence'=>1,'selected_label'=>'E'];
        $this->putJson("$root/responses/1",$req)->assertOk()->assertJsonPath('data.response_state','explicit_skip');
        $this->putJson("$root/responses/1",$req)->assertOk()->assertJsonPath('data.revision',1);
        $this->putJson("$root/responses/1",array_replace($req,[
            'idempotency_key'=>'c933a5e8-2855-4c0d-ac85-9dd496794ef2','client_sequence'=>2]))
            ->assertStatus(409)->assertJsonPath('current.revision',1);
        $this->getJson("$root/result")->assertStatus(425);
        $this->postJson("$root/submit",[])->assertOk()->assertJsonPath('data.status','submitted');
        $this->postJson("$root/submit",[])->assertOk();
        // Same acknowledged save is still idempotent after final submission.
        $this->putJson("$root/responses/1",$req)
            ->assertOk()->assertJsonPath('data.revision',1);
        $this->getJson("$root/result")->assertOk()->assertJsonPath('data.counts.explicit_skip',1);
        $this->getJson("$root/review/1")->assertOk()->assertJsonPath('data.classification','explicit_skip');
        $this->putJson("$root/responses/1",array_replace($req,['idempotency_key'=>(string)\Illuminate\Support\Str::uuid()]))
            ->assertStatus(409);
        $this->assertDatabaseCount('practice_submission_receipts',1);
        $this->assertDatabaseCount('practice_evidence_exports',1);
        Sanctum::actingAs($this->other,['student']);
        $this->getJson("$root/result")->assertNotFound();
    }
    public function test_real_fifth_answer_E_is_not_a_skip():void {
        $f=$this->fixture('p10-5-answer','answer');
        $id=$this->postJson('/api/v1/exams/p10-5-answer/practice/sessions',[
            'mode'=>'subject','subject_id'=>$f['subject']->id,'question_count'=>1])->assertCreated()
            ->json('data.session.id');
        $q=$this->getJson("/api/v1/student/practice/sessions/$id/questions/1")->assertOk()->json('data');
        $this->assertSame('answer',$q['options'][4]['role']);
        $this->putJson("/api/v1/student/practice/sessions/$id/responses/1",[
            'idempotency_key'=>(string)\Illuminate\Support\Str::uuid(),
            'expected_revision'=>0,'client_sequence'=>1,'selected_label'=>'E'])->assertOk()
            ->assertJsonPath('data.response_state','answered');
    }
    public function test_admin_permissions_and_rule_versioning():void {
        $this->getJson('/api/v1/admin/practice/overview')->assertForbidden();
        Sanctum::actingAs($this->admin,['admin']);
        $this->getJson('/api/v1/admin/practice/rules')->assertOk();
        $rules=PracticePolicy::DEFAULTS;$rules['default_questions']=15;
        $this->postJson('/api/v1/admin/practice/rules/draft',['rules'=>$rules])
            ->assertCreated()->assertJsonPath('data.version',2);
        $this->postJson('/api/v1/admin/practice/rules/2/publish',[])
            ->assertOk()->assertJsonPath('data.status','published');
        $this->assertDatabaseHas('practice_rule_versions',['version'=>1,'status'=>'superseded']);
    }
    public function test_unopened_paper_is_not_counted_as_question_exposure():void {
        $f=$this->fixture('p10-exposure-on-view');
        $id=$this->postJson('/api/v1/exams/p10-exposure-on-view/practice/sessions',[
            'mode'=>'subject','subject_id'=>$f['subject']->id,'question_count'=>2])
            ->assertCreated()->json('data.session.id');
        $this->assertDatabaseCount('practice_session_questions',2);
        $this->assertDatabaseCount('practice_question_exposures',0);
        $this->getJson("/api/v1/student/practice/sessions/$id/questions/1")->assertOk();
        $this->getJson("/api/v1/student/practice/sessions/$id/questions/1")->assertOk();
        $this->assertDatabaseCount('practice_question_exposures',1);
        $this->postJson("/api/v1/student/practice/sessions/$id/submit",[])->assertOk();
        $this->getJson("/api/v1/student/practice/sessions/$id/review/2")->assertOk();
        $this->assertDatabaseCount('practice_question_exposures',2);
    }
    public function test_paper_integrity_covers_concept_difficulty_and_allocation():void {
        $f=$this->fixture('p10-complete-paper-hash');
        $id=$this->postJson('/api/v1/exams/p10-complete-paper-hash/practice/sessions',[
            'mode'=>'subject','subject_id'=>$f['subject']->id,'question_count'=>1])
            ->assertCreated()->json('data.session.id');
        $this->assertDatabaseHas('practice_sessions',['id'=>$id]);
        $this->assertSame(2,(int)PracticeSession::findOrFail($id)->allocation_json['integrity_schema']);
        DB::table('practice_session_questions')->where('session_id',$id)
            ->update(['difficulty'=>'hard']);
        $this->getJson("/api/v1/student/practice/sessions/$id/questions/1")
            ->assertStatus(422)->assertJsonPath('error','PRACTICE_FROZEN_PAPER_TAMPERED');
    }
    public function test_result_read_finalizes_expired_session_without_cron():void {
        $f=$this->fixture('p10-lazy-expiry');
        $id=$this->postJson('/api/v1/exams/p10-lazy-expiry/practice/sessions',[
            'mode'=>'topic','subject_id'=>$f['subject']->id,
            'topic_id'=>$f['topic']->id,'question_count'=>1])
            ->assertCreated()->json('data.session.id');
        DB::table('practice_sessions')->where('id',$id)->update(['deadline_at'=>now('UTC')->subMinute()]);
        $this->getJson("/api/v1/student/practice/sessions/$id/result")
            ->assertOk()->assertJsonPath('data.counts.not_visited',1);
        $this->assertDatabaseHas('practice_sessions',['id'=>$id,'status'=>'expired']);
        $this->assertDatabaseCount('practice_submission_receipts',1);
        $this->assertDatabaseCount('practice_evidence_exports',1);
        $this->assertDatabaseCount('practice_question_exposures',0);
    }

}
