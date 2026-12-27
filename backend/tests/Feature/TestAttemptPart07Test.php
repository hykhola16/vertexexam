<?php
namespace Tests\Feature;
use App\Models\{Role,User,UserExamPreference,TestAttempt,TestSubmissionReceipt,TestResponse};
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Run using php artisan test --configuration phpunit.mysql.xml --filter TestAttemptPart07Test */
final class TestAttemptPart07Test extends TestCase {
    use RefreshDatabase;
    private User $editor;private User $reviewer;private User $student;
    protected function setUp():void {
        parent::setUp();$this->seed(RolePermissionSeeder::class);
        $this->editor=User::create(['name'=>'Part7 Editor','phone_e164'=>'+919887700001','status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->reviewer=User::create(['name'=>'Part7 Reviewer','phone_e164'=>'+919887700002','status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->student=User::create(['name'=>'Part7 Student','phone_e164'=>'+919887700003','status'=>'active','phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->editor->roles()->attach(Role::where('slug','content_manager')->firstOrFail()->id);
        $this->reviewer->roles()->attach(Role::where('slug','question_reviewer')->firstOrFail()->id);
        $this->asEditor();
    }
    protected function tearDown():void{Carbon::setTestNow();parent::tearDown();}
    private function asEditor():void{Sanctum::actingAs($this->editor,['admin','student']);}
    private function asReviewer():void{Sanctum::actingAs($this->reviewer,['admin','student']);}
    private function asStudent(?User $user=null):void{$account=$user??$this->student;$this->completeStudentAddress($account);Sanctum::actingAs($account,['student']);}
    private function fixture(string $slug='part7-police',string $mode='decline',bool $free=true,string $type='subject',int $questions=2):array {
        $examId=(int)$this->postJson('/api/v1/admin/exams',['slug'=>$slug,'name_en'=>$slug,'name_hi'=>'परीक्षा '.$slug])->assertCreated()->json('data.id');
        $subject=(int)$this->postJson("/api/v1/admin/exams/$slug/taxonomy/subjects",[
            'code'=>'math','name_en'=>'Math','name_hi'=>'गणित','weight_bps'=>10000,
            'easy_pct'=>20,'medium_pct'=>50,'hard_pct'=>30])->assertCreated()->json('data.id');
        $master=(int)$this->postJson("/api/v1/admin/exams/$slug/taxonomy/masters",[
            'code'=>'arith','name_en'=>'Arithmetic','name_hi'=>'अंकगणित','weight_bps'=>10000,
            'parent_id'=>$subject])->assertCreated()->json('data.id');
        $category=(int)$this->postJson("/api/v1/admin/exams/$slug/taxonomy/categories",[
            'code'=>'percent','name_en'=>'Percentage','name_hi'=>'प्रतिशत','weight_bps'=>10000,
            'parent_id'=>$master])->assertCreated()->json('data.id');
        $concept=(int)$this->postJson("/api/v1/admin/exams/$slug/taxonomy/concepts",[
            'code'=>'basic','name_en'=>'Basic','name_hi'=>'मूल','weight_bps'=>10000,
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
                'question_order_mode'=>'fixed','max_attempts'=>2,'option_shuffle'=>true,'is_free'=>$free],
            'allocations'=>[['exam_subject_id'=>$subject,
                'difficulty'=>'medium','question_count'=>$questions]],
            'manual_assignment_ids'=>$qids])->assertOk();
        $published=$this->postJson("/api/v1/admin/exams/$slug/mocks/$mockId/publish",[
            'expected_revision'=>2])->assertCreated();
        UserExamPreference::create(['user_id'=>$this->student->id,'exam_slug'=>$slug,'is_primary'=>true]);
        return ['exam'=>$examId,'mock'=>$mockId,'slug'=>$slug,
            'instruction_version_id'=>(int)$published->json('data.id')];
    }
    private function start(array $f):int {
        $this->asStudent();
        return (int)$this->postJson("/api/v1/exams/{$f['slug']}/mocks/{$f['mock']}/attempts",[
            'instruction_version_id'=>$f['instruction_version_id'],'instructions_accepted'=>true])
            ->assertCreated()->assertJsonPath('data.status','active')->json('data.attempt_id');
    }
    public function test_haryana_explicit_skip_blank_idempotency_and_submission():void {
        $this->asEditor();$f=$this->fixture('p7-e-skip');$id=$this->start($f);
        $question=$this->getJson("/api/v1/attempts/$id/questions/1")->assertOk()
            ->assertDontSee('correct_label')->assertDontSee('explanation_hi');
        $this->assertCount(5,$question->json('data.options'));
        $this->assertSame('decline_to_attempt',$question->json('data.options.4.role'));
        $key='9a12b422-b577-458e-9815-2e7eb62e13b2';
        $payload=['selected_label'=>'E','marked_for_review'=>true,'expected_revision'=>0,'client_sequence'=>1,
            'idempotency_key'=>$key];
        $this->putJson("/api/v1/attempts/$id/responses/1",$payload)->assertOk()
            ->assertJsonPath('data.response_state','explicit_skip')->assertJsonPath('data.revision',1);
        $this->putJson("/api/v1/attempts/$id/responses/1",$payload)->assertOk()->assertJsonPath('data.revision',1);
        $this->assertDatabaseCount('test_save_requests',1);
        $this->putJson("/api/v1/attempts/$id/responses/1",array_replace($payload,['idempotency_key'=>
            '8b12b422-b577-458e-9815-2e7eb62e13b2']))->assertStatus(409);
        $this->putJson("/api/v1/attempts/$id/responses/1",[
            'selected_label'=>null,'expected_revision'=>1,'client_sequence'=>2,
            'idempotency_key'=>'7c12b422-b577-458e-9815-2e7eb62e13b2'])->assertOk()
            ->assertJsonPath('data.response_state','blank');
        $this->putJson("/api/v1/attempts/$id/responses/1",[
            'selected_label'=>'E','expected_revision'=>2,'client_sequence'=>3,
            'idempotency_key'=>'6d12b422-b577-458e-9815-2e7eb62e13b2'])->assertOk();
        $this->postJson("/api/v1/attempts/$id/submit",[])->assertOk()->assertJsonPath('data.status','submitted')
            ->assertJsonPath('data.counts.explicit_skip',1)->assertJsonPath('data.counts.not_visited',1);
        $this->postJson("/api/v1/attempts/$id/submit",[])->assertOk();
        $this->assertDatabaseCount('test_submission_receipts',1);
        $this->assertSame(1,(int)TestSubmissionReceipt::firstOrFail()->blank_count);
        $this->getJson("/api/v1/attempts/$id/questions/2")->assertStatus(410);
    }
    public function test_non_owner_and_wrong_exam_are_blocked():void {
        $this->asEditor();$f=$this->fixture('p7-secure');$id=$this->start($f);
        $intruder=User::create(['name'=>'Intruder','phone_e164'=>'+919887700009','status'=>'active',
            'phone_verified_at'=>now(),'password'=>'TestStrong!234']);
        $this->asStudent($intruder);
        $this->getJson("/api/v1/attempts/$id")->assertNotFound();
        $this->postJson("/api/v1/attempts/$id/submit",[])->assertNotFound();
        $this->postJson("/api/v1/exams/fake-exam/mocks/{$f['mock']}/attempts",[])->assertNotFound();
    }
    public function test_server_deadline_expires_and_ignores_device_time():void {
        $this->asEditor();$f=$this->fixture('p7-clock');$id=$this->start($f);
        Carbon::setTestNow(Carbon::now()->addMinutes(11));
        $this->getJson("/api/v1/attempts/$id")->assertOk()->assertJsonPath('data.status','auto_submitted');
        $this->putJson("/api/v1/attempts/$id/responses/1",[
            'selected_label'=>'A','expected_revision'=>0,'client_sequence'=>1,
            'idempotency_key'=>'5d12b422-b577-458e-9815-2e7eb62e13b2'])->assertStatus(409);
        $this->assertDatabaseCount('test_submission_receipts',1);
    }
    public function test_real_fifth_option_is_answer_not_explicit_skip():void {
        $this->asEditor();$f=$this->fixture('p7-real5','answer',true,'subject',1);$id=$this->start($f);
        $this->getJson("/api/v1/attempts/$id/questions/1")->assertOk()->assertJsonPath('data.options.4.role','answer');
        $this->putJson("/api/v1/attempts/$id/responses/1",[
            'selected_label'=>'E','expected_revision'=>0,'client_sequence'=>1,
            'idempotency_key'=>'4d12b422-b577-458e-9815-2e7eb62e13b2'])->assertOk()
            ->assertJsonPath('data.response_state','answered');
    }
    public function test_premium_mock_fails_closed_without_entitlement_implementation():void {
        $this->asEditor();$f=$this->fixture('p7-paid','decline',false,'subject',1);
        $this->asStudent();
        $response=$this->postJson("/api/v1/exams/{$f['slug']}/mocks/{$f['mock']}/attempts",[
            'instruction_version_id'=>$f['instruction_version_id'],'instructions_accepted'=>true]);
        $this->assertSame(403,$response->status(),$response->getContent());
        $response->assertJsonPath('error','PREMIUM_REQUIRED_FOR_MOCK');
        $this->assertDatabaseCount('test_attempts',0);
    }
    public function test_live_schedule_blocks_early_join_and_allows_on_time_join_without_late_access():void {
        $this->asEditor();$f=$this->fixture('p7-live','decline',true,'live',1);
        $start=Carbon::now('UTC')->addMinutes(3)->startOfMinute();
        $this->postJson("/api/v1/admin/exams/{$f['slug']}/mocks/{$f['mock']}/schedule",[
            'expected_revision'=>3,'starts_at'=>$start->format('Y-m-d\TH:i:sP'),
            'join_closes_at'=>$start->format('Y-m-d\TH:i:sP'),
            'ends_at'=>$start->copy()->addMinutes(20)->format('Y-m-d\TH:i:sP'),
            'allow_late_join'=>false])->assertCreated();
        $this->asStudent();
        $endpoint="/api/v1/exams/{$f['slug']}/mocks/{$f['mock']}/attempts";
        $selection=['instruction_version_id'=>$f['instruction_version_id'],'instructions_accepted'=>true];
        $this->postJson($endpoint,$selection)->assertStatus(425)->assertJsonPath('error','LIVE_TEST_NOT_STARTED');
        Carbon::setTestNow($start->copy()->addSeconds(10));
        $this->postJson($endpoint,$selection)->assertCreated()->assertJsonPath('data.status','active');
        $this->postJson($endpoint,$selection)->assertOk()->assertJsonPath('data.resumed',true); // resume, no duplicate
        $this->assertDatabaseCount('test_attempts',1);
    }


    public function test_response_revision_conflict_returns_only_owner_server_state():void {
        $this->asEditor();$f=$this->fixture('p7-conflict','decline',true,'subject',1);$id=$this->start($f);
        $this->getJson("/api/v1/attempts/$id/questions/1")->assertOk();
        $this->putJson("/api/v1/attempts/$id/responses/1",[
            'selected_label'=>'B','expected_revision'=>0,'client_sequence'=>1,
            'idempotency_key'=>'75fa5f1a-65b0-4294-82a1-5d76ab31e531'])->assertOk();
        $this->putJson("/api/v1/attempts/$id/responses/1",[
            'selected_label'=>'A','expected_revision'=>0,'client_sequence'=>2,
            'idempotency_key'=>'75fa5f1a-65b0-4294-82a1-5d76ab31e532'])
            ->assertStatus(409)->assertJsonPath('error','STALE_RESPONSE_REVISION')
            ->assertJsonPath('recoverable',true)->assertJsonPath('current.selected_label','B')
            ->assertJsonPath('current.revision',1);
        $this->assertSame('B',TestResponse::where('attempt_id',$id)->where('position',1)->firstOrFail()->selected_label);
    }

    public function test_get_question_is_single_first_visit_and_submission_freezes_not_visited():void {
        $this->asEditor();$f=$this->fixture('p7-visit-once');$id=$this->start($f);
        $this->getJson("/api/v1/attempts/$id/questions/1")->assertOk();
        $this->getJson("/api/v1/attempts/$id/questions/1")->assertOk();
        $this->assertDatabaseCount('test_attempt_events',2); // started + first visit only
        $this->postJson("/api/v1/attempts/$id/submit",[])->assertOk()->assertJsonPath('data.status','submitted');
        $receipt=TestSubmissionReceipt::where('attempt_id',$id)->firstOrFail();
        $this->assertSame(1,(int)$receipt->not_visited_count);
        $this->assertSame(2,(int)$receipt->blank_count); // scored blank includes not visited
        $this->assertCount(2,$receipt->responses_snapshot);
        $this->assertSame('blank',$receipt->responses_snapshot[0]['response_state']);
        $this->assertSame('not_visited',$receipt->responses_snapshot[1]['response_state']);
        \App\Domain\Attempts\AttemptEvidence::verify(
            $receipt->responses_snapshot,$receipt->snapshot_schema_version,$receipt->answers_sha256);
        $this->getJson("/api/v1/attempts/$id/questions/1")->assertStatus(410);
    }

    public function test_question_request_after_expiry_commits_finalization_not_rollback():void {
        $this->asEditor();$f=$this->fixture('p7-expiry-get','decline',true,'subject',1);$id=$this->start($f);
        Carbon::setTestNow(Carbon::now('UTC')->addMinutes(11));
        $this->getJson("/api/v1/attempts/$id/questions/1")->assertStatus(410);
        $this->assertSame('auto_submitted',TestAttempt::findOrFail($id)->status);
        $this->assertSame(1,TestSubmissionReceipt::where('attempt_id',$id)->count());
        $this->getJson("/api/v1/attempts/$id")->assertOk()->assertJsonPath('data.status','auto_submitted');
    }

    public function test_non_numeric_question_and_attempt_path_returns_404():void {
        $this->asEditor();$f=$this->fixture('p7-numeric','decline',true,'subject',1);$id=$this->start($f);
        $this->getJson('/api/v1/attempts/not-a-number')->assertNotFound();
        $this->getJson("/api/v1/attempts/$id/questions/not-a-number")->assertNotFound();
    }

    public function test_live_no_late_join_grace_is_bounded_to_thirty_seconds():void {
        $this->asEditor();$f=$this->fixture('p7-live-grace','decline',true,'live',1);
        $start=Carbon::now('UTC')->addMinutes(3)->startOfMinute();
        $this->postJson("/api/v1/admin/exams/{$f['slug']}/mocks/{$f['mock']}/schedule",[
            'expected_revision'=>3,'starts_at'=>$start->format('Y-m-d\TH:i:sP'),
            'join_closes_at'=>$start->format('Y-m-d\TH:i:sP'),
            'ends_at'=>$start->copy()->addMinutes(20)->format('Y-m-d\TH:i:sP'),
            'allow_late_join'=>false])->assertCreated();
        $this->asStudent();Carbon::setTestNow($start->copy()->addSeconds(31));
        $this->postJson("/api/v1/exams/{$f['slug']}/mocks/{$f['mock']}/attempts",[
            'instruction_version_id'=>$f['instruction_version_id'],'instructions_accepted'=>true])
            ->assertStatus(410)->assertJsonPath('error','LIVE_JOIN_WINDOW_CLOSED');
        $this->assertDatabaseCount('test_attempts',0);
    }

}
